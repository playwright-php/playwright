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

/**
 * An immutable sequence of dispatches seen by the browser's capture listener.
 *
 * @phpstan-type Visit array{point: string, phase: 'capture'|'target'|'bubble', defaultPrevented: bool}
 * @phpstan-type DomEventRecord array{index: int, type: string, bubbles: bool, cancelable: bool, composed: bool, detail?: mixed, visits: list<Visit>}
 */
final readonly class DomEventObservation
{
    /**
     * @internal
     *
     * @param list<DomEventRecord> $events
     * @param list<string>         $points
     */
    public function __construct(private array $events, private array $points)
    {
    }

    /**
     * Return dispatches in capture order, with the visits recorded for each one.
     *
     * @return list<DomEventRecord>
     */
    public function records(): array
    {
        return $this->events;
    }

    /** @return list<mixed> One entry per dispatch, null for events without custom detail */
    public function details(): array
    {
        return array_map(static fn (array $event) => $event['detail'] ?? null, $this->events);
    }

    /**
     * Count dispatches that reached the named observation point.
     *
     * @throws InvalidArgumentException if the point was not registered
     */
    public function countAt(string $point): int
    {
        if (!in_array($point, $this->points, true)) {
            throw new InvalidArgumentException('Unknown DOM observation point: '.$point);
        }

        $count = 0;
        foreach ($this->events as $event) {
            if (in_array($point, array_column($event['visits'], 'point'), true)) {
                ++$count;
            }
        }

        return $count;
    }
}
