const {chromium, firefox, webkit, request} = require('playwright');
const { logger, ErrorHandler, LspFraming, sendFramedResponse, CommandRegistry, NavigationRedirects, BaseHandler, RouteUtils } = require('./lib/core');
const { APIRequestHandler, ContextHandler, PageHandler, LocatorHandler, InteractionHandler, FrameHandler, JSHandleHandler, SelectorsHandler, VideoHandler, DownloadHandler } = require('./lib/handlers');
const { globalCoordinator } = require('./lib/coordination');

class PlaywrightServer extends BaseHandler {
  constructor() {
    super();
    this.initMaps();
    this.initHandlers();
  }

  initMaps() {
    this.browsers = new Map();
    this.remoteBrowsers = new WeakSet();
    this.contexts = new Map();
    this.pages = new Map();
    this.pageContexts = new Map();
    this.responses = new Map();
    this.responseIds = new WeakMap();
    this.responsePages = new Map();
    this.routes = new Map();
    this.routeHandlers = new Map();
    this.dialogs = new Map();
    this.elementHandles = new Map();
    this.contextThrottling = new Map();
    this.navigationRedirects = new NavigationRedirects();
    this.servers = new Map();
    this.videos = new Map();
    this.downloads = new Map();
    this.downloadIds = new WeakMap();
    this.apiContexts = new Map();
    this.counters = { api: 0, browser: 0, context: 0, page: 0, response: 0, route: 0, element: 0, server: 0, video: 0, download: 0, download_req: 0 };
  }

  initHandlers() {
    const deps = {
      contexts: this.contexts, contextThrottling: this.contextThrottling, pages: this.pages, remoteBrowsers: this.remoteBrowsers,
      apiContexts: this.apiContexts, apiRequest: request,
      pageContexts: this.pageContexts, dialogs: this.dialogs, elementHandles: this.elementHandles,
      responses: this.responses, routes: this.routes, routeHandlers: this.routeHandlers, videos: this.videos, downloads: this.downloads, registerDownload: this.registerDownload.bind(this), generateId: this.generateId.bind(this),
      navigationRedirects: this.navigationRedirects,
      extractRequestData: this.extractRequestData.bind(this), serializeResponse: this.serializeResponse.bind(this),
      serializeConsoleMessage: this.serializeConsoleMessage.bind(this),
      sendFramedResponse,
      registerPage: this.registerPage.bind(this),
      cleanupPageResources: this.cleanupPageResources.bind(this)
    };
    this.apiRequestHandler = new APIRequestHandler(deps);
    this.contextHandler = new ContextHandler(deps);
    this.pageHandler = new PageHandler(deps);
    this.locatorHandler = new LocatorHandler(deps);
    this.interactionHandler = new InteractionHandler(deps);
    this.frameHandler = new FrameHandler(deps);
    this.jsHandleHandler = new JSHandleHandler(deps);
    this.selectorsHandler = new SelectorsHandler(deps);
    this.videoHandler = new VideoHandler(deps);
    this.downloadHandler = new DownloadHandler(deps);
  }

  async handleCommand(command) {
    const { requestId } = command;
    try {
      const result = await this.dispatch(command);
      return { requestId, ...this.wrapResult(result) };
    } catch (error) {
      return ErrorHandler.formatError(error, command, requestId);
    }
  }

