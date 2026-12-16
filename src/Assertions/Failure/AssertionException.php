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

namespace Playwright\Assertions\Failure;

final class AssertionException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly mixed $actual = null,
        public readonly mixed $expected = null,
        ?\Throwable $previous = null,
        public readonly bool $timedOut = false,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
