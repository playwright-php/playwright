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

use Playwright\Frame\FrameLocatorInterface;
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

/**
 * A locator with domain-specific operations. Derived locators keep their native type.
 */
abstract class LocatorDecorator implements LocatorInterface
{
    public function __construct(protected readonly LocatorInterface $element)
    {
    }

    /**
     * @internal for operations that need the underlying Playwright locator
     */
    public static function unwrap(LocatorInterface $locator): LocatorInterface
    {
        while ($locator instanceof self) {
            $locator = $locator->element;
        }

        return $locator;
    }

    /**
     * @param array<string, mixed>|ClickOptions $options
     */
    public function click(array|ClickOptions $options = []): void
    {
        $this->element->click($options);
    }

    /**
     * @param array<string, mixed>|FillOptions $options
     */
    public function fill(string $value, array|FillOptions $options = []): void
    {
        $this->element->fill($value, $options);
    }

    /**
     * @param array<string, mixed>|TypeOptions $options
     */
    public function type(string $value, array|TypeOptions $options = []): void
    {
        $this->element->type($value, $options);
    }

    /**
     * Press keys sequentially to type the provided text.
     *
     * @param array<string, mixed>|TypeOptions $options
     */
    public function pressSequentially(string $text, array|TypeOptions $options = []): void
    {
        $this->element->pressSequentially($text, $options);
    }

    /**
     * @param array<string, mixed>|PressOptions $options
     */
    public function press(string $key, array|PressOptions $options = []): void
    {
        $this->element->press($key, $options);
    }

    /**
     * @param array<string, mixed>|CheckOptions $options
     */
    public function check(array|CheckOptions $options = []): void
    {
        $this->element->check($options);
    }

    /**
     * @param array<string, mixed>|UncheckOptions $options
     */
    public function uncheck(array|UncheckOptions $options = []): void
    {
        $this->element->uncheck($options);
    }

    /**
     * @param array<string, mixed>|HoverOptions $options
     */
    public function hover(array|HoverOptions $options = []): void
    {
        $this->element->hover($options);
    }

    /**
     * Drag this element to target element.
     *
     * @param array<string, mixed>|DragToOptions $options
     */
    public function dragTo(LocatorInterface $target, array|DragToOptions $options = []): void
    {
        $this->element->dragTo($target, $options);
    }

    /**
     * Drop files or clipboard-like data onto this element, as an external application would.
     *
     * The target must accept the drop by calling preventDefault() in its dragover
     * handler, otherwise the drop is rejected and this method throws.
     *
     * @param array<string, mixed>|DropPayload $payload
     * @param array<string, mixed>|DropOptions $options
     */
    public function drop(array|DropPayload $payload, array|DropOptions $options = []): void
    {
        $this->element->drop($payload, $options);
    }

    /**
     * @param array<string, mixed>|DblClickOptions $options
     */
    public function dblclick(array|DblClickOptions $options = []): void
    {
        $this->element->dblclick($options);
    }

    /**
     * @param array<string, mixed>|ClearOptions $options
     */
    public function clear(array|ClearOptions $options = []): void
    {
        $this->element->clear($options);
    }

    public function focus(): void
    {
        $this->element->focus();
    }

    public function blur(): void
    {
        $this->element->blur();
    }

    /**
     * @param array<string, mixed>|AriaSnapshotOptions $options
     */
    public function ariaSnapshot(array|AriaSnapshotOptions $options = []): string
    {
        return $this->element->ariaSnapshot($options);
    }

    /**
     * @param array<string, mixed>|BoundingBoxOptions $options
     *
     * @return array{x: float|int, y: float|int, width: float|int, height: float|int}|null
     */
    public function boundingBox(array|BoundingBoxOptions $options = []): ?array
    {
        return $this->element->boundingBox($options);
    }