  async dispatch(command) {
    logger.info('Dispatching command', { action: command.action, pageId: command.pageId, selector: command.selector });
    
    // Check if this is a callback continuation
    if (command.action === 'callback.continue') {
      return await this.handleCallbackContinuation(command);
    }
    
    const [actionPrefix, actionMethod] = command.action.split('.');

    const handlerRegistry = CommandRegistry.create({
      api: () => this.apiRequestHandler.handle(command, actionMethod),
      context: () => this.contextHandler.handle(command, actionMethod),
      page: () => this.pageHandler.handle(command, actionMethod),
      locator: () => this.locatorHandler.handle(command, actionMethod),
      route: () => this.handleRoute(command, actionMethod),
      response: () => this.handleResponse(command, actionMethod),
      mouse: () => this.interactionHandler.handleMouse(command, actionMethod),
      keyboard: () => this.interactionHandler.handleKeyboard(command, actionMethod),
      touchscreen: () => this.interactionHandler.handleTouchscreen(command, actionMethod),
      frame: () => this.frameHandler.handle(command, actionMethod),
      jsHandle: () => this.jsHandleHandler.handle(command, actionMethod),
      browserServer: () => this.handleBrowserServer(command, actionMethod),
      selectors: () => this.selectorsHandler.handle(command, actionMethod),
      clock: () => this.contextHandler.handleClock(command, actionMethod),
      webStorage: () => this.pageHandler.handleWebStorage(command, actionMethod),
      credentials: () => this.contextHandler.handleCredentials(command, actionMethod),
      screencast: () => this.pageHandler.handleScreencast(command, actionMethod),
      video: () => this.videoHandler.handle(command, actionMethod),
      download: () => this.downloadHandler.handle(command, actionMethod),
      // Tracing actions are flat names (no dot), sent by the PHP Tracing class
      tracingStart: () => this.contextHandler.handleTracing(command, 'start'),
      tracingStartChunk: () => this.contextHandler.handleTracing(command, 'startChunk'),
      tracingStop: () => this.contextHandler.handleTracing(command, 'stop'),
      tracingStopChunk: () => this.contextHandler.handleTracing(command, 'stopChunk'),
      tracingStartHar: () => this.contextHandler.handleTracing(command, 'startHar'),
      tracingStopHar: () => this.contextHandler.handleTracing(command, 'stopHar'),
      tracingGroup: () => this.contextHandler.handleTracing(command, 'group'),
      tracingGroupEnd: () => this.contextHandler.handleTracing(command, 'groupEnd')
    });

    if (handlerRegistry.has(actionPrefix)) {
      return await ErrorHandler.safeExecute(() => this.executeWithRegistry(handlerRegistry, actionPrefix), { action: command.action });
    }

    const directRegistry = CommandRegistry.create({
      launch: () => this.launchBrowser(command),
      launchPersistentContext: () => this.launchPersistentContext(command),
      // Attach to existing browser servers/endpoints
      connect: () => this.connect(command),
      connectOverCDP: () => this.connectOverCDP(command),
      newContext: () => this.newContext(command),
      bind: () => this.bindBrowser(command),
      unbind: () => this.unbindBrowser(command),
      close: () => this.closeBrowser(command),
      exit: () => this.exit(),
      launchServer: () => this.launchServer(command)
    });

    return await ErrorHandler.safeExecute(() => this.executeWithRegistry(directRegistry, command.action), { action: command.action });
  }

  async handleRoute(command, method) {
    const info = this.validateResource(this.routes, command.routeId, 'Route');
    const route = info.route || info;
    const registry = CommandRegistry.create({
      fulfill: () => this.fulfillRoute(route, command.options),
      abort: () => route.abort(command.errorCode),
      redirectNavigationRequest: () => this.redirectNavigationRequest(route, info, command),
      continue: () => this.continueRoute(route, info, command),
      fallback: () => route.fallback(command.options || undefined)
    });
    logger.info(`ROUTE ${method.toUpperCase()}`, { routeId: command.routeId });
    await ErrorHandler.safeExecute(() => this.executeWithRegistry(registry, method), { method, routeId: command.routeId });
    this.routes.delete(command.routeId);
  }

  async fulfillRoute(route, options = {}) {
    const { isBase64, ...fulfillOptions } = options;
    if (isBase64) {
      if (typeof fulfillOptions.body !== 'string') throw new Error('route.fulfill isBase64 requires a string body');
      fulfillOptions.body = Buffer.from(fulfillOptions.body, 'base64');
    }
    await route.fulfill(fulfillOptions);
  }

  async redirectNavigationRequest(route, info, command) {
    if (!this.pages.has(info.contextId)) throw new Error('Navigation redirects require a page route');
    this.navigationRedirects.set(info.contextId, command.url);
    await route.fulfill({ status: 204, headers: command.options?.headers });
    this.navigationRedirects.markFulfilled(info.contextId);
  }

  async continueRoute(route, info, command) {
    try {
      const throttle = this.contextThrottling.get(info.contextId);
      if (throttle?.latency > 0) await new Promise(r => setTimeout(r, throttle.latency));
    } catch {}
    await route.continue(command.options || undefined);
  }

  async handleResponse(command, method) {
    if (method !== 'body' && method !== 'httpVersion') throw new Error(`Unknown response action: ${method}`);
    const res = this.validateResource(this.responses, command.responseId, 'Response');
    if (method === 'httpVersion') return { httpVersion: await res.httpVersion() };
    const buf = await res.body();
    return { binary: Buffer.from(buf).toString('base64') };
  }

