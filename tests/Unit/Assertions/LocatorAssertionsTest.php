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

namespace Playwright\Tests\Unit\Assertions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Playwright\Assertions\AssertionOptions;
use Playwright\Assertions\Failure\AssertionException;
use Playwright\Assertions\Internal\ScreenshotExpectation;
use Playwright\Assertions\LocatorAssertions;
use Playwright\Assertions\Options\ToHaveScreenshotOptions;
use Playwright\Exception\PlaywrightException;
use Playwright\Locator\Locator;
use Playwright\Locator\LocatorDecorator;
use Playwright\Locator\LocatorInterface;
use Playwright\Regex;
use Playwright\Tracing\TracingInterface;
use Playwright\Transport\TransportInterface;

#[CoversClass(LocatorAssertions::class)]
final class LocatorAssertionsTest extends TestCase
{
    public function testToBeAttached(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('isAttached')->willReturn(true);

        $assertions = new LocatorAssertions($locator);

        $this->assertSame($assertions, $assertions->toBeAttached());
    }

    public function testModifiersAreFluent(): void
    {
        $assertions = new LocatorAssertions($this->createMock(LocatorInterface::class));

        $this->assertSame($assertions, $assertions->withTimeout(100));
        $this->assertSame($assertions, $assertions->withPollInterval(10));
    }

