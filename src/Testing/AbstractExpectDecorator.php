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

use Playwright\Assertions\Poll;

abstract class AbstractExpectDecorator implements ExpectInterface
{
    use DelegatesExpectations;

    private bool $negated = false;
    protected int $timeout = 5000;
    private ?int $interval = null;

    /** @param \Closure(): ExpectInterface $factory Creates a fresh expectation for each native assertion. */
    public function __construct(private readonly \Closure $factory)
    {
    }

    public function not(): static
    {
        $this->negated = !$this->negated;

        return $this;
    }

    public function withTimeout(int $timeoutMs): static
    {
        if ($timeoutMs < 0) {
            throw new \InvalidArgumentException('Assertion timeout must not be negative.');
        }
        $this->timeout = $timeoutMs;

        return $this;
    }

    public function withPollInterval(int $pollIntervalMs): static
    {
        if ($pollIntervalMs < 1) {
            throw new \InvalidArgumentException('Polling interval must be positive.');
        }
        $this->interval = $pollIntervalMs;

        return $this;
    }

    protected function consumeNegation(): bool
    {
        $negated = $this->negated;
        $this->negated = false;

        return $negated;
    }

    /**
     * @template T
     *
     * @param callable(): T     $observe
     * @param callable(T): bool $matches
     *
     * @return T
     */
    protected function poll(callable $observe, callable $matches): mixed
    {
        return Poll::until($this->timeout, $observe, $matches, $this->interval ?? 10);
    }

    protected function nativeExpectation(): ExpectInterface
    {
        $negated = $this->consumeNegation();
        $expect = ($this->factory)();
        $expect->withTimeout($this->timeout);
        if (null !== $this->interval) {
            $expect->withPollInterval($this->interval);
        }

        return $negated ? $expect->not() : $expect;
    }
}