  setupPageEventListeners(page, pageId) {
    ['console', 'pageerror', 'dialog', 'request', 'response', 'requestfailed', 'download'].forEach(eventName => {
      page.on(eventName, ErrorHandler.wrapHandler((eventData) => {
        const params = eventName === 'download' ? this.registerDownload(eventData, page) : this.formatEventParams(eventName, eventData, page);
        sendFramedResponse({ objectId: pageId, event: eventName, params });
      }));
    });
    page.once('close', () => this.cleanupPageResources(page, pageId));
  }

  // Pages opened by the browser itself (window.open(), target="_blank", ...) never go through
  // createNewPage()/waitForEvent('page')/waitForPopup - subscribe passively so the PHP client
  // learns about them without having to anticipate every popup-opening action in advance.
  registerContextPopups(context, contextId) {
    context.on('page', (newPage) => {
      setImmediate(() => {
        if (newPage.isClosed()) return;

        this.registerPage(newPage, contextId, true);
      });
    });
    // A context also closes with its browser, which never goes through closeContext().
    context.once('close', () => this.contextHandler.cleanupContextResources(contextId));
  }

  // One id per download, whether PHP learns about it from the page event or from
  // waitForDownload(). The file lives as long as its browser context.
  registerDownload(download, page) {
    let downloadId = this.downloadIds.get(download);
    if (!downloadId) {
      downloadId = this.generateId('download');
      this.downloadIds.set(download, downloadId);
      this.downloads.set(downloadId, download);
      page.context().once('close', () => this.downloads.delete(downloadId));
    }

    return { downloadId, suggestedFilename: download.suggestedFilename(), url: download.url() };
  }

  // The passive page event and explicit page commands can discover the same
  // Playwright Page in either order. Keep one id and one set of event listeners.
  registerPage(page, contextId, notifyContext = false) {
    for (const [pageId, registeredPage] of this.pages.entries()) {
      if (registeredPage === page) return pageId;
    }

    const pageId = this.generateId('page');
    this.pages.set(pageId, page);
    if (contextId) this.pageContexts.set(pageId, contextId);
    this.setupPageEventListeners(page, pageId);
    if (notifyContext) sendFramedResponse({ objectId: contextId, event: 'page', params: { pageId } });
    return pageId;
  }

  formatEventParams(eventName, eventData, page) {
    const formatters = {
      console: () => this.serializeConsoleMessage(eventData),
      pageerror: () => PageHandler.serializePageError(eventData),
      dialog: () => {
        const dialogId = this.generateId('dialog');
        this.dialogs.set(dialogId, eventData);
        return { dialogId, type: eventData.type(), message: eventData.message(), defaultValue: eventData.defaultValue ? eventData.defaultValue() : null };
      },
      request: () => ({ request: this.extractRequestData(eventData) }),
      requestfailed: () => ({ request: this.extractRequestData(eventData) }),
      response: () => ({ response: this.serializeResponse(eventData, page) })
    };
    return formatters[eventName] ? formatters[eventName]() : {};
  }

  serializeConsoleMessage(message) {
    return {
      type: message.type(),
      text: message.text(),
      // JSHandle instances cannot cross the JSON-RPC boundary; the PHP
      // ConsoleMessage contract expects the key, so ship an empty snapshot.
      args: [],
      location: message.location ? message.location() : {},
      timestamp: message.timestamp ? message.timestamp() : null,
    };
  }

  generateId(prefix) {
    return prefix === 'dialog' ? `dialog_${Date.now()}_${Math.floor(Math.random() * 1000)}` : `${prefix}_${++this.counters[prefix]}`;
  }

  extractRequestData(req) {
    let postData = null;
    try { postData = req.postData(); } catch {}
    // postData() is lossy for non-UTF8 bodies; ship the raw bytes as base64
    let postDataBuffer = null;
    try {
      const buffer = req.postDataBuffer ? req.postDataBuffer() : null;
      if (buffer) postDataBuffer = buffer.toString('base64');
    } catch {}
    // existingResponse() is synchronous and does not wait, so it is safe to read here
    let existingResponse = null;
    try {
      const received = req.existingResponse ? req.existingResponse() : null;
      if (received) existingResponse = this.serializeResponse(received);
    } catch {}
    return { url: req.url(), method: req.method(), headers: req.headers(), postData: postData ?? null, postDataBuffer, resourceType: req.resourceType ? req.resourceType() : 'document', response: existingResponse, isNavigationRequest: req.isNavigationRequest ? req.isNavigationRequest() : false, failure: req.failure ? req.failure() : null };
  }

