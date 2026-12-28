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

namespace Playwright\Locator;

use Playwright\Exception\PlaywrightException;
use Playwright\Exception\ProtocolErrorException;
use Playwright\Exception\RuntimeException;
use Playwright\Exception\TimeoutException;
use Playwright\Frame\FrameLocator;
use Playwright\Frame\FrameLocatorInterface;
use Playwright\JSHandle\JSHandle;
use Playwright\JSHandle\JSHandleInterface;
use Playwright\Locator\Options\AriaSnapshotOptions;
use Playwright\Locator\Options\BoundingBoxOptions;
use Playwright\Locator\Options\CheckOptions;
use Playwright\Locator\Options\ClearOptions;
use Playwright\Locator\Options\ClickOptions;
use Playwright\Locator\Options\DblClickOptions;
use Playwright\Locator\Options\DispatchEventOptions;
use Playwright\Locator\Options\DragToOptions;
use Playwright\Locator\Options\DropOptions;
use Playwright\Locator\Options\DropPayload;
use Playwright\Locator\Options\FillOptions;
use Playwright\Locator\Options\FilterOptions;
use Playwright\Locator\Options\GetAttributeOptions;
use Playwright\Locator\Options\GetByOptions;
use Playwright\Locator\Options\GetByRoleOptions;
use Playwright\Locator\Options\HoverOptions;
use Playwright\Locator\Options\LocatorScreenshotOptions;
use Playwright\Locator\Options\PressOptions;
use Playwright\Locator\Options\ScrollIntoViewIfNeededOptions;
use Playwright\Locator\Options\SelectOptionOptions;
use Playwright\Locator\Options\SelectTextOptions;
use Playwright\Locator\Options\SetCheckedOptions;
use Playwright\Locator\Options\SetInputFilesOptions;
use Playwright\Locator\Options\TapOptions;
use Playwright\Locator\Options\TextContentOptions;
use Playwright\Locator\Options\TypeOptions;
use Playwright\Locator\Options\UncheckOptions;
use Playwright\Locator\Options\WaitForFunctionOptions;
use Playwright\Locator\Options\WaitForOptions;
use Playwright\Page\PageInterface;
use Playwright\Screenshot\ScreenshotComparison;
use Playwright\Transport\Sanitizer;
use Playwright\Transport\TransportInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class Locator implements \Stringable, LocatorInterface
{
    private SelectorChain $selectorChain;

    private LoggerInterface $logger;

    /**
     * @var array<string, mixed>
     */
    private array $options;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(
        private readonly TransportInterface $transport,
        private readonly string $pageId,
        string|SelectorChain $selector,
        private readonly ?string $frameSelector = null,
        ?LoggerInterface $logger = null,
        array $options = [],
        private readonly ?PageInterface $page = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->options = $options;
        if ($selector instanceof SelectorChain) {
            $this->selectorChain = $selector;
        } else {
            $this->selectorChain = new SelectorChain($selector);
        }
    }

    public function __toString(): string
    {
        return 'Locator(selector="'.$this->selectorChain.'")';
    }

    public function getSelector(): string
    {
        return (string) $this->selectorChain;
    }

    /**
     * Expose the options provided at construction time.
     *
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     * @param int|null                          $waitForActionableTimeout Native action timeout override in milliseconds
     */
    public function click(array|ClickOptions $options = [], ?int $waitForActionableTimeout = null): void
    {
        $options = $this->withActionTimeout(ClickOptions::from($options)->toArray(), $waitForActionableTimeout);
        $this->sendCommand('locator.click', ['options' => $options]);
    }

    /**
     * @param array<string, mixed>|DblClickOptions $options
     */
    public function dblclick(array|DblClickOptions $options = []): void
    {
        $options = DblClickOptions::from($options);
        $this->sendCommand('locator.dblclick', ['options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|ClearOptions $options
     */
    public function clear(array|ClearOptions $options = []): void
    {
        $options = ClearOptions::from($options);
        $this->sendCommand('locator.clear', ['options' => $options->toArray()]);
    }

    public function focus(): void
    {
        $this->sendCommand('locator.focus');
    }

    public function blur(): void
    {
        $this->sendCommand('locator.blur');
    }

    /**
     * @param array<string, mixed>|AriaSnapshotOptions $options
     */
    public function ariaSnapshot(array|AriaSnapshotOptions $options = []): string
    {
        $options = AriaSnapshotOptions::from($options);
        $response = $this->sendCommand('locator.ariaSnapshot', ['options' => $options->toArray()]);
        $value = $response['value'] ?? null;
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid ariaSnapshot response', 0);
        }

        return $value;
    }

    /**
     * @param array<string, mixed>|BoundingBoxOptions $options
     *
     * @return array{x: float|int, y: float|int, width: float|int, height: float|int}|null
     */
    public function boundingBox(array|BoundingBoxOptions $options = []): ?array
    {
        $options = BoundingBoxOptions::from($options);
        $response = $this->sendCommand('locator.boundingBox', ['options' => $options->toArray()]);
        $value = $response['value'] ?? null;
        if (null === $value) {
            return null;
        }
        if (!is_array($value)
            || !isset($value['x'], $value['y'], $value['width'], $value['height'])
            || !(is_int($value['x']) || is_float($value['x']))
            || !(is_int($value['y']) || is_float($value['y']))
            || !(is_int($value['width']) || is_float($value['width']))
            || !(is_int($value['height']) || is_float($value['height']))) {
            throw new ProtocolErrorException('Invalid boundingBox response', 0);
        }

        return [
            'x' => $value['x'],
            'y' => $value['y'],
            'width' => $value['width'],
            'height' => $value['height'],
        ];
    }

    /**
     * @param array<string, mixed>|DispatchEventOptions $options
     */
    public function dispatchEvent(string $type, mixed $eventInit = [], array|DispatchEventOptions $options = []): void
    {
        $options = DispatchEventOptions::from($options);
        $this->sendCommand('locator.dispatchEvent', [
            'type' => $type,
            'eventInit' => $eventInit,
            'options' => $options->toArray(),
        ]);
    }

    /**
     * @param array<string, mixed>|ScrollIntoViewIfNeededOptions $options
     */
    public function scrollIntoViewIfNeeded(array|ScrollIntoViewIfNeededOptions $options = []): void
    {
        $options = ScrollIntoViewIfNeededOptions::from($options);
        $this->sendCommand('locator.scrollIntoViewIfNeeded', ['options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|LocatorScreenshotOptions $options
     */
    public function screenshot(?string $path = null, array|LocatorScreenshotOptions $options = []): ?string
    {
        $options = LocatorScreenshotOptions::from($options);
        if ($path) {
            $options->path = $path;
        }
        $response = $this->sendCommand('locator.screenshot', ['options' => $options->toArray()]);

        if ($path) {
            return null;
        }
        $binary = $response['binary'] ?? null;

        return is_string($binary) ? $binary : null;
    }

    /**
     * @internal returns true on a match or the description Playwright observed
     */
    public function checkAccessibleDescription(string $expected, bool $ignoreCase): true|string
    {
        $response = $this->sendCommand('locator.checkAccessibleDescription', [
            'expected' => $expected,
            'ignoreCase' => $ignoreCase,
        ]);
        $value = $response['value'] ?? null;
        if (true !== $value && !is_string($value)) {
            throw new ProtocolErrorException('Invalid accessible description response', 0);
        }

        return $value;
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
        $response = $this->sendCommand('locator.expectScreenshot', [
            'expected' => null === $expected ? null : base64_encode($expected),
            'options' => $options,
        ]);

        return ScreenshotComparison::fromResponse($response);
    }

    /**
     * @internal
     */
    public function getFrameSelector(): ?string
    {
        return $this->frameSelector;
    }

    /**
     * @return array<string>
     */
    public function allInnerTexts(): array
    {
        $response = $this->sendCommand('locator.allInnerTexts');
        $value = $response['value'] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_filter($value, 'is_string');
    }

    /**
     * @return array<string>
     */
    public function allTextContents(): array
    {
        $response = $this->sendCommand('locator.allTextContents');
        $value = $response['value'] ?? [];
        if (!is_array($value)) {
            return [];
        }

        return array_filter($value, 'is_string');
    }

    public function innerHTML(): string
    {
        $response = $this->sendCommand('locator.innerHTML');
        $value = $response['value'];
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid innerHTML response', 0);
        }

        return $value;
    }

    public function innerText(): string
    {
        $response = $this->sendCommand('locator.innerText');
        $value = $response['value'];
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid innerText response', 0);
        }

        return $value;
    }

    public function inputValue(): string
    {
        $response = $this->sendCommand('locator.inputValue');
        $value = $response['value'];
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid inputValue response', 0);
        }

        return $value;
    }

    public function isAttached(): bool
    {
        $response = $this->sendCommand('locator.isAttached');

        return true === $response['value'];
    }

    public function isChecked(): bool
    {
        $response = $this->sendCommand('locator.isChecked');

        return true === $response['value'];
    }

    public function isDisabled(): bool
    {
        $response = $this->sendCommand('locator.isDisabled');

        return true === $response['value'];
    }

    public function isEditable(): bool
    {
        $response = $this->sendCommand('locator.isEditable');

        return true === $response['value'];
    }

    public function isEmpty(): bool
    {
        $response = $this->sendCommand('locator.isEmpty');

        return true === $response['value'];
    }

    public function isEnabled(): bool
    {
        $response = $this->sendCommand('locator.isEnabled');

        return true === $response['value'];
    }

    public function isHidden(): bool
    {
        $response = $this->sendCommand('locator.isHidden');

        return true === $response['value'];
    }

    public function isVisible(): bool
    {
        $response = $this->sendCommand('locator.isVisible');

        return true === $response['value'];
    }

    public function locator(string $selector): self
    {
        $newSelectorChain = clone $this->selectorChain;
        $newSelectorChain->append($selector);

        return new Locator($this->transport, $this->pageId, $newSelectorChain, $this->frameSelector, $this->logger, [], $this->page);
    }

    /**
     * @param array<string, mixed> $options
     */
    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByAltText(string $text, array|GetByOptions $options = []): self
    {
        $options = GetByOptions::from($options);

        return $this->locator(\sprintf('[alt=%s]', LiteralSelector::css($text)));
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByLabel(string $text, array|GetByOptions $options = []): self
    {
        $options = GetByOptions::from($options);

        return $this->locator(\sprintf('label:text-is(%s) >> nth=0', LiteralSelector::css($text)));
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByPlaceholder(string $text, array|GetByOptions $options = []): self
    {
        $options = GetByOptions::from($options);

        return $this->locator(\sprintf('[placeholder=%s]', LiteralSelector::css($text)));
    }

    /**
     * @param array<string, mixed>|GetByRoleOptions $options
     */
    public function getByRole(string $role, array|GetByRoleOptions $options = []): self
    {
        $options = GetByRoleOptions::from($options);
        $selector = RoleSelectorBuilder::buildSelector($role, $options->toArray());

        return $this->locator($selector);
    }

    public function getByTestId(string $testId): self
    {
        return $this->locator(\sprintf('[data-testid=%s]', LiteralSelector::css($testId)));
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByText(string $text, array|GetByOptions $options = []): self
    {
        $options = GetByOptions::from($options);

        return $this->locator('text="'.addcslashes($text, '\\"').'"');
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByTitle(string $text, array|GetByOptions $options = []): self
    {
        $options = GetByOptions::from($options);

        return $this->locator(\sprintf('[title=%s]', LiteralSelector::css($text)));
    }

    /**
     * @param array<string, mixed>|WaitForOptions $options
     */
    public function waitFor(array|WaitForOptions $options = []): void
    {
        $options = WaitForOptions::from($options);
        $this->sendCommand('locator.waitFor', ['options' => $options->toArray()]);
    }

    /**
     * @param string|array<string>                     $values
     * @param array<string, mixed>|SelectOptionOptions $options
     *
     * @return array<string>
     */
    public function selectOption(string|array $values, array|SelectOptionOptions $options = []): array
    {
        $options = SelectOptionOptions::from($options);
        $response = $this->sendCommand('locator.selectOption', ['values' => $values, 'options' => $options->toArray()]);
        $values = $response['values'] ?? [];
        if (!is_array($values)) {
            return [];
        }

        return array_filter($values, 'is_string');
    }

    /**
     * @param string|array<string>                      $files
     * @param array<string, mixed>|SetInputFilesOptions $options
     */
    public function setInputFiles(string|array $files, array|SetInputFilesOptions $options = []): void
    {
        $options = SetInputFilesOptions::from($options);
        $fileArray = \is_array($files) ? $files : [$files];

        $this->logger->debug('Setting input files on locator', [
            'selector' => (string) $this->selectorChain,
            'files' => $fileArray,
        ]);

        $resolved = [];
        foreach ($fileArray as $file) {
            $absolute = \realpath($file);
            if (false === $absolute) {
                $this->logger->error('File not found for input upload', ['file' => $file]);
                throw new PlaywrightException(\sprintf('File not found: %s', $file));
            }
            $resolved[] = $absolute;
        }

        try {
            $this->sendCommand('locator.setInputFiles', ['files' => $resolved, 'options' => $options->toArray()]);
            $this->logger->info('Successfully set input files on locator', [
                'selector' => (string) $this->selectorChain,
                'fileCount' => \count($fileArray),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to set input files on locator', [
                'selector' => (string) $this->selectorChain,
                'files' => $fileArray,
                'error' => Sanitizer::sanitizeParams($e->getMessage()),
                'exceptionType' => $e::class,
            ]);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed>|FillOptions $options
     * @param int|null                         $waitForActionableTimeout Native action timeout override in milliseconds
     */
    public function fill(string $value, array|FillOptions $options = [], ?int $waitForActionableTimeout = null): void
    {
        $options = $this->withActionTimeout(FillOptions::from($options)->toArray(), $waitForActionableTimeout);
        $this->sendCommand('locator.fill', ['value' => $value, 'options' => $options]);
    }

    /**
     * @param array<string, mixed>|TypeOptions $options
     */
    public function type(string $text, array|TypeOptions $options = []): void
    {
        $options = TypeOptions::from($options);
        $this->sendCommand('locator.type', ['text' => $text, 'options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|TypeOptions $options
     */
    public function pressSequentially(string $text, array|TypeOptions $options = []): void
    {
        $options = TypeOptions::from($options);
        $this->sendCommand('locator.pressSequentially', ['text' => $text, 'options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|PressOptions $options
     */
    public function press(string $key, array|PressOptions $options = []): void
    {
        $options = PressOptions::from($options);
        $this->sendCommand('locator.press', ['key' => $key, 'options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|CheckOptions $options
     */
    public function check(array|CheckOptions $options = []): void
    {
        $options = CheckOptions::from($options);
        $this->sendCommand('locator.check', ['options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|UncheckOptions $options
     */
    public function uncheck(array|UncheckOptions $options = []): void
    {
        $options = UncheckOptions::from($options);
        $this->sendCommand('locator.uncheck', ['options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|HoverOptions $options
     */
    public function hover(array|HoverOptions $options = []): void
    {
        $options = HoverOptions::from($options);
        $this->sendCommand('locator.hover', ['options' => $options->toArray()]);

        $this->transport->processEvents();
    }

    /**
     * Drag this element to the target element.
     *
     * Supports the following options:
     * - sourcePosition: {x: int, y: int} - A point to use relative to the top-left corner of element
     * - targetPosition: {x: int, y: int} - A point to use relative to the top-left corner of target element
     * - force: bool - Whether to bypass the actionability checks
     * - timeout: int - Maximum time in milliseconds
     *
     * @param array<string, mixed>|DragToOptions $options
     * @param int|null                           $waitForActionableTimeout Native action timeout override in milliseconds
     */
    public function dragTo(LocatorInterface $target, array|DragToOptions $options = [], ?int $waitForActionableTimeout = null): void
    {
        $options = $this->withActionTimeout(DragToOptions::from($options)->toArray(), $waitForActionableTimeout);

        $targetSelector = $target->getSelector();

        $this->sendCommand('locator.dragAndDrop', [
            'target' => $targetSelector,
            'options' => $options,
        ]);

        $this->transport->processEvents();
    }

    /**
     * @param array<string, mixed>|DropPayload $payload
     * @param array<string, mixed>|DropOptions $options
     */
    public function drop(array|DropPayload $payload, array|DropOptions $options = []): void
    {
        $payload = DropPayload::from($payload);
        $options = DropOptions::from($options);

        $this->sendCommand('locator.drop', [
            'payload' => $payload->toArray(),
            'options' => $options->toArray(),
        ]);
    }

    /**
     * @internal returns true on success or the text Playwright observed
     *
     * @param list<string|array{string, string}>                         $expected
     * @param array{timeout: int, useInnerText: bool, ignoreCase?: bool} $options
     *
     * @return true|string|list<string>
     */
    public function expectText(array $expected, bool $list, bool $negated, array $options): true|string|array
    {
        $response = $this->sendCommand('locator.expectText', [
            'expected' => $list ? $expected : $expected[0],
            'list' => $list,
            'negated' => $negated,
            'options' => $options,
        ]);
        $value = $response['value'] ?? null;
        if (true === $value || (!$list && is_string($value))) {
            return $value;
        }
        if ($list && is_array($value) && array_is_list($value) && array_filter($value, 'is_string') === $value) {
            return $value;
        }

        throw new ProtocolErrorException('Invalid text assertion response from transport', 0);
    }

    /**
     * @param array<string, mixed>|TextContentOptions $options
     */
    public function textContent(array|TextContentOptions $options = []): ?string
    {
        $options = TextContentOptions::from($options);
        $response = $this->sendCommand('locator.textContent', ['options' => $options->toArray()]);
        $value = $response['value'] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed>|GetAttributeOptions $options
     */
    public function getAttribute(string $name, array|GetAttributeOptions $options = []): ?string
    {
        $options = GetAttributeOptions::from($options);
        $response = $this->sendCommand('locator.getAttribute', ['name' => $name, 'options' => $options->toArray()]);
        $value = $response['value'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function count(): int
    {
        $response = $this->sendCommand('locator.count');
        $value = $response['value'] ?? 0;

        return is_int($value) ? $value : 0;
    }

    /**
     * @return array<LocatorInterface>
     */
    public function all(): array
    {
        $count = $this->count();
        $locators = [];
        for ($i = 0; $i < $count; ++$i) {
            $locators[] = $this->nth($i);
        }

        return $locators;
    }

    public function first(): self
    {
        return $this->nth(0);
    }

    public function last(): self
    {
        return $this->nth(-1);
    }

    public function nth(int $index): self
    {
        $newSelector = $this->selectorChain." >> nth=$index";

        return new Locator($this->transport, $this->pageId, $newSelector, $this->frameSelector, $this->logger, [], $this->page);
    }

    public function evaluate(string $expression, mixed $arg = null): mixed
    {
        $normalized = self::normalizeForLocator($expression);
        $response = $this->sendCommand('locator.evaluate', ['expression' => $normalized, 'arg' => $arg]);

        return $response['value'] ?? null;
    }

    public function evaluateHandle(string $expression, mixed $arg = null): JSHandleInterface
    {
        $response = $this->sendCommand('locator.evaluateHandle', [
            'expression' => self::normalizeForLocator($expression),
            'arg' => $arg,
        ]);

        $handleId = $response['handleId'] ?? null;
        if (!is_string($handleId)) {
            throw new ProtocolErrorException('Invalid locator.evaluateHandle response', 0);
        }

        return new JSHandle($this->transport, $handleId);
    }

    /**
     * @param array<string, mixed>|WaitForFunctionOptions $options
     */
    public function waitForFunction(string $pageFunction, mixed $arg = null, array|WaitForFunctionOptions $options = []): self
    {
        $this->sendCommand('locator.waitForFunction', [
            'pageFunction' => self::normalizeForLocator($pageFunction),
            'arg' => $arg,
            'options' => WaitForFunctionOptions::from($options)->toArray(),
        ]);

        return $this;
    }

    public function page(): PageInterface
    {
        if (null === $this->page) {
            throw new RuntimeException('This locator was not created from a page.');
        }

        return $this->page;
    }

    public function evaluateAll(string $expression, mixed $arg = null): mixed
    {
        $response = $this->sendCommand('locator.evaluateAll', [
            'expression' => self::normalizeForLocator($expression),
            'arg' => $arg,
        ]);

        return $response['value'] ?? null;
    }

    public function highlight(): void
    {
        $this->sendCommand('locator.highlight');
    }

    public function hideHighlight(): void
    {
        $this->sendCommand('locator.hideHighlight');
    }

    /**
     * @param array<string, mixed>|SelectTextOptions $options
     */
    public function selectText(array|SelectTextOptions $options = []): void
    {
        $options = SelectTextOptions::from($options);
        $this->sendCommand('locator.selectText', ['options' => $options->toArray()]);
    }

    /**
     * @param array<string, mixed>|SetCheckedOptions $options
     */
    public function setChecked(bool $checked, array|SetCheckedOptions $options = []): void
    {
        $options = SetCheckedOptions::from($options);
        $this->sendCommand('locator.setChecked', [
            'checked' => $checked,
            'options' => $options->toArray(),
        ]);
    }

    /**
     * @param array<string, mixed>|TapOptions $options
     */
    public function tap(array|TapOptions $options = []): void
    {
        $options = TapOptions::from($options);
        $this->sendCommand('locator.tap', ['options' => $options->toArray()]);
    }

    public function frameLocator(string $selector): FrameLocatorInterface
    {
        $newFrameSelector = $this->selectorChain.' >> '.$selector;

        return new FrameLocator($this->transport, $this->pageId, $newFrameSelector, $this->logger, $this->page);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function sendCommand(string $action, array $params = []): array
    {
        $payload = array_merge($params, [
            'action' => $action,
            'pageId' => $this->pageId,
            'selector' => (string) $this->selectorChain,
        ]);

        if ($this->frameSelector) {
            $payload['frameSelector'] = $this->frameSelector;
        }

        $response = $this->transport->send($payload);

        if (isset($response['error'])) {
            $error = $response['error'];
            $errorMessage = is_string($error) ? $error : 'Unknown locator error';
            $this->logger->error('Locator command failed', [
                'action' => $action,
                'error' => Sanitizer::sanitizeParams($errorMessage),
            ]);

            throw new PlaywrightException($errorMessage);
        }

        return $response;
    }

    private static function normalizeForLocator(string $expression): string
    {
        $trimmed = ltrim($expression);

        if (self::isFunctionLike($trimmed)) {
            return $expression;
        }

        if (self::startsWithReturn($trimmed)) {
            return '(el, arg) => { '.$trimmed.' }';
        }

        return $expression;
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
     * @param array<string, mixed> $options
     */
    private function extractTimeout(array $options, int $default = 30000): int
    {
        $timeout = $options['timeout'] ?? $default;

        return is_int($timeout) && $timeout >= 0 ? $timeout : $default;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function withActionTimeout(array $options, ?int $timeout): array
    {
        if (null !== $timeout) {
            $options['timeout'] = (float) $timeout;
        }

        return $options;
    }

    /**
     * @param callable(int): bool $condition
     */
    private function waitForCondition(callable $condition, int $timeoutMs, string $message): void
    {
        $deadline = $timeoutMs > 0 ? hrtime(true) + ($timeoutMs * 1_000_000) : null;

        while (null === $deadline || hrtime(true) < $deadline) {
            $remainingTimeoutMs = null === $deadline
                ? 0
                : max(1, (int) ceil(($deadline - hrtime(true)) / 1_000_000));
            if ($condition($remainingTimeoutMs)) {
                return;
            }

            $remainingMicroseconds = null === $deadline
                ? 100000
                : (int) ceil(($deadline - hrtime(true)) / 1000);
            if ($remainingMicroseconds > 0) {
                usleep(min(100000, $remainingMicroseconds));
            }
        }

        throw new TimeoutException(sprintf('%s (timeout: %dms)', $message, $timeoutMs));
    }

    private function isEnabledWithTimeout(int $timeoutMs): bool
    {
        $response = $this->sendCommand('locator.isEnabled', ['options' => ['timeout' => (float) $timeoutMs]]);

        return true === $response['value'];
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForAttached(array $options = []): void
    {
        $this->waitFor([...$options, 'state' => 'attached']);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForDetached(array $options = []): void
    {
        $this->waitFor([...$options, 'state' => 'detached']);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForVisible(array $options = []): void
    {
        $this->waitFor([...$options, 'state' => 'visible']);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForHidden(array $options = []): void
    {
        $this->waitFor([...$options, 'state' => 'hidden']);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForEnabled(array $options = []): void
    {
        $timeout = $this->extractTimeout($options);
        $this->waitForCondition(
            fn (int $remainingTimeoutMs) => $this->isEnabledWithTimeout($remainingTimeoutMs),
            $timeout,
            'Element not enabled'
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    public function waitForText(string $text, array $options = []): void
    {
        $timeout = $this->extractTimeout($options);
        $this->waitForCondition(
            fn (int $remainingTimeoutMs) => str_contains($this->textContent(['timeout' => $remainingTimeoutMs]) ?? '', $text),
            $timeout,
            sprintf('Element does not contain text: %s', $text)
        );
    }

    /**
     * @param array<string, mixed>|FilterOptions $options
     */
    public function filter(array|FilterOptions $options = []): self
    {
        $options = FilterOptions::from($options);
        $chain = clone $this->selectorChain;

        if (null !== $options->hasText) {
            $chain->append('internal:has-text='.LiteralSelector::text($options->hasText).'i');
        }

        if (null !== $options->hasNotText) {
            $chain->append('internal:has-not-text='.LiteralSelector::text($options->hasNotText).'i');
        }

        if (null !== $options->has) {
            $chain->append('internal:has='.LiteralSelector::text($options->has->getSelector()));
        }

        if (null !== $options->hasNot) {
            $chain->append('internal:has-not='.LiteralSelector::text($options->hasNot->getSelector()));
        }

        return new self($this->transport, $this->pageId, $chain, $this->frameSelector, $this->logger, [], $this->page);
    }

    public function and(LocatorInterface $locator): self
    {
        $this->assertSameFrame($locator);
        $chain = clone $this->selectorChain;
        $chain->append('internal:and='.LiteralSelector::text($locator->getSelector()));

        return new self($this->transport, $this->pageId, $chain, $this->frameSelector, $this->logger, [], $this->page);
    }

    public function or(LocatorInterface $locator): self
    {
        $this->assertSameFrame($locator);
        $chain = clone $this->selectorChain;
        $chain->append('internal:or='.LiteralSelector::text($locator->getSelector()));

        return new self($this->transport, $this->pageId, $chain, $this->frameSelector, $this->logger, [], $this->page);
    }

    private function assertSameFrame(LocatorInterface $locator): void
    {
        $locator = LocatorDecorator::unwrap($locator);
        if (!$locator instanceof self
            || $locator->transport !== $this->transport
            || $locator->pageId !== $this->pageId
            || $locator->frameSelector !== $this->frameSelector
        ) {
            throw new RuntimeException('Locators must belong to the same frame');
        }
    }

    public function describe(string $description): self
    {
        return $this;
    }

    public function normalize(): self
    {
        $response = $this->sendCommand('locator.normalize');
        $value = $response['value'] ?? null;
        if (!is_string($value)) {
            throw new ProtocolErrorException('Invalid normalize response', 0);
        }

        return new self($this->transport, $this->pageId, $value, $this->frameSelector, $this->logger, [], $this->page);
    }

    public function contentFrame(): FrameLocatorInterface
    {
        return new FrameLocator($this->transport, $this->pageId, $this->selectorChain->toString(), $this->logger, $this->page);
    }
}
