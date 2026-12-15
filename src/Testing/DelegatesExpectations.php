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

namespace Playwright\Testing;

use Playwright\Assertions\Options\ToHaveScreenshotOptions;
use Playwright\Regex;

/** @internal */
trait DelegatesExpectations
{
    abstract protected function nativeExpectation(): ExpectInterface;

    private function afterAssertion(): void
    {
    }

    public function toBeAttached(): void
    {
        $this->nativeExpectation()->toBeAttached();
        $this->afterAssertion();
    }

    public function toBeVisible(): void
    {
        $this->nativeExpectation()->toBeVisible();
        $this->afterAssertion();
    }

    public function toBeHidden(): void
    {
        $this->nativeExpectation()->toBeHidden();
        $this->afterAssertion();
    }

    /** @param string|Regex|array<string|Regex> $text */
    public function toHaveText(string|Regex|array $text): void
    {
        $this->nativeExpectation()->toHaveText($text);
        $this->afterAssertion();
    }

    public function toContainText(string $text): void
    {
        $this->nativeExpectation()->toContainText($text);
        $this->afterAssertion();
    }

    public function toHaveExactText(string $text): void
    {
        $this->nativeExpectation()->toHaveExactText($text);
        $this->afterAssertion();
    }

    public function toHaveValue(string $value): void
    {
        $this->nativeExpectation()->toHaveValue($value);
        $this->afterAssertion();
    }

    public function toHaveAttribute(string $name, string $value): void
    {
        $this->nativeExpectation()->toHaveAttribute($name, $value);
        $this->afterAssertion();
    }

    public function toBeChecked(): void
    {
        $this->nativeExpectation()->toBeChecked();
        $this->afterAssertion();
    }

    public function toBeEnabled(): void
    {
        $this->nativeExpectation()->toBeEnabled();
        $this->afterAssertion();
    }

    public function toBeDisabled(): void
    {
        $this->nativeExpectation()->toBeDisabled();
        $this->afterAssertion();
    }

    public function toHaveCSS(string $name, string $value): void
    {
        $this->nativeExpectation()->toHaveCSS($name, $value);
        $this->afterAssertion();
    }

    public function toHaveId(string $id): void
    {
        $this->nativeExpectation()->toHaveId($id);
        $this->afterAssertion();
    }

    /**
     * @param string|string[] $class
     */
    public function toHaveClass(string|array $class): void
    {
        $this->nativeExpectation()->toHaveClass($class);
        $this->afterAssertion();
    }

    public function toBeEmpty(): void
    {
        $this->nativeExpectation()->toBeEmpty();
        $this->afterAssertion();
    }

    public function toHaveCount(int $count): void
    {
        $this->nativeExpectation()->toHaveCount($count);
        $this->afterAssertion();
    }

    public function toBeFocused(): void
    {
        $this->nativeExpectation()->toBeFocused();
        $this->afterAssertion();
    }

    public function toHaveFocus(): void
    {
        $this->nativeExpectation()->toHaveFocus();
        $this->afterAssertion();
    }

    public function toHaveTitle(string $title): void
    {
        $this->nativeExpectation()->toHaveTitle($title);
        $this->afterAssertion();
    }

    public function toHaveURL(string|\Stringable|Regex $url): void
    {
        $this->nativeExpectation()->toHaveURL($url);
        $this->afterAssertion();
    }

    public function toHaveScreenshot(string $name, ?ToHaveScreenshotOptions $options = null): void
    {
        $this->nativeExpectation()->toHaveScreenshot($name, $options);
        $this->afterAssertion();
    }
}