  cleanupPageResources(page, pageId) {
    const contextId = this.pageContexts.get(pageId);
    this.pages.delete(pageId);
    this.pageContexts.delete(pageId);
    RouteUtils.forgetRoutes(this.routes, this.routeHandlers, pageId);

    for (const [responseId, owner] of this.responsePages) {
      if (owner !== page) continue;

      this.responses.delete(responseId);
      this.responsePages.delete(responseId);
    }

    sendFramedResponse({ objectId: pageId, event: 'close', params: {} });

    if (contextId) sendFramedResponse({ objectId: contextId, event: 'pageClosed', params: { pageId } });
  }

  serializeResponse(response, page = null) {
    if (!response) return null;

    let responseId = this.responseIds.get(response);

    if (!responseId) {
      responseId = this.generateId('response');
      this.responseIds.set(response, responseId);
      this.responses.set(responseId, response);
      this.responsePages.set(responseId, page || response.frame().page());
    }
    return { responseId, url: response.url(), status: response.status(), statusText: response.statusText(), headers: response.headers() };
  }

  async launchBrowser(command) {
    try {
      const browserType = this.getBrowserType(command.browser);
      const launchOptions = this.buildLaunchOptions(command);
      const browser = await browserType.launch(launchOptions);
      const browserId = this.generateId('browser');
      this.browsers.set(browserId, browser);
      const context = await browser.newContext(command.contextOptions || {});
      const contextId = this.generateId('context');
      this.contexts.set(contextId, { context, browserId, id: contextId });
      this.registerContextPopups(context, contextId);
      return { browserId, defaultContextId: contextId, version: browser.version() };
    } catch (error) {
      logger.error('launchBrowser error', { message: error.message });
      throw error;
    }
  }

  async launchPersistentContext(command) {
    try {
      const { userDataDir } = command;
      if (typeof userDataDir !== 'string') throw new Error('launchPersistentContext requires a userDataDir string');
      const browserType = this.getBrowserType(command.browser);
      const options = { ...(command.contextOptions || {}), ...this.buildLaunchOptions(command) };
      const context = await browserType.launchPersistentContext(userDataDir, options);
      const browser = context.browser();
      const browserId = this.generateId('browser');
      this.browsers.set(browserId, browser);
      // Closing a persistent context closes its browser.
      context.once('close', () => this.browsers.delete(browserId));
      const contextId = this.generateId('context');
      this.contexts.set(contextId, { context, browserId, id: contextId });
      const pageIds = context.pages().map((page) => this.registerPage(page, contextId));
      this.registerContextPopups(context, contextId);
      return { browserId, defaultContextId: contextId, version: browser.version(), pageIds };
    } catch (error) {
      logger.error('launchPersistentContext error', { message: error.message });
      throw error;
    }
  }

  getBrowserType(browserName) {
    const types = { firefox, webkit, chromium };
    return types[browserName] || chromium;
  }

  buildLaunchOptions(command) {
    const options = { headless: true, ...command.options };
    if (command?.options?.env?.PWDEBUG) process.env.PWDEBUG = String(command.options.env.PWDEBUG);
    if (command.browser === 'chromium' || !command.browser) {
      options.args = [
        '--disable-dev-shm-usage', '--disable-web-security',
        '--disable-background-timer-throttling', '--disable-backgrounding-occluded-windows', '--disable-renderer-backgrounding',
        '--disable-field-trial-config', '--disable-ipc-flooding-protection', '--disable-popup-blocking', ...(options.args || [])
      ];
    }
    return options;
  }

  async newContext(command) {
    const browser = this.validateResource(this.browsers, command.browserId, 'Browser');
    const context = await browser.newContext(command.options || {});
    const contextId = this.generateId('context');
    this.contexts.set(contextId, { context, browserId: command.browserId, id: contextId });
    this.registerContextPopups(context, contextId);
    return { contextId };
  }

  async bindBrowser(command) {
    const browser = this.validateResource(this.browsers, command.browserId, 'Browser');
    const { endpoint } = await browser.bind(command.title, command.options || {});
    return { endpoint };
  }

  async unbindBrowser(command) {
    const browser = this.validateResource(this.browsers, command.browserId, 'Browser');
    await browser.unbind();
  }

