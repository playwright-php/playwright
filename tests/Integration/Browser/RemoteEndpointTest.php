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
use Playwright\Browser\BrowserBuilder;
use Playwright\Configuration\PlaywrightConfig;
use Playwright\Exception\RuntimeException;
use Playwright\PlaywrightClient;
use Playwright\PlaywrightFactory;

#[CoversClass(BrowserBuilder::class)]
final class RemoteEndpointTest extends TestCase
{
    private PlaywrightClient $browserOwner;
    private ?PlaywrightClient $remoteClient = null;

    protected function setUp(): void
    {
        $this->browserOwner = PlaywrightFactory::create();
    }

    protected function tearDown(): void
    {
        $this->remoteClient?->close();
        $this->browserOwner->close();
    }

    #[DataProvider('recordingContexts')]
    public function testSavesAndDeletesVideoFromTheRemoteBrowser(bool $defaultContext): void
    {
        $server = $this->browserOwner->launchServer('chromium', ['headless' => true]);
        $videosDir = sys_get_temp_dir().'/pw-php-remote-video-'.bin2hex(random_bytes(6));
        $recording = ['recordVideo' => ['dir' => $videosDir]];
        $config = new PlaywrightConfig(
            contextOptions: $defaultContext ? $recording : [],
            wsEndpoint: $defaultContext ? $server->wsEndpoint() : null,
        );
        $this->remoteClient = PlaywrightFactory::create($config);
        $builder = $this->remoteClient->chromium();
        $browser = $defaultContext ? $builder->launch() : $builder->connect($server->wsEndpoint());
        $context = $defaultContext ? $browser->context() : $browser->newContext($recording);

        try {
            $page = $context->newPage();
            $page->setContent('<h1>Remote recording</h1>');
            $video = $page->video();
            $this->assertNotNull($video);

            try {
                $video->path();
                $this->fail('The recording path is not available for a remote browser.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('saveAs()', $exception->getMessage());
            }

            $context->close();
            $saved = $videosDir.'/saved.webm';
            $video->saveAs($saved);
            $this->assertFileExists($saved);
            $this->assertGreaterThan(0, (int) filesize($saved));
            $this->assertSame("\x1a\x45\xdf\xa3", file_get_contents($saved, false, null, 0, 4));
            $video->delete();
            $this->assertFileExists($saved);

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Video not found');
            $video->saveAs($videosDir.'/deleted.webm');
        } finally {
            $browser->close();
            foreach (glob($videosDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($videosDir);
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function recordingContexts(): iterable
    {
        yield 'default context' => [true];
        yield 'explicit context' => [false];
    }

    public function testLaunchUsesTheRemoteServerAndLeavesItAvailableAfterClosing(): void
    {
        $server = $this->browserOwner->launchServer('chromium', ['headless' => true]);
        $config = new PlaywrightConfig(channel: 'invalid-local-channel', wsEndpoint: $server->wsEndpoint());
        $this->remoteClient = PlaywrightFactory::create($config);
        $builder = $this->remoteClient->chromium();
        $browser = $builder->launch();
        $context = $browser->context();
        $page = $context->newPage();
        $page->setContent('<title>Remote browser</title>');

        $this->assertSame('Remote browser', $page->title());
        $this->assertNull($page->video());
        $browser->close();

        $browser = $builder->launch();
        $this->assertTrue($browser->isConnected());
        $browser->close();
    }
}
