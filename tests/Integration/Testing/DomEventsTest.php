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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Exception\InvalidArgumentException;
use Playwright\Exception\PlaywrightExceptionInterface;
use Playwright\Exception\RuntimeException;
use Playwright\Testing\DomEventObservation;
use Playwright\Testing\DomEvents;
use Playwright\Testing\PlaywrightTestCase;

#[CoversClass(DomEvents::class)]
#[CoversClass(DomEventObservation::class)]
final class DomEventsTest extends PlaywrightTestCase
{
    public function testQuantityDispatchesAreOrderedAndIndependentOfPropagation(): void
    {
        $this->page->setContent(<<<'HTML'
            <main><div><button>Add one</button></div><output>0</output></main>
            <script>
                const quantity = document.querySelector('div');
                let value = 0;
                quantity.onclick = () => quantity.dispatchEvent(new CustomEvent('quantity:changed', {
                    detail: {value: ++value}, bubbles: true
                }));
                document.querySelector('main').addEventListener('quantity:changed', event => {
                    document.querySelector('output').value = event.detail.value;
                });
            </script>
            HTML);
        $quantity = $this->page->locator('div');
        $events = DomEvents::during('quantity:changed', $quantity, function () use ($quantity): void {
            $quantity->getByText('Add one')->click();
            $quantity->getByText('Add one')->click();
            $this->expect($this->page->locator('output'))->toHaveText('2');
        }, at: ['cart' => $this->page->locator('main')], captureAt: ['outer' => 'window']);

        $this->assertSame([['value' => 1], ['value' => 2]], $events->details());
        $this->assertSame(2, $events->countAt('cart'));
        $this->assertSame(2, $events->countAt('outer'));
        $this->assertSame([0, 1], array_column($events->records(), 'index'));
        $this->assertSame(['capture', 'bubble'], array_column($events->records()[0]['visits'], 'phase'));
    }

    public function testCancellationIsRecordedAtEachVisit(): void
    {
        $this->page->setContent('<form onsubmit="event.preventDefault()"><button>Submit</button></form>');
        $form = $this->page->locator('form');
        $events = DomEvents::during('submit', $form, fn () => $form->getByText('Submit')->click(),
            at: ['form' => $form, 'after' => 'document'], captureAt: ['before' => 'document']);

        $this->assertSame([
            ['point' => 'before', 'phase' => 'capture', 'defaultPrevented' => false],
            ['point' => 'form', 'phase' => 'target', 'defaultPrevented' => true],
            ['point' => 'after', 'phase' => 'bubble', 'defaultPrevented' => true],
        ], $events->records()[0]['visits']);
        $this->assertArrayNotHasKey('detail', $events->records()[0]);
    }

    public function testStoppedPropagationAndRedispatchReuseNeitherTargetsNorDetails(): void
    {
        $this->page->setContent('<main><section><i></i></section><aside></aside></main>');
        $origin = $this->page->locator('section');
        $events = DomEvents::during('change', $origin, fn () => $this->page->evaluate(<<<'JS'
            () => {
                const origin = document.querySelector('section');
                origin.addEventListener('change', e => e.stopPropagation());
                const event = new CustomEvent('change', {bubbles: true, detail: [1]});
                origin.dispatchEvent(event);
                document.querySelector('i').dispatchEvent(event);
                document.querySelector('aside').dispatchEvent(event);
                event.detail.push(2);
                origin.dispatchEvent(event);
                origin.dispatchEvent(new CustomEvent('change', {detail: null}));
            }
            JS), at: ['parent' => 'document'], captureAt: ['before' => 'document']);

        $this->assertSame([[1], [1, 2], null], $events->details());
        $this->assertArrayHasKey('detail', $events->records()[2]);
        $this->assertSame(3, $events->countAt('before'));
        $this->assertSame(0, $events->countAt('parent'));
        $this->expectException(InvalidArgumentException::class);
        $events->countAt('unknown');
    }

    public function testCallbackDefinesTheWindowAndLaterEventsCannotChangeTheResult(): void
    {
        $this->page->setContent(<<<'HTML'
            <button onclick="setTimeout(() => { this.dispatchEvent(new CustomEvent('done', {detail: 1})); this.textContent='Ready'; }, 30)">Start</button>
            HTML);
        $button = $this->page->locator('button');
        $events = DomEvents::during('done', $button, function () use ($button): void {
            $button->click();
            $this->expect($button)->toHaveText('Ready');
        });
        $this->assertSame([1], $events->details());
        $button->dispatchEvent('done');
        $this->assertSame([], DomEvents::during('done', $button, static fn () => null)->records());
        $this->assertSame([1], $events->details());
        $this->assertNoRecorder();
    }

