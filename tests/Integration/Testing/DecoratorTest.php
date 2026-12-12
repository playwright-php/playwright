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

namespace Playwright\Tests\Integration\Testing;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Playwright\Locator\LocatorDecorator;
use Playwright\Locator\LocatorInterface;
use Playwright\Testing\AbstractExpectDecorator;
use Playwright\Testing\PlaywrightTestCase;

#[CoversClass(LocatorDecorator::class)]
#[CoversClass(AbstractExpectDecorator::class)]
final class DecoratorTest extends PlaywrightTestCase
{
    public function testRetryingAnAssertionOnlyReadsTheWidget(): void
    {
        $this->page->setContent(<<<'HTML'
            <div data-clicks="0">
                <button onclick="this.parentNode.dataset.clicks++; setTimeout(() => this.textContent='Saved', 80)">Save</button>
            </div>
            HTML);
        $widget = new class($this->page->locator('div')) extends LocatorDecorator {
            public function button(): LocatorInterface
            {
                return $this->getByRole('button');
            }
        };
        $button = $widget->button();
        $this->assertNotInstanceOf(LocatorDecorator::class, $button);
        $check = new class($button, fn () => $this->expect($widget)) extends AbstractExpectDecorator {
            public function __construct(private readonly LocatorInterface $button, \Closure $factory)
            {
                parent::__construct($factory);
            }

            public function toHaveCaption(string $caption): void
            {
                $negated = $this->consumeNegation();
                if ('' === $caption) {
                    throw new \InvalidArgumentException('Missing caption.');
                }
                $matches = static fn (string $actual): bool => ($caption === $actual) !== $negated;
                $actual = $this->poll($this->button->innerText(...), $matches);
                Assert::assertTrue($matches($actual), 'Button caption was '.$actual);
            }
        };

        $button->click();
        $before = Assert::getCount();
        $check->withTimeout(2000)->withPollInterval(5)->not()->not()->toHaveCaption('Saved');
        $this->assertSame($before + 1, Assert::getCount());

        try {
            $check->not()->toHaveCaption('');
            $this->fail('An empty caption should fail validation.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Missing caption.', $exception->getMessage());
        }

        $before = $this->numberOfAssertionsPerformed();
        $check->toHaveAttribute('data-clicks', '1');
        $this->assertSame($before + 1, $this->numberOfAssertionsPerformed());
    }
}
