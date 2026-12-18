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

namespace Playwright\Transport\JsonRpc;

use Playwright\Event\EventDispatcherInterface;
use Playwright\Exception\NetworkException;
use Playwright\Transport\ErrorMapper;
use Playwright\Transport\TransportInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * JSON-RPC transport implementation that bridges JsonRpcClient with the current transport interface.
 *
 * @author Simon André <smn.andre@gmail.com>
 */
final class JsonRpcTransport implements TransportInterface
{
    /**
     * Grace added to an operation's own timeout so the server-side error
     * (with its call log) reaches the client instead of an RPC abort.
     */
    private const OPERATION_TIMEOUT_GRACE_MS = 5000;

    /**
     * Commands whose native Playwright timeout owns the deadline when omitted.
     *
     * @var list<string>
     */
    private const NATIVE_TIMEOUT_ACTIONS = [
        'api.fetch',
        'connect',
        'connectOverCDP',
        'context.waitForEvent',
        'context.waitForPopup',
        'fileChooser.setFiles',
        'frame.dragAndDrop',
        'frame.goto',
        'frame.setContent',
        'frame.waitForFunction',
        'frame.waitForLoadState',
        'frame.waitForNavigation',
        'frame.waitForURL',
        'launch',
        'launchServer',
        'locator.ariaSnapshot',
        'locator.boundingBox',
        'locator.blur',
        'locator.check',
        'locator.clear',
        'locator.click',
        'locator.dblclick',
        'locator.dispatchEvent',
        'locator.dragAndDrop',
        'locator.drop',
        'locator.expectScreenshot',
        'locator.expectText',
        'locator.fill',
        'locator.focus',
        'locator.getAttribute',
        'locator.hover',
        'locator.innerHTML',
        'locator.innerText',
        'locator.inputValue',
        'locator.isChecked',
        'locator.isDisabled',
        'locator.isEditable',
        'locator.isEnabled',
        'locator.press',
        'locator.pressSequentially',
        'locator.screenshot',
        'locator.scrollIntoViewIfNeeded',
        'locator.selectOption',
        'locator.selectText',
        'locator.setChecked',
        'locator.setInputFiles',
        'locator.tap',
        'locator.textContent',
        'locator.type',
        'locator.uncheck',
        'locator.waitFor',
        'locator.waitForFunction',
        'page.ariaSnapshot',
        'page.dragAndDrop',
        'page.expectScreenshot',
        'page.expectURL',
        'page.goBack',
        'page.goForward',
        'page.goto',
        'page.reload',
        'page.screenshot',
        'page.setContent',
        'page.waitForFunction',
        'page.waitForLoadState',
        'page.waitForPopup',
        'page.waitForRequest',
        'page.waitForResponse',
        'page.waitForSelector',
        'page.waitForURL',
        'route.fetch',
        'worker.waitForEvent',
    ];

    private ?Process $process = null;
    private ?JsonRpcClient $client = null;
    private bool $connected = false;
    private LoggerInterface $logger;
    /** @var array<string, EventDispatcherInterface> */
    private array $eventDispatchers = [];
    /** @var array<string, callable> */
    private array $pendingCallbacks = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly ProcessLauncherInterface $processLauncher,
        private readonly array $config = [],
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function addEventDispatcher(string $id, EventDispatcherInterface $dispatcher): void
    {
        $this->eventDispatchers[$id] = $dispatcher;
    }

    /**
     * Stop forwarding events to the dispatcher registered under this ID.
     */
    public function removeEventDispatcher(string $id): void
    {
        unset($this->eventDispatchers[$id]);
    }

