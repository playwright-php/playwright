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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Playwright\Regex;
use Playwright\Testing\PlaywrightTestCaseTrait;

#[CoversClass(\Playwright\Page\Page::class)]
#[CoversClass(\Playwright\Locator\Locator::class)]
#[CoversClass(\Playwright\Locator\TextSelectorBuilder::class)]
#[CoversClass(\Playwright\Frame\Frame::class)]
#[CoversClass(\Playwright\Frame\FrameLocator::class)]
final class LiteralSelectorBoundaryTest extends TestCase
{
    use PlaywrightTestCaseTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[DataProvider('literalValues')]
    public function testLiteralLocatorsAndFiltersKeepTheirScope(string $value): void
    {
        $escaped = htmlspecialchars($value, ENT_QUOTES);
        $markup = '<section><img alt="'.$escaped.'"><input placeholder="'.$escaped.'"><p data-testid="'.$escaped.'" title="'.$escaped.'">'.$escaped.'</p></section><p id="unrelated">outside</p>';
        $this->page->setContent($markup.'<iframe id="literal" name="literal" srcdoc="'.htmlspecialchars($markup, ENT_QUOTES).'"></iframe>');
        $frame = $this->page->frame(['name' => 'literal']);
        $this->assertNotNull($frame);
        $scopes = [$this->page, $this->page->locator('section'), $frame, $this->page->frameLocator('#literal')];

        foreach ($scopes as $scope) {
            $this->assertSame(1, $scope->getByTestId($value)->count());
            $this->assertSame(1, $scope->getByAltText($value)->count());
            $this->assertSame(1, $scope->getByPlaceholder($value)->count());
            $this->assertSame(1, $scope->getByTitle($value)->count());
            $this->assertSame(1, $scope->getByText($value)->count());
        }

        $this->assertSame(1, $this->page->getByText($value, ['exact' => true])->count());
        $this->assertSame(1, $this->page->locator('section p')->filter(['hasText' => $value])->count());
        $this->assertSame(0, $this->page->locator('section p')->filter(['hasNotText' => $value])->count());
        $this->assertSame(0, $this->page->locator('section p')->filter(['hasText' => '"), #unrelated, :has-text("missing'])->count());
    }

    public function testScopedGetByTextMatchesDescendantText(): void
    {
        $this->page->setContent('<section><button>Hello <b>world</b></button><p>Foo <i>bar</i></p></section>');

        $this->assertSame(1, $this->page->locator('section')->getByText('Hello')->count());
        $this->assertSame(1, $this->page->locator('section')->getByText('Foo bar')->count());
        $this->assertSame(1, $this->page->mainFrame()->getByText('Hello')->count());
    }

    #[DataProvider('semanticSearchScopes')]
    public function testSemanticSearchUsesTheSameTextMatchingInEveryScope(string $scopeName, string $method, string $partial, string $full): void
    {
        $markup = '<section><p>Customer name</p><label for="email">Client email</label><input id="email"><img alt="Profile photo"><input placeholder="Enter customer"><button title="Open details">Open</button></section>';
        $this->page->setContent($markup.'<iframe name="semantic" srcdoc="'.htmlspecialchars($markup, ENT_QUOTES).'"></iframe>');
        $scope = match ($scopeName) {
            'page' => $this->page,
            'locator' => $this->page->locator('section'),
            'frame' => $this->page->frame(['name' => 'semantic']),
            'frame locator' => $this->page->frameLocator('iframe[name="semantic"]'),
        };
        $this->assertNotNull($scope);
        $this->assertSame(1, $scope->{$method}($partial)->count());
        $this->assertSame(0, $scope->{$method}($partial, ['exact' => true])->count());
        $this->assertSame(1, $scope->{$method}($full, ['exact' => true])->count());
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function semanticSearchScopes(): iterable
    {
        $queries = [
            'getByText' => ['customer name', 'Customer name'],
            'getByLabel' => ['client', 'Client email'],
            'getByAltText' => ['profile', 'Profile photo'],
            'getByPlaceholder' => ['customer', 'Enter customer'],
            'getByTitle' => ['details', 'Open details'],
        ];
        foreach (['page', 'locator', 'frame', 'frame locator'] as $scope) {
            foreach ($queries as $method => [$partial, $full]) {
                yield $scope.' '.$method => [$scope, $method, $partial, $full];
            }
        }
    }

    #[DataProvider('whitespaceModes')]
    public function testStringTextAndLabelSearchNormalizeWhitespace(bool $exact): void
    {
        $markup = '<section><button>Save    changes</button><label for="email">Customer    email</label><input id="email"></section>';
        $this->page->setContent($markup.'<iframe name="spaces" srcdoc="'.htmlspecialchars($markup, ENT_QUOTES).'"></iframe>');
        $frame = $this->page->frame(['name' => 'spaces']);
        $this->assertNotNull($frame);

        foreach ([$this->page, $this->page->locator('section'), $frame, $this->page->frameLocator('iframe')] as $scope) {
            $this->assertSame(1, $scope->getByText('Save changes', ['exact' => $exact])->count());
            $this->assertSame(1, $scope->getByLabel('Customer email', ['exact' => $exact])->count());
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function whitespaceModes(): iterable
    {
        yield 'partial' => [false];
        yield 'exact' => [true];
    }

    public function testExistingPageRegexSupportRemainsAvailable(): void
    {
        $this->page->setContent('<p>Customer name</p><label for="email">Client email</label><input id="email"><img alt="Profile photo">');

        $this->assertSame(1, $this->page->getByText(new Regex('/customer/i'))->count());
        $this->assertSame(1, $this->page->getByLabel(new Regex('/client/i'))->count());
        $this->assertSame(1, $this->page->getByAltText(new Regex('/profile/i'))->count());
    }

    public function testFilterAppliesToRoleLocators(): void
    {
        $this->page->setContent('<button>Save</button><button>Cancel</button><div><button>Save</button></div>');

        $this->assertSame(2, $this->page->getByRole('button')->filter(['hasText' => 'Save'])->count());
    }

    public function testFilterAppliesToEveryMemberOfASelectorList(): void
    {
        $this->page->setContent('<h1>title</h1><p>para</p>');

        $this->assertSame(1, $this->page->locator('h1, p')->filter(['hasText' => 'para'])->count());
    }

    public function testFilterAcceptsNonCssHasLocators(): void
    {
        $this->page->setContent('<div><button>Save</button></div><div><span>text</span></div>');

        $this->assertSame(1, $this->page->locator('div')->filter(['has' => $this->page->getByRole('button')])->count());
        $this->assertSame(1, $this->page->locator('div')->filter(['hasNot' => $this->page->getByRole('button')])->count());
    }

    /** @return iterable<string, array{string}> */
    public static function literalValues(): iterable
    {
        yield 'selector list' => ['"), #unrelated, :has-text("'];
        yield 'whitespace and escapes' => ["quoted\\ value\n >> café"];
    }
}
