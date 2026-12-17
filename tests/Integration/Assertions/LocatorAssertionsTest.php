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

namespace Playwright\Tests\Integration\Assertions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Assertions\AssertionOptions;
use Playwright\Assertions\Expect;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Assertions\LocatorAssertions;
use Playwright\Locator\LocatorDecorator;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\RouteServerTestTrait;

#[CoversClass(LocatorAssertions::class)]
final class LocatorAssertionsTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use RouteServerTestTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
        $this->installRouteServer($this->page, [
            '/index.html' => <<<'HTML'
                <div id="attached">Attached</div>
                <input id="editable" type="text" value="Editable">
                <div id="viewport" style="width: 100px; height: 100px">In viewport</div>
                <div id="property"></div>
                <select id="values" multiple>
                    <option value="first" selected>First</option>
                    <option value="second" selected>Second</option>
                </select>
                <button id="native-role" class="primary active">Native role</button>
                <div id="explicit-role" role="tab">Explicit role</div>
                <div id="off-screen" style="position: absolute; left: -9999px; width: 100px; height: 100px">Off screen</div>
                <button id="aria-label-name" aria-label="Close dialog">X</button>
                <span id="labelled-by-source">Given name</span>
                <input id="labelled-by-name" aria-labelledby="labelled-by-source">
                <label for="labelled-name">Family name</label>
                <input id="labelled-name">
                <button id="text-name">  Save   changes  </button>
                <span id="described-by-source">Use your work address</span>
                <input id="described-by" aria-describedby="described-by-source">
                <input id="described-attribute" aria-description="Inline description">
                <input id="described-title" title="Tooltip description">
                <span id="error-source">Value is required</span>
                <input id="flagged-invalid" aria-invalid="true" aria-errormessage="error-source">
                <input id="constraint-invalid" required aria-errormessage="error-source">
                <input id="not-invalid" aria-errormessage="error-source">
                <ul id="snapshot"><li>One</li><li>Two</li></ul>
                <script>document.querySelector('#property').state = {ready: true, values: [1, 2]};</script>
            HTML,
        ]);
        $this->page->goto($this->routeUrl('/index.html'));
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[Test]
    public function itTestsPatternsAgainstRawTextAndKeepsTheObservedValueOnFailure(): void
    {
        $this->page->setContent("<p>Hello\n  world<span hidden>!</span></p>");
        $text = Expect::locator($this->page->locator('p'))->withTimeout(0);
        $text->toHaveText(new \Playwright\Regex('/^hello\s+world!$/i'));
        $text->toHaveText(new \Playwright\Regex('/^Hello world$/'), new AssertionOptions(useInnerText: true));
        $text->not()->toHaveText(new \Playwright\Regex('/world/y'));

        $pattern = new \Playwright\Regex('/^Hello world!$/');
        try {
            $text->toHaveText($pattern);
            $this->fail('Regex must preserve whitespace.');
        } catch (AssertionException $error) {
            $this->assertSame($pattern, $error->expected);
            $this->assertSame("Hello\n  world!", $error->actual);
        }
    }

    #[Test]
    public function itDoesNotNegateAMissingTextTarget(): void
    {
        $this->expectException(AssertionException::class);
        Expect::locator($this->page->locator('#missing'))->withTimeout(50)->not()->toHaveText(new \Playwright\Regex('/Paid/'));
    }

    #[Test]
    public function itMatchesShadowTextAndHonorsExplicitCaseOptions(): void
    {
        $this->page->setContent('<div id="host"></div>');
        $this->page->evaluate('() => document.querySelector("#host").attachShadow({mode: "open"}).innerHTML = "<span>Paid</span>"');
        $text = Expect::locator($this->page->locator('#host'))->withTimeout(0);
        $text->toHaveText(new \Playwright\Regex('/Paid/'));
        $text->toHaveText(new \Playwright\Regex('/paid/'), new AssertionOptions(ignoreCase: true));
        $text->not()->toHaveText(new \Playwright\Regex('/paid/i'), new AssertionOptions(ignoreCase: false));
        $this->addToAssertionCount(3);
    }

    #[Test]
    public function itWaitsForTextOnADecoratedLocator(): void
    {
        $this->page->setContent('<p>Pending</p>');
        $decorated = new class($this->page->locator('p')) extends \Playwright\Locator\LocatorDecorator {};
        $this->page->evaluate('() => { setTimeout(() => document.querySelector("p").textContent = "Paid", 50); }');
        Expect::locator($decorated)->withTimeout(2000)->toHaveText(new \Playwright\Regex('/Paid/'));
        $this->assertSame('Paid', $decorated->textContent());
    }

    #[Test]
    public function itMatchesMixedListsInOrderWithExactCardinality(): void
    {
        $this->page->setContent('<li>  First   item  </li><li>Two</li>');
        $items = Expect::locator($this->page->locator('li'))->withTimeout(0);
        $pattern = new \Playwright\Regex('/^two$/i');
        $items->toHaveText(['First item', $pattern]);
        $items->not()->toHaveText([$pattern, 'First item']);
        $items->not()->toHaveText(['Wrong', $pattern]);
        $items->not()->toHaveText([new \Playwright\Regex('/First/')]);
        $items->not()->toHaveText(['First item', $pattern, new \Playwright\Regex('/.*/')]);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('strict mode violation');
        $items->toHaveText(new \Playwright\Regex('/First/'));
    }

    #[Test]
    public function itReportsALocatorThatResolvesToSeveralElements(): void
    {
        $this->page->setContent('<div class="breadcrumbs">Administration</div><h1>Administration</h1>');
        $started = hrtime(true);

        try {
            Expect::locator($this->page->getByText('Administration'))->toBeVisible();
            $this->fail('A locator that resolves to two elements must fail the assertion.');
        } catch (AssertionException $exception) {
            $this->assertLessThan(2000, (hrtime(true) - $started) / 1_000_000);
            $this->assertStringStartsWith('Expected locator to be visible.', $exception->getMessage());
            $this->assertStringContainsString('strict mode violation', $exception->getMessage());
            $this->assertStringContainsString('resolved to 2 elements', $exception->getMessage());
            $this->assertStringContainsString('<h1>Administration</h1>', $exception->getMessage());
        }
    }

    #[Test]
    public function itAssertsAttachedAndEditableLocators(): void
    {
        $attached = $this->page->locator('#attached');
        $editable = $this->page->locator('#editable');

        $this->assertTrue($attached->isAttached());
        $this->assertTrue($editable->isEditable());

        Expect::locator($attached)->toBeAttached();
        Expect::locator($editable)->toBeEditable();
        $this->expect($attached)->toBeAttached();
    }

    #[Test]
    public function itAssertsDomBasedLocatorState(): void
    {
        Expect::locator($this->page->locator('#viewport'))->toBeInViewport(new AssertionOptions(ratio: 1.0));
        Expect::locator($this->page->locator('#property'))->toHaveJSProperty('state', ['ready' => true, 'values' => [1, 2]]);
        Expect::locator($this->page->locator('#values'))->toHaveValues(['first', 'second']);
        Expect::locator($this->page->locator('#native-role'))->toHaveRole('button');
        Expect::locator($this->page->locator('#explicit-role'))->toHaveRole('tab');
        Expect::locator($this->page->locator('#native-role'))->toContainClass('primary active');
        Expect::locator($this->page->locator('#native-role'))->not()->toHaveRole('link', new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }

    #[Test]
    public function itRejectsAnElementOutsideTheViewportWithTheDefaultRatio(): void
    {
        Expect::locator($this->page->locator('#viewport'))->toBeInViewport();
        Expect::locator($this->page->locator('#off-screen'))
            ->not()->toBeInViewport(new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }

    #[Test]
    public function itResolvesTheAccessibleNameFromEachSourceInOrder(): void
    {
        Expect::locator($this->page->locator('#aria-label-name'))->toHaveAccessibleName('Close dialog');
        Expect::locator($this->page->locator('#labelled-by-name'))->toHaveAccessibleName('Given name');
        Expect::locator($this->page->locator('#labelled-name'))->toHaveAccessibleName('Family name');
        Expect::locator($this->page->locator('#text-name'))->toHaveAccessibleName('Save changes');

        $this->assertTrue(true);
    }

    #[Test]
    public function itComparesTheAccessibleNameCaseInsensitivelyOnDemand(): void
    {
        Expect::locator($this->page->locator('#text-name'))
            ->toHaveAccessibleName('SAVE CHANGES', new AssertionOptions(ignoreCase: true));
        Expect::locator($this->page->locator('#text-name'))
            ->not()->toHaveAccessibleName('SAVE CHANGES', new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }

    #[Test]
    public function itResolvesTheAccessibleDescriptionFromEachSourceInOrder(): void
    {
        Expect::locator($this->page->locator('#described-attribute'))->toHaveAccessibleDescription('Inline description');
        Expect::locator($this->page->locator('#described-by'))->toHaveAccessibleDescription('Use your work address');
        Expect::locator($this->page->locator('#described-title'))->toHaveAccessibleDescription('Tooltip description');
        Expect::locator($this->page->locator('#aria-label-name'))->toHaveAccessibleDescription('');

        $this->assertTrue(true);
    }

    #[Test]
    public function itReadsDescriptionReferencesInOrderAndSkipsHiddenDescendants(): void
    {
        $this->page->setContent(<<<'HTML'
            <style>.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }</style>
            <input id="note" aria-describedby="hint hint counter">
            <span id="counter"><span aria-hidden="true">39 / 40</span><span class="sr-only">39 av 40 tegn</span></span>
            <span id="hint">One line.</span>
            HTML);

        $note = Expect::locator($this->page->locator('#note'));
        $once = new AssertionOptions(timeoutMs: 0);
        $note->toHaveAccessibleDescription('One line. 39 av 40 tegn', $once);
        $note->not()->toHaveAccessibleDescription('One line. 39 / 4039 av 40 tegn', $once);

        $this->expectException(AssertionException::class);
        $note->not()->toHaveAccessibleDescription('ONE LINE. 39 av 40 tegn', new AssertionOptions(timeoutMs: 0, ignoreCase: true));
    }

    #[Test]
    public function itChecksTheSameDescriptionThroughNestedLocatorDecorators(): void
    {
        $this->page->setContent(<<<'HTML'
            <input aria-describedby="hint">
            <span id="hint">One line.<br><span aria-hidden="true">39 / 40</span>39 of 40 characters</span>
            HTML);

        $input = $this->page->locator('input');
        $field = new class($input) extends LocatorDecorator {};
        $wrapped = new class($field) extends LocatorDecorator {};
        $once = new AssertionOptions(timeoutMs: 0);
        foreach ([$input, $wrapped] as $locator) {
            Expect::locator($locator)->toHaveAccessibleDescription('One line. 39 of 40 characters', $once);
        }

        $this->expectException(AssertionException::class);
        Expect::locator($wrapped)->not()->toHaveAccessibleDescription('One line. 39 of 40 characters', $once);
    }

    #[Test]
    public function itKeepsDirectlyReferencedHiddenDescriptionsAheadOfInlineText(): void
    {
        $this->page->setContent(<<<'HTML'
            <input id="ref" aria-describedby="direct" aria-description="Inline" title="Title">
            <span id="direct" hidden>Direct <span hidden>child</span></span>
            <input id="mixed" aria-describedby="mixed-ref">
            <span id="mixed-ref">Visible <span style="display:none">hidden</span><span hidden>hidden</span><span style="visibility:hidden">hidden</span><span> end</span></span>
            <input id="missing" aria-describedby="absent" aria-description="Inline">
            <input id="hidden-ref" aria-describedby="hidden"><span id="hidden" aria-hidden="true">Direct <span aria-hidden="true">child</span></span>
            <input id="inherited-ref" aria-describedby="inherited">
            <div aria-hidden="true"><span id="inherited">Parent <span aria-hidden="true">child</span></span></div>
            HTML);

        $once = new AssertionOptions(timeoutMs: 0);
        Expect::locator($this->page->locator('#ref'))->toHaveAccessibleDescription('Direct child', $once);
        Expect::locator($this->page->locator('#hidden-ref'))->toHaveAccessibleDescription('Direct child', $once);
        Expect::locator($this->page->locator('#inherited-ref'))->toHaveAccessibleDescription('Parent child', $once);
        Expect::locator($this->page->locator('#mixed'))->toHaveAccessibleDescription('Visible end', $once);
        Expect::locator($this->page->locator('#missing'))->toHaveAccessibleDescription('', $once);

        $this->assertTrue(true);
    }

    #[Test]
    public function itReportsTheDescriptionComputedByPlaywright(): void
    {
        $this->page->setContent(<<<'HTML'
            <input aria-describedby="hint">
            <div id="hint">A<br>B<div>C</div><span aria-label="D">Ignored</span></div>
            HTML);

        $field = Expect::locator($this->page->locator('input'));
        $once = new AssertionOptions(timeoutMs: 0);
        $field->toHaveAccessibleDescription('A B C D', $once);
        try {
            $field->toHaveAccessibleDescription('ABCIgnored', $once);
            $this->fail('The description differs from textContent.');
        } catch (AssertionException $error) {
            $this->assertSame('A B C D', $error->actual);
            $this->assertSame('ABCIgnored', $error->expected);
            $this->assertStringContainsString('A B C D', $error->getMessage());
        }
    }

    #[Test]
    public function itRetriesUntilTheDescriptionChanges(): void
    {
        $this->page->setContent(<<<'HTML'
            <input aria-description="Waiting">
            <script>setTimeout(() => document.querySelector('input').setAttribute('aria-description', 'Ready'), 100)</script>
            HTML);

        $field = Expect::locator($this->page->locator('input'));
        $field->toHaveAccessibleDescription('Ready', new AssertionOptions(timeoutMs: 2000, intervalMs: 25));

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('Custom failure');
        $field->toHaveAccessibleDescription('Waiting', new AssertionOptions(timeoutMs: 0, message: 'Custom failure'));
    }

    #[Test]
    public function itDoesNotNegateAMissingDescriptionTarget(): void
    {
        $this->expectException(AssertionException::class);
        Expect::locator($this->page->locator('#missing'))->not()->toHaveAccessibleDescription('Hint', new AssertionOptions(timeoutMs: 0));
    }

    #[Test]
    public function itRejectsAnAmbiguousDescriptionTarget(): void
    {
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('strict mode violation');
        Expect::locator($this->page->locator('input'))->not()->toHaveAccessibleDescription('Hint', new AssertionOptions(timeoutMs: 0));
    }

    #[Test]
    public function itReadsTheAccessibleErrorMessageOnlyFromAnInvalidElement(): void
    {
        Expect::locator($this->page->locator('#flagged-invalid'))->toHaveAccessibleErrorMessage('Value is required');
        Expect::locator($this->page->locator('#constraint-invalid'))->toHaveAccessibleErrorMessage('Value is required');
        Expect::locator($this->page->locator('#not-invalid'))->toHaveAccessibleErrorMessage('');
        Expect::locator($this->page->locator('#not-invalid'))
            ->not()->toHaveAccessibleErrorMessage('Value is required', new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }

    #[Test]
    public function itMatchesTheAriaSnapshotOfASubtree(): void
    {
        Expect::locator($this->page->locator('#snapshot'))->toMatchAriaSnapshot(<<<'YAML'
            - list:
              - listitem: One
              - listitem: Two
            YAML);

        Expect::locator($this->page->locator('#snapshot'))->not()->toMatchAriaSnapshot(<<<'YAML'
            - list:
              - listitem: One
            YAML, new AssertionOptions(timeoutMs: 0));

        $this->assertTrue(true);
    }
}