    public function connect(): void
    {
        if ($this->connected) {
            return;
        }

        try {
            $command = $this->config['command'] ?? null;
            if (!is_array($command)) {
                throw new NetworkException('Command configuration is required and must be array');
            }
            $command = $this->validateCommand(array_values($command));
            $command[] = '--heartbeat-interval='.ProcessJsonRpcClient::HEARTBEAT_INTERVAL_MS;

            $cwd = $this->config['cwd'] ?? null;
            if (null !== $cwd && !is_string($cwd)) {
                throw new NetworkException('Invalid cwd configuration: must be string or null');
            }

            $env = $this->config['env'] ?? [];
            if (!is_array($env)) {
                throw new NetworkException('Invalid env configuration: must be array');
            }
            $env = $this->validateEnvironment($env);

            $timeout = $this->config['timeout'] ?? null;
            if (null !== $timeout && !is_float($timeout) && !is_int($timeout)) {
                throw new NetworkException('Invalid timeout configuration: must be float, int or null');
            }

            $this->processLauncher->clearStderrBuffer();
            $this->process = $this->processLauncher->start(
                $command,
                $cwd,
                $env,
                is_int($timeout) ? (float) $timeout : $timeout
            );

            $this->client = new ProcessJsonRpcClient(
                process: $this->process,
                processLauncher: $this->processLauncher,
                logger: $this->logger,
                defaultTimeoutMs: null !== $timeout ? (float) $timeout * 1000 : 30000.0,
            );

            $this->client->setEventHandler(function (array $event): void {
                $typedEvent = [];
                foreach ($event as $k => $v) {
                    if (is_string($k)) {
                        $typedEvent[$k] = $v;
                    }
                }
                $this->handleEvent($typedEvent);
            });
            $this->logger->debug('Event handler set up for JSON-RPC client');

            $this->connected = true;

            $this->logger->info('JSON-RPC transport connected', [
                'pid' => $this->process?->getPid(),
            ]);
        } catch (\Throwable $e) {
            throw new NetworkException('Failed to connect JSON-RPC transport: '.$e->getMessage(), 0, $e);
        }
    }