    /**
     * @param array<string, mixed>|DispatchEventOptions $options
     */
    public function dispatchEvent(string $type, mixed $eventInit = [], array|DispatchEventOptions $options = []): void
    {
        $this->element->dispatchEvent($type, $eventInit, $options);
    }

    /**
     * @param array<string, mixed>|ScrollIntoViewIfNeededOptions $options
     */
    public function scrollIntoViewIfNeeded(array|ScrollIntoViewIfNeededOptions $options = []): void
    {
        $this->element->scrollIntoViewIfNeeded($options);
    }

    /**
     * @param array<string, mixed>|LocatorScreenshotOptions $options
     */
    public function screenshot(?string $path = null, array|LocatorScreenshotOptions $options = []): ?string
    {
        return $this->element->screenshot($path, $options);
    }

    /**
     * @return array<string>
     */
    public function allInnerTexts(): array
    {
        return $this->element->allInnerTexts();
    }

    /**
     * @return array<string>
     */
    public function allTextContents(): array
    {
        return $this->element->allTextContents();
    }

    public function innerHTML(): string
    {
        return $this->element->innerHTML();
    }

    public function innerText(): string
    {
        return $this->element->innerText();
    }

    public function inputValue(): string
    {
        return $this->element->inputValue();
    }

    public function isAttached(): bool
    {
        return $this->element->isAttached();
    }

    public function isChecked(): bool
    {
        return $this->element->isChecked();
    }

    public function isDisabled(): bool
    {
        return $this->element->isDisabled();
    }

    public function isEditable(): bool
    {
        return $this->element->isEditable();
    }

    public function isEmpty(): bool
    {
        return $this->element->isEmpty();
    }

    public function isEnabled(): bool
    {
        return $this->element->isEnabled();
    }

    public function isHidden(): bool
    {
        return $this->element->isHidden();
    }

    public function isVisible(): bool
    {
        return $this->element->isVisible();
    }

