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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Browser\BrowserBuilder;
use Playwright\Browser\BrowserType;
use Playwright\Configuration\PlaywrightConfig;
use Playwright\Exception\PlaywrightException;
use Playwright\PlaywrightClient;
use Playwright\PlaywrightFactory;

#[CoversClass(BrowserBuilder::class)]
#[Group('integration')]
final class PersistentContextTest extends TestCase
{
    private string $userDataDir;

    /** @var list<PlaywrightClient> */
    private array $clients = [];

    protected function setUp(): void
    {
        $this->userDataDir = sys_get_temp_dir().'/playwright-profile-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->clients as $client) {
            $client->close();
        }
        $this->removeDirectory($this->userDataDir);
    }

    #[Test]
    public function itAppliesThePreferencesOfTheProfile(): void
    {
        mkdir($this->userDataDir.'/Default', 0o700, true);
        file_put_contents(
            $this->userDataDir.'/Default/Preferences',
            json_encode(['webkit' => ['webprefs' => ['default_font_size' => 30]]])
        );

        // The headless shell ignores profile preferences.
        $page = $this->client()->chromium()->launchPersistentContext($this->userDataDir, ['channel' => 'chromium'])->newPage();
        $page->setContent('<p>Text</p>');

        $this->assertSame('30px', $page->evaluate('() => getComputedStyle(document.querySelector("p")).fontSize'));
    }

    #[Test]
    public function itKeepsCookiesForTheNextLaunch(): void
    {
        $context = $this->client()->chromium()->launchPersistentContext($this->userDataDir);
        $context->addCookies([[
            'name' => 'session',
            'value' => 'kept',
            'url' => 'https://example.com',
            'expires' => time() + 3600,
        ]]);
        $context->close();

        $cookies = $this->client()->chromium()->launchPersistentContext($this->userDataDir)->cookies(['https://example.com']);

        $this->assertSame(['session' => 'kept'], array_column($cookies, 'value', 'name'));
    }

    #[Test]
    public function itListsThePageTheBrowserOpensAtLaunch(): void
    {
        $context = $this->client()->chromium()->launchPersistentContext($this->userDataDir);

        $this->assertCount(1, $context->pages());
        $this->assertSame('about:blank', $context->pages()[0]->url());
    }

    #[Test]
    public function itReturnsTheBrowserOfTheContext(): void
    {
        $context = $this->client()->chromium()->launchPersistentContext($this->userDataDir);

        $this->assertSame(BrowserType::CHROMIUM, $context->browser()?->browserType());
        $this->assertSame([$context], $context->browser()->contexts());
        $this->assertMatchesRegularExpression('/^\d+\.\d+/', $context->browser()->version());
    }

    #[Test]
    public function itClosesTheContextWithItsBrowser(): void
    {
        $context = $this->client()->chromium()->launchPersistentContext($this->userDataDir);

        $context->browser()?->close();

        $this->expectException(PlaywrightException::class);
        $context->newPage();
    }

    #[Test]
    public function itLaunchesTheRequestedBrowserType(): void
    {
        $page = $this->client()->firefox()->launchPersistentContext($this->userDataDir)->newPage();

        $this->assertStringContainsString('Firefox', $page->evaluate('() => navigator.userAgent'));
    }

    #[Test]
    public function itAppliesTheConfiguredContextOptions(): void
    {
        $client = $this->client(new PlaywrightConfig(contextOptions: [
            'viewport' => ['width' => 684, 'height' => 412],
        ]));

        $page = $client->chromium()->launchPersistentContext($this->userDataDir)->newPage();

        $this->assertSame([684, 412], $page->evaluate('() => [innerWidth, innerHeight]'));
    }

    private function client(PlaywrightConfig $config = new PlaywrightConfig()): PlaywrightClient
    {
        $client = PlaywrightFactory::create($config);
        $this->clients[] = $client;

        return $client;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            \assert($item instanceof \SplFileInfo);
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
