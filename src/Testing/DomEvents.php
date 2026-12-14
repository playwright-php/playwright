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

namespace Playwright\Testing;

use Playwright\Exception\InvalidArgumentException;
use Playwright\Exception\RuntimeException;
use Playwright\Locator\LocatorInterface;

/**
 * Listen to one DOM event type during a single action in the main document.
 *
 * @phpstan-import-type DomEventRecord from DomEventObservation
 */
final class DomEvents
{
    private function __construct()
    {
    }

    /**
     * @param callable(): mixed                                   $action    Include any wait for asynchronous changes here
     * @param array<string, LocatorInterface|'document'|'window'> $at        Named listeners
     * @param array<string, LocatorInterface|'document'|'window'> $captureAt Named capture listeners
     */
    public static function during(string $name, LocatorInterface $origin, callable $action, array $at = [], array $captureAt = []): DomEventObservation
    {
        if ('' === $name || array_intersect_key($at, $captureAt)) {
            throw new InvalidArgumentException('Use a nonempty DOM event type and unique observation point names.');
        }

        $page = $origin->page();
        $points = $at + $captureAt;
        foreach ($points as $point => $target) {
            $valid = $target instanceof LocatorInterface ? $target->page() === $page : in_array($target, ['document', 'window'], true);
            if (!is_string($point) || '' === $point || !$valid) {
                throw new InvalidArgumentException('Use named DOM observation points on the same page, document or window.');
            }
        }

        $id = '__pw_dom_'.bin2hex(random_bytes(16));
        $script = file_get_contents(__DIR__.'/dom-events.js');
        if (false === $script) {
            throw new RuntimeException('Cannot load the DOM event recorder.');
        }
        try {
            $origin->evaluateAll($script, [$id, $name]);
            foreach ($points as $point => $target) {
                $locator = $target instanceof LocatorInterface ? $target : $origin;
                $locator->evaluateAll(
                    <<<'JS'
                        (nodes, [id, point, target, capture]) => {
                            if (!window[id]) throw new Error('DOM observation points must belong to the same main document.');
                            window[id].add(nodes, point, target, capture);
                        }
                        JS,
                    [$id, $point, is_string($target) ? $target : null, isset($captureAt[$point])],
                );
            }
            $page->evaluate('id => window[id].start()', $id);
            $action();
            /** @var list<DomEventRecord>|string|null $events */
            $events = $page->evaluate('id => window[id]?.finish()', $id);
        } catch (\Throwable $exception) {
            try {
                $page->evaluate('id => window[id]?.stop()', $id);
            } catch (\Throwable) {
                // A closed page or lost document must not mask the original failure.
            }
            throw $exception;
        }

        if (is_string($events)) {
            throw new RuntimeException($events);
        }
        if (!is_array($events) || !array_is_list($events)) {
            throw new RuntimeException('DOM event observation lost its document. Keep the same page open during the action.');
        }

        return new DomEventObservation($events, array_keys($points));
    }
}
