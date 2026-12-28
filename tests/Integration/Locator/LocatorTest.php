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

namespace Playwright\Tests\Integration\Locator;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Exception\PlaywrightException;
use Playwright\Locator\Locator;
use Playwright\Locator\Options\DropOptions;
use Playwright\Locator\Options\DropPayload;
use Playwright\Locator\Options\LocatorScreenshotOptions;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\RouteServerTestTrait;

#[CoversClass(Locator::class)]
class LocatorTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use RouteServerTestTrait;

    public static function setUpBeforeClass(): void
    {
    }

    public static function tearDownAfterClass(): void
    {
    }

    public function setUp(): void
    {
        $this->setUpPlaywright();
        $this->installRouteServer($this->page, [
            '/index.html' => <<<'HTML'
                <h1>Locator Test</h1>
                <input type="text" id="input-text" value="initial value">
                <input type="checkbox" id="input-checkbox">
                <button id="button-1">Button 1</button>
                <button id="button-2" disabled>Button 2</button>
                <div id="div-1" style="width: 50px; height: 50px; background-color: blue;"></div>
                <div id="div-2" style="display: none;">Hidden Div</div>
                <select id="select-1">
                    <option value="opt1">Option 1</option>
                    <option value="opt2">Option 2</option>
                </select>
                <p>First paragraph.</p>
                <p>Second paragraph.</p>
            HTML,
        ]);
        $this->page->goto($this->routeUrl('/index.html'));
    }

    public function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[Test]
    public function itPerformsClicks(): void
    {
        $this->page->locator('#button-1')->click();
        $this->page->locator('#button-1')->dblclick();
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function itClearsAndFillsInput(): void
    {
        $locator = $this->page->locator('#input-text');
        $this->assertEquals('initial value', $locator->inputValue());
        $locator->clear();
        $this->assertEquals('', $locator->inputValue());
        $locator->fill('new value');
        $this->assertEquals('new value', $locator->inputValue());
    }

    #[Test]
    public function itChecksVisibility(): void
    {
        $this->assertTrue($this->page->locator('#div-1')->isVisible());
        $this->assertFalse($this->page->locator('#div-2')->isVisible());
        $this->assertTrue($this->page->locator('#div-2')->isHidden());
    }

    #[Test]
    public function itChecksEnabledState(): void
    {
        $this->assertTrue($this->page->locator('#button-1')->isEnabled());
        $this->assertFalse($this->page->locator('#button-2')->isEnabled());
        $this->assertTrue($this->page->locator('#button-2')->isDisabled());
    }

    #[Test]
    public function itChecksCheckedState(): void
    {
        $locator = $this->page->locator('#input-checkbox');
        $this->assertFalse($locator->isChecked());
        $locator->check();
        $this->assertTrue($locator->isChecked());
        $locator->uncheck();
        $this->assertFalse($locator->isChecked());
    }

    #[Test]
    public function itGetsTextContent(): void
    {
        $this->assertEquals('Button 1', $this->page->locator('#button-1')->textContent());
        $this->assertEquals('Second paragraph.', $this->page->locator('p')->last()->textContent());
    }

    #[Test]
    public function itGetsInnerTextAndHtml(): void
    {
        $this->assertEquals('Locator Test', $this->page->locator('h1')->innerText());
        $this->assertEquals('Locator Test', $this->page->locator('h1')->innerHTML());
    }

    #[Test]
    public function itGetsAnAttribute(): void
    {
        $this->assertEquals('input-text', $this->page->locator('#input-text')->getAttribute('id'));
        $this->assertNull($this->page->locator('#input-text')->getAttribute('non-existent'));
    }

    #[Test]
    public function itCountsElements(): void
    {
        $this->assertEquals(2, $this->page->locator('p')->count());
    }

    #[Test]
    public function itSelectsOptions(): void
    {
        $locator = $this->page->locator('#select-1');
        $result = $locator->selectOption('opt2');
        $this->assertEquals(['opt2'], $result);
        $this->assertEquals('opt2', $locator->inputValue());
    }

    #[Test]
    public function itWaitsForElement(): void
    {
        $this->page->locator('#div-1')->waitFor();
        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function itHoversOverAnElement(): void
    {
        $locator = $this->page->locator('#div-1');

        $locator->hover();

        $this->assertTrue($locator->isVisible());
    }

    #[Test]
    public function itTakesAScreenshotOfAnElement(): void
    {
        $binary = $this->page->locator('#div-1')->screenshot();
        $this->assertIsString($binary);
        $this->assertNotEmpty($binary);

        $this->assertStringStartsWith(base64_decode('iVBORw0KGgo='), base64_decode($binary));
    }

    #[Test]
    public function itTakesAWebpScreenshotOfAnElement(): void
    {
        $binary = $this->page->locator('#div-1')->screenshot(options: new LocatorScreenshotOptions(type: 'webp'));
        $this->assertIsString($binary);

        $image = (string) base64_decode($binary);
        $this->assertSame('RIFF', substr($image, 0, 4));
        $this->assertSame('WEBP', substr($image, 8, 4));
    }

    #[Test]
    public function itMasksLocatorsInAnElementScreenshot(): void
    {
        $this->page->setContent('<body style="margin:0"><div id="card" style="width:80px;height:80px;background:#fff"><div class="ad" style="width:40px;height:40px;background:#f00"></div></div></body>');

        $binary = $this->page->locator('#card')->screenshot(options: new LocatorScreenshotOptions(mask: [$this->page->locator('.ad')], maskColor: '#00FF00'));
        $this->assertIsString($binary);

        $image = imagecreatefromstring((string) base64_decode($binary));
        $this->assertNotFalse($image);
        $this->assertSame(0x00FF00, imagecolorat($image, 20, 20) & 0xFFFFFF);
        $this->assertSame(0xFFFFFF, imagecolorat($image, 60, 60) & 0xFFFFFF);
    }

    #[Test]
    public function itEvaluatesElementTagNameAndCss(): void
    {
        $tagName = $this->page->locator('h1')->evaluate('element => element.tagName');
        $this->assertEquals('H1', $tagName);

        $width = $this->page->locator('#div-1')->evaluate('element => window.getComputedStyle(element).width');
        $this->assertEquals('50px', $width);
    }

    #[Test]
    #[DataProvider('failingEvaluationExpressions')]
    public function itPropagatesEvaluationErrors(string $expression): void
    {
        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('locator evaluation failed');

        $this->page->locator('h1')->evaluate($expression);
    }

    /** @return iterable<string, array{string}> */
    public static function failingEvaluationExpressions(): iterable
    {
        yield 'synchronous throw' => ['element => { throw new Error("locator evaluation failed"); }'];
        yield 'rejected promise' => ['element => Promise.reject(new Error("locator evaluation failed"))'];
        yield 'runtime syntax error' => ['element => { throw new SyntaxError("locator evaluation failed"); }'];
    }

    #[Test]
    public function itEvaluatesANullReturningExpressionOnlyOnce(): void
    {
        $this->page->evaluate('window.evaluationCount = 0;');

        $this->assertNull($this->page->locator('h1')->evaluate('void (++window.evaluationCount)'));
        $this->assertSame(1, $this->page->evaluate('window.evaluationCount'));
    }

    #[Test]
    public function itEvaluatesFunctionsAndScripts(): void
    {
        $locator = $this->page->locator('h1');

        $this->assertSame('H1:42', $locator->evaluate('function (element, arg) { return element.tagName + ":" + arg; }', 42));
        $this->assertSame('H1:42', $locator->evaluate('/* comment */ async /* comment */ function (element, arg) { return element.tagName + ":" + arg; }', 42));
        $this->assertSame(42, $locator->evaluate('var evaluationValue = 21; evaluationValue * 2;'));
        $this->assertSame(42, $locator->evaluate('{ answer: 42 }'));
        $this->assertNull($locator->evaluate('element => null'));
    }

    #[Test]
    public function itEvaluatesAHandleForTheMatchedElement(): void
    {
        $this->page->setContent('<div id="target" data-value="42">Target</div>');

        $handle = $this->page->locator('#target')->evaluateHandle('(element) => ({ value: element.dataset.value })');

        $this->assertSame(['value' => '42'], $handle->jsonValue());
        $handle->dispose();
    }

    #[Test]
    public function itWaitsForAFunctionAgainstTheMatchedElement(): void
    {
        $this->page->setContent(
            '<div id="status">loading</div>'
            .'<script>setTimeout(() => document.querySelector("#status").textContent = "ready", 50)</script>'
        );

        $locator = $this->page->locator('#status');

        $this->assertSame($locator, $locator->waitForFunction(
            '(element) => element.textContent === "ready"',
            null,
            ['timeout' => 2000.0],
        ));
    }

    #[Test]
    public function itKeepsWaitingWhileALocatorFunctionReturnsFalse(): void
    {
        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('Timeout 200ms exceeded');

        $this->page->locator('#div-1')->waitForFunction('(element) => false', null, ['timeout' => 200]);
    }

    #[Test]
    public function itPassesTheElementAndTheArgumentToALocatorFunction(): void
    {
        $this->page->setContent('<div id="status">ready</div>');
        $locator = $this->page->locator('#status');

        $this->assertSame($locator, $locator->waitForFunction(
            '(element, text) => element.textContent === text',
            'ready',
            ['timeout' => 1000],
        ));
    }

    #[Test]
    public function itExposesThePageItResolvesAgainst(): void
    {
        $this->assertSame($this->page, $this->page->locator('#button-1')->page());
        $this->assertSame($this->page, $this->page->locator('#button-1')->first()->page());
    }

    #[Test]
    public function itBlursAnElement(): void
    {
        $this->page->evaluate(<<<'JS'
            () => {
                const el = document.querySelector('#input-text');
                if (el) {
                    el.addEventListener('blur', () => { document.body.dataset.blurred = '1'; }, { once: true });
                }
            }
        JS);

        $locator = $this->page->locator('#input-text');
        $locator->focus();
        $locator->blur();

        $blurred = $this->page->evaluate('() => document.body.dataset.blurred || null');
        $this->assertSame('1', $blurred);
    }

    #[Test]
    public function itPerformsDragAndDrop(): void
    {
        // Add drag and drop HTML elements
        $this->page->evaluate(<<<'JS'
            () => {
                const container = document.createElement('div');
                container.innerHTML = `
                    <div id="draggable" 
                         draggable="true" 
                         style="width: 50px; height: 50px; background: red; margin: 10px;"
                         data-status="source">
                        Drag me
                    </div>
                    <div id="dropzone" 
                         style="width: 150px; height: 150px; background: lightblue; margin: 10px; border: 2px dashed #ccc;"
                         data-status="target">
                        Drop here
                    </div>
                `;
                
                const dropzone = container.querySelector('#dropzone');
                dropzone.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                });
                
                dropzone.addEventListener('drop', (e) => {
                    e.preventDefault();
                    const draggable = document.querySelector('#draggable');
                    dropzone.appendChild(draggable);
                    dropzone.dataset.status = 'dropped';
                });
                
                document.body.appendChild(container);
            }
        JS);

        $draggable = $this->page->locator('#draggable');
        $dropzone = $this->page->locator('#dropzone');

        // Verify initial state
        $this->assertEquals('source', $draggable->getAttribute('data-status'));
        $this->assertEquals('target', $dropzone->getAttribute('data-status'));

        // Perform drag and drop
        $draggable->dragTo($dropzone);

        // Verify the drop was successful
        $this->assertEquals('dropped', $dropzone->getAttribute('data-status'));
    }

    #[Test]
    public function itPerformsDragAndDropWithOptions(): void
    {
        // Add drag and drop HTML elements
        $this->page->evaluate(<<<'JS'
            () => {
                const container = document.createElement('div');
                container.innerHTML = `
                    <div id="precise-draggable" 
                         draggable="true" 
                         style="width: 100px; height: 100px; background: green; margin: 20px;"
                         data-drag-count="0">
                        Precise drag
                    </div>
                    <div id="precise-dropzone" 
                         style="width: 200px; height: 200px; background: lightyellow; margin: 20px; border: 2px solid #999;"
                         data-drops="0">
                        Precise drop zone
                    </div>
                `;
                
                const dropzone = container.querySelector('#precise-dropzone');
                dropzone.addEventListener('dragover', (e) => {
                    e.preventDefault();
                });
                
                dropzone.addEventListener('drop', (e) => {
                    e.preventDefault();
                    const currentDrops = parseInt(dropzone.dataset.drops) + 1;
                    dropzone.dataset.drops = currentDrops.toString();
                });
                
                document.body.appendChild(container);
            }
        JS);

        $draggable = $this->page->locator('#precise-draggable');
        $dropzone = $this->page->locator('#precise-dropzone');

        // Perform drag and drop with specific positions
        $draggable->dragTo($dropzone, [
            'sourcePosition' => ['x' => 50, 'y' => 50], // center of draggable
            'targetPosition' => ['x' => 100, 'y' => 100], // center of dropzone
        ]);

        // Verify the drop was successful
        $this->assertEquals('1', $dropzone->getAttribute('data-drops'));
    }

    #[Test]
    public function itUsesGetByTextChaining(): void
    {
        $this->page->setContent('<div class="container"><button>Submit</button></div>');
        $locator = $this->page->locator('.container')->getByText('Submit');
        $this->assertSame('Submit', $locator->textContent());
    }

    #[Test]
    public function itUsesGetByRoleChaining(): void
    {
        $this->page->setContent('<div class="form"><button role="button">Click</button></div>');
        $locator = $this->page->locator('.form')->getByRole('button');
        $this->assertSame('Click', $locator->textContent());
    }

    #[Test]
    public function itUsesGetByPlaceholderChaining(): void
    {
        $this->page->setContent('<form><input placeholder="Enter email" /></form>');
        $locator = $this->page->locator('form')->getByPlaceholder('Enter email');
        $locator->fill('test@example.com');
        $this->assertSame('test@example.com', $locator->inputValue());
    }

    #[Test]
    public function itUsesGetByTestIdChaining(): void
    {
        $this->page->setContent('<div class="wrapper"><span data-testid="status">Active</span></div>');
        $locator = $this->page->locator('.wrapper')->getByTestId('status');
        $this->assertSame('Active', $locator->textContent());
    }

    #[Test]
    public function itUsesGetByAltTextChaining(): void
    {
        $this->page->setContent('<div class="images"><img src="/test.png" alt="Test Image" /></div>');
        $locator = $this->page->locator('.images')->getByAltText('Test Image');
        $this->assertSame('Test Image', $locator->getAttribute('alt'));
    }

    #[Test]
    public function itUsesGetByTitleChaining(): void
    {
        $this->page->setContent('<nav><a href="#" title="Home Page">Home</a></nav>');
        $locator = $this->page->locator('nav')->getByTitle('Home Page');
        $this->assertSame('Home', $locator->textContent());
    }

    #[Test]
    public function testClickWithOptionsObject(): void
    {
        $this->page->setContent('<button id="btn" onclick="window.clicked = (window.clicked || 0) + 1">Click me</button>');
        $locator = $this->page->locator('#btn');

        $locator->click(new \Playwright\Locator\Options\ClickOptions(clickCount: 2));

        $clicked = $this->page->evaluate('window.clicked');
        $this->assertEquals(2, $clicked);
    }

    #[Test]
    public function testTypeWithOptionsObject(): void
    {
        $this->page->setContent('<input id="input" type="text" />');
        $locator = $this->page->locator('#input');

        $locator->type('hello', new \Playwright\Locator\Options\TypeOptions(delay: 10.0));

        $this->assertEquals('hello', $locator->inputValue());
    }

    #[Test]
    public function testScrollIntoViewIfNeeded(): void
    {
        $this->page->setContent('<div style="height: 3000px"></div><button id="target">Target</button>');
        $locator = $this->page->locator('#target');

        $locator->scrollIntoViewIfNeeded();

        $this->assertTrue($this->page->evaluate('() => document.querySelector("#target").getBoundingClientRect().top < window.innerHeight'));
    }

    #[Test]
    public function testPressSequentiallyWithOptionsObject(): void
    {
        $this->page->setContent('<input id="input" type="text" />');
        $locator = $this->page->locator('#input');

        $locator->pressSequentially('hello', new \Playwright\Locator\Options\TypeOptions(delay: 10.0));

        $this->assertSame('hello', $locator->inputValue());
    }

    #[Test]
    public function testAriaSnapshotAndBoundingBox(): void
    {
        $this->page->setContent('<button id="save" style="width: 100px; height: 40px">Save</button>');

        $snapshot = $this->page->locator('#save')->ariaSnapshot();
        $box = $this->page->locator('#save')->boundingBox();

        $this->assertStringContainsString('button', $snapshot);
        $this->assertStringContainsString('Save', $snapshot);
        $this->assertNotNull($box);
        $this->assertGreaterThan(0, $box['width']);
        $this->assertGreaterThan(0, $box['height']);
    }

    #[Test]
    public function testDispatchEventAndEvaluateAll(): void
    {
        $this->page->setContent(<<<'HTML'
            <button class="action">One</button>
            <button class="action">Two</button>
            <output id="result"></output>
            <script>
                document.querySelector('.action').addEventListener('click', event => {
                    document.querySelector('#result').textContent = String(event.detail);
                });
            </script>
        HTML);

        $actions = $this->page->locator('.action');
        $actions->first()->dispatchEvent('click', ['detail' => 42]);

        $this->assertSame('42', $this->page->locator('#result')->textContent());
        $this->assertSame(['One', 'Two'], $actions->evaluateAll('elements => elements.map(element => element.textContent)'));
    }

    #[Test]
    public function testHighlightSelectTextAndSetChecked(): void
    {
        $this->page->setContent('<input id="field" value="content"><input id="toggle" type="checkbox">');

        $field = $this->page->locator('#field');
        $field->highlight();
        $field->selectText();

        $this->assertSame([0, 7], $this->page->evaluate('() => { const field = document.querySelector("#field"); return [field.selectionStart, field.selectionEnd]; }'));

        $toggle = $this->page->locator('#toggle');
        $toggle->setChecked(true);
        $this->assertTrue($toggle->isChecked());
        $toggle->setChecked(false);
        $this->assertFalse($toggle->isChecked());
    }

    #[Test]
    public function testTap(): void
    {
        $this->context->close();
        $this->context = $this->browser->newContext(['hasTouch' => true]);
        $this->page = $this->context->newPage();
        $this->page->setContent('<button id="tap" onclick="document.body.dataset.tapped = \'yes\'">Tap</button>');

        $this->page->locator('#tap')->tap();

        $this->assertSame('yes', $this->page->evaluate('() => document.body.dataset.tapped'));
    }

    #[Test]
    public function testUncheckWithOptionsObject(): void
    {
        $this->page->setContent('<input id="checkbox" type="checkbox" checked />');
        $locator = $this->page->locator('#checkbox');

        $locator->uncheck(new \Playwright\Locator\Options\UncheckOptions(force: true));

        $this->assertFalse($locator->isChecked());
    }

    #[Test]
    public function itHidesTheHighlightItPainted(): void
    {
        $this->page->setContent('<input id="field" value="content">');
        $field = $this->page->locator('#field');

        $field->highlight();
        $field->hideHighlight();

        // The overlay lives in a closed shadow root, so the page cannot observe it;
        // what this checks is that the command round-trips and leaves the page usable.
        $field->fill('typed');
        $this->assertSame('typed', $field->inputValue());
    }

    #[Test]
    public function itNormalizesASelectorToAUserFacingOne(): void
    {
        $this->page->setContent('<div class="wrapper"><button class="x1y2">Save</button></div>');

        $normalized = $this->page->locator('.wrapper .x1y2')->normalize();

        $this->assertStringContainsString('internal:role=button', $normalized->getSelector());
        $this->assertSame('Save', $normalized->textContent());
    }

    #[Test]
    public function itDropsClipboardData(): void
    {
        $this->installDropZone();

        $this->page->locator('#dropzone')->drop(['data' => [
            'text/plain' => 'hello world',
            'text/uri-list' => 'https://example.com',
        ]]);

        $this->assertSame('hello world', $this->page->locator('#text')->textContent());
        $this->assertSame('https://example.com', $this->page->locator('#uri')->textContent());
    }

    #[Test]
    public function itDropsAnInMemoryFile(): void
    {
        $this->installDropZone();

        $this->page->locator('#dropzone')->drop(new DropPayload(files: [
            ['name' => 'note.txt', 'mimeType' => 'text/plain', 'buffer' => 'inline bytes'],
        ]));

        $this->assertSame('note.txt:text/plain:12', $this->page->locator('#files')->textContent());
    }

    #[Test]
    public function itDropsAFileFromDiskAtAGivenPosition(): void
    {
        $this->installDropZone();

        $path = sys_get_temp_dir().'/pw-php-drop-'.bin2hex(random_bytes(6)).'.txt';
        file_put_contents($path, 'on disk');

        try {
            $this->page->locator('#dropzone')->drop(
                ['files' => $path],
                new DropOptions(position: ['x' => 10.0, 'y' => 10.0]),
            );

            $this->assertSame(basename($path).':text/plain:7', $this->page->locator('#files')->textContent());
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function itFailsWhenTheTargetRejectsTheDrop(): void
    {
        $this->page->setContent('<div id="inert" style="width: 100px; height: 100px"></div>');

        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('did not call preventDefault()');

        $this->page->locator('#inert')->drop(['data' => ['text/plain' => 'x']], ['timeout' => 2000.0]);
    }

    /**
     * A drop zone that mirrors what it received into three outputs.
     */
    private function installDropZone(): void
    {
        $this->page->setContent(<<<'HTML'
            <div id="dropzone" style="width: 200px; height: 200px; border: 1px solid"></div>
            <output id="files"></output>
            <output id="text"></output>
            <output id="uri"></output>
            <script>
                const zone = document.querySelector('#dropzone');
                zone.addEventListener('dragover', event => event.preventDefault());
                zone.addEventListener('drop', event => {
                    event.preventDefault();
                    const transfer = event.dataTransfer;
                    document.querySelector('#files').textContent =
                        Array.from(transfer.files).map(file => `${file.name}:${file.type}:${file.size}`).join(',');
                    document.querySelector('#text').textContent = transfer.getData('text/plain');
                    document.querySelector('#uri').textContent = transfer.getData('text/uri-list');
                });
            </script>
        HTML);
    }

    private static function findFreePort(): int
    {
        return 0;
    }
}