    public function locator(string $selector): LocatorInterface
    {
        return $this->element->locator($selector);
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByAltText(string $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByAltText($text, $options);
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByLabel(string $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByLabel($text, $options);
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByPlaceholder(string $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByPlaceholder($text, $options);
    }

    /**
     * @param array<string, mixed>|GetByRoleOptions $options
     */
    public function getByRole(string $role, array|GetByRoleOptions $options = []): LocatorInterface
    {
        return $this->element->getByRole($role, $options);
    }

    public function getByTestId(string $testId): LocatorInterface
    {
        return $this->element->getByTestId($testId);
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByText(string $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByText($text, $options);
    }

    /**
     * @param array<string, mixed>|GetByOptions $options
     */
    public function getByTitle(string $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByTitle($text, $options);
    }

    /**
     * @param array<string, mixed>|WaitForOptions $options
     */
    public function waitFor(array|WaitForOptions $options = []): void
    {
        $this->element->waitFor($options);
    }

    /**
     * @param string|array<string>                     $values
     * @param array<string, mixed>|SelectOptionOptions $options
     *
     * @return array<string>
     */
    public function selectOption(string|array $values, array|SelectOptionOptions $options = []): array
    {
        return $this->element->selectOption($values, $options);
    }

    /**
     * @param string|array<string>                      $files
     * @param array<string, mixed>|SetInputFilesOptions $options
     */
    public function setInputFiles(string|array $files, array|SetInputFilesOptions $options = []): void
    {
        $this->element->setInputFiles($files, $options);
    }

    /**
     * @param array<string, mixed>|TextContentOptions $options
     */
    public function textContent(array|TextContentOptions $options = []): ?string
    {
        return $this->element->textContent($options);
    }

    /**
     * @param array<string, mixed>|GetAttributeOptions $options
     */
    public function getAttribute(string $name, array|GetAttributeOptions $options = []): ?string
    {
        return $this->element->getAttribute($name, $options);
    }

    public function count(): int
    {
        return $this->element->count();
    }

    /**
     * @return array<LocatorInterface>
     */
    public function all(): array
    {
        return $this->element->all();
    }

    public function first(): LocatorInterface
    {
        return $this->element->first();
    }

    public function last(): LocatorInterface
    {
        return $this->element->last();
    }

    public function nth(int $index): LocatorInterface
    {
        return $this->element->nth($index);
    }

    public function evaluate(string $expression, mixed $arg = null): mixed
    {
        return $this->element->evaluate($expression, $arg);
    }

    /**
     * Returns a handle to the result instead of a serialized copy, so a DOM node
     * or a live object survives the round trip.
     *
     * Strict: the selector has to resolve to exactly one element. Dispose the
     * handle once done with it, otherwise it pins its target until the page closes.
     */
    public function evaluateHandle(string $expression, mixed $arg = null): JSHandleInterface
    {
        return $this->element->evaluateHandle($expression, $arg);
    }

    /**
     * Re-runs the expression, with the matched element as its first argument,
     * until it returns a truthy value.
     *
     * @param array<string, mixed>|WaitForFunctionOptions $options
     */
    public function waitForFunction(string $pageFunction, mixed $arg = null, array|WaitForFunctionOptions $options = []): LocatorInterface
    {
        return $this->element->waitForFunction($pageFunction, $arg, $options);
    }

    /**
     * The page this locator resolves against.
     *
     * @throws \Playwright\Exception\RuntimeException if the locator was built
     *                                                without a page, which only
     *                                                happens when constructed by hand
     */
    public function page(): PageInterface
    {
        return $this->element->page();
    }

    /**
     * Runs the expression once over every matching element, passing them as an array.
     *
     * Unlike evaluate(), which targets the first match, and it does not wait for
     * elements to appear: an empty match evaluates against an empty array.
     */
    public function evaluateAll(string $expression, mixed $arg = null): mixed
    {
        return $this->element->evaluateAll($expression, $arg);
    }

    /**
     * Paints a highlight over the matching elements until the next action.
     *
     * A debugging aid, visible in headed mode only; it changes nothing in the page.
     */
    public function highlight(): void
    {
        $this->element->highlight();
    }

    /**
     * Removes the highlight painted by highlight().
     */
    public function hideHighlight(): void
    {
        $this->element->hideHighlight();
    }

    /**
     * @param array<string, mixed>|SelectTextOptions $options
     */
    public function selectText(array|SelectTextOptions $options = []): void
    {
        $this->element->selectText($options);
    }

    /**
     * @param array<string, mixed>|SetCheckedOptions $options
     */
    public function setChecked(bool $checked, array|SetCheckedOptions $options = []): void
    {
        $this->element->setChecked($checked, $options);
    }

    /**
     * @param array<string, mixed>|TapOptions $options
     */
    public function tap(array|TapOptions $options = []): void
    {
        $this->element->tap($options);
    }

    public function frameLocator(string $selector): FrameLocatorInterface
    {
        return $this->element->frameLocator($selector);
    }

    public function getSelector(): string
    {
        return $this->element->getSelector();
    }

    /**
     * @param array<string, mixed>|FilterOptions $options
     */
    public function filter(array|FilterOptions $options = []): LocatorInterface
    {
        return $this->element->filter($options);
    }

    public function and(LocatorInterface $locator): LocatorInterface
    {
        return $this->element->and($locator);
    }

    public function or(LocatorInterface $locator): LocatorInterface
    {
        return $this->element->or($locator);
    }

    public function describe(string $description): LocatorInterface
    {
        return $this->element->describe($description);
    }

    /**
     * Resolves the current match into a locator built from test ids and aria roles.
     *
     * Turns an implementation-detail selector into a user-facing one, so it needs a
     * live match and hits the browser.
     */
    public function normalize(): LocatorInterface
    {
        return $this->element->normalize();
    }

    public function contentFrame(): FrameLocatorInterface
    {
        return $this->element->contentFrame();
    }
}
