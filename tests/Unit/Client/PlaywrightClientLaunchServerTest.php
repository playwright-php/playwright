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

namespace Playwright\Tests\Unit\Client;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\BrowserServer\BrowserServerInterface;
use Playwright\Configuration\PlaywrightConfigBuilder;
use Playwright\Exception\MissingDependencyException;
use Playwright\PlaywrightClient;
use Playwright\Tests\Mocks\TestLogger;
use Playwright\Transport\TransportInterface;
use Psr\Log\NullLogger;

#[CoversClass(PlaywrightClient::class)]
final class PlaywrightClientLaunchServerTest extends TestCase
{
    public function testLaunchServerBuildsBrowserServer(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('connect');
        $transport->expects($this->once())
            ->method('send')
            ->with([
                'action' => 'launchServer',
                'browser' => 'chromium',
                'options' => [],
            ])
            ->willReturn([
                'serverId' => 'server_1',
                'wsEndpoint' => 'ws://127.0.0.1:12345',
                'pid' => 43210,
            ]);

        $client = new PlaywrightClient($transport, new NullLogger(), PlaywrightConfigBuilder::create()->build());
        $server = $client->launchServer('chromium');

        $this->assertInstanceOf(BrowserServerInterface::class, $server);
        $this->assertSame('ws://127.0.0.1:12345', $server->wsEndpoint());
        $this->assertSame(43210, $server->process());
    }

    public function testLaunchServerReportsMissingBrowsers(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willReturn(['error' => "browserType.launchServer: Executable doesn't exist at /tmp/chrome"]);
        $config = PlaywrightConfigBuilder::create()->build();
        $client = new PlaywrightClient($transport, new NullLogger(), $config);

        $this->expectException(MissingDependencyException::class);
        $this->expectExceptionMessage('vendor/bin/playwright-install --browsers');

        $client->launchServer('chromium');
    }

    public function testLaunchServerRedactsLoggedOptions(): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willReturn(['serverId' => 'server_1', 'wsEndpoint' => 'ws://127.0.0.1:12345']);
        $logger = new TestLogger();
        $client = new PlaywrightClient($transport, $logger, PlaywrightConfigBuilder::create()->build());

        $client->launchServer('chromium', ['proxy' => ['server' => 'http://proxy:8080', 'password' => 'proxy-secret']]);

        $logs = json_encode($logger->records, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('proxy-secret', $logs);
        $this->assertStringContainsString('proxy:8080', $logs);
    }
}
