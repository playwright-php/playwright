# CHANGELOG

## [Unreleased]

### Added

- Tell a `toHaveScreenshot()` failure on a page that never settled from a real difference: its `AssertionException` has a `TimeoutException` as previous exception (#255).

### Changed

- A failed value assertion such as `toHaveText()`, `toHaveValue()`, `toHaveCount()` or `toHaveURL()` shows the expected and received values below its message, also below a custom `message` (#260).

## [1.7.0] - 2026-12-18

### Added

- Wait for a download with `$page->waitForDownload($action)`, save it with `saveAs()` or observe every download with `$page->events()->onDownload()` (#211).
- Set defaults for browser contexts with `PlaywrightConfig::$contextOptions` or `PlaywrightConfigBuilder::withContextOptions()` (#252).
- Match text and URLs with `Regex`, mix strings and patterns in ordered `toHaveText()` lists and resolve relative URLs against `baseURL` in `toHaveURL()` (#254).
- Record DOM events, their details and propagation during an action with `DomEvents::during()` (#251).
- Build custom locators and assertions with `LocatorDecorator`, `AbstractExpectDecorator` and `Poll` (#250).
- Pass a `LaunchOptions` object or an array to `BrowserBuilder::launch()` (#204).
- Capture WebP screenshots, apply temporary CSS with `ScreenshotOptions::$style` and pass options to `Page::screenshotAuto()` (#206, #210).
- Install only Chromium headless shell with `--only-shell` or skip it with `--no-shell` (#203).

### Changed

- **BC break.** Custom implementations of `PageInterface` and `PageEventHandlerInterface` must add `waitForDownload()` and `onDownload()`, respectively (#211).
- **BC break.** Custom assertion implementations must accept `string|Regex|array` in `toHaveText()` and `string|Stringable|Regex` in `toHaveURL()` (#254). See the [upgrade guide](https://github.com/playwright-php/playwright/blob/main/UPGRADE-1.7.md).
- `expect($locator)->toHaveText()` now matches the whole string. Use `toContainText()` for partial matches. Both normalize whitespace (#241).
- Screenshot directory reports and cleanup now include JPEG and WebP files. Cleanup can delete old files in both formats (#208).
- Saving storage state replaces the file atomically with owner-only permissions. A failed replacement throws once without a PHP warning (#218, #245).

### Fixed

- `toHaveAccessibleDescription()` gives `aria-describedby` precedence over `aria-description` and skips hidden descendants of visible references (#253).
- Locator assertions report strict mode violations immediately. Waiting locator calls preserve Playwright's timeout and call log (#226, #246).
- `toBeEmpty()` and its negation wait for an element and check form values or trimmed text. `isEmpty()`, `allTextContents()` and `allInnerTexts()` now work in the browser (#242, #243).
- `getBy*` locators handle quotes, backslashes and line breaks. `filter()` works with non-CSS locators and selector lists (#217).
- `Frame::isDetached()` returns `true` after the page closes (#217).
- Frame and locator `waitForFunction()` calls invoke the supplied predicate. Page expressions run in the page (#215).
- `pageerror` listeners receive uncaught JavaScript errors (#247).
- Screenshot masks resolve locators and generated file extensions match the image type (#207, #209).
- `Page::pdfContent()` returns bytes without creating a temporary file (#218).
- `deleteCookie()` removes partitioned and prefixed cookies with the requested name (#223).
- Closing a page releases its server records. A popup that closes during its opening action is reported as closed (#220).
- The bridge delivers each message once and times out after 30 seconds of server silence (#219, #227).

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
