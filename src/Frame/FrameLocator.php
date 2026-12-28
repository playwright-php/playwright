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

namespace Playwright\Frame;

use Playwright\Locator\LiteralSelector;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorInterface;
use Playwright\Locator\RoleSelectorBuilder;
use Playwright\Locator\TextSelectorBuilder;
use Playwright\Page\PageInterface;
use Playwright\Regex;
use Playwright\Transport\TransportInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class FrameLocator implements \Stringable, FrameLocatorInterface
{
    private LoggerInterface $logger;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly string $pageId,
        private readonly string $frameSelector,
        ?LoggerInterface $logger = null,
        private readonly ?PageInterface $page = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function locator(string $selector): LocatorInterface
    {
        $this->logger->debug('Creating locator within frame', [
            'frameSelector' => $this->frameSelector,
            'selector' => $selector,
        ]);

        return new Locator($this->transport, $this->pageId, $selector, $this->frameSelector, $this->logger, [], $this->page);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByAltText(string|Regex $text, array $options = []): LocatorInterface
    {
        return $this->locator(TextSelectorBuilder::buildAttrSelector('alt', $text, (bool) ($options['exact'] ?? false)));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByLabel(string|Regex $text, array $options = []): LocatorInterface
    {
        return $this->locator(TextSelectorBuilder::buildLabelSelector($text, (bool) ($options['exact'] ?? false)));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByPlaceholder(string|Regex $text, array $options = []): LocatorInterface
    {
        return $this->locator(TextSelectorBuilder::buildAttrSelector('placeholder', $text, (bool) ($options['exact'] ?? false)));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByRole(string $role, array $options = []): LocatorInterface
    {
        $selector = RoleSelectorBuilder::buildSelector($role, $options);
        $locatorOptions = RoleSelectorBuilder::filterLocatorOptions($options);

        $this->logger->debug('Creating getByRole locator within frame', [
            'frameSelector' => $this->frameSelector,
            'role' => $role,
            'selector' => $selector,
        ]);

        return new Locator($this->transport, $this->pageId, $selector, $this->frameSelector, $this->logger, $locatorOptions, $this->page);
    }

    public function getByTestId(string $testId): LocatorInterface
    {
        return $this->locator(\sprintf('[data-testid=%s]', LiteralSelector::css($testId)));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByText(string|Regex $text, array $options = []): LocatorInterface
    {
        return $this->locator(TextSelectorBuilder::buildTextSelector($text, (bool) ($options['exact'] ?? false)));
    }

    /**
     * @param array<string, mixed> $options
     */
    public function getByTitle(string|Regex $text, array $options = []): LocatorInterface
    {
        return $this->locator(TextSelectorBuilder::buildAttrSelector('title', $text, (bool) ($options['exact'] ?? false)));
    }

    public function first(): self
    {
        return $this->nth(0);
    }

    public function last(): self
    {
        return $this->nth(-1);
    }

    public function nth(int $index): self
    {
        $newSelector = $this->frameSelector." >> nth=$index";

        $this->logger->debug('Creating nth frame locator', [
            'frameSelector' => $this->frameSelector,
            'index' => $index,
            'newSelector' => $newSelector,
        ]);

        return new FrameLocator($this->transport, $this->pageId, $newSelector, $this->logger, $this->page);
    }

    public function frameLocator(string $selector): self
    {
        $newSelector = $this->frameSelector.' >> '.$selector;

        $this->logger->debug('Creating nested frame locator', [
            'parentFrameSelector' => $this->frameSelector,
            'childSelector' => $selector,
            'newSelector' => $newSelector,
        ]);

        return new FrameLocator($this->transport, $this->pageId, $newSelector, $this->logger, $this->page);
    }

    public function getSelector(): string
    {
        return $this->frameSelector;
    }

    public function owner(): LocatorInterface
    {
        $this->logger->debug('Creating owner locator for frame', [
            'frameSelector' => $this->frameSelector,
        ]);

        return new Locator($this->transport, $this->pageId, $this->frameSelector, null, $this->logger, [], $this->page);
    }

    public function __toString(): string
    {
        return 'FrameLocator(selector="'.$this->frameSelector.'")';
    }
}
