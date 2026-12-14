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

namespace Playwright\Assertions;

final class Poll
{
    /**
     * Return the first matching observation or the last sample at timeout.
     * Exceptions from the runtime or an ambiguous locator propagate immediately.
     *
     * @template T
     *
     * @param callable(): T     $observe
     * @param callable(T): bool $matches
     *
     * @return T
     */
    public static function until(int $timeout, callable $observe, callable $matches, int $interval = 10): mixed
    {
        if ($timeout < 0) {
            throw new \InvalidArgumentException('Assertion timeout must not be negative.');
        }

        if ($interval < 1) {
            throw new \InvalidArgumentException('Polling interval must be positive.');
        }

        $deadline = hrtime(true) + $timeout * 1_000_000;
        while (true) {
            $last = $observe();
            $remaining = $deadline - hrtime(true);
            if ($matches($last) || $remaining <= 0) {
                return $last;
            }

            usleep((int) min($interval * 1000, ceil($remaining / 1000)));
        }
    }
}
