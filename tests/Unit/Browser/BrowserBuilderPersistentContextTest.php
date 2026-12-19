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

namespace Playwright\Tests\Unit\Browser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\Browser\BrowserBuilder;
use Playwright\Browser\Options\LaunchOptions;
use Playwright\Configuration\PlaywrightConfig;
use Playwright\Exception\MissingDependencyException;
use Playwright\Exception\PlaywrightException;
use Playwright\Tests\Mocks\TestLogger;
use Playwright\Transport\TransportInterface;

#[CoversClass(BrowserBuilder::class)]
final class BrowserBuilderPersistentContextTest extends TestCase
{
    public function testExplicitOptionsOverrideTheBuilderSettings(): void
    {
        $sent = [];

        $this->builder($sent)
            ->withHeadless(false)
            ->withSlowMo(50)
            ->launchPersistentContext('/tmp/profile', ['headless' => true]);

        $this->assertSame('launchPersistentContext', $sent[0]['action']);
        $this->assertSame('/tmp/profile', $sent[0]['userDataDir']);
        $this->assertSame(['headless' => true, 'slowMo' => 50], $sent[0]['options']);
    }

    public function testItAcceptsALaunchOptionsObject(): void
    {
        $sent = [];

        $this->builder($sent)->launchPersistentContext('/tmp/profile', new LaunchOptions(channel: 'chromium'));

        $this->assertSame(['channel' => 'chromium'], $sent[0]['options']);
    }

    public function testItReportsTheLaunchError(): void
    {
        $sent = [];

        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('Failed to create a ProcessSingleton for your profile directory');
        $this->builder($sent, response: ['error' => 'Failed to create a ProcessSingleton for your profile directory'])
            ->launchPersistentContext('/tmp/profile');
    }

    public function testItReportsAMissingBrowser(): void
    {
        $sent = [];

        $this->expectException(MissingDependencyException::class);
        $this->builder($sent, response: ['error' => "browserType.launchPersistentContext: Executable doesn't exist at /ms-playwright/chromium"])
            ->launchPersistentContext('/tmp/profile');
    }

    public function testTheConfiguredContextOptionsTravelWithTheLaunch(): void
    {
        $sent = [];
        $config = new PlaywrightConfig(contextOptions: ['viewport' => ['width' => 684, 'height' => 412]]);

        $this->builder($sent, config: $config)->launchPersistentContext('/tmp/profile');

        $this->assertSame(['width' => 684, 'height' => 412], $sent[0]['contextOptions']['viewport']);
    }

    public function testTheContextExposesItsPagesAndBrowser(): void
    {
        $sent = [];

        $context = $this->builder($sent, ['page_1'])->launchPersistentContext('/tmp/profile');

        $this->assertCount(1, $context->pages());
        $this->assertSame($context, $context->browser()?->context());
        $this->assertCount(1, $sent);
    }

    public function testItRefusesToLaunchOnARemoteEndpoint(): void
    {
        $sent = [];
        $config = new PlaywrightConfig(wsEndpoint: 'ws://127.0.0.1:3000/');

        try {
            $this->builder($sent, config: $config)->launchPersistentContext('/tmp/profile');
            $this->fail('Expected a PlaywrightException');
        } catch (PlaywrightException $e) {
            $this->assertStringContainsString('wsEndpoint', $e->getMessage());
        }

        $this->assertSame([], $sent);
    }

    /**
     * @param array<int, array<string, mixed>> $sent
     * @param list<string>                     $pageIds
     * @param array<string, mixed>|null        $response
     */
    private function builder(array &$sent, array $pageIds = [], PlaywrightConfig $config = new PlaywrightConfig(), ?array $response = null): BrowserBuilder
    {
        $response ??= ['browserId' => 'b1', 'defaultContextId' => 'ctx1', 'version' => '1.0', 'pageIds' => $pageIds];
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willReturnCallback(function (array $payload) use (&$sent, $response): array {
            $sent[] = $payload;

            return $response;
        });

        return new BrowserBuilder('chromium', $transport, new TestLogger(), $config);
    }
}
