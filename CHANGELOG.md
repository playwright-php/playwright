# CHANGELOG

## [Unreleased]

### Added
- `AbstractExpectDecorator` and `Poll` support custom assertions
- `LocatorDecorator` delegates native locator operations for domain-specific locators
- WebP screenshots through `type: 'webp'` in `ScreenshotOptions` and `LocatorScreenshotOptions` (#206)
- `ScreenshotOptions::$style` applies CSS while a page screenshot is taken, like `LocatorScreenshotOptions::$style` (#210)
- `Page::screenshotAuto()` accepts `ScreenshotOptions`, like `Page::screenshot()` (#210)
- `PageEventHandlerInterface::onDownload()` receives each `Download` a page starts (#211)
- `PageInterface::waitForDownload()` runs an action and returns the `Download` it starts, with `path()`, `saveAs()`, `failure()`, `cancel()`, `delete()` and `createReadStream()` working end to end (#211)
- `DomEvents::during()` records DOM event details and propagation during an action (#251)
- `--no-shell` and `--only-shell` installer options choose between full Chromium and Chromium headless shell (#203)
- `BrowserBuilder::launch()` accepts `LaunchOptions` or an array of Playwright launch options (#204)
- `PlaywrightConfig::$contextOptions` and `PlaywrightConfigBuilder::withContextOptions()` set defaults for the initial context and each `newContext()` call (#252)
- `AssertionException::$timedOut` is `true` when `toHaveScreenshot()` fails because the page did not settle in time (#255)

### Changed
- **BC break** Custom assertion implementations must accept `string|Regex|array` in `toHaveText()` and `string|Stringable|Regex` in `toHaveURL()` (#254)
- `ScreenshotHelper::cleanupOldScreenshots()` and `getDirectoryInfo()` include `.jpeg`, `.jpg` and `.webp` files along with `.png`; cleanup now deletes old files of these formats (#208)
- Storage-state files written by `storageState($path)` and `StorageState::saveToFile()` are created with owner-only permissions (0600) and replaced atomically (#218)

### Fixed
- Waiting locator calls such as `innerText()`, `inputValue()` and `focus()` preserve Playwright's timeout error and call log when no options are sent (#238)
- `toBeEmpty()` checks the value of inputs and textareas and the trimmed text of other elements, including buttons. Both positive and negated assertions wait for a match. `isEmpty()` throws immediately when no element matches
- `$page->events()->on('pageerror', $listener)` now receives a `PageErrorInterface` for each uncaught JavaScript error on that page (#232)
- `toHaveAccessibleDescription()` gives `aria-describedby` precedence over `aria-description` and skips hidden descendants of visible references (#234)
- Screenshots taken without a path use the extension of their `type` instead of always `.png` (#207)
- The `mask` option of `Page::screenshot()` and `Locator::screenshot()` covers the given locators instead of failing in the driver; other values throw `InvalidArgumentException` (#209)
- A locator assertion on a locator that resolves to several elements fails at once with Playwright's strict mode message instead of waiting for its timeout (#226)
- `chromiumSandbox: true` launches Chromium with its sandbox; the server no longer adds `--no-sandbox` on its own (#216)
- `Frame::waitForFunction()` and `Locator::waitForFunction()` call a function given as a string and wait for its result instead of returning at once (#215)
- `Page::waitForFunction()` evaluates an expression in the page, never in the server process (#215)
- Each message from the server reaches its handler once, even when an event handler sends a request, and replies that no request waits for are dropped instead of kept in memory (#219)
- A 30-second idle timeout ends a call when the Playwright server stops responding, instead of hanging forever (#227)
- `BrowserContext::deleteCookie()` also removes partitioned, `__Secure-` and `__Host-` cookies with that name (#223)
- Debug logs leave out request payloads such as `fill()` values and PDF header and footer templates, and `PlaywrightClient::launchServer()` options are redacted (#222)
- `getByAltText()`, `getByLabel()`, `getByPlaceholder()`, `getByTestId()`, `getByTitle()` and `getByText()` match values containing quotes, backslashes or line breaks, as in Playwright; a CSS attribute value with a null byte throws `InvalidArgumentException` (#217)
- `Locator::filter()` works on role, text and other non-CSS locators, applies to every member of a CSS selector list and accepts any `has`/`hasNot` locator, as in Playwright; `getSelector()` shows the filters as separate `internal:has*` steps (#217)
- `Locator::allTextContents()`, `allInnerTexts()` and `isEmpty()` return their result instead of failing with "Unknown action", so `toHaveText()` with a list works; `isEmpty()` follows Playwright's `toBeEmpty()` (#233)
- `Frame::isDetached()` returns `true` once its page is closed (#217)
- `Page::pdfContent()` returns the PDF without writing a temporary file (#218)
- Generated screenshot and PDF names no longer include URL credentials, query strings or fragments (#218)
- A failed storage-state file replacement throws `RuntimeException` without an accompanying PHP warning
- `Testing\Expect::toHaveText()` matches the whole text, as in Playwright, instead of a partial text; use `toContainText()` for a partial match (#235)
- `toHaveText()` and `toContainText()` normalize whitespace on both sides. The list form of `LocatorAssertions::toHaveText()` normalizes each item (#236)

## [1.6.0] - 2026-11-07

### Added
- Report missing Playwright dependencies with installation commands and include redacted Node stderr when the process exits (#130)
- `toHaveScreenshot()` on `PageAssertionsInterface`, `LocatorAssertionsInterface`, and `ExpectInterface` compares screenshots against PNG or lossless WebP baselines (#174)
- Launching a browser from a custom path through `withExecutablePath()` and `PW_EXECUTABLE_PATH` (#191)
- `PageInterface::pageErrors()` exposes recorded JavaScript errors (#179)
- Remote browser configuration through `PlaywrightConfig::wsEndpoint`, `withWsEndpoint()` and the `PW_WS_ENDPOINT` / `PLAYWRIGHT_WS_ENDPOINT` environment variables (#195)

### Changed
- `Playwright` static browser launch helpers throw `InvalidArgumentException` for unsupported options that were previously ignored (#200)

### Fixed
- Use `PlaywrightConfig::logger` for page and locator diagnostics, with redacted navigation URLs and command errors (#83)
- Preserve Playwright's default Chromium feature flags so cross-site iframes can access storage (#199)

## [1.5.1] - 2026-11-06

### Fixed
- CDP connections reuse the browser's existing context, list its open pages and preserve them across client disconnects (#100, #198)
- `Request::isNavigationRequest()` distinguishes document navigations from subresources (#124)
- Locator actions and waits honor requested timeouts and preserve original Playwright errors (#172)
- Sensitive URL query values and complete authorization credentials are redacted from diagnostic data (#175)
- Closing a browser removes its page registrations and context mappings from the Node bridge (#176)
- Popup waits preserve native errors, release pending callbacks and safely handle failures before the PHP callback returns (#177)
- Pending callbacks retain their command state for the operation timeout and callback grace period, including unlimited waits (#178)
- Closing contexts and pages releases their PHP registrations and captured route handlers (#181)
- Route matching, `fallback()` and `unroute($url, $handler)` follow native Playwright behavior, with unique IDs for page and context routes (#182)
- Commands in one stdin chunk run concurrently, so pending navigation cannot block route responses (#184)
- Route handler failures abort unhandled requests and preserve the original exception without leaking it into later commands (#185)
- Navigation redirects complete after clicks, form submissions, reloads and history navigation on Playwright 1.64, and redirect waiters are released (#186)

## [1.5.0] - 2026-09-20

### Added
- Targeted browser installation through `playwright-install [browser...]` (#165)
- Package manager selection from the consuming project's `packageManager` declaration or `--package-manager-bin` (#168)

### Fixed
- Browser-context API requests preserve response status, headers, binary bodies, cookies, storage state and tracing (#163)
- API request tracing and HAR recording use the correct request tracer with Playwright 1.63 and newer (#166)
- `Route::fulfill()` decodes base64 response bodies (#162)
- `playwright-install` keeps pnpm dependencies and lockfiles isolated from enclosing workspaces (#167)
- Failure screenshots are named after the failing test again on PHPUnit 10 and newer (#169)

## [1.4.0] - 2026-08-10

### Added
- `BrowserInterface::browserType()` and `BrowserContextInterface::browser()` (#133)
- Public interface declarations for existing clock, input and response APIs (#136)
- Console message page and timestamp metadata (#140)
- Context headers and default timeouts (#141)
- Locator actions, ARIA snapshots and bounding boxes (#142)
- Locator assertions for DOM state and values (#139)
- Page init scripts, drag and drop, and headers (#138)
- Frame navigation, evaluation and titles (#143)
- Accessible text and ARIA snapshot assertions (#146)
- Console/error inspection, request waiting, media emulation, GC and touchscreen APIs (#147)
- Evaluation handles and `waitForFunction()` (#148)
- Web storage, virtual credentials and screencast controls (#149)
- Network metadata and error/WebSocket accessors (#150)
- Page clocks, ARIA snapshots, video access and locator file drops (#151)
- `BrowserInterface::bind()` and `unbind()` (#152)
- HAR recording and API request tracing (#153)
- `expect()->toBeAttached()` (#154)

### Changed
- Shared auto-waiting and tracing for `expect()` assertions (#154)

### Fixed
- `expect()->toHaveClass()` matches the class attribute exactly (#137)
- `expect()->toBeEmpty()` evaluates input values and text content in the DOM (#154)
- `expect()->not()` applies to one assertion instead of leaking to later assertions on the same object (#154)

## [1.3.1] - 2026-08-04

### Fixed
- `Locator::setInputFiles()` and `Page::setInputFiles()` resolve relative paths before sending them to the Node bridge (#127)
- Endpoint credentials are redacted from the `connect()` and `connectOverCDP()` logs (#128)

## [1.3.0] - 2026-07-23

### Added
- `Page::waitForFunction()` (#87)
- Clear cookies by name (#85)
- `BrowserContextInterface::tracing()` exposing the Tracing API; `expect()` assertions are recorded as named trace groups (#114)
- `BrowserBuilder::withChannel()`, `withProxy()` and `withDownloadsPath()` (#121)
- PSR Log 2.0 support, alongside 3.0 (#93)
- Interface `@method` annotations for methods already shipped by the concrete classes: `BrowserContext::clock()`, `BrowserContext::setGeolocation()`, `BrowserContext::setOffline()`, `Dialog::page()`, `Keyboard::insertText()`, `Page::pause()`, `Response::headerValue()`. They move to real interface declarations in the next major (#108)

### Changed
- `PlaywrightConfig` is now mandatory on the `Browser`, `BrowserContext`, `Page` and `BrowserBuilder` constructors (#72)
- `Page::getBy*()` locators accept `string|Regex`, matching the Playwright JS API (#76)
- `PW_TRACE` is the single tracing switch; contexts created from `PlaywrightConfigBuilder::fromEnv()` record a trace saved on close (#111)
- `PlaywrightConfig` applies `channel`, `proxy`, `downloadsDir`, `videosDir` and `minNodeVersion`; `videosDir` also applies to the default context (#121)

### Fixed
- `PageInterface::waitForSelector()` returns `LocatorInterface` instead of `?LocatorInterface`, matching the implementation (#74)
- `Page::bringToFront()` is implemented (#89)
- `Page::unroute()` reaches the page instead of the context (#110)
- `Page::setDefaultTimeout()` and `setDefaultNavigationTimeout()` are registered server-side (#109)
- `BrowserContext::setStorageState()` is registered server-side (#112)
- Operation timeouts extend the RPC deadline (#113)
- Request bodies survive non-UTF8 content, carried as base64 `postDataBuffer` (#116)
- The Node bridge and its browser shut down when the PHP process dies (#118)
- `LspFraming` recovers from stray non-LSP output on the stream (#106)
- `ProcessJsonRpcClient` clears the Process output buffers (#103)
- Passive popup and tab registration in the Node bridge (#104)
- `waitForActionable` honours the options passed to override the timeout (#82)
- Proxy credentials are redacted from the "Launching browser" log (#121)

## [1.2.0] - 2026-02-25

### Added
- `PLAYWRIGHT_BROWSERS_PATH` is read by `PlaywrightConfigBuilder::fromEnv()` and
  forwarded to the Node.js server, so a shared browser installation can be
  reused instead of a per-project one (#71)

### Fixed
- `Page::waitForLoadState()` no longer fails with `Unknown action`: the action
  was never registered in the Node bridge (#65)
- Cookie expiry accepts an integer or a float timestamp (#67)

## [1.1.0] - 2025-12-23

### Added
- PDF generation support via `Page::pdf()`
- Typed `Options` classes (e.g., `ClickOptions`, `PdfOptions`)
- Frame, Locator and Selector implements `Stringable`

## [1.0.0] - 2025-11-08

### Added
- Initial stable release of Playwright PHP
- Cross-browser support (Chromium, Firefox, WebKit)
- PHPUnit integration with fluent assertions
- Auto-waiting locators and interactions
- Screenshot and tracing capabilities
- Storage state management

### Changed
- Marked package as stable (removed experimental warning)
- Added PHPUnit 10+ requirement documentation for testing trait
