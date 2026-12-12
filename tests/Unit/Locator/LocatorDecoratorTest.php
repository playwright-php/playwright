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
