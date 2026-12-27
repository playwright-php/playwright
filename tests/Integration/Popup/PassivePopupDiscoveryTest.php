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

namespace Playwright\Tests\Integration\Popup;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Browser\BrowserContext;
use Playwright\Browser\BrowserContextInterface;
use Playwright\Testing\PlaywrightTestCaseTrait;

/**
 * Regression test: a page opened by the browser itself (window.open()/target="_blank")
 * must become visible through BrowserContext::pages() even when nothing armed a
 * waitForPopup()/waitForEvent('page') listener before the triggering action ran.
 *
 * This is the scenario driver code built on top of Mink hits: it clicks a link and only
 * afterwards inspects the set of open windows/tabs, with no opportunity to arm a listener
 * around the specific click that happens to open one.
 */
#[CoversClass(BrowserContext::class)]
final class PassivePopupDiscoveryTest extends TestCase
{
    use PlaywrightTestCaseTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
    }

    #[Test]
    public function itDiscoversATargetBlankPageWithoutAnArmedListener(): void
    {
        $this->assertDiscoversATargetBlankPage($this->browser->newContext());
    }

    #[Test]
    public function itDiscoversATargetBlankPageInAPersistentContext(): void
    {
        // An empty user data dir makes Playwright use a temporary profile.
        $this->assertDiscoversATargetBlankPage($this->playwright->chromium()->launchPersistentContext(''));
    }

    private function assertDiscoversATargetBlankPage(BrowserContextInterface $context): void
    {
        $page = $context->newPage();

        $page->setContent(<<<HTML
            <!DOCTYPE html>
            <html>
            <body>
                <a id="open" href="about:blank" target="_blank">Open</a>
            </body>
            </html>
        HTML);

        // A persistent context starts with a page of its own.
        $pageCount = count($context->pages());

        // No waitForPopup()/waitForEvent('page') armed beforehand - this is the passive
        // discovery path that used to depend on the (missing) server-side subscription.
        $page->click('#open');

        $this->assertCount($pageCount + 1, $this->waitForPageCount($context, $pageCount + 1), 'New tab was not discovered passively after the click.');

        $context->close();
    }

    /** @return iterable<string, array{bool}> */
    public static function popupOwners(): iterable
    {
        yield 'page' => [false];
        yield 'context' => [true];
    }

    #[Test]
    #[DataProvider('popupOwners')]
    public function itReusesThePassivelyDiscoveredPopup(bool $useContext): void
    {
        $context = $this->browser->newContext();
        try {
            $page = $context->newPage();
            $page->setContent('<a id="open" href="about:blank" target="_blank">Open</a>');
            $this->assertSame([$page], $context->pages());

            $owner = $useContext ? $context : $page;
            $discovered = null;
            $popup = $owner->waitForPopup(function () use ($page, $context, &$discovered): void {
                $page->click('#open');

                // Allow the passive listener to register the page before the
                // action returns and the popup wait completes.
                $pages = $this->waitForPageCount($context, 2);
                $this->assertCount(2, $pages);
                $discovered = $pages[1];
            }, ['timeout' => 4000]);

            $this->assertSame([$page, $popup], $context->pages());
            $this->assertSame($discovered, $popup);

            $popup->close();
            $page->title();
            $this->assertSame([$page], $context->pages());
            $this->assertTrue($popup->isClosed());
        } finally {
            $context->close();
        }
    }

    /**
     * @return array<\Playwright\Page\PageInterface>
     */
    private function waitForPageCount(BrowserContextInterface $context, int $expectedCount, int $timeoutMs = 2000): array
    {
        $deadline = microtime(true) + $timeoutMs / 1000;
        do {
            $pages = $context->pages();
            if (count($pages) >= $expectedCount) {
                return $pages;
            }
            usleep(50000);
            // Any transport round trip flushes buffered server-pushed events.
            $context->cookies();
        } while (microtime(true) < $deadline);

        return $context->pages();
    }
}