    public function disconnect(): void
    {
        if (!$this->connected) {
            return;
        }

        $this->connected = false;

        if ($this->client) {
            $this->client->cancelPendingRequests();
            $this->client = null;
        }

        $this->pendingCallbacks = [];

        if ($this->process && $this->process->isRunning()) {
            try {
                $this->processLauncher->terminate($this->process, 0.5);
            } catch (\Throwable) {
            }

            try {
                $this->process->stop(0.25);
            } catch (\Throwable) {
            }

            $this->process = null;
        }

        $this->logger->info('JSON-RPC transport disconnected');
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    public function send(array $message): array
    {
        $this->ensureConnected();

        try {
            $timeoutMs = $this->resolveRequestTimeoutMs($message);

            if (null === $this->client) {
                throw new NetworkException('JSON-RPC client not available');
            }

            $action = is_string($message['action'] ?? null) ? $message['action'] : '';
            if ($this->isCallbackCommand($action)) {
                return $this->handleCallbackCommand($message, $timeoutMs);
            }

            return $this->client->sendRaw($message, $timeoutMs);
        } catch (\Throwable $e) {
            $this->logger->error('JSON-RPC send failed', [
                'error' => $e->getMessage(),
                'action' => $message['action'] ?? 'unknown',
            ]);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $message
     */
    private function extractOperationTimeoutMs(array $message): ?int
    {
        $action = $message['action'] ?? null;
        if (!is_string($action) || !in_array($action, self::NATIVE_TIMEOUT_ACTIONS, true)) {
            return null;
        }

        $options = $message['options'] ?? null;
        if (\is_array($options)) {
            $timeout = $options['timeout'] ?? 0;
        } else {
            // Waiting locators such as innerText() omit options entirely.
            // Give them the same native deadline as click() with empty options.
            $timeout = $message['timeout'] ?? (str_starts_with($action, 'locator.') ? 0 : null);
        }

        return is_numeric($timeout) && $timeout >= 0 ? (int) $timeout : null;
    }

    /**
     * @param array<string, mixed> $message
     */
    private function resolveRequestTimeoutMs(array $message): int
    {
        $configuredTimeout = $this->config['timeout'] ?? 30.0;
        $configuredTimeoutMs = is_int($configuredTimeout) || is_float($configuredTimeout)
            ? (int) ($configuredTimeout * 1000)
            : 0;
        $operationTimeoutMs = $this->extractOperationTimeoutMs($message);

        if (null === $operationTimeoutMs) {
            return $configuredTimeoutMs;
        }

        if (0 === $operationTimeoutMs) {
            return 0;
        }

        return max($configuredTimeoutMs, $operationTimeoutMs + self::OPERATION_TIMEOUT_GRACE_MS);
    }

    /**
     * @param array<string, mixed> $message
     */
    public function sendAsync(array $message): void
    {
        if (!$this->isConnected()) {
            $this->logger->warning('JSON-RPC transport not connected for async operation', [
                'method' => $message['action'] ?? 'unknown',
            ]);

            return;
        }

        try {
            if (!isset($message['requestId'])) {
                $message['requestId'] = uniqid('req_async_', true);
            }

            $this->logger->debug('Sending async message', [
                'action' => $message['action'] ?? 'unknown',
                'requestId' => $message['requestId'],
            ]);

            $this->sendAsyncMessage($message);
        } catch (\Throwable $e) {
            $this->logger->warning('JSON-RPC sendAsync failed', [
                'error' => $e->getMessage(),
                'method' => $message['action'] ?? 'unknown',
            ]);
        }
    }

    public function isConnected(): bool
    {
        return $this->connected
            && $this->process
            && $this->process->isRunning()
            && null !== $this->client;
    }

    public function processEvents(): void
    {
        if ($this->isConnected()) {
            $this->logger->debug('Processing events (no-op in JSON-RPC transport)');
        }
    }

    /**
     * @param array<string, mixed> $message
     */
    private function sendAsyncMessage(array $message): void
    {
        $json = json_encode($message, JSON_THROW_ON_ERROR);
        $framedMessage = LspFraming::encode($json);

        $inputStream = $this->processLauncher->getInputStream();
        if ($inputStream instanceof InputStream) {
            $inputStream->write($framedMessage);
        } else {
            throw new NetworkException('No input stream available for async message');
        }
    }

    private function ensureConnected(): void
    {
        if (!$this->connected || null === $this->process || null === $this->client) {
            throw new NetworkException('JSON-RPC transport not connected');
        }
    }

    /**
     * @param array<string, mixed> $event
     */
    private function handleEvent(array $event): void
    {
        $this->logger->debug('JsonRpcTransport received event', [
            'event' => $event['event'] ?? 'unknown',
            'objectId' => $event['objectId'] ?? 'missing',
        ]);

        if (!isset($event['objectId'])) {
            $this->logger->warning('Event missing objectId', ['event' => $event]);

            return;
        }

        $objectId = $event['objectId'];
        if (!is_string($objectId)) {
            $this->logger->warning('Invalid objectId in event', ['event' => $event]);

            return;
        }

        if (isset($this->eventDispatchers[$objectId])) {
            $eventName = $event['event'] ?? null;
            $this->logger->debug('Dispatching event to registered handler', [
                'objectId' => $objectId,
                'event' => $eventName ?? 'unknown',
            ]);
            $eventParams = $event['params'] ?? [];
            if (!is_string($eventName)) {
                $this->logger->warning('Invalid event name', ['event' => $event]);

                return;
            }
            if (!is_array($eventParams)) {
                $this->logger->warning('Invalid event params', ['event' => $event]);

                return;
            }
            $this->eventDispatchers[$objectId]->dispatchEvent($eventName, $this->validateEventParams($eventParams));
        } else {
            $this->logger->debug('No event dispatcher registered for objectId', [
                'objectId' => $objectId,
                'availableDispatchers' => array_keys($this->eventDispatchers),
            ]);
        }
    }

    /**
     * Store a callback for later execution during coordination.
     */
    public function storePendingCallback(string $requestId, callable $callback): void
    {
        $this->pendingCallbacks[$requestId] = $callback;
        $this->logger->debug('Stored pending callback', ['requestId' => $requestId]);
    }

    /**
     * Check if action requires callback coordination.
     */
    private function isCallbackCommand(string $action): bool
    {
        return in_array($action, [
            'page.waitForPopup',
            'context.waitForPopup',
            'page.waitForDownload',
            'page.waitForFileChooser',
        ], true);
    }

    /**
     * Handle callback-coordinated command.
     *
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function handleCallbackCommand(array $message, ?int $timeoutMs): array
    {
        $requestIdRaw = $message['requestId'] ?? null;
        $requestId = is_string($requestIdRaw) ? $requestIdRaw : uniqid('callback_', true);
        $message['requestId'] = $requestId;

        $this->logger->info('Handling callback command', [
            'action' => $message['action'],
            'requestId' => $requestId,
        ]);
        if (null === $this->client) {
            throw new NetworkException('JSON-RPC client not available');
        }
        $client = $this->client;
        try {
            $response = $client->sendRaw($message, $timeoutMs);

            $this->logger->debug('Callback command response received', [
                'requestId' => $requestId,
                'response' => $response,
            ]);

            if (isset($response['type']) && 'callback' === $response['type']) {
                $this->logger->info('Server requested callback', [
                    'requestId' => $requestId,
                    'callbackType' => $response['callbackType'] ?? 'unknown',
                ]);

                $this->executeCallback($response);

                $continueMessage = [
                    'action' => 'callback.continue',
                    'requestId' => $requestId,
                    'callbackResult' => ['executed' => true],
                ];

                $response = $client->sendRaw($continueMessage, $timeoutMs);
            }

            if (isset($response['error'])) {
                $error = $response['error'];
                $errorData = [
                    'name' => is_array($error) ? ($error['name'] ?? null) : ($response['errorName'] ?? null),
                    'message' => is_array($error) ? ($error['message'] ?? null) : $error,
                    'stack' => is_array($error) ? ($error['stack'] ?? null) : ($response['stack'] ?? null),
                    'code' => is_array($error) ? ($error['code'] ?? null) : null,
                ];
                throw ErrorMapper::toException($errorData, is_string($message['action'] ?? null) ? $message['action'] : null, $message, $timeoutMs);
            }

            return $response;
        } finally {
            unset($this->pendingCallbacks[$requestId]);
        }
    }

    /**
     * Execute callback based on callback data from server.
     *
     * @param array<string, mixed> $callbackData
     */
    private function executeCallback(array $callbackData): void
    {
        $requestIdRaw = $callbackData['requestId'] ?? null;
        if (!is_string($requestIdRaw)) {
            $this->logger->warning('Invalid or missing requestId in callback data', [
                'callbackData' => $callbackData,
            ]);

            return;
        }
        $requestId = $requestIdRaw;
        $callbackType = $callbackData['callbackType'] ?? '';

        $this->logger->info('Executing callback', [
            'requestId' => $requestId,
            'callbackType' => $callbackType,
        ]);

        switch ($callbackType) {
            case 'readyForAction':
                if (isset($this->pendingCallbacks[$requestId])) {
                    $callback = $this->pendingCallbacks[$requestId];
                    $callback();
                    $this->logger->info('Executed readyForAction callback', ['requestId' => $requestId]);
                } else {
                    $this->logger->warning('No pending callback found', ['requestId' => $requestId]);
                }
                break;

            default:
                $this->logger->warning('Unknown callback type', [
                    'requestId' => $requestId,
                    'callbackType' => $callbackType,
                ]);
                break;
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    /**
     * @param list<mixed> $command
     *
     * @return list<string>
     */
    private function validateCommand(array $command): array
    {
        $stringCommand = [];
        foreach ($command as $part) {
            if (!is_string($part)) {
                throw new NetworkException('Invalid command configuration: command must be an array of strings.');
            }
            $stringCommand[] = $part;
        }

        return $stringCommand;
    }

    /**
     * @param array<mixed, mixed> $env
     *
     * @return array<string, string>
     */
    private function validateEnvironment(array $env): array
    {
        $stringEnv = [];
        foreach ($env as $key => $value) {
            if (is_string($value) || is_int($value)) {
                $stringEnv[(string) $key] = (string) $value;
            }
        }

        return $stringEnv;
    }

    /**
     * @param array<mixed, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function validateEventParams(array $params): array
    {
        $typedParams = [];
        foreach ($params as $key => $value) {
            if (is_string($key)) {
                $typedParams[$key] = $value;
            }
        }

        return $typedParams;
    }
}
