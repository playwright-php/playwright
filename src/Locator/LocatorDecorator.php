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
use Playwright\Regex;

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

    public function click(array|ClickOptions $options = []): void
    {
        $this->element->click($options);
    }

    public function fill(string $value, array|FillOptions $options = []): void
    {
        $this->element->fill($value, $options);
    }

    public function type(string $value, array|TypeOptions $options = []): void
    {
        $this->element->type($value, $options);
    }

    public function pressSequentially(string $text, array|TypeOptions $options = []): void
    {
        $this->element->pressSequentially($text, $options);
    }

    public function press(string $key, array|PressOptions $options = []): void
    {
        $this->element->press($key, $options);
    }

    public function check(array|CheckOptions $options = []): void
    {
        $this->element->check($options);
    }

    public function uncheck(array|UncheckOptions $options = []): void
    {
        $this->element->uncheck($options);
    }

    public function hover(array|HoverOptions $options = []): void
    {
        $this->element->hover($options);
    }

    public function dragTo(LocatorInterface $target, array|DragToOptions $options = []): void
    {
        $this->element->dragTo($target, $options);
    }

    public function drop(array|DropPayload $payload, array|DropOptions $options = []): void
    {
        $this->element->drop($payload, $options);
    }

    public function dblclick(array|DblClickOptions $options = []): void
    {
        $this->element->dblclick($options);
    }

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

    public function ariaSnapshot(array|AriaSnapshotOptions $options = []): string
    {
        return $this->element->ariaSnapshot($options);
    }

    public function boundingBox(array|BoundingBoxOptions $options = []): ?array
    {
        return $this->element->boundingBox($options);
    }

    public function dispatchEvent(string $type, mixed $eventInit = [], array|DispatchEventOptions $options = []): void
    {
        $this->element->dispatchEvent($type, $eventInit, $options);
    }

    public function scrollIntoViewIfNeeded(array|ScrollIntoViewIfNeededOptions $options = []): void
    {
        $this->element->scrollIntoViewIfNeeded($options);
    }

    public function screenshot(?string $path = null, array|LocatorScreenshotOptions $options = []): ?string
    {
        return $this->element->screenshot($path, $options);
    }

    public function allInnerTexts(): array
    {
        return $this->element->allInnerTexts();
    }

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

    public function getByAltText(string|Regex $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByAltText($text, $options);
    }

    public function getByLabel(string|Regex $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByLabel($text, $options);
    }

    public function getByPlaceholder(string|Regex $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByPlaceholder($text, $options);
    }

    public function getByRole(string $role, array|GetByRoleOptions $options = []): LocatorInterface
    {
        return $this->element->getByRole($role, $options);
    }

    public function getByTestId(string $testId): LocatorInterface
    {
        return $this->element->getByTestId($testId);
    }

    public function getByText(string|Regex $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByText($text, $options);
    }

    public function getByTitle(string|Regex $text, array|GetByOptions $options = []): LocatorInterface
    {
        return $this->element->getByTitle($text, $options);
    }

    public function waitFor(array|WaitForOptions $options = []): void
    {
        $this->element->waitFor($options);
    }

    public function selectOption(string|array $values, array|SelectOptionOptions $options = []): array
    {
        return $this->element->selectOption($values, $options);
    }

    public function setInputFiles(string|array $files, array|SetInputFilesOptions $options = []): void
    {
        $this->element->setInputFiles($files, $options);
    }

    public function textContent(array|TextContentOptions $options = []): ?string
    {
        return $this->element->textContent($options);
    }

    public function getAttribute(string $name, array|GetAttributeOptions $options = []): ?string
    {
        return $this->element->getAttribute($name, $options);
    }

    public function count(): int
    {
        return $this->element->count();
    }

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

    public function evaluateHandle(string $expression, mixed $arg = null): JSHandleInterface
    {
        return $this->element->evaluateHandle($expression, $arg);
    }

    public function waitForFunction(string $pageFunction, mixed $arg = null, array|WaitForFunctionOptions $options = []): LocatorInterface
    {
        return $this->element->waitForFunction($pageFunction, $arg, $options);
    }

    public function page(): PageInterface
    {
        return $this->element->page();
    }

    public function evaluateAll(string $expression, mixed $arg = null): mixed
    {
        return $this->element->evaluateAll($expression, $arg);
    }

    public function highlight(): void
    {
        $this->element->highlight();
    }

    public function hideHighlight(): void
    {
        $this->element->hideHighlight();
    }

    public function selectText(array|SelectTextOptions $options = []): void
    {
        $this->element->selectText($options);
    }

    public function setChecked(bool $checked, array|SetCheckedOptions $options = []): void
    {
        $this->element->setChecked($checked, $options);
    }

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

    public function normalize(): LocatorInterface
    {
        return $this->element->normalize();
    }

    public function contentFrame(): FrameLocatorInterface
    {
        return $this->element->contentFrame();
    }
}
