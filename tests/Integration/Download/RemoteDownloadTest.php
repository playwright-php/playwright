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

namespace Playwright\Tests\Integration\Download;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Playwright\Download\Download;
use Playwright\Exception\RuntimeException;
use Playwright\PlaywrightClient;
use Playwright\PlaywrightFactory;

#[CoversClass(Download::class)]
final class RemoteDownloadTest extends TestCase
{
    private PlaywrightClient $browserOwner;
    private PlaywrightClient $remoteClient;

    protected function setUp(): void
    {
        $this->browserOwner = PlaywrightFactory::create();
        $this->remoteClient = PlaywrightFactory::create();
    }

    protected function tearDown(): void
    {
        try {
            $this->remoteClient->close();
        } finally {
            $this->browserOwner->close();
        }
    }

    #[DataProvider('downloadContents')]
    public function testReadsRemoteDownloadWithoutLocalPath(string $contents): void
    {
        $server = $this->browserOwner->launchServer('chromium', ['headless' => true]);
        $browser = $this->remoteClient->chromium()->connect($server->wsEndpoint());
        try {
            $context = $browser->newContext();
            $page = $context->newPage();
            $page->setContent('<a download="report.bin" href="data:application/octet-stream;base64,'.base64_encode($contents).'">Download</a>');
            $download = $page->waitForDownload(fn () => $page->getByText('Download')->click());
            $this->assertSame('report.bin', $download->suggestedFilename());
            $this->assertNull($download->failure());

            $stream = $download->createReadStream();
            $this->assertIsResource($stream);
            try {
                $this->assertSame($contents, stream_get_contents($stream));
            } finally {
                fclose($stream);
            }

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Path is not available when connecting remotely');
            $download->path();
        } finally {
            $browser->close();
        }
    }

    /** @return iterable<string, array{string}> */
    public static function downloadContents(): iterable
    {
        yield 'binary' => ["\x00\xff\x80report\n"];
        yield 'empty' => [''];
    }
}
