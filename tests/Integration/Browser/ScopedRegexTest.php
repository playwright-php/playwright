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
use Playwright\Frame\Frame;
use Playwright\Frame\FrameLocator;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorDecorator;
use Playwright\Locator\TextSelectorBuilder;
use Playwright\Regex;
use Playwright\Testing\PlaywrightTestCaseTrait;

#[CoversClass(Locator::class)]
#[CoversClass(LocatorDecorator::class)]
#[CoversClass(Frame::class)]
#[CoversClass(FrameLocator::class)]
#[CoversClass(TextSelectorBuilder::class)]
final class ScopedRegexTest extends TestCase
{
    use PlaywrightTestCaseTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
        $markup = '<section><p>Customer    name</p><label for="email">Client email</label><input id="email"><img alt="Profile photo"><input placeholder="Enter customer"><button title="Open details">Open</button></section>';
        $this->page->setContent($markup.'<p>Customer    name</p><iframe name="regex" srcdoc="'.htmlspecialchars($markup, ENT_QUOTES).'"></iframe>');
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    private function scope(string $name): object
    {
        $scope = match ($name) {
            'locator' => $this->page->locator('section'),
            'decorator' => new class($this->page->locator('section')) extends LocatorDecorator {},
            'frame' => $this->page->frame(['name' => 'regex']),
            'frame locator' => $this->page->frameLocator('iframe'),
        };
        $this->assertNotNull($scope);

        return $scope;
    }

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function regexQueries(): iterable
    {
        $queries = [
            'getByText' => '/^customer\s+name$/i',
            'getByLabel' => '/^client email$/i',
            'getByAltText' => '/^profile photo$/i',
            'getByPlaceholder' => '/customer$/i',
            'getByTitle' => '/^open details$/i',
        ];
        foreach (['locator', 'decorator', 'frame', 'frame locator'] as $scope) {
            foreach ($queries as $method => $pattern) {
                foreach ([false, true] as $exact) {
                    yield $scope.' '.$method.' '.($exact ? 'exact' : 'partial') => [$scope, $method, $pattern, $exact];
                }
            }
        }
    }

    #[DataProvider('regexQueries')]
    public function testExplicitRegexControlsMatchingInEveryScopedApi(string $scopeName, string $method, string $pattern, bool $exact): void
    {
        $locator = $this->scope($scopeName)->$method(new Regex($pattern), ['exact' => $exact]);

        $this->assertSame(1, $locator->count());
        if ('getByLabel' === $method) {
            $this->assertSame('INPUT', $locator->evaluate('(element) => element.tagName'));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function scopes(): iterable
    {
        foreach (['locator', 'decorator', 'frame', 'frame locator'] as $scope) {
            yield $scope => [$scope];
        }
    }

    #[DataProvider('scopes')]
    public function testRegexDoesNotNormalizeWhitespaceLikeAString(string $scopeName): void
    {
        $scope = $this->scope($scopeName);

        $this->assertSame(1, $scope->getByText('Customer name')->count());
        $this->assertSame(0, $scope->getByText(new Regex('/Customer name/'))->count());
        $this->assertSame(1, $scope->getByText(new Regex('/Customer\s+name/'))->count());
    }
}
