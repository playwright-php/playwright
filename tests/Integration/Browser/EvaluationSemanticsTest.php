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

namespace Playwright\Tests\Integration\Browser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\Page;
use Playwright\Page\PageInterface;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\EvaluationSemanticsTrait;

#[CoversClass(Page::class)]
#[CoversClass(Locator::class)]
final class EvaluationSemanticsTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use EvaluationSemanticsTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
        $this->page->setContent('<button>Target</button>');
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    protected function target(string $scope): PageInterface|LocatorInterface
    {
        return 'page' === $scope ? $this->page : $this->page->locator('button');
    }

    /** @return iterable<string, array{string}> */
    public static function scopes(): iterable
    {
        yield 'page' => ['page'];
        yield 'locator' => ['locator'];
    }
}
