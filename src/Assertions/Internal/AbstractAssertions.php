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

namespace Playwright\Assertions\Internal;

use Playwright\Assertions\AssertionOptions;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Regex;
use Playwright\Tracing\TracingInterface;

abstract class AbstractAssertions
{
    private bool $negated = false;
    private int $timeoutMs = Waiter::DEFAULT_TIMEOUT_MS;
    private int $pollIntervalMs = 50;

    public function __construct(private readonly ?TracingInterface $tracing = null)
    {
    }

    /** @return array{string, string} Source and flags for JavaScript's RegExp constructor. */
    protected static function regexParts(Regex $regex): array
    {
        $end = strrpos($regex->pattern, '/');
        \assert(false !== $end);

        return [substr($regex->pattern, 1, $end - 1), substr($regex->pattern, $end + 1)];
    }

    protected function negate(): void
    {
        $this->negated = !$this->negated;
    }

    protected function isNegated(): bool
    {
        return $this->negated;
    }

    protected function setTimeout(int $timeoutMs): void
    {
        $this->timeoutMs = $timeoutMs;
    }

    protected function setPollInterval(int $pollIntervalMs): void
    {
        $this->pollIntervalMs = $pollIntervalMs;
    }

    /**
     * @param callable(): bool       $condition
     * @param callable(): mixed|null $actualProvider
     */
    protected function assertCondition(
        callable $condition,
        string $matcher,
        ?AssertionOptions $options,
        string $message,
        string $negatedMessage,
        mixed $expected = null,
        ?callable $actualProvider = null,
    ): void {
        $negated = $this->negated;
        $this->negated = false;

        if (null !== $this->tracing) {
            $this->tracing->group(sprintf('expect(%s).%s%s', $this->subjectName(), $negated ? 'not.' : '', $matcher));
        }

        try {
            $this->runAssertion($condition, !$negated, $options, $negated ? $negatedMessage : $message, $expected, $actualProvider);
        } finally {
            if (null !== $this->tracing) {
                $this->tracing->groupEnd();
            }
        }
    }

    /**
     * Runs a matcher that brings its own waiting, such as a screenshot
     * comparison, inside the same tracing group as polled matchers.
     *
     * @param callable(int): void $assertion receives the timeout in milliseconds
     */
    protected function assertWithoutPolling(string $matcher, ?int $timeoutMs, callable $assertion): void
    {
        if ($this->negated) {
            $this->negated = false;

            throw new \LogicException(sprintf('%s() cannot be negated.', $matcher));
        }

        $this->assertWithNativeWait($matcher, $timeoutMs, static fn (int $timeout) => $assertion($timeout));
    }

    /** @param callable(int, bool): void $assertion Receives the timeout in milliseconds and the negation flag. */
    protected function assertWithNativeWait(string $matcher, ?int $timeoutMs, callable $assertion): void
    {
        $negated = $this->negated;
        $this->negated = false;
        if (null !== $this->tracing) {
            $this->tracing->group(sprintf('expect(%s).%s%s', $this->subjectName(), $negated ? 'not.' : '', $matcher));
        }

        try {
            $assertion($timeoutMs ?? $this->timeoutMs, $negated);
        } finally {
            if (null !== $this->tracing) {
                $this->tracing->groupEnd();
            }
        }
    }

    abstract protected function subjectName(): string;

    /**
     * @param callable(): bool       $condition
     * @param callable(): mixed|null $actualProvider
     */
    private function runAssertion(
        callable $condition,
        bool $expectedResult,
        ?AssertionOptions $options,
        string $message,
        mixed $expected,
        ?callable $actualProvider,
    ): void {
        $timeoutMs = null === $options || null === $options->timeoutMs ? $this->timeoutMs : $options->timeoutMs;
        $pollIntervalMs = null === $options || null === $options->intervalMs ? $this->pollIntervalMs : $options->intervalMs;
        $deadline = hrtime(true) + ($timeoutMs * 1_000_000);

        $message = null === $options || null === $options->message ? $message : $options->message;

        do {
            try {
                if ($condition() === $expectedResult) {
                    return;
                }
            } catch (\Throwable $error) {
                // Waiting cannot make a locator that resolves to several
                // elements resolve to one: fail now, as Playwright does.
                if (str_contains($error->getMessage(), 'strict mode violation')) {
                    throw new AssertionException(self::describe($message, $error), expected: $expected, previous: $error);
                }
            }

            if (hrtime(true) < $deadline) {
                usleep($pollIntervalMs * 1000);
            }
        } while (hrtime(true) < $deadline);

        $actual = null;
        $received = false;
        if (null !== $actualProvider) {
            try {
                $actual = $actualProvider();
                $received = true;
            } catch (\Throwable) {
            }
        }

        throw self::failure($message, $actual, $expected, !$expectedResult, $received);
    }

    /**
     * Shows the expected and received values below the message, as Playwright does.
     * A null $expected means the matcher has no value to show.
     *
     * @param bool $received whether $actual was read, so null can be shown as received
     */
    protected static function failure(string $message, mixed $actual, mixed $expected, bool $negated, bool $received = true): AssertionException
    {
        $lines = [$message];
        if (null !== $expected) {
            $lines[] = 'Expected: '.($negated ? 'not ' : '').self::formatValue($expected);
        }
        if ($received) {
            $lines[] = 'Received: '.self::formatValue($actual);
        }

        return new AssertionException(implode("\n", $lines), $actual, $expected);
    }

    private static function formatValue(mixed $value): string
    {
        return match (true) {
            is_string($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
            $value instanceof Regex => $value->pattern,
            is_array($value) && array_is_list($value) => '['.implode(', ', array_map(self::formatValue(...), $value)).']',
            is_scalar($value) => var_export($value, true),
            default => get_debug_type($value),
        };
    }

    /**
     * Appends Playwright's error to the failure message, without the terminal
     * colors Playwright puts in its call log.
     */
    protected static function describe(string $message, \Throwable $error): string
    {
        $detail = trim((string) preg_replace('/\e\[[0-9;]*m/', '', $error->getMessage()));

        return '' === $detail ? $message : $message."\n".$detail;
    }
}