    public function testInvalidSetupDoesNotInvokeActionAndReleasesRecorder(): void
    {
        $this->page->setContent('<main><div></div><div></div><iframe></iframe></main>');
        $main = $this->page->locator('main');
        $other = $this->context->newPage();
        $frame = $this->page->frameLocator('iframe')->locator('body');
        foreach ([
            ['', $main, [], []],
            ['event', $main, ['same' => $main], ['same' => $main]],
            ['event', $main, ['other' => $other->locator('body')], []],
            ['event', $frame, [], []],
            ['event', $main, ['frame' => $frame], []],
            ['event', $this->page->locator('div'), [], []],
            ['event', $main, ['missing' => $this->page->locator('aside')], []],
        ] as [$name, $origin, $at, $capture]) {
            $called = false;
            try {
                DomEvents::during($name, $origin, static function () use (&$called): void { $called = true; }, $at, $capture);
                $this->fail('Expected setup to fail.');
            } catch (PlaywrightExceptionInterface $error) {
                $this->assertStringContainsStringIgnoringCase('DOM', $error->getMessage());
            }
            $this->assertFalse($called);
            $this->assertNoRecorder();
        }
    }

    public function testShadowTargetsRequireObservationAtTheHost(): void
    {
        $this->page->setContent('<div></div>');
        $this->page->evaluate("() => { document.querySelector('div').attachShadow({mode: 'open'}).innerHTML = '<button>Save</button>'; }");
        $button = $this->page->locator('button');
        $host = $this->page->locator('div');
        foreach ([[$button, []], [$host, ['inner' => $button]]] as [$origin, $points]) {
            try {
                DomEvents::during('save', $origin, fn () => $this->fail('Unexpected action.'), $points);
                $this->fail('Expected setup to fail.');
            } catch (PlaywrightExceptionInterface $error) {
                $this->assertStringContainsString('shadow root', $error->getMessage());
            }
            $this->assertNoRecorder();
        }

        $events = DomEvents::during('save', $host, fn () => $button->evaluate("el => el.dispatchEvent(new CustomEvent('save', {composed: true}))"));
        $this->assertCount(1, $events->records());
    }

    public function testNestedObservationsHaveIndependentLifetimes(): void
    {
        $origin = $this->page->locator('body');
        $outer = DomEvents::during('change', $origin, function () use ($origin): void {
            $inner = DomEvents::during('change', $origin, fn () => $origin->dispatchEvent('change'));
            $origin->dispatchEvent('change');
            self::assertCount(1, $inner->records());
        });
        $this->assertCount(2, $outer->records());
        $this->assertNoRecorder();
    }

    public function testOriginalFailureSurvivesNavigation(): void
    {
        $failure = new \RuntimeException('Action failed.');
        try {
            DomEvents::during('change', $this->page->locator('body'), function () use ($failure): void {
                $this->page->goto('data:text/html,elsewhere');
                throw $failure;
            });
            $this->fail('The action failure must reach the caller.');
        } catch (\RuntimeException $error) {
            $this->assertSame($failure, $error);
        }
    }

    public static function invalidRecordings(): iterable
    {
        yield 'origin' => ['document.querySelector("main").remove()', 'Detached'];
        yield 'reinserted' => ['origin.remove(); document.body.append(origin)', 'Detached'];
        yield 'point' => ['document.querySelector("aside").remove()', 'Detached'];
        yield 'document' => [null, 'lost its document'];
        yield 'unsupported detail' => ['origin.dispatchEvent(new CustomEvent("change", {detail: document}))', 'JSON'];
        yield 'cyclic detail' => ['const a = {}; a.a = a; origin.dispatchEvent(new CustomEvent("change", {detail: a}))', 'JSON'];
        yield 'overflow' => ['for(let i = 0; i <= 1000; i++) origin.dispatchEvent(new Event("change"))', '1000'];
    }

    #[DataProvider('invalidRecordings')]
    public function testIncompleteObservationCannotProveAbsence(?string $script, string $reason): void
    {
        $this->page->setContent('<main></main><aside></aside>');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($reason);
        try {
            DomEvents::during('change', $this->page->locator('main'), function () use ($script): void {
                if (null === $script) {
                    $this->page->goto('data:text/html,elsewhere');
                } else {
                    $this->page->evaluate('() => { const origin = document.querySelector("main"); '.$script.' }');
                }
            }, ['point' => $this->page->locator('aside')]);
        } finally {
            $this->assertNoRecorder();
        }
    }

    private function assertNoRecorder(): void
    {
        $this->assertSame([], $this->page->evaluate("() => Object.keys(window).filter(key => key.startsWith('__pw_dom_'))"));
    }
}