    public function testToBeAttachedRetriesAfterAnEvaluationError(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $calls = 0;
        $locator->expects($this->exactly(2))
            ->method('isAttached')
            ->willReturnCallback(static function () use (&$calls): bool {
                if (1 === ++$calls) {
                    throw new \RuntimeException('Detached during evaluation');
                }

                return true;
            });

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->withPollInterval(0)->toBeAttached(),
        );
    }

    public function testAStrictModeViolationFailsAtOnceWithThePlaywrightMessage(): void
    {
        $violation = new PlaywrightException("locator.isVisible: Error: strict mode violation: getByText('Administration') resolved to 2 elements:\n    1) <div>Administration</div>\n    2) <h1>Administration</h1>\n\nCall log:\n\e[2m    - checking visibility\e[22m\n");
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('isVisible')->willThrowException($violation);

        try {
            (new LocatorAssertions($locator))->toBeVisible();
            $this->fail('A strict mode violation must fail the assertion.');
        } catch (AssertionException $exception) {
            $this->assertStringStartsWith("Expected locator to be visible.\nlocator.isVisible: Error: strict mode violation", $exception->getMessage());
            $this->assertStringContainsString('2) <h1>Administration</h1>', $exception->getMessage());
            $this->assertStringEndsWith('    - checking visibility', $exception->getMessage());
            $this->assertStringNotContainsString("\e", $exception->getMessage());
            $this->assertSame($violation, $exception->getPrevious());
        }
    }

    public function testAStrictModeViolationFailsANegatedAssertionAtOnce(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('isVisible')
            ->willThrowException(new PlaywrightException('strict mode violation: resolved to 2 elements'));

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator to be hidden.\nstrict mode violation: resolved to 2 elements");

        (new LocatorAssertions($locator))->not()->toBeVisible();
    }

    public function testAStrictModeViolationKeepsACustomMessage(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('isVisible')->willThrowException(new PlaywrightException('strict mode violation: resolved to 2 elements'));

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("The heading is shown.\nstrict mode violation: resolved to 2 elements");

        (new LocatorAssertions($locator))->toBeVisible(new AssertionOptions(message: 'The heading is shown.'));
    }

    public function testToBeEditable(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('isEditable')->willReturn(true);

        $assertions = new LocatorAssertions($locator);

        $this->assertSame($assertions, $assertions->toBeEditable());
    }

    public function testToBeAttachedResetsNegationAfterFailure(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->exactly(2))->method('isAttached')->willReturn(true);
        $assertions = new LocatorAssertions($locator);

        try {
            $assertions->not()->toBeAttached(new AssertionOptions(timeoutMs: 0));
            $this->fail('Expected the negated assertion to fail.');
        } catch (AssertionException $exception) {
            $this->assertSame('Expected locator to be detached.', $exception->getMessage());
        }

        $this->assertSame($assertions, $assertions->toBeAttached());
    }

    public function testToBeEditableResetsNegationAfterFailure(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->exactly(2))->method('isEditable')->willReturn(true);
        $assertions = new LocatorAssertions($locator);

        try {
            $assertions->not()->toBeEditable(new AssertionOptions(timeoutMs: 0));
            $this->fail('Expected the negated assertion to fail.');
        } catch (AssertionException $exception) {
            $this->assertSame('Expected locator not to be editable.', $exception->getMessage());
        }

        $this->assertSame($assertions, $assertions->toBeEditable());
    }

    public function testToBeInViewportUsesConfiguredRatio(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), 0.5)
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toBeInViewport(new AssertionOptions(ratio: 0.5)));
    }

    public function testToBeInViewportRejectsAnInvalidRatio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LocatorAssertions($this->createMock(LocatorInterface::class)))->toBeInViewport(new AssertionOptions(ratio: 1.1));
    }

    public function testToHaveTextMatchesExactlyInTheCanonicalApi(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('textContent')->willReturn('Exact text');

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveText('Exact text'));
    }

    public function testToHaveTextRejectsInvalidListEntries(): void
    {
        $locator = $this->createStub(LocatorInterface::class);
        $this->expectException(\InvalidArgumentException::class);
        (new LocatorAssertions($locator))->toHaveText(['First', 2]);
    }

    #[TestWith([null])]
    #[TestWith([['matches' => true, 'texts' => [null, 'Cart']]])]
    public function testInvalidPatternResultCannotPassANegatedAssertion(mixed $result): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('evaluateAll')->willReturn($result);
        $this->expectException(AssertionException::class);
        (new LocatorAssertions($locator))->withTimeout(0)->not()->toHaveText(new Regex('/items/'));
    }

    public function testCustomLocatorPreservesMixedTextExpectations(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->exactly(2))->method('evaluateAll')->willReturn(
            ['matches' => true, 'texts' => ['First   item', 'Paid']],
            ['matches' => false, 'texts' => ['First item', 'Pending']],
        );
        $assertions = (new LocatorAssertions($locator))->withTimeout(0);
        $expected = ['First item', new Regex('/Paid/')];
        $assertions->toHaveText($expected);
        $assertions->not()->toHaveText($expected);
    }

    public function testToHaveTextSupportsMultipleInnerTexts(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('allInnerTexts')->willReturn(['First', 'Second']);

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->toHaveText(
                ['First', 'Second'],
                new AssertionOptions(useInnerText: true),
            ),
        );
    }

    public function testToHaveTextFailsOnAPartialTextAndPointsToToContainText(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Hello world');

        try {
            (new LocatorAssertions($locator))->toHaveText('Hello', new AssertionOptions(timeoutMs: 0));
            $this->fail('A partial text must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame(
                "Expected locator to have text.\nExpected: \"Hello\"\nReceived: \"Hello world\"\nThe element contains the expected text: use toContainText() for a partial match.",
                $e->getMessage(),
            );
            $this->assertSame('Hello world', $e->actual);
        }
    }

    public function testToHaveTextReportsTheTextFromTheLastAttempt(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Waiting', 'Done');

        try {
            (new LocatorAssertions($locator))->toHaveText('Done', new AssertionOptions(timeoutMs: 0));
            $this->fail('The only attempt saw "Waiting".');
        } catch (AssertionException $e) {
            $this->assertSame('Waiting', $e->actual);
            $this->assertStringNotContainsString('toContainText()', $e->getMessage());
        }
    }

    public function testToHaveTextFailureOnADifferentTextHasNoPartialMatchHint(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Hello world');

        try {
            (new LocatorAssertions($locator))->toHaveText('Goodbye', new AssertionOptions(timeoutMs: 0));
            $this->fail('A different text must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertStringNotContainsString('toContainText()', $e->getMessage());
        }
    }

    public function testToHaveTextFailureOnAnEmptyExpectedTextHasNoPartialMatchHint(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Hello world');

        try {
            (new LocatorAssertions($locator))->toHaveText('', new AssertionOptions(timeoutMs: 0));
            $this->fail('A non-empty text must not satisfy toHaveText(\'\').');
        } catch (AssertionException $e) {
            $this->assertStringNotContainsString('toContainText()', $e->getMessage());
        }
    }

    public function testNegatedToHaveTextPassesOnAPartialText(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Hello world');

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->not()->toHaveText('Hello', new AssertionOptions(timeoutMs: 0)),
        );
    }

    public function testNegatedToHaveTextFailsOnTheSameTextWithOtherWhitespace(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn("  Hello\n   world ");

        try {
            (new LocatorAssertions($locator))->not()->toHaveText('Hello world', new AssertionOptions(timeoutMs: 0));
            $this->fail('The same text with other whitespace must fail a negated toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator not to have text.\nExpected: not \"Hello world\"\nReceived: \"  Hello\\n   world \"", $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTextsEqualAfterWhitespaceNormalization(): iterable
    {
        yield 'line breaks and indentation' => ["  Hello\n   world ", 'Hello world'];
        yield 'tabs' => ["Hello\t\tworld", 'Hello world'];
        yield 'whitespace in the expected text' => ['Hello world', "  Hello \n world  "];
        yield 'non-breaking space' => ["Hello\u{a0}world", 'Hello world'];
        yield 'zero-width space and soft hyphen' => ["Hel\u{200b}lo wo\u{ad}rld", 'Hello world'];
        yield 'only whitespace' => [" \n\t ", ''];
    }

    #[DataProvider('provideTextsEqualAfterWhitespaceNormalization')]
    public function testToHaveTextNormalizesWhitespace(string $actual, string $expected): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn($actual);

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->toHaveText($expected, new AssertionOptions(timeoutMs: 0)),
        );
    }

    public function testToHaveTextNormalizesWhitespaceOfTheInnerText(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('innerText')->willReturn("Hello\n\nworld");

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->toHaveText('Hello world', new AssertionOptions(timeoutMs: 0, useInnerText: true)),
        );
    }

    public function testToHaveTextNormalizesWhitespaceInTheListForm(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('allTextContents')->willReturn(["  First\n item ", "Second\titem"]);

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->toHaveText(['First item', ' Second  item '], new AssertionOptions(timeoutMs: 0)),
        );
    }

    public function testToHaveTextListFormMatchesEachTextWhole(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('allTextContents')->willReturn(['First item', 'Second item']);

        $this->expectException(AssertionException::class);

        (new LocatorAssertions($locator))->toHaveText(['First', 'Second'], new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveTextListFormRequiresTheSameCount(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('allTextContents')->willReturn(['First', 'Second', 'Third']);

        $this->expectException(AssertionException::class);

        (new LocatorAssertions($locator))->toHaveText(['First', 'Second'], new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveTextFailureShowsTheExpectedAndReceivedText(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn('Price: 12.50 €');

        try {
            (new LocatorAssertions($locator))->toHaveText('Price: 12,50 €', new AssertionOptions(timeoutMs: 0));
            $this->fail('A different text must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator to have text.\nExpected: \"Price: 12,50 €\"\nReceived: \"Price: 12.50 €\"", $e->getMessage());
            $this->assertSame('Price: 12.50 €', $e->actual);
            $this->assertSame('Price: 12,50 €', $e->expected);
        }
    }

    public function testToHaveTextFailureShowsAPatternAndTheTextsOfAList(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('evaluateAll')->willReturn(['matches' => false, 'texts' => ['Cart', 'No items']]);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator to have text.\nExpected: [\"Cart\", /^\\d+ items$/]\nReceived: [\"Cart\", \"No items\"]");

        (new LocatorAssertions($locator))->toHaveText(['Cart', new Regex('/^\d+ items$/')], new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveTextFailureShowsTheRegexPattern(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('evaluateAll')->willReturn(['matches' => false, 'texts' => ['Order pending']]);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator to have text.\nExpected: /^Order #\\d+$/i\nReceived: \"Order pending\"");

        (new LocatorAssertions($locator))->toHaveText(new Regex('/^Order #\d+$/i'), new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveTextFailureLeavesOutATextThatWasNotRead(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('evaluateAll')->willThrowException(new \RuntimeException('No matching element'));

        try {
            (new LocatorAssertions($locator))->toHaveText(new Regex('/items/'), new AssertionOptions(timeoutMs: 0));
            $this->fail('A missing element must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator to have text.\nExpected: /items/", $e->getMessage());
            $this->assertNull($e->actual);
        }
    }

    public function testToHaveAttributeFailureShowsAMissingAttributeAsNull(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('getAttribute')->willReturn(null);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator attribute \"href\" to match.\nExpected: \"/cart\"\nReceived: null");

        (new LocatorAssertions($locator))->toHaveAttribute('href', '/cart', new AssertionOptions(timeoutMs: 0));
    }

    public function testCustomFailureMessageKeepsTheExpectedAndReceivedValues(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('count')->willReturn(1);

        try {
            (new LocatorAssertions($locator))->toHaveCount(2, new AssertionOptions(timeoutMs: 0, message: 'The cart lists both products.'));
            $this->fail('One element must not satisfy toHaveCount(2).');
        } catch (AssertionException $e) {
            $this->assertSame("The cart lists both products.\nExpected: 2\nReceived: 1", $e->getMessage());
        }
    }

    public function testNativeToHaveTextFailureShowsTheReceivedText(): void
    {
        try {
            (new LocatorAssertions($this->locatorReceivingText('Price: 12.50 €')))->toHaveText('Price: 12,50 €');
            $this->fail('A different text must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator to have text.\nExpected: \"Price: 12,50 €\"\nReceived: \"Price: 12.50 €\"", $e->getMessage());
            $this->assertSame('Price: 12.50 €', $e->actual);
            $this->assertSame('Price: 12,50 €', $e->expected);
        }
    }

    public function testNegatedNativeToHaveTextFailureShowsTheUnwantedPattern(): void
    {
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator not to have text.\nExpected: not /^Order/\nReceived: \"Order #12\"");

        (new LocatorAssertions($this->locatorReceivingText('Order #12')))->not()->toHaveText(new Regex('/^Order/'));
    }

    public function testNativeToHaveTextFailureShowsBothLists(): void
    {
        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage("Expected locator to have text.\nExpected: [\"Cart\", \"Checkout\"]\nReceived: [\"Cart\"]");

        (new LocatorAssertions($this->locatorReceivingText(['Cart'])))->toHaveText(['Cart', 'Checkout']);
    }

    public function testToHaveTextFailureShowsTheValuesOfAKeyedList(): void
    {
        $expected = ['first' => 'Cart', 'second' => new Regex('/^Checkout/')];

        try {
            (new LocatorAssertions($this->locatorReceivingText(['Cart'])))->toHaveText($expected);
            $this->fail('A shorter list must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator to have text.\nExpected: [\"Cart\", /^Checkout/]\nReceived: [\"Cart\"]", $e->getMessage());
            $this->assertSame($expected, $e->expected);
        }
    }

    public function testNativeToHaveTextPointsToToContainTextBelowTheValues(): void
    {
        try {
            (new LocatorAssertions($this->locatorReceivingText('Hello world')))->toHaveText('Hello');
            $this->fail('A partial text must not satisfy toHaveText().');
        } catch (AssertionException $e) {
            $this->assertSame(
                "Expected locator to have text.\nExpected: \"Hello\"\nReceived: \"Hello world\"\nThe element contains the expected text: use toContainText() for a partial match.",
                $e->getMessage(),
            );
        }
    }

    /** @param string|list<string> $received */
    private function locatorReceivingText(string|array $received): Locator
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn(['value' => $received]);

        return new Locator($transport, 'page1', '#status');
    }

    public function testToContainTextNormalizesWhitespace(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('textContent')->willReturn("  Hello\n   world, again ");

        $assertions = new LocatorAssertions($locator);

        $this->assertSame($assertions, $assertions->toContainText('Hello world', new AssertionOptions(timeoutMs: 0)));
        $this->assertSame($assertions, $assertions->toContainText(" world,\n again", new AssertionOptions(timeoutMs: 0)));
    }

    public function testFailureStillThrowsWhenReadingTheActualValueFails(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $calls = 0;
        $locator->expects($this->exactly(2))
            ->method('count')
            ->willReturnCallback(static function () use (&$calls): int {
                if (1 === ++$calls) {
                    return 1;
                }

                throw new \RuntimeException('Gone');
            });

        try {
            (new LocatorAssertions($locator))->toHaveCount(2, new AssertionOptions(timeoutMs: 0));
            $this->fail('One element must not satisfy toHaveCount(2).');
        } catch (AssertionException $e) {
            $this->assertSame("Expected locator count to match.\nExpected: 2", $e->getMessage());
            $this->assertNull($e->actual);
        }
    }

    public function testToHaveJavaScriptPropertyUsesDeepNativeComparison(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['name' => 'state', 'expected' => ['ready' => true]])
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveJSProperty('state', ['ready' => true]));
    }

    public function testToHaveValuesNormalizesASingleExpectedValue(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'))
            ->willReturn(['second']);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveValues('second'));
    }

    public function testToHaveRoleRespectsNegationAndTimeout(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'))
            ->willReturn('button');

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->not()->toHaveRole('link', new AssertionOptions(timeoutMs: 0))
        );
    }

    public function testToContainClassEvaluatesEachClassToken(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['primary', 'active'])
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toContainClass('primary active'));
    }

    public function testToContainClassRejectsAnEmptyClassList(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LocatorAssertions($this->createMock(LocatorInterface::class)))->toContainClass('   ');
    }

    public function testToHaveAccessibleNameSendsTheExpectationToTheBrowser(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['kind' => 'name', 'expected' => 'Full name', 'ignoreCase' => false])
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveAccessibleName('Full name'));
    }

    public function testToHaveAccessibleNameForwardsTheIgnoreCaseOption(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['kind' => 'name', 'expected' => 'FULL NAME', 'ignoreCase' => true])
            ->willReturn(true);

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->toHaveAccessibleName('FULL NAME', new AssertionOptions(ignoreCase: true))
        );
    }

    public function testToHaveAccessibleNameFailsWithADescriptiveMessage(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('evaluate')->willReturn(false);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('Expected locator to have accessible name "Full name".');

        (new LocatorAssertions($locator))->toHaveAccessibleName('Full name', new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveAccessibleDescriptionSelectsTheDescriptionResolver(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['kind' => 'description', 'expected' => 'Hint', 'ignoreCase' => false])
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveAccessibleDescription('Hint'));
    }

    public function testToHaveAccessibleDescriptionFailsWithADescriptiveMessage(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('evaluate')->willReturn(false);

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('Expected locator to have accessible description "Hint".');

        (new LocatorAssertions($locator))->toHaveAccessibleDescription('Hint', new AssertionOptions(timeoutMs: 0));
    }

    public function testToHaveAccessibleErrorMessageSelectsTheErrorMessageResolver(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), ['kind' => 'errorMessage', 'expected' => 'Required', 'ignoreCase' => false])
            ->willReturn(true);

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toHaveAccessibleErrorMessage('Required'));
    }

    public function testToHaveAccessibleErrorMessageIsNegatable(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('evaluate')->willReturn(false);

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->not()->toHaveAccessibleErrorMessage('Required', new AssertionOptions(timeoutMs: 0))
        );
    }

    public function testToMatchAriaSnapshotIgnoresIndentationAndBlankLines(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('ariaSnapshot')->willReturn("- list:\n  - listitem: One\n");

        $expected = <<<'YAML'

                - list:
                  - listitem: One

            YAML;

        $this->assertInstanceOf(LocatorAssertions::class, (new LocatorAssertions($locator))->toMatchAriaSnapshot($expected));
    }

    public function testToMatchAriaSnapshotFailsOnADifferentTree(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->method('ariaSnapshot')->willReturn('- list:');

        $this->expectException(AssertionException::class);
        $this->expectExceptionMessage('Expected locator to match the ARIA snapshot.');

        (new LocatorAssertions($locator))->toMatchAriaSnapshot('- heading "One"', new AssertionOptions(timeoutMs: 0));
    }

    public function testToMatchAriaSnapshotIsNegatable(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())->method('ariaSnapshot')->willReturn('- list:');

        $this->assertInstanceOf(
            LocatorAssertions::class,
            (new LocatorAssertions($locator))->not()->toMatchAriaSnapshot('- heading "One"', new AssertionOptions(timeoutMs: 0))
        );
    }

    public function testToBeInViewportDefaultsToAnyVisiblePart(): void
    {
        $locator = $this->createMock(LocatorInterface::class);
        $locator->expects($this->once())
            ->method('evaluate')
            ->with($this->isType('string'), 0.0)
            ->willReturn(true);

        $assertions = new LocatorAssertions($locator);

        $this->assertSame($assertions, $assertions->toBeInViewport());
    }

    public function testToBeInViewportRejectsARatioAboveOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Viewport ratio must be between 0 and 1.');

        (new LocatorAssertions($this->createMock(LocatorInterface::class)))
            ->toBeInViewport(new AssertionOptions(ratio: 1.5));
    }

    public function testToBeInViewportRejectsANegativeRatio(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Viewport ratio must be between 0 and 1.');

        (new LocatorAssertions($this->createMock(LocatorInterface::class)))
            ->toBeInViewport(new AssertionOptions(ratio: -0.1));
    }

    /** @var list<string> */
    private array $dirs = [];

    public function testToHaveScreenshotNeedsAPlaywrightLocator(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('toHaveScreenshot() needs a Playwright\Locator\Locator created by Playwright PHP');

        (new LocatorAssertions($this->createStub(LocatorInterface::class)))->toHaveScreenshot('/tmp/card.png');
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('providePageOnlyOptions')]
    public function testToHaveScreenshotRejectsPageOnlyOptions(array $arguments): void
    {
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->never())->method('send');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The fullPage and clip options apply to a page screenshot');

        (new LocatorAssertions(new Locator($transport, 'page1', '#card')))->toHaveScreenshot('/tmp/card.png', new ToHaveScreenshotOptions(...$arguments));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function providePageOnlyOptions(): iterable
    {
        yield 'fullPage' => [['fullPage' => true]];
        yield 'clip' => [['clip' => ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10]]];
    }

    public function testToHaveScreenshotComparesWithTheBaselineInsideATracingGroup(): void
    {
        $path = $this->snapshotDir().'/card.png';
        file_put_contents($path, 'baseline');

        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())
            ->method('send')
            ->with($this->callback(static fn (array $payload): bool => 'locator.expectScreenshot' === $payload['action']
                && base64_encode('baseline') === $payload['expected']
                && 1234 === $payload['options']['timeout']
                && 'png' === $payload['options']['type']))
            ->willReturn(['errorMessage' => null]);

        $tracing = $this->createMock(TracingInterface::class);
        $tracing->expects($this->once())->method('group')->with('expect(#card).toHaveScreenshot');
        $tracing->expects($this->once())->method('groupEnd');

        $assertions = new LocatorAssertions(new Locator($transport, 'page1', '#card'), $tracing);

        $this->assertSame($assertions, $assertions->withTimeout(1234)->toHaveScreenshot($path));
    }

    public function testToHaveScreenshotUsesTheDecoratedLocatorInItsFrame(): void
    {
        $path = $this->snapshotDir().'/card.png';
        file_put_contents($path, 'baseline');
        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('send')
            ->with($this->callback(static fn (array $payload): bool => 'locator.expectScreenshot' === $payload['action']
                && '#card' === $payload['selector']
                && 'iframe#preview' === $payload['frameSelector']))
            ->willReturn(['errorMessage' => null]);

        $card = new Locator($transport, 'page1', '#card', 'iframe#preview');
        $scope = new class($card) extends LocatorDecorator {};
        $assertions = new LocatorAssertions(new class($scope) extends LocatorDecorator {});
        $this->assertSame($assertions, $assertions->toHaveScreenshot($path));
    }

    public function testToHaveScreenshotWritesFailureImagesInTheGivenDirectory(): void
    {
        $dir = $this->snapshotDir();
        $path = $dir.'/card.png';
        file_put_contents($path, 'baseline');
        $_SERVER[ScreenshotExpectation::UPDATE_ENV] = 'none';

        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn(['actual' => base64_encode('actual'), 'diff' => base64_encode('diff'), 'errorMessage' => 'different']);

        try {
            (new LocatorAssertions(new Locator($transport, 'page1', '#card'), null, $dir.'/out'))->toHaveScreenshot($path);
            $this->fail('A mismatch must fail the assertion.');
        } catch (AssertionException $e) {
            $this->assertNotNull($e->actual);
            $outputDir = dirname($e->actual);
        }

        $this->assertStringStartsWith($dir.'/out/', $outputDir);
        $this->assertSame('actual', file_get_contents($outputDir.'/card-actual.png'));
        $this->assertSame('diff', file_get_contents($outputDir.'/card-diff.png'));
        foreach (glob($outputDir.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($outputDir);
        rmdir($dir.'/out');
    }

    public function testToHaveScreenshotCannotBeNegatedAndResetsTheNegation(): void
    {
        $path = $this->snapshotDir().'/card.png';
        file_put_contents($path, 'baseline');

        $transport = $this->createMock(TransportInterface::class);
        $transport->expects($this->once())->method('send')->willReturn(['errorMessage' => null]);
        $assertions = new LocatorAssertions(new Locator($transport, 'page1', '#card'));

        try {
            $assertions->not()->toHaveScreenshot($path);
            $this->fail('A negated screenshot assertion must throw.');
        } catch (\LogicException $e) {
            $this->assertSame('toHaveScreenshot() cannot be negated.', $e->getMessage());
        }

        $this->assertSame($assertions, $assertions->toHaveScreenshot($path));
    }

    private function snapshotDir(): string
    {
        $dir = sys_get_temp_dir().'/pw-assertions-'.bin2hex(random_bytes(6));
        mkdir($dir);
        $this->dirs[] = $dir;

        return $dir;
    }

    protected function tearDown(): void
    {
        unset($_SERVER[ScreenshotExpectation::UPDATE_ENV]);
        foreach ($this->dirs as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
    }
}
