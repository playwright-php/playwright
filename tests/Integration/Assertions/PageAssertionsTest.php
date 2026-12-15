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

namespace Playwright\Tests\Integration\Assertions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Assertions\AssertionOptions;
use Playwright\Assertions\Expect;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Assertions\PageAssertions;
use Playwright\Regex;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\RouteServerTestTrait;

#[CoversClass(PageAssertions::class)]
final class PageAssertionsTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use RouteServerTestTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
        $this->installRouteServer($this->page, [
            '/index.html' => <<<'HTML'
                <h1>Report</h1>
                <ul><li>One</li><li>Two</li></ul>
            HTML,
        ]);
        $this->page->goto($this->routeUrl('/index.html'));
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[Test]
    public function itResolvesExpectedUrlsAgainstTheContextBaseUrl(): void
    {
        $context = $this->browser->newContext(['baseURL' => 'https://shop.example/store/']);
        try {
            $page = $context->newPage();
            $page->route('**/*', static fn ($route) => $route->fulfill(['body' => '<h1>Order</h1>', 'contentType' => 'text/html']));
            $page->goto('./orders/42?view=full#total');
            $url = Expect::page($page)->withTimeout(0);
            $url->toHaveURL('./orders/42?view=full#total');
            $url->toHaveURL('/store/orders/42?view=full#total');
            $url->not()->toHaveURL('/store/orders/42');
            $url->toHaveURL(new Regex('/^https:\/\/shop\.example\/store\//'));

            $page->goto('https://other.example/store/orders/42?view=full#total');
            $url->not()->toHaveURL('/store/orders/42?view=full#total');
            $url->toHaveURL('https://other.example/store/orders/42?view=full#total');

            $page->goto('/cart');
            $page->evaluate("() => { setTimeout(() => history.pushState({}, '', '/paid'), 50); }");
            $url->withTimeout(2000)->toHaveURL('/paid');
            $this->assertSame('https://shop.example/paid', $page->url());
        } finally {
            $context->close();
        }
    }

    #[Test]
    public function itMatchesUrlPatternsAndKeepsSlashDelimitedStringsLiteral(): void
    {
        $url = Expect::page($this->page)->withTimeout(0);
        $url->not()->toHaveURL('/index.html');
        $url->toHaveURL(new Regex('/\/INDEX\.html$/i'));
        $url->toHaveURL(new Regex('/INDEX/'), new AssertionOptions(ignoreCase: true));
        $url->not()->toHaveURL(new Regex('/INDEX/i'), new AssertionOptions(ignoreCase: false));
        $url->not()->toHaveURL('/index/');
        $url->not()->toHaveURL(new Regex('/missing/'));

        $pattern = new Regex('/missing/');
        try {
            $url->toHaveURL($pattern);
            $this->fail('Expected a URL mismatch.');
        } catch (AssertionException $error) {
            $this->assertSame($pattern, $error->expected);
            $this->assertSame($this->page->url(), $error->actual);
        }
    }

    #[Test]
    public function itMatchesTheAriaSnapshotOfTheBody(): void
    {
        Expect::page($this->page)->toMatchAriaSnapshot(<<<'YAML'
            - heading "Report" [level=1]
            - list:
              - listitem: One
              - listitem: Two
            YAML);

        $this->assertTrue(true);
    }

    #[Test]
    public function itRejectsAnAriaSnapshotThatDescribesADifferentBody(): void
    {
        Expect::page($this->page)->not()->toMatchAriaSnapshot(<<<'YAML'
            - heading "Report" [level=1]
            YAML, new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }
}
