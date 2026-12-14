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

namespace Playwright\Tests\Unit\Locator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\Frame\FrameLocatorInterface;
use Playwright\JSHandle\JSHandleInterface;
use Playwright\Locator\LocatorDecorator;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

#[CoversClass(LocatorDecorator::class)]
final class LocatorDecoratorTest extends TestCase
{
    public function testEveryDelegatePreservesNamedArgumentsAndReturnType(): void
    {
        foreach ((new \ReflectionClass(LocatorInterface::class))->getMethods() as $contract) {
            $delegate = new \ReflectionMethod(LocatorDecorator::class, $contract->name);
            $this->assertSame(array_map(strval(...), $contract->getParameters()), array_map(strval(...), $delegate->getParameters()), $contract->name);
            $type = (string) $contract->getReturnType();
            $this->assertSame('self' === $type ? LocatorInterface::class : $type, (string) $delegate->getReturnType(), $contract->name);
        }
    }

    public function testEachMethodForwardsItsArgumentsAndReturnsTheOriginalResult(): void
    {
        $target = $this->createStub(LocatorInterface::class);
        $other = new class($target) extends LocatorDecorator {};
        $this->assertSame($target, LocatorDecorator::unwrap(new class($other) extends LocatorDecorator {}));

        foreach ((new \ReflectionClass(LocatorInterface::class))->getMethods() as $method) {
            $arguments = [];
            foreach ($method->getParameters() as $parameter) {
                $arguments[] = match ($parameter->name) {
                    'locator', 'target' => $other,
                    'options' => ['timeout' => 80],
                    'payload', 'arg', 'eventInit' => ['value' => $parameter->name],
                    'index' => 2,
                    'checked' => true,
                    default => $parameter->name,
                };
            }

            $root = $this->createMock(LocatorInterface::class);
            $scope = new class($root) extends LocatorDecorator {};
            $call = $root->expects($this->once())->method($method->name)->with(...array_map(self::identicalTo(...), $arguments));
            $result = match ((string) $method->getReturnType()) {
                'void' => null,
                'int' => 3,
                'bool' => true,
                'string', '?string' => 'result',
                'array', '?array' => ['result'],
                'mixed' => new \stdClass(),
                'self', LocatorInterface::class => $this->createStub(LocatorInterface::class),
                PageInterface::class => $this->createStub(PageInterface::class),
                JSHandleInterface::class => $this->createStub(JSHandleInterface::class),
                FrameLocatorInterface::class => $this->createStub(FrameLocatorInterface::class),
                default => $this->fail('Missing sample result for '.$method->name),
            };
            if (null !== $result) {
                $call->willReturn($result);
            }
            $this->assertSame($result, $scope->{$method->name}(...$arguments), $method->name);
        }
    }

    public function testForwardsActionsAndPreservesNativeLocatorIdentity(): void
    {
        $root = $this->createMock(LocatorInterface::class);
        $child = $this->createStub(LocatorInterface::class);
        $page = $this->createStub(PageInterface::class);
        $root->expects($this->once())->method('click')->with(['timeout' => 80]);
        $root->expects($this->once())->method('getByRole')->with('button', ['name' => 'Save'])->willReturn($child);
        $root->method('nth')->with(2)->willReturn($child);
        $root->method('page')->willReturn($page);
        $root->method('getSelector')->willReturn('article');
        $scope = new class($root) extends LocatorDecorator {
            public function saveButton(): LocatorInterface
            {
                return $this->getByRole('button', ['name' => 'Save']);
            }
        };
        $scope->click(options: ['timeout' => 80]);
        $this->assertSame($child, $scope->saveButton());
        $this->assertSame($child, $scope->nth(2));
        $this->assertSame($page, $scope->page());
        $this->assertSame('article', $scope->getSelector());
    }

    public function testKeepsResolutionLazyAndPropagatesFailures(): void
    {
        $root = $this->createMock(LocatorInterface::class);
        $root->expects($this->exactly(2))->method('count')->willReturn(0, 1);
        $failure = new \RuntimeException('ambiguous');
        $root->method('fill')->willThrowException($failure);
        $scope = new class($root) extends LocatorDecorator {};
        $this->assertSame(0, $scope->count());
        $this->assertSame(1, $scope->count());
        $this->expectExceptionObject($failure);
        $scope->fill('x');
    }
}
