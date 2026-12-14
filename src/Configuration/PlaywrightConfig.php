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

namespace Playwright\Configuration;

use Playwright\Browser\BrowserType;
use Psr\Log\LoggerInterface;

/**
 * Immutable configuration value object for Playwright PHP.
 */
final class PlaywrightConfig
{
    /**
     * @param array<string, mixed>  $contextOptions
     * @param array<int, string>    $args
     * @param array<string, string> $env
     * @param array{
     *   server: string,
     *   username?: string,
     *   password?: string,
     *   bypass?: string
     * }|null $proxy Playwright requires "server"; the other keys are optional
     */
    public function __construct(
        public readonly ?string $nodePath = null,
        public readonly string $minNodeVersion = '20.0.0',

        public readonly BrowserType $browser = BrowserType::CHROMIUM,
        public readonly ?string $channel = null,
        public readonly bool $headless = true,

        public readonly int $timeoutMs = 30000,
        public readonly int $slowMoMs = 0,

        public readonly array $args = [],
        public readonly array $env = [],

        public readonly ?string $downloadsDir = null,
        public readonly ?string $videosDir = null,
        public readonly ?string $screenshotDir = null,

        public readonly bool $tracingEnabled = false,
        public readonly ?string $traceDir = null,
        public readonly bool $traceScreenshots = false,
        public readonly bool $traceSnapshots = false,

        public readonly ?array $proxy = null,

        public readonly ?LoggerInterface $logger = null,

        public readonly ?string $executablePath = null,
        public readonly ?string $wsEndpoint = null,
        public readonly array $contextOptions = [],
    ) {
    }

    /**
     * Get the effective screenshot directory.
     *
     * @return string The directory where screenshots should be saved
     */
    public function getScreenshotDirectory(): string
    {
        if (null !== $this->screenshotDir) {
            return $this->screenshotDir;
        }

        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'playwright';
    }

    /**
     * Browser context options derived from this configuration.
     *
     * Only options the configuration actually sets are returned, so an unset
     * one never reaches Playwright and its own default applies.
     *
     * @internal the shape of this bridge is not part of the public API and may
     *           change when context options gain a dedicated type
     *
     * @return array<string, mixed>
     */
    public function toContextOptions(): array
    {
        $options = [];

        if (null !== $this->videosDir) {
            $options['recordVideo'] = ['dir' => $this->videosDir];
        }

        return $this->contextOptions + $options;
    }

    /**
     * Return a new instance with the given node path.
     */
    public function withNodePath(?string $nodePath): self
    {
        return new PlaywrightConfig(
            nodePath: $nodePath,
            minNodeVersion: $this->minNodeVersion,
            browser: $this->browser,
            channel: $this->channel,
            headless: $this->headless,
            timeoutMs: $this->timeoutMs,
            slowMoMs: $this->slowMoMs,
            args: $this->args,
            env: $this->env,
            downloadsDir: $this->downloadsDir,
            videosDir: $this->videosDir,
            screenshotDir: $this->screenshotDir,
            tracingEnabled: $this->tracingEnabled,
            traceDir: $this->traceDir,
            traceScreenshots: $this->traceScreenshots,
            traceSnapshots: $this->traceSnapshots,
            proxy: $this->proxy,
            wsEndpoint: $this->wsEndpoint,
            logger: $this->logger,
            executablePath: $this->executablePath,
            contextOptions: $this->contextOptions,
        );
    }

    /**
     * For debugging/logging.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'nodePath' => $this->nodePath,
            'minNodeVersion' => $this->minNodeVersion,
            'browser' => $this->browser->value,
            'channel' => $this->channel,
            'executablePath' => $this->executablePath,
            'headless' => $this->headless,
            'timeoutMs' => $this->timeoutMs,
            'slowMoMs' => $this->slowMoMs,
            'args' => $this->args,
            'env' => $this->env,
            'downloadsDir' => $this->downloadsDir,
            'videosDir' => $this->videosDir,
            'screenshotDir' => $this->screenshotDir,
            'effectiveScreenshotDir' => $this->getScreenshotDirectory(),
            'tracingEnabled' => $this->tracingEnabled,
            'traceDir' => $this->traceDir,
            'traceScreenshots' => $this->traceScreenshots,
            'traceSnapshots' => $this->traceSnapshots,
            'proxy' => $this->proxy,
            'wsEndpoint' => $this->wsEndpoint,
            'loggerProvided' => null !== $this->logger,
        ];
    }
}
