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

namespace Playwright\Tests\Functional\Locator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Assertions\Expect;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Assertions\LocatorAssertions;
use Playwright\Locator\Locator;
use Playwright\Tests\Functional\FunctionalTestCase;

#[CoversClass(Locator::class)]
#[CoversClass(LocatorAssertions::class)]
final class LocatorTextsAndEmptyTest extends FunctionalTestCase
{
    private const LIST = '<ul><li>a</li><li style="text-transform:uppercase">b</li><li> c </li></ul>';

    public function testAllTextContentsReturnsTheTextOfEveryMatch(): void
    {
        $this->page->setContent(self::LIST);

        $this->assertSame(['a', 'b', ' c '], $this->page->locator('li')->allTextContents());
    }

    public function testAllInnerTextsReturnsTheRenderedTextOfEveryMatch(): void
    {
        $this->page->setContent(self::LIST);

        $this->assertSame(['a', 'B', 'c'], $this->page->locator('li')->allInnerTexts());
    }

    public function testAllTextContentsReturnsAnEmptyListWithoutMatch(): void
    {
        $this->page->setContent(self::LIST);

        $this->assertSame([], $this->page->locator('p')->allTextContents());
        $this->assertSame([], $this->page->locator('p')->allInnerTexts());
    }

    public function testToHaveTextAcceptsAList(): void
    {
        $this->page->setContent('<ul><li>a</li><li>b</li></ul>');

        Expect::locator($this->page->locator('li'))->withTimeout(1000)->toHaveText(['a', 'b']);

        $this->addToAssertionCount(1);
    }

    public function testMissingElementIsNotEmpty(): void
    {
        $this->page->setDefaultTimeout(2000);
        $locator = $this->page->locator('#missing');
        $started = hrtime(true);
        $this->assertFalse($locator->isEmpty());
        $missing = Expect::locator($locator)->withTimeout(100);
        $missing->not()->toBeEmpty();
        $this->assertLessThan(1000, (hrtime(true) - $started) / 1_000_000);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('Expected locator to be empty.');
        $missing->toBeEmpty();
    }

    public function testEmptinessRequiresASingleMatch(): void
    {
        $this->page->setContent('<p></p><p>Save</p>');

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('resolved to 2 elements');
        Expect::locator($this->page->locator('p'))->not()->toBeEmpty();
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideEmptiness(): iterable
    {
        yield 'empty input' => ['<input id="target">', true];
        yield 'filled input' => ['<input id="target" value="x">', false];
        yield 'whitespace input' => ['<input id="target" value=" ">', false];
        yield 'empty textarea' => ['<textarea id="target"></textarea>', true];
        yield 'filled textarea' => ['<textarea id="target">x</textarea>', false];
        yield 'element without text' => ['<div id="target"></div>', true];
        yield 'element with text' => ['<div id="target">x</div>', false];
        yield 'element with whitespace only' => ["<div id=\"target\"> \n\t </div>", true];
        yield 'element with an empty child' => ['<div id="target"><span></span></div>', true];
        yield 'button with text and no value' => ['<button id="target">Save</button>', false];
    }

    /**
     * Same results as expect(locator).toBeEmpty() in Playwright JS.
     */
    #[DataProvider('provideEmptiness')]
    public function testIsEmpty(string $html, bool $expected): void
    {
        $this->page->setContent($html);

        $target = $this->page->locator('#target');
        $this->assertSame($expected, $target->isEmpty());

        $assertion = Expect::locator($target)->withTimeout(500);
        ($expected ? $assertion : $assertion->not())->toBeEmpty();
    }
}