  async closeBrowser(command) {
    const browser = this.browsers.get(command.browserId);
    if (!browser) return;
    await ErrorHandler.safeExecute(async () => {
      await browser.close();
      this.browsers.delete(command.browserId);
      this.cleanupBrowserResources(command.browserId);
    }, { action: 'closeBrowser', browserId: command.browserId });
  }

  cleanupBrowserResources(browserId) {
    for (const [contextId, contextInfo] of this.contexts.entries()) {
      if (contextInfo.browserId === browserId) {
        this.contextHandler.cleanupContextResources(contextId);
      }
    }
  }

  async handleCallbackContinuation(command) {
    const { requestId, callbackResult } = command;
    
    logger.info('Handling callback continuation', { requestId, callbackResult });
    
    try {
      const result = await globalCoordinator.continueAfterCallback(requestId, callbackResult || {});
      
      if (result.completed) {
        logger.info('Callback continuation completed', { requestId });
        return result.result;
      }
      
      // Should not happen - continuation should always complete or error
      logger.warn('Callback continuation did not complete', { requestId });
      return { error: 'Callback continuation did not complete' };
      
    } catch (error) {
      logger.error('Callback continuation failed', { requestId, error: error.message });
      throw error;
    }
  }

  async handleBrowserServer(command, method) {
    const server = this.servers.get(command.serverId);
    if (!server) throw new Error(`Unknown BrowserServer: ${command.serverId}`);
    const registry = CommandRegistry.create({
      close: async () => { await server.close(); this.servers.delete(command.serverId); },
      kill: async () => { try { await server.kill(); } finally { this.servers.delete(command.serverId); } }
    });
    logger.info(`BROWSER_SERVER ${method.toUpperCase()}`, { serverId: command.serverId });
    return await ErrorHandler.safeExecute(() => this.executeWithRegistry(registry, method), { method, serverId: command.serverId });
  }

  async launchServer(command) {
    try {
      const browserType = this.getBrowserType(command.browser);
      const launchOptions = this.buildLaunchOptions(command);
      const server = await browserType.launchServer(launchOptions);
      const serverId = this.generateId('server');
      this.servers.set(serverId, server);

      // Auto-cleanup on server close and notify
      try {
        server.on?.('close', () => {
          if (this.servers.has(serverId)) this.servers.delete(serverId);
          try { sendFramedResponse({ objectId: serverId, event: 'close', params: {} }); } catch {}
        });
      } catch {}

      const wsEndpoint = server.wsEndpoint();
      let pid = null;
      try { pid = server.process() ? server.process().pid : null; } catch {}
      return { serverId, wsEndpoint, pid };
    } catch (error) {
      logger.error('launchServer error', { message: error.message });
      throw error;
    }
  }

  // Attach to an existing BrowserServer (WebSocket endpoint)
  async connect(command) {
    try {
      const { browser, wsEndpoint, options } = command;
      if (!wsEndpoint || typeof wsEndpoint !== 'string') throw new Error('connect requires a wsEndpoint string');
      const browserType = this.getBrowserType(browser);
      const attached = await browserType.connect(wsEndpoint, options || {});
      this.remoteBrowsers.add(attached);
      const browserId = this.generateId('browser');
      this.browsers.set(browserId, attached);
      // Create a fresh context to align with launch return shape
      const context = await attached.newContext(command.contextOptions || {});
      const contextId = this.generateId('context');
      this.contexts.set(contextId, { context, browserId, id: contextId });
      this.registerContextPopups(context, contextId);
      return { browserId, defaultContextId: contextId, version: attached.version() };
    } catch (error) {
      logger.error('connect error', { message: error.message });
      throw error;
    }
  }

  // Attach over CDP (Chromium only)
  async connectOverCDP(command) {
    try {
      const { endpointURL, options, browser } = command;
      if (!endpointURL || typeof endpointURL !== 'string') throw new Error('connectOverCDP requires an endpointURL string');
      const browserName = browser || 'chromium';
      if (browserName !== 'chromium') throw new Error('connectOverCDP is only supported for chromium');
      const attached = await chromium.connectOverCDP(endpointURL, options || {});
      const browserId = this.generateId('browser');
      this.browsers.set(browserId, attached);
      // The browser's own context and pages survive a CDP disconnect.
      const existingContexts = attached.contexts();
      const context = existingContexts.length > 0 ? existingContexts[0] : await attached.newContext(command.contextOptions || {});
      const contextId = this.generateId('context');
      this.contexts.set(contextId, { context, browserId, id: contextId });
      const pageIds = context.pages().map((page) => this.registerPage(page, contextId));
      this.registerContextPopups(context, contextId);
      return { browserId, defaultContextId: contextId, version: attached.version(), pageIds };
    } catch (error) {
      logger.error('connectOverCDP error', { message: error.message });
      throw error;
    }
  }

