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

namespace Playwright\Tests\Unit\Testing;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Playwright\Assertions\Poll;
use Playwright\Regex;
use Playwright\Testing\AbstractExpectDecorator;
use Playwright\Testing\ExpectInterface;

#[CoversClass(AbstractExpectDecorator::class)]
#[CoversClass(Poll::class)]
final class AbstractExpectDecoratorTest extends TestCase
{
    public function testModifiersSurviveFailureButNegationIsConsumed(): void
    {
        $native = $this->createMock(ExpectInterface::class);
        $native->expects($this->exactly(2))->method('withTimeout')->with(50)->willReturnSelf();
        $native->expects($this->exactly(2))->method('withPollInterval')->with(2)->willReturnSelf();
        $native->expects($this->once())->method('not')->willReturnSelf();
        $native->expects($this->once())->method('toBeVisible')->willThrowException(new \RuntimeException('failed'));
        $native->expects($this->once())->method('toHaveText')->with('ok');
        $expect = new class(static fn () => $native) extends AbstractExpectDecorator {};
        try {
            $expect->withTimeout(50)->not()->withPollInterval(2)->toBeVisible();
            $this->fail('Expected failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('failed', $error->getMessage());
        }
        $expect->toHaveText('ok');
    }

    public function testCustomDecoratorForwardsPatternsWithoutConvertingThemToStrings(): void
    {
        $native = $this->createMock(ExpectInterface::class);
        $items = ['Cart', new Regex('/^\d+ items$/')];
        $url = new Regex('/cart$/');
        $native->expects($this->once())->method('toHaveText')->with($this->identicalTo($items));
        $native->expects($this->once())->method('toHaveURL')->with($this->identicalTo($url));

        $expect = new class(static fn () => $native) extends AbstractExpectDecorator {};
        $expect->toHaveText($items);
        $expect->toHaveURL($url);
    }

    public function testCustomPollingAndNegation(): void
    {
        $expect = new class(static fn () => throw new \LogicException()) extends AbstractExpectDecorator {
            public function sample(): int
            {
                $negated = $this->consumeNegation();
                $i = 0;

                return $this->poll(static function () use (&$i): int {
                    return ++$i;
                }, static fn (int $value): bool => (1 === $value) !== $negated);
            }
        };
        $this->assertSame(2, $expect->withPollInterval(1)->not()->sample());
        $this->assertSame(1, $expect->sample());
        $this->assertSame(1, $expect->withTimeout(0)->not()->sample());
    }

    #[TestWith([-1, 1, 'Assertion timeout must not be negative.'])]
    #[TestWith([0, 0, 'Polling interval must be positive.'])]
    public function testPollingRejectsInvalidTimingBeforeObservation(int $timeout, int $interval, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        Poll::until($timeout, static fn () => throw new \LogicException(), static fn () => true, $interval);
    }

    #[TestWith([-1, 1, 'Assertion timeout must not be negative.'])]
    #[TestWith([0, 0, 'Polling interval must be positive.'])]
    public function testModifiersRejectInvalidTimingImmediately(int $timeout, int $interval, string $message): void
    {
        $expect = new class(static fn () => throw new \LogicException()) extends AbstractExpectDecorator {};
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $expect->withTimeout($timeout)->withPollInterval($interval);
    }

    public function testProbeFailuresPropagateImmediately(): void
    {
        $this->expectException(\LogicException::class);
        Poll::until(100, static fn () => throw new \LogicException(), static fn () => true);
    }
}
