<?php

declare(strict_types=1);

/*
 * This file is part of the community-maintained Playwright PHP project.
 * It is not affiliated with or endorsed by Microsoft.
 *
 * (c) 2025-Present - Playwright PHP - https://github.com/playwright-php
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Playwright\Page;

use Playwright\API\APIRequestContextInterface;
use Playwright\Browser\BrowserContext;
use Playwright\Browser\BrowserContextInterface;
use Playwright\Clock\ClockInterface;
use Playwright\Configuration\PlaywrightConfig;
use Playwright\Console\ConsoleMessage;
use Playwright\Cookie;
use Playwright\Dialog\Dialog;
use Playwright\Download\Download;
use Playwright\Download\DownloadInterface;
use Playwright\Event\EventDispatcherInterface;
use Playwright\Exception\NetworkException;
use Playwright\Exception\PlaywrightException;
use Playwright\Exception\ProtocolErrorException;
use Playwright\Exception\RuntimeException;
use Playwright\Exception\TimeoutException;
use Playwright\Frame\Frame;
use Playwright\Frame\FrameInterface;
use Playwright\Frame\FrameLocator;
use Playwright\Frame\FrameLocatorInterface;
use Playwright\Input\Keyboard;
use Playwright\Input\KeyboardInterface;
use Playwright\Input\ModifierKey;
use Playwright\Input\Mouse;
use Playwright\Input\MouseInterface;
use Playwright\Input\Touchscreen;
use Playwright\Input\TouchscreenInterface;
use Playwright\JSHandle\JSHandle;
use Playwright\JSHandle\JSHandleInterface;
use Playwright\Locator\LiteralSelector;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorInterface;
use Playwright\Locator\Options\AriaSnapshotOptions;
use Playwright\Locator\Options\GetByRoleOptions;
use Playwright\Locator\Options\LocatorOptions;
use Playwright\Locator\RoleSelectorBuilder;
use Playwright\Network\Request;
use Playwright\Network\Response;
use Playwright\Network\ResponseInterface;
use Playwright\Network\Route;
use Playwright\Page\Options\ClickOptions;
use Playwright\Page\Options\DragAndDropOptions;
use Playwright\Page\Options\EmulateMediaOptions;
use Playwright\Page\Options\FrameQueryOptions;
use Playwright\Page\Options\GotoOptions;
use Playwright\Page\Options\NavigationHistoryOptions;
use Playwright\Page\Options\PageErrorsOptions;
use Playwright\Page\Options\PdfOptions;
use Playwright\Page\Options\ScreenshotOptions;
use Playwright\Page\Options\ScriptTagOptions;
use Playwright\Page\Options\SetContentOptions;
use Playwright\Page\Options\SetInputFilesOptions;
use Playwright\Page\Options\StyleTagOptions;
use Playwright\Page\Options\TypeOptions;
use Playwright\Page\Options\WaitForDownloadOptions;
use Playwright\Page\Options\WaitForFunctionOptions;
use Playwright\Page\Options\WaitForLoadStateOptions;
use Playwright\Page\Options\WaitForPopupOptions;
use Playwright\Page\Options\WaitForRequestOptions;
use Playwright\Page\Options\WaitForResponseOptions;
use Playwright\Page\Options\WaitForSelectorOptions;
use Playwright\Page\Options\WaitForUrlOptions;
use Playwright\PageError\PageError;
use Playwright\PageError\PageErrorInterface;
use Playwright\Regex;
use Playwright\Screencast\Screencast;
use Playwright\Screencast\ScreencastInterface;
use Playwright\Screenshot\ScreenshotComparison;
use Playwright\Screenshot\ScreenshotHelper;
use Playwright\Transport\Sanitizer;
use Playwright\Transport\TransportInterface;
use Playwright\Video\Video;
use Playwright\Video\VideoInterface;
use Playwright\WebStorage\WebStorage;
use Playwright\WebStorage\WebStorageInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class Page implements PageInterface, EventDispatcherInterface
{
    public readonly ClockInterface $clock;

    public readonly KeyboardInterface $keyboard;

    public readonly MouseInterface $mouse;

    public readonly TouchscreenInterface $touchscreen;
    public readonly WebStorageInterface $localStorage;

    public readonly WebStorageInterface $sessionStorage;

    public readonly ScreencastInterface $screencast;

    private PageEventHandlerInterface $eventHandler;

    private readonly LoggerInterface $logger;

    private ?APIRequestContextInterface $apiRequestContext = null;

    private bool $isClosed = false;

    /**
     * @var array<string, true>
     */
    private array $handledDialogs = [];

    /**
     * @var array<string, array{url: string, handler: callable}>
     */
    private array $routeHandlers = [];

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly BrowserContextInterface $context,
        private readonly string $pageId,
        private readonly PlaywrightConfig $config,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? $config->logger ?? new NullLogger();

        $this->keyboard = new Keyboard($this->transport, $this->pageId);
        $this->mouse = new Mouse($this->transport, $this->pageId);
        $this->touchscreen = new Touchscreen($this->transport, $this->pageId);
        $this->localStorage = new WebStorage($this->transport, $this->pageId, 'localStorage');
        $this->sessionStorage = new WebStorage($this->transport, $this->pageId, 'sessionStorage');
        $this->screencast = new Screencast($this->transport, $this->pageId);
        $this->eventHandler = new PageEventHandler();

        $this->clock = $this->context->clock();

        if (method_exists($this->transport, 'addEventDispatcher')) {
            $this->transport->addEventDispatcher($this->pageId, $this);
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    public function dispatchEvent(string $eventName, array $params): void
    {
        switch ($eventName) {
            case 'dialog':
                if (is_string($params['dialogId']) && is_string($params['type']) && is_string($params['message'])) {
                    $dialogId = $params['dialogId'];

                    if (isset($this->handledDialogs[$dialogId])) {
                        $this->logger->debug('Ignoring duplicate dialog event', ['dialogId' => $dialogId]);

                        return;
                    }

                    $this->handledDialogs[$dialogId] = true;

                    $defaultValue = $params['defaultValue'] ?? null;
                    $defaultValue = is_string($defaultValue) ? $defaultValue : null;
                    $dialog = $this->createDialog(
                        $dialogId,
                        $params['type'],
                        $params['message'],
                        $defaultValue
                    );
                    $this->eventHandler->publicEmit('dialog', [$dialog]);
                }
                break;
            case 'pageerror':
                $this->eventHandler->publicEmit('pageerror', [$this->createPageError($params)]);
                break;
            case 'console':
                $this->eventHandler->publicEmit('console', [$this->createConsoleMessage($params)]);
                break;
            case 'request':
                if (is_array($params['request'])) {
                    $this->eventHandler->publicEmit('request', [$this->createRequest($params['request'])]);
                }
                break;
            case 'response':
                if (is_array($params['response'])) {
                    $this->eventHandler->publicEmit('response', [$this->createResponse($this->pageId, $params['response'])]);
                }
                break;
            case 'requestfailed':
                if (is_array($params['request'])) {
                    $this->eventHandler->publicEmit('requestfailed', [$this->createRequest($params['request'])]);
                }
                break;
            case 'download':
                if (is_string($params['downloadId'] ?? null)) {
                    $this->eventHandler->publicEmit('download', [new Download($this->transport, $this, $params['downloadId'], $params)]);
                }
                break;
            case 'close':
                $this->isClosed = true;
                $this->routeHandlers = [];
                $this->eventHandler->publicEmit('close', []);
                break;
            case 'route':
                $handlerId = is_string($params['handlerId'] ?? null) ? $params['handlerId'] : null;
                if (is_string($params['routeId']) && is_array($params['request'])) {
                    $route = $this->createRoute(
                        $this->pageId,
                        $params['routeId'],
                        $params['request']
                    );
                } else {
                    break;
                }
                try {
                    $this->dispatchRoute($route, $handlerId);
                    $this->eventHandler->publicEmit('route', [$route]);
                } catch (\Throwable $e) {
                    $route->abortUnlessHandled();

                    throw $e;
                }
                break;
            default:
                $this->eventHandler->publicEmit($eventName, $params);
        }
    }

    public function keyboard(): KeyboardInterface
    {
        return $this->keyboard;
    }

    public function mouse(): MouseInterface
    {
        return $this->mouse;
    }

    public function touchscreen(): TouchscreenInterface
    {
        return $this->touchscreen;
    }

    public function localStorage(): WebStorageInterface
    {
        return $this->localStorage;
    }

    public function sessionStorage(): WebStorageInterface
    {
        return $this->sessionStorage;
    }

    public function screencast(): ScreencastInterface
    {
        return $this->screencast;
    }

    public function events(): PageEventHandlerInterface
    {
        return $this->eventHandler;
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function locator(string $selector, array|LocatorOptions $options = []): LocatorInterface
    {
        return new Locator(
            $this->transport,
            $this->pageId,
            $selector,
            null,
            $this->logger,
            $this->normalizeLocatorOptions($options),
            $this,
        );
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByAltText(string|Regex $text, array|LocatorOptions $options = []): LocatorInterface
    {
        $opts = $this->normalizeLocatorOptions($options);
        $exact = self::extractExact($opts);
        $selector = self::buildAttrSelector('alt', $text, $exact);

        return $this->locator($selector, $opts);
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByLabel(string|Regex $text, array|LocatorOptions $options = []): LocatorInterface
    {
        $opts = $this->normalizeLocatorOptions($options);
        $exact = self::extractExact($opts);
        $selector = self::buildLabelSelector($text, $exact);

        return $this->locator($selector, $opts);
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByPlaceholder(string|Regex $text, array|LocatorOptions $options = []): LocatorInterface
    {
        $opts = $this->normalizeLocatorOptions($options);
        $exact = self::extractExact($opts);
        $selector = self::buildAttrSelector('placeholder', $text, $exact);

        return $this->locator($selector, $opts);
    }

    /**
     * @param array<string, mixed>|GetByRoleOptions $options
     */
    public function getByRole(string $role, array|GetByRoleOptions $options = []): LocatorInterface
    {
        $options = GetByRoleOptions::from($options);
        $optionsArray = $options->toArray();
        $selector = RoleSelectorBuilder::buildSelector($role, $optionsArray);
        $locatorOptions = RoleSelectorBuilder::filterLocatorOptions($optionsArray);

        return $this->locator($selector, $locatorOptions);
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByTestId(string $testId, array|LocatorOptions $options = []): LocatorInterface
    {
        return $this->locator(\sprintf('[data-testid=%s]', LiteralSelector::css($testId)), $options);
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByText(string|Regex $text, array|LocatorOptions $options = []): LocatorInterface
    {
        $opts = $this->normalizeLocatorOptions($options);
        $exact = self::extractExact($opts);
        $selector = self::buildTextSelector($text, $exact);

        return $this->locator($selector, $opts);
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     */
    public function getByTitle(string|Regex $text, array|LocatorOptions $options = []): LocatorInterface
    {
        $opts = $this->normalizeLocatorOptions($options);
        $exact = self::extractExact($opts);
        $selector = self::buildAttrSelector('title', $text, $exact);

        return $this->locator($selector, $opts);
    }

    /**
     * @param array<string, mixed>|GotoOptions $options
     */
    public function goto(string $url, array|GotoOptions $options = []): ?ResponseInterface
    {
        $options = GotoOptions::from($options)->toArray();
        $logUrl = Sanitizer::sanitizeUrl($url);

        $this->logger->debug('Navigating to URL', ['url' => $logUrl, 'options' => Sanitizer::sanitizeParams($options)]);

        try {
            $response = $this->sendCommand('goto', ['url' => $url, 'options' => $options]);
            $this->logger->info('Successfully navigated to URL', ['url' => $logUrl]);

            $responseData = $response['response'] ?? null;

            return $responseData && is_array($responseData) ? $this->createResponse($this->pageId, $responseData) : null;
        } catch (\Throwable $e) {
            $this->logger->error('Failed to navigate to URL', [
                'url' => $logUrl,
                'error' => Sanitizer::sanitizeParams($e->getMessage()),
                'exceptionType' => $e::class,
            ]);
            throw $e;
        }
    }

    /**
     * Take a screenshot of the page.
     *
     * @param string|null                            $path    Screenshot path. If null, auto-generates based on current URL and datetime, with the extension of the type option
     * @param array<string, mixed>|ScreenshotOptions $options Screenshot options (quality, fullPage, etc.)
     *
     * @return string Returns the screenshot file path
     */
    public function screenshot(?string $path = null, array|ScreenshotOptions $options = []): string
    {
        $options = ScreenshotOptions::from($options)->toArray();

        $finalPath = $path ?? $options['path'] ?? ScreenshotHelper::generateFilename(
            $this->url(),
            $this->getScreenshotDirectory(),
            ScreenshotHelper::extensionFor($options['type'] ?? null),
        );

        if (!is_string($finalPath)) {
            throw new RuntimeException('Invalid screenshot path generated');
        }

        $this->logger->debug('Taking screenshot', ['path' => $finalPath, 'options' => $options]);

        $options['path'] = $finalPath;

        try {
            $this->sendCommand('screenshot', ['options' => $options]);
            $this->logger->info('Screenshot saved successfully', ['path' => $finalPath]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to take screenshot', [
                'path' => $finalPath,
                'error' => Sanitizer::sanitizeParams($e->getMessage()),
                'exceptionType' => $e::class,
            ]);
            throw $e;
        }

        return $finalPath;
    }

    /**
     * Takes screenshots until two consecutive ones match, then compares the
     * last one with $expected. Without $expected, returns the stable screenshot.
     *
     * @internal Backs toHaveScreenshot(); the shape may change without notice
     *
     * @param array<string, mixed> $options
     */
    public function expectScreenshot(?string $expected, array $options = []): ScreenshotComparison
    {
        $response = $this->sendCommand('expectScreenshot', [
            'expected' => null === $expected ? null : base64_encode($expected),
            'options' => $options,
        ]);

        return ScreenshotComparison::fromResponse($response);
    }

    /**
     * Take an auto-generated screenshot with custom suffix.
     *
     * @param string                                 $suffix  Custom suffix for the filename (will be slugified)
     * @param array<string, mixed>|ScreenshotOptions $options Screenshot options. An array is sent as is. The type option sets the file extension.
     *
     * @return string The generated screenshot path
     */
    public function screenshotAuto(string $suffix = '', array|ScreenshotOptions $options = []): string
    {
        if ($options instanceof ScreenshotOptions) {
            $options = $options->toArray();
        }

        $currentUrl = $this->url();
        $screenshotDir = $this->getScreenshotDirectory();

        $now = microtime(true);
        $datetime = date('Ymd_His', (int) $now);
        $milliseconds = sprintf('%03d', ($now - floor($now)) * 1000);

        $urlSlug = ScreenshotHelper::slugifyUrl($currentUrl, 20);
        $suffixSlug = $suffix ? '-'.ScreenshotHelper::slugifyName($suffix, 20) : '';

        $extension = ScreenshotHelper::extensionFor($options['type'] ?? null);
        $filename = sprintf('%s_%s_%s%s.%s', $datetime, $milliseconds, $urlSlug, $suffixSlug, $extension);
        $path = $screenshotDir.DIRECTORY_SEPARATOR.$filename;

        ScreenshotHelper::ensureDirectoryExists($screenshotDir);

        $options['path'] = $path;
        $this->sendCommand('screenshot', ['options' => $options]);

        return $path;
    }

    /**
     * Generate a PDF of the page.
     *
     * @param array<string, mixed>|PdfOptions $options
     */
    public function pdf(?string $path = null, array|PdfOptions $options = []): string
    {
        $options = PdfOptions::from($options);
        $providedPath = $path ?? $options->path();
        $finalPath = $this->resolvePdfPath(is_string($providedPath) ? $providedPath : null);

        $options = $options->withPath($finalPath)->toArray();

        $this->logger->debug('Generating PDF', ['path' => $finalPath, 'options' => array_diff_key($options, ['headerTemplate' => true, 'footerTemplate' => true])]);

        try {
            $this->sendCommand('pdf', ['options' => $options]);
            $this->logger->info('PDF saved successfully', ['path' => $finalPath]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to generate PDF', [
                'path' => $finalPath,
                'error' => Sanitizer::sanitizeParams($e->getMessage()),
                'exceptionType' => $e::class,
            ]);

            throw $e;
        }

        return $finalPath;
    }

    /**
     * Generate a PDF and return its binary contents without persisting the file.
     *
     * @param array<string, mixed>|PdfOptions $options
     */
    public function pdfContent(array|PdfOptions $options = []): string
    {
        $options = PdfOptions::from($options);

        if (null !== $options->path()) {
            throw new RuntimeException('Do not provide a "path" option when requesting inline PDF content.');
        }

        $response = $this->sendCommand('pdf', ['options' => $options->toArray()]);
        $binary = $response['binary'] ?? null;

        if (!is_string($binary)) {
            throw new ProtocolErrorException('Invalid PDF content response', 0);
        }

        $content = base64_decode($binary, true);

        if (false === $content) {
            throw new ProtocolErrorException('Invalid PDF content encoding', 0);
        }

        return $content;
    }

    /**
     * Get the effective screenshot directory.
     */
    private function getScreenshotDirectory(): string
    {
        return $this->config->getScreenshotDirectory();
    }

    private function getPdfDirectory(): string
    {
        return $this->getScreenshotDirectory();
    }

    private function resolvePdfPath(?string $path): string
    {
        $candidate = null;
        if (is_string($path) && '' !== trim($path)) {
            $candidate = $path;
        }

        if (null !== $candidate) {
            $directory = dirname($candidate) ?: '.';
            ScreenshotHelper::ensureDirectoryExists($directory);

            return $candidate;
        }

        return ScreenshotHelper::generateFilename(
            $this->url(),
            $this->getPdfDirectory(),
            'pdf'
        );
    }

    public function content(): ?string
    {
        $response = $this->sendCommand('content');
        $content = $response['content'] ?? null;

        return is_string($content) ? $content : null;
    }

    /**
     * @param array{filter?: 'all'|'since-navigation'} $options
     *
     * @return array<ConsoleMessage>
     */
    public function consoleMessages(array $options = []): array
    {
        $response = $this->sendCommand('consoleMessages', ['options' => $options]);
        $messages = $response['messages'] ?? [];
        if (!is_array($messages)) {
            throw new ProtocolErrorException('Invalid consoleMessages response from transport', 0);
        }

        $result = [];
        foreach ($messages as $message) {
            if (is_array($message)) {
                $result[] = $this->createConsoleMessage($this->validateConsoleMessageData($message));
            }
        }

        return $result;
    }

    public function clearConsoleMessages(): self
    {
        $this->sendCommand('clearConsoleMessages');

        return $this;
    }

    /**
     * @param array{filter?: 'all'|'since-navigation'|null}|PageErrorsOptions $options
     *
     * @return list<PageErrorInterface>
     */
    public function pageErrors(array|PageErrorsOptions $options = []): array
    {
        $options = PageErrorsOptions::from($options)->toArray();
        $response = $this->sendCommand('pageErrors', ['options' => $options]);
        $errors = $response['errors'] ?? null;
        if (!is_array($errors) || !array_is_list($errors)) {
            throw new ProtocolErrorException('Invalid pageErrors response from transport', 0);
        }

        return array_map($this->createPageError(...), $errors);
    }

    public function clearPageErrors(): self
    {
        $this->sendCommand('clearPageErrors');

        return $this;
    }

    public function addInitScript(string $script): self
    {
        $this->sendCommand('addInitScript', ['script' => $script]);

        return $this;
    }

    public function evaluate(string $expression, mixed $arg = null): mixed
    {
        $normalized = self::normalizeForPage($expression);
        $response = $this->sendCommand('evaluate', ['expression' => $normalized, 'arg' => $arg]);

        return $response['result'] ?? null;
    }

    public function evaluateHandle(string $expression, mixed $arg = null): JSHandleInterface
    {
        $normalized = self::normalizeForPage($expression);
        $response = $this->sendCommand('evaluateHandle', ['expression' => $normalized, 'arg' => $arg]);

        $handleId = $response['handleId'] ?? null;
        if (!is_string($handleId)) {
            throw new ProtocolErrorException('Invalid page.evaluateHandle response', 0);
        }

        return new JSHandle($this->transport, $handleId);
    }

    /**
     * @param array<string, mixed>|EmulateMediaOptions $options
     */
    public function emulateMedia(array|EmulateMediaOptions $options = []): self
    {
        $options = EmulateMediaOptions::from($options)->toArray();
        $this->sendCommand('emulateMedia', ['options' => $options]);

        return $this;
    }

    public function requestGC(): self
    {
        $this->sendCommand('requestGC');

        return $this;
    }

    /**
     * @param array<string, mixed>|WaitForSelectorOptions $options
     */
    public function waitForSelector(string $selector, array|WaitForSelectorOptions $options = []): LocatorInterface
    {
        $options = WaitForSelectorOptions::from($options)->toArray();
        $this->sendCommand('waitForSelector', ['selector' => $selector, 'options' => $options]);

        return $this->locator($selector);
    }

    public function close(): void
    {
        $this->sendCommand('close');

        $this->isClosed = true;
        $this->routeHandlers = [];

        if (method_exists($this->transport, 'removeEventDispatcher')) {
            $this->transport->removeEventDispatcher($this->pageId);
        }

        if ($this->context instanceof BrowserContext) {
            $this->context->forgetPage($this);
        }
    }

    public function isClosed(): bool
    {
        return $this->isClosed;
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     */
    public function click(string $selector, array|ClickOptions $options = []): self
    {
        $options = ClickOptions::from($options)->toArray();
        $this->locator($selector)->click($options);

        $this->transport->processEvents();

        return $this;
    }

    /**
     * @param array<string, mixed>|DragAndDropOptions $options
     */
    public function dragAndDrop(string $source, string $target, array|DragAndDropOptions $options = []): self
    {
        $this->sendCommand('dragAndDrop', [
            'source' => $source,
            'target' => $target,
            'options' => DragAndDropOptions::from($options)->toArray(),
        ]);

        return $this;
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     */
    public function altClick(string $selector, array|ClickOptions $options = []): self
    {
        $options = ClickOptions::from($options)->toArray();
        $options['modifiers'] = [...((array) ($options['modifiers'] ?? [])), ModifierKey::Alt->value];

        return $this->click($selector, $options);
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     */
    public function controlClick(string $selector, array|ClickOptions $options = []): self
    {
        $options = ClickOptions::from($options)->toArray();
        $options['modifiers'] = [...((array) ($options['modifiers'] ?? [])), ModifierKey::Control->value];

        return $this->click($selector, $options);
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     */
    public function shiftClick(string $selector, array|ClickOptions $options = []): self
    {
        $options = ClickOptions::from($options)->toArray();
        $options['modifiers'] = [...((array) ($options['modifiers'] ?? [])), ModifierKey::Shift->value];

        return $this->click($selector, $options);
    }

    /**
     * @param array<string, mixed>|TypeOptions $options
     */
    public function type(string $selector, string $text, array|TypeOptions $options = []): self
    {
        $options = TypeOptions::from($options)->toArray();
        $this->locator($selector)->type($text, $options);

        return $this;
    }

    /**
     * Opens Playwright Inspector and pauses script execution.
     */
    public function pause(): self
    {
        $this->sendCommand('pause');

        return $this;
    }

    /**
     * @param array<string, mixed>|LocatorOptions $options
     *
     * @return array<string, mixed>
     */
    private function normalizeLocatorOptions(array|LocatorOptions $options): array
    {
        return LocatorOptions::from($options)->toArray();
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function sendCommand(string $action, array $params = []): array
    {
        $payload = array_merge($params, [
            'action' => 'page.'.$action,
            'pageId' => $this->pageId,
        ]);

        $response = $this->transport->send($payload);

        if (isset($response['error'])) {
            $error = $response['error'];
            if (!is_array($error)) {
                $message = is_string($error) ? $error : 'Unknown error';
                $this->logger->error('Playwright server error (non-structured)', ['error' => Sanitizer::sanitizeParams($error)]);
                if (str_contains($message, 'Timeout')) {
                    throw new TimeoutException($message);
                }
                if (str_contains($message, 'net::') || str_contains($message, 'NetworkError')) {
                    throw new NetworkException($message);
                }
                throw new PlaywrightException($message);
            }

            $message = $error['message'] ?? 'Unknown error';
            if (!is_string($message)) {
                $message = 'Unknown error';
            }

            $this->logger->error('Playwright server error', ['error' => Sanitizer::sanitizeParams($error)]);

            if (str_contains($message, 'Target page, context or browser has been closed')) {
                throw new PlaywrightException('Browser context has been closed');
            }

            $errorName = $error['name'] ?? null;
            if (is_string($errorName)) {
                switch ($errorName) {
                    case 'TimeoutError':
                        throw new TimeoutException($message);
                    case 'NetworkError':
                        throw new NetworkException($message);
                }
            }

            if (str_contains($message, 'Timeout')) {
                throw new TimeoutException($message);
            }

            if (str_contains($message, 'net::')) {
                throw new NetworkException($message);
            }

            throw new PlaywrightException($message);
        }

        return $response;
    }

    public function bringToFront(): self
    {
        $this->sendCommand('bringToFront');

        return $this;
    }

    public function context(): BrowserContextInterface
    {
        return $this->context;
    }

    public function clock(): ClockInterface
    {
        return $this->clock;
    }

    public function video(): ?VideoInterface
    {
        $response = $this->sendCommand('video');
        $video = $response['video'] ?? null;
        if (!is_array($video)) {
            return null;
        }

        $videoId = $video['videoId'] ?? null;
        $path = $video['path'] ?? null;
        if (!is_string($videoId) || !array_key_exists('path', $video) || (null !== $path && !is_string($path))) {
            throw new ProtocolErrorException('Invalid video response', 0);
        }

        return new Video($this->transport, $videoId, $path);
    }

    public function hideHighlight(): self
    {
        $this->sendCommand('hideHighlight');

        return $this;
    }

    /**
     * @param array<string, mixed>|AriaSnapshotOptions $options
     */
    public function ariaSnapshot(array|AriaSnapshotOptions $options = []): string
    {
        $options = AriaSnapshotOptions::from($options);
        $response = $this->sendCommand('ariaSnapshot', ['options' => $options->toArray()]);
        $value = $response['value'] ?? null;
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid ariaSnapshot response', 0);
        }

        return $value;
    }

    /**
     * @param array<string>|null $urls
     *
     * @return array<array{name: string, value: string, domain: string, path: string, expires: int|float, httpOnly: bool, secure: bool, sameSite: 'Strict'|'Lax'|'None'}>
     */
    public function cookies(?array $urls = null): array
    {
        $response = $this->sendCommand('cookies', ['urls' => $urls]);
        $cookies = $response['cookies'];

        if (!is_array($cookies)) {
            return [];
        }

        $validatedCookies = [];
        foreach ($cookies as $cookie) {
            if (!is_array($cookie)) {
                continue;
            }

            try {
                $validatedCookies[] = Cookie::fromArray($cookie)->toArray();
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return $validatedCookies;
    }

    /**
     * @param array<string, mixed>|NavigationHistoryOptions $options
     */
    public function goBack(array|NavigationHistoryOptions $options = []): self
    {
        $options = NavigationHistoryOptions::from($options)->toArray();
        $this->sendCommand('goBack', ['options' => $options]);

        return $this;
    }

    /**
     * @param array<string, mixed>|NavigationHistoryOptions $options
     */
    public function goForward(array|NavigationHistoryOptions $options = []): self
    {
        $options = NavigationHistoryOptions::from($options)->toArray();
        $this->sendCommand('goForward', ['options' => $options]);

        return $this;
    }

    /**
     * @param array<string, mixed>|NavigationHistoryOptions $options
     */
    public function reload(array|NavigationHistoryOptions $options = []): self
    {
        $options = NavigationHistoryOptions::from($options)->toArray();
        $this->sendCommand('reload', ['options' => $options]);

        return $this;
    }

    /**
     * @param array<string, mixed>|SetContentOptions $options
     */
    public function setContent(string $html, array|SetContentOptions $options = []): self
    {
        $options = SetContentOptions::from($options)->toArray();
        $this->sendCommand('setContent', ['html' => $html, 'options' => $options]);

        return $this;
    }

    public function url(): string
    {
        $response = $this->sendCommand('url');
        $url = $response['value'];
        if (!is_string($url)) {
            throw new ProtocolErrorException('Invalid URL response from transport', 0);
        }

        return $url;
    }

    /**
     * @internal returns true on success or the URL observed by Playwright
     *
     * @param string|array{string, string} $expected
     */
    public function expectURL(string|array $expected, bool $negated, int $timeout, ?bool $ignoreCase = null): true|string
    {
        $response = $this->sendCommand('expectURL', [
            'expected' => $expected,
            'negated' => $negated,
            // PHP uses zero for one attempt. Playwright uses zero for no deadline.
            'options' => array_filter(['timeout' => max(1, $timeout), 'ignoreCase' => $ignoreCase], static fn ($value) => null !== $value),
        ]);
        $value = $response['value'] ?? null;
        if (true !== $value && !is_string($value)) {
            throw new ProtocolErrorException('Invalid URL assertion response from transport', 0);
        }

        return $value;
    }

    public function title(): string
    {
        $response = $this->sendCommand('title');
        $title = $response['value'];
        if (!is_string($title)) {
            throw new ProtocolErrorException('Invalid title response from transport', 0);
        }

        return $title;
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function viewportSize(): ?array
    {
        $response = $this->sendCommand('viewportSize');
        $viewport = $response['value'];

        if (null === $viewport) {
            return null;
        }

        if (!is_array($viewport)
            || !array_key_exists('width', $viewport)
            || !array_key_exists('height', $viewport)
            || !is_int($viewport['width'])
            || !is_int($viewport['height'])
        ) {
            throw new ProtocolErrorException('Invalid viewportSize response from transport', 0);
        }

        /* @var array{width: int, height: int} $viewport */
        return ['width' => $viewport['width'], 'height' => $viewport['height']];
    }

    public function setViewportSize(int $width, int $height): self
    {
        $this->sendCommand('setViewportSize', ['size' => ['width' => $width, 'height' => $height]]);

        return $this;
    }

    public function setDefaultNavigationTimeout(int $timeout): self
    {
        $this->sendCommand('setDefaultNavigationTimeout', ['timeout' => $timeout]);

        return $this;
    }

    public function setDefaultTimeout(int $timeout): self
    {
        $this->sendCommand('setDefaultTimeout', ['timeout' => $timeout]);

        return $this;
    }

    /**
     * @param array<string, string> $headers
     */
    public function setExtraHTTPHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                throw new \InvalidArgumentException('HTTP headers must be a string-to-string map.');
            }
        }

        $this->sendCommand('setExtraHTTPHeaders', ['headers' => $headers]);

        return $this;
    }

    public function opener(): ?PageInterface
    {
        $response = $this->sendCommand('opener');
        $pageId = $response['pageId'] ?? null;
        if (null === $pageId) {
            return null;
        }
        if (!is_string($pageId)) {
            throw new ProtocolErrorException('Invalid opener response from transport', 0);
        }

        if ($this->context instanceof BrowserContext) {
            return $this->context->getOrCreatePage($pageId, $this->logger);
        }

        return new self($this->transport, $this->context, $pageId, $this->config, $this->logger);
    }

    /**
     * @return array<Request>
     */
    public function requests(): array
    {
        $response = $this->sendCommand('requests');
        $requests = $response['requests'] ?? [];
        if (!is_array($requests)) {
            throw new ProtocolErrorException('Invalid requests response from transport', 0);
        }

        $result = [];
        foreach ($requests as $request) {
            if (is_array($request)) {
                $result[] = $this->createRequest($request);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|WaitForLoadStateOptions $options
     */
    public function waitForLoadState(string $state = 'load', array|WaitForLoadStateOptions $options = []): self
    {
        $options = WaitForLoadStateOptions::from($options)->toArray();
        $this->sendCommand('waitForLoadState', ['state' => $state, 'options' => $options]);

        return $this;
    }

    /**
     * @param array<string, mixed>|WaitForFunctionOptions $options
     */
    public function waitForFunction(string $pageFunction, mixed $arg = null, array|WaitForFunctionOptions $options = []): self
    {
        $options = WaitForFunctionOptions::from($options)->toArray();

        $normalized = self::normalizeForPage($pageFunction);
        $this->sendCommand('waitForFunction', ['pageFunction' => $normalized, 'arg' => $arg, 'options' => $options]);

        return $this;
    }

    /**
     * @param array<string, mixed>|WaitForUrlOptions $options
     */
    public function waitForURL($url, array|WaitForUrlOptions $options = []): self
    {
        $options = WaitForUrlOptions::from($options)->toArray();
        $this->sendCommand('waitForURL', ['url' => $url, 'options' => $options]);

        $this->transport->processEvents();

        return $this;
    }

    /**
     * @param string|callable                             $url
     * @param array<string, mixed>|WaitForResponseOptions $options
     */
    public function waitForResponse($url, array|WaitForResponseOptions $options = []): ResponseInterface
    {
        $action = null;
        if (is_array($options)) {
            $action = $options['action'] ?? null;
            unset($options['action']);
        }

        $options = WaitForResponseOptions::from($options);
        $response = $this->sendCommand('waitForResponse', ['url' => $url, 'options' => $options->toArray(), 'jsAction' => $action]);

        return $this->createResponse($this->pageId, $response['response']);
    }

    /**
     * @param array<string, mixed>|WaitForRequestOptions $options
     */
    public function waitForRequest(string $url, array|WaitForRequestOptions $options = []): Request
    {
        $action = null;
        if (is_array($options)) {
            $action = $options['action'] ?? null;
            unset($options['action']);
        }

        $options = WaitForRequestOptions::from($options);
        $response = $this->sendCommand('waitForRequest', [
            'url' => $url,
            'options' => $options->toArray(),
            'jsAction' => $action,
        ]);

        return $this->createRequest($response['request'] ?? null);
    }

    public function addScriptTag(array|ScriptTagOptions $options): self
    {
        $options = ScriptTagOptions::from($options)->toArray();
        $this->sendCommand('addScriptTag', ['options' => $options]);

        return $this;
    }

    public function addStyleTag(array|StyleTagOptions $options): self
    {
        $options = StyleTagOptions::from($options)->toArray();
        $this->sendCommand('addStyleTag', ['options' => $options]);

        return $this;
    }

    public function frameLocator(string $selector): FrameLocatorInterface
    {
        return new FrameLocator($this->transport, $this->pageId, $selector, $this->logger, $this);
    }

    public function mainFrame(): FrameInterface
    {
        return new Frame($this->transport, $this->pageId, ':root', $this->logger, $this);
    }

    /**
     * @return array<FrameInterface>
     */
    public function frames(): array
    {
        $response = $this->sendCommand('frames');
        $frames = $response['frames'] ?? [];
        if (!\is_array($frames)) {
            return [];
        }

        $result = [];
        foreach ($frames as $frameData) {
            if (\is_array($frameData) && isset($frameData['selector']) && \is_string($frameData['selector'])) {
                $result[] = new Frame($this->transport, $this->pageId, $frameData['selector'], $this->logger, $this);
            }
        }

        return $result;
    }

    /**
     * @param array{name?: string, url?: string, urlRegex?: string}|FrameQueryOptions $options
     */
    public function frame(array|FrameQueryOptions $options): ?FrameInterface
    {
        $options = FrameQueryOptions::from($options)->toArray();
        $response = $this->sendCommand('frame', ['options' => $options]);
        $selector = $response['selector'] ?? null;
        if (\is_string($selector)) {
            return new Frame($this->transport, $this->pageId, $selector, $this->logger, $this);
        }

        return null;
    }

    public function route(string $url, callable $handler): void
    {
        // Registered before the command is sent: a request already in flight
        // can be routed while the server is still answering it.
        $handlerId = uniqid('handler_', true);
        $this->routeHandlers[$handlerId] = ['url' => $url, 'handler' => $handler];
        try {
            $this->sendCommand('route', ['url' => $url, 'handlerId' => $handlerId]);
        } catch (\Throwable $e) {
            unset($this->routeHandlers[$handlerId]);

            throw $e;
        }
    }

    public function unroute(string $url, ?callable $handler = null): void
    {
        $handlerIds = [];
        foreach ($this->routeHandlers as $handlerId => $registration) {
            if ($registration['url'] === $url && (null === $handler || $registration['handler'] === $handler)) {
                $handlerIds[] = $handlerId;
                unset($this->routeHandlers[$handlerId]);
            }
        }
        $this->sendCommand('unroute', ['url' => $url, 'handlerIds' => $handlerIds]);
    }

    /**
     * @param array{behavior?: 'default'|'wait'|'ignoreErrors'} $options
     */
    public function unrouteAll(array $options = []): void
    {
        $this->routeHandlers = [];
        $this->sendCommand('unrouteAll', ['options' => $options]);
    }

    public function handleDialog(string $dialogId, bool $accept, ?string $promptText = null): void
    {
        $params = ['dialogId' => $dialogId, 'accept' => $accept];

        if (null !== $promptText) {
            $params['promptText'] = $promptText;
        }

        $this->sendCommand('handleDialog', $params);
    }

    public function getPageIdForTransport(): string
    {
        return $this->pageId;
    }

    public function waitForEvents(): void
    {
        $this->transport->sendAsync([
            'action' => 'page.waitForEvents',
            'pageId' => $this->pageId,
        ]);
    }

    /**
     * @param array<string, mixed>|WaitForPopupOptions $options
     */
    public function waitForPopup(callable $action, array|WaitForPopupOptions $options = []): self
    {
        $options = WaitForPopupOptions::from($options)->toArray();
        $timeout = $options['timeout'] ?? 30000;
        $requestId = uniqid('popup_', true);

        if (method_exists($this->transport, 'storePendingCallback')) {
            $this->transport->storePendingCallback($requestId, $action);
        } else {
            $action();
        }

        $response = $this->transport->send([
            'action' => 'page.waitForPopup',
            'pageId' => $this->pageId,
            'timeout' => $timeout,
            'requestId' => $requestId,
        ]);

        $popupPageId = $response['popupPageId'] ?? null;
        if (!is_string($popupPageId)) {
            throw new TimeoutException('No popup was created within the timeout period');
        }

        if ($this->context instanceof BrowserContext) {
            return $this->context->getOrCreatePage($popupPageId, $this->logger);
        }

        return new self($this->transport, $this->context, $popupPageId, $this->config, $this->logger);
    }

    /**
     * @param array<string, mixed>|WaitForDownloadOptions $options
     */
    public function waitForDownload(callable $action, array|WaitForDownloadOptions $options = []): DownloadInterface
    {
        $options = WaitForDownloadOptions::from($options)->toArray();
        $requestId = uniqid('download_', true);

        if (method_exists($this->transport, 'storePendingCallback')) {
            $this->transport->storePendingCallback($requestId, $action);
        } else {
            $action();
        }

        $response = $this->transport->send([
            'action' => 'page.waitForDownload',
            'pageId' => $this->pageId,
            'timeout' => $options['timeout'] ?? 30000,
            'requestId' => $requestId,
        ]);

        $downloadId = $response['downloadId'] ?? null;
        if (!is_string($downloadId)) {
            throw new ProtocolErrorException('No download id returned from transport', 0);
        }

        return new Download($this->transport, $this, $downloadId, $response);
    }

    /**
     * @param array<string, mixed>|SetInputFilesOptions $options
     */
    public function setInputFiles(string $selector, array $files, array|SetInputFilesOptions $options = []): self
    {
        $options = SetInputFilesOptions::from($options)->toArray();

        $this->logger->debug('Setting input files', ['selector' => $selector, 'files' => $files]);

        foreach ($files as $file) {
            if (!\file_exists($file)) {
                throw new PlaywrightException(\sprintf('File not found: %s', $file));
            }
        }

        try {
            $this->locator($selector)->setInputFiles($files, $options);
            $this->logger->info('Successfully set input files', ['selector' => $selector, 'fileCount' => \count($files)]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to set input files', [
                'selector' => $selector,
                'files' => $files,
                'error' => Sanitizer::sanitizeParams($e->getMessage()),
                'exceptionType' => $e::class,
            ]);
            throw $e;
        }

        return $this;
    }

    public function request(): APIRequestContextInterface
    {
        if (null === $this->apiRequestContext) {
            $this->apiRequestContext = $this->context->request();
        }

        return $this->apiRequestContext;
    }

    /**
     * Create a Response object from transport data.
     */
    private function createResponse(string $pageId, mixed $data): Response
    {
        return new Response($this->transport, $pageId, $this->validateResponseData($data));
    }

    /**
     * Create a Request object from transport data.
     */
    private function createRequest(mixed $data): Request
    {
        return new Request($this->validateRequestData($data), $this->transport, null, $this->pageId);
    }

    /**
     * A route event carries the registration whose native route matched, so
     * Playwright's own order (newest first, then fallback) decides who answers.
     */
    private function dispatchRoute(Route $route, ?string $handlerId): void
    {
        $registration = null === $handlerId ? null : ($this->routeHandlers[$handlerId] ?? null);
        if (null === $registration) {
            $route->fallback();

            return;
        }

        $registration['handler']($route);
    }

    /**
     * Create a Route object from transport data.
     */
    private function createRoute(string $contextId, string $routeId, mixed $requestData): Route
    {
        return new Route($this->transport, $routeId, $this->validateRequestData($requestData));
    }

    /**
     * Create a Dialog object from transport data.
     */
    private function createDialog(string $dialogId, string $type, string $message, ?string $defaultValue): Dialog
    {
        return new Dialog($this, $dialogId, $type, $message, $defaultValue);
    }

    private function createPageError(mixed $error): PageError
    {
        if (!is_array($error)
            || !is_string($error['name'] ?? null)
            || !is_string($error['message'] ?? null)
            || !array_key_exists('stack', $error)
            || (null !== $error['stack'] && !is_string($error['stack']))
        ) {
            throw new ProtocolErrorException('Invalid pageErrors entry from transport', 0);
        }

        return new PageError($error['name'], $error['message'], $error['stack']);
    }

    /**
     * Create a ConsoleMessage object from transport data.
     *
     * @param array<string, mixed> $params
     */
    private function createConsoleMessage(array $params): ConsoleMessage
    {
        return new ConsoleMessage($params, $this);
    }

    /**
     * Helper method to validate transport data for ConsoleMessage creation.
     *
     * @param array<mixed, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function validateConsoleMessageData(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                throw new ProtocolErrorException('Invalid console message data from transport: non-string key', 0);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private static function normalizeForPage(string $expression): string
    {
        $trimmed = ltrim($expression);

        if (self::isFunctionLike($trimmed)) {
            return $expression;
        }

        if (self::startsWithReturn($trimmed)) {
            return '(arg) => { '.$trimmed.' }';
        }

        return $expression;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function extractExact(array &$options): bool
    {
        $exact = (bool) ($options['exact'] ?? false);
        unset($options['exact']);

        return $exact;
    }

    private static function buildTextSelector(string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:text=%s', $text->pattern);
        }

        if ($exact) {
            return 'internal:text='.LiteralSelector::text($text).'s';
        }

        return \sprintf('internal:text=/%s/i', preg_quote($text, '/'));
    }

    private static function buildAttrSelector(string $attr, string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:attr=[%s=%s]', $attr, $text->pattern);
        }

        if ($exact) {
            return \sprintf('internal:attr=[%s="%s"]', $attr, addcslashes($text, '\\"'));
        }

        return \sprintf('internal:attr=[%s=/%s/i]', $attr, preg_quote($text, '/'));
    }

    private static function buildLabelSelector(string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:label=%s', $text->pattern);
        }

        if ($exact) {
            return \sprintf('internal:label="%s"', addcslashes($text, '\\"'));
        }

        return \sprintf('internal:label=/%s/i', preg_quote($text, '/'));
    }

    private static function isFunctionLike(string $s): bool
    {
        return (bool) preg_match('/^((async\s+)?function\b|\([^)]*\)\s*=>|[A-Za-z_$][A-Za-z0-9_$]*\s*=>|async\s*\([^)]*\)\s*=>)/', $s);
    }

    private static function startsWithReturn(string $s): bool
    {
        return (bool) preg_match('/^return\b/', $s);
    }

    /**
     * Helper method to validate transport data for Request creation.
     *
     * @return array<string, mixed>
     */
    private function validateRequestData(mixed $data): array
    {
        if (!is_array($data)) {
            throw new ProtocolErrorException('Invalid request data from transport', 0);
        }
        $result = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                throw new ProtocolErrorException('Invalid request data from transport: non-string key', 0);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * Helper method to validate transport data for Response creation.
     *
     * @return array<string, mixed>
     */
    private function validateResponseData(mixed $data): array
    {
        if (!is_array($data)) {
            throw new ProtocolErrorException('Invalid response data from transport', 0);
        }
        $result = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                throw new ProtocolErrorException('Invalid response data from transport: non-string key', 0);
            }
            $result[$key] = $value;
        }

        return $result;
    }
}