  async exit() {
    logger.info('Shutting down server');
    for (const context of this.apiContexts.values()) {
      try { await context.dispose(); } catch (e) { logger.warn('Error disposing API request context during exit', { error: e.message }); }
    }
    this.apiContexts.clear();
    for (const browser of this.browsers.values()) {
      try { await browser.close(); } catch (e) { logger.warn('Error closing browser during exit', { error: e.message }); }
    }
    logger.close();
    process.exit(0);
  }
}

module.exports = { PlaywrightServer };

if (require.main === module) {
  const server = new PlaywrightServer();
  let inputBuffer = Buffer.alloc(0);

  sendFramedResponse({ type: 'ready', message: 'READY' });

  // While a command runs or a request is arriving, tell PHP this process is alive,
  // so PHP can detect a stuck server without bounding how long a command may take.
  const HEARTBEAT_ARGUMENT = '--heartbeat-interval=';
  const heartbeatArgument = process.argv.find((argument) => argument.startsWith(HEARTBEAT_ARGUMENT));
  const heartbeatIntervalMs = Number(heartbeatArgument?.slice(HEARTBEAT_ARGUMENT.length)) || 0;
  let activities = 0;
  let heartbeat = null;
  let receivingRequest = false;

  const activityStarted = () => {
    if (++activities > 1 || heartbeatIntervalMs <= 0) return;
    heartbeat = setInterval(() => sendFramedResponse({ type: 'heartbeat' }), heartbeatIntervalMs);
    heartbeat.unref();
  };

  const activityEnded = () => {
    if (--activities > 0) return;
    clearInterval(heartbeat);
    heartbeat = null;
  };

  // A request too large for one chunk takes time to arrive.
  const trackIncomingRequest = () => {
    const receiving = inputBuffer.length > 0;
    if (receiving === receivingRequest) return;
    receivingRequest = receiving;
    if (receiving) {
      activityStarted();
    } else {
      activityEnded();
    }
  };

  process.stdin.on('data', ErrorHandler.wrapHandler(async (chunk) => {
    inputBuffer = Buffer.concat([inputBuffer, chunk]);
    try {
      const decoded = LspFraming.decode(inputBuffer);
      inputBuffer = decoded.remainingBuffer;
      for (const messageContent of decoded.messages) {
        if (!messageContent.trim()) continue;
        let command;
        const fail = (error) => {
          logger.error('SERVER ERROR', { error: error.message, stack: error.stack, command: messageContent });
          const errorResponse = { error: error.message, parseError: true };
          if (command?.requestId) errorResponse.requestId = command.requestId;
          sendFramedResponse(errorResponse);
        };
        try {
          command = JSON.parse(messageContent);
          // Not awaited, so a slow command cannot hold back the rest of the chunk.
          activityStarted();
          server.handleCommand(command).then((result) => { if (result) sendFramedResponse(result); }, fail).finally(activityEnded);
        } catch (error) {
          fail(error);
        }
      }
    } catch (error) {
      logger.error('LSP FRAMING ERROR', { error: error.message, stack: error.stack });
      sendFramedResponse({ error: 'LSP framing error: ' + error.message });
    }
    trackIncomingRequest();
  }));

  // The PHP process owns this server. Once it is gone, nothing will ever arrive on
  // stdin again and every browser we hold becomes an orphan reparented to init.
  // stdin closing covers the cases no PHP-side shutdown hook can reach: SIGKILL,
  // a fatal error, or SIGTERM, none of which run register_shutdown_function.
  let shuttingDown = false;

  async function shutdown(reason) {
    if (shuttingDown) return;
    shuttingDown = true;

    // A browser that refuses to close must not wedge the process: exiting without
    // cleanup still lets Chromium notice the broken pipe, hanging here does not.
    const watchdog = setTimeout(() => process.exit(1), 5000);
    watchdog.unref();

    try {
      logger.info('Parent gone, shutting down', { reason });
    } catch {}

    await server.exit();
  }

  process.stdin.on('end', () => shutdown('stdin end'));
  process.stdin.on('close', () => shutdown('stdin close'));
  process.on('SIGTERM', () => shutdown('SIGTERM'));
  process.on('SIGHUP', () => shutdown('SIGHUP'));
}
