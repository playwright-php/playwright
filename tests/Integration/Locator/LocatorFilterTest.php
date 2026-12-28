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

namespace Playwright\Tests\Integration\Locator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Exception\RuntimeException;
use Playwright\Locator\Locator;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\RouteServerTestTrait;

#[CoversClass(Locator::class)]
class LocatorFilterTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use RouteServerTestTrait;

    public function setUp(): void
    {
        $this->setUpPlaywright();
        $this->installRouteServer($this->page, [
            '/index.html' => <<<'HTML'
                <div class="items">
                    <div class="item">First item</div>
                    <div class="item active">Second item</div>
                    <div class="item">Third item</div>
                </div>
                <iframe id="test-frame" src="/frame.html"></iframe>
            HTML,
            '/frame.html' => '<h1>Frame Content</h1>',
        ]);
        $this->page->goto($this->routeUrl('/index.html'));
    }

    public function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[Test]
    public function itCombinesLocatorsWithAnd(): void
    {
        $items = $this->page->locator('.item');
        $active = $this->page->locator('.active');

        $combined = $items->and($active);
        $this->assertInstanceOf(Locator::class, $combined);
        $this->assertSame(1, $combined->count());
        $this->assertSame('Second item', $combined->innerText());
        $this->assertSame(3, $items->count());
        $this->assertSame(1, $active->count());
    }

    #[Test]
    public function itCombinesSemanticAndCssLocatorsWithOr(): void
    {
        $semantic = $this->page->getByText('First item', ['exact' => true]);
        $css = $this->page->locator('.active');

        $combined = $semantic->or($css);

        $this->assertSame(['First item', 'Second item'], $combined->allTextContents());
        $this->assertSame(1, $semantic->count());
        $this->assertSame(1, $css->count());
    }

    #[Test]
    public function itRemovesDuplicateMatchesFromTheUnion(): void
    {
        $items = $this->page->locator('.item');
        $active = $this->page->locator('.active');

        $this->assertSame(3, $items->or($active)->count());
    }

    #[Test]
    public function itCombinesLocatorsWithinTheSameFrame(): void
    {
        $frame = $this->page->frameLocator('#test-frame');
        $heading = $frame->getByRole('heading');
        $text = $frame->getByText('Frame Content');

        $this->assertSame(1, $heading->and($text)->count());
        $this->assertSame(1, $heading->or($text)->count());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function incompatibleScopes(): iterable
    {
        foreach (['and', 'or'] as $operation) {
            foreach (['page', 'main-frame', 'sibling-frame'] as $scope) {
                yield $operation.'-'.$scope => [$operation, $scope];
            }
        }
    }

    #[Test]
    #[DataProvider('incompatibleScopes')]
    public function itRejectsLocatorsFromAnotherPageOrFrame(string $operation, string $scope): void
    {
        if ('page' === $scope) {
            $otherPage = $this->context->newPage();
            $left = $this->page->locator('h1');
            $right = $otherPage->locator('h1');
        } else {
            $left = $this->page->frameLocator('#test-frame')->locator('h1');
            $right = 'main-frame' === $scope
                ? $this->page->locator('h1')
                : $this->page->frameLocator('#other-frame')->locator('h1');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Locators must belong to the same frame');
        $left->$operation($right);
    }

    #[Test]
    public function itGetsContentFrame(): void
    {
        $iframe = $this->page->locator('#test-frame');
        $frameLocator = $iframe->contentFrame();

        $heading = $frameLocator->locator('h1');
        $this->assertSame('Frame Content', $heading->textContent());
    }

    #[Test]
    public function itFiltersLocatorsWithOptionsObject(): void
    {
        $items = $this->page->locator('.item');

        // Debug: check if manual selector works
        $manual = $this->page->locator('.item >> :has-text("First")');
        // echo "Manual count: " . $manual->count() . "\n";

        // Filter by text
        $first = $items->filter(new \Playwright\Locator\Options\FilterOptions(hasText: 'First'));
        $this->assertSame(1, $first->count(), 'Filter by hasText failed');
        $this->assertSame('First item', $first->textContent());

        // Filter by not text
        $notFirst = $items->filter(new \Playwright\Locator\Options\FilterOptions(hasNotText: 'First'));
        $this->assertSame(2, $notFirst->count(), 'Filter by hasNotText failed');
    }
}
