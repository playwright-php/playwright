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

/**
 * Decorator for Expect that automatically increments PHPUnit assertion count when available.
 * This allows the Expect class to work independently (without PHPUnit) while still
 * counting assertions properly when used within PHPUnit tests.
 */
final class ExpectDecorator implements ExpectInterface
{
    use DelegatesExpectations;

    public function __construct(
        private readonly ExpectInterface $expect,
        private readonly ?object $testCase = null,
    ) {
    }

    protected function nativeExpectation(): ExpectInterface
    {
        return $this->expect;
    }

    public function not(): self
    {
        $this->expect->not();

        return $this;
    }

    public function withTimeout(int $timeoutMs): self
    {
        $this->expect->withTimeout($timeoutMs);

        return $this;
    }

    public function withPollInterval(int $pollIntervalMs): self
    {
        $this->expect->withPollInterval($pollIntervalMs);

        return $this;
    }

    private function afterAssertion(): void
    {
        if (null !== $this->testCase && method_exists($this->testCase, 'addToAssertionCount')) {
            $this->testCase->addToAssertionCount(1);
        }
    }
}
