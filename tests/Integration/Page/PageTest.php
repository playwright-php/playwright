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

namespace Playwright\Tests\Integration\Page;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Playwright\Console\ConsoleMessage;
use Playwright\Exception\PlaywrightException;
use Playwright\Network\RequestInterface;
use Playwright\Network\ResponseInterface;
use Playwright\Network\RouteInterface;
use Playwright\Page\Page;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\RouteServerTestTrait;

#[CoversClass(Page::class)]
class PageTest extends TestCase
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
            '/index.html' => '<!DOCTYPE html><html><head><title>Test Page</title></head><body><h1>Hello World</h1><a href="/page2.html">link</a><button id="test-btn" onclick="console.log(\'test\');">Test Button</button><input type="file" id="file-input" /><form id="test-form"><input type="text" name="username" placeholder="Username" /><button type="submit">Submit</button></form><script src="/script.js"></script></body></html>',
            '/page2.html' => '<h2>Page 2</h2>',
            '/script.js' => 'window.myVar = 123; window.testFunction = function(arg) { return "result:" + arg; };',
            '/style.css' => 'h1 { color: red; }',
        ]);
        $this->page->goto($this->routeUrl('/index.html'));
    }

    public function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    #[Test]
    public function itGetsThePageUrl(): void
    {
        $this->assertEquals($this->routeUrl('/index.html'), $this->page->url());
    }

    #[Test]
    public function itGetsThePageTitle(): void
    {
        $this->page->setContent('<title>My Title</title>');
        $this->assertEquals('My Title', $this->page->title());
    }

    #[Test]
    #[DataProvider('failingEvaluationExpressions')]
    public function itPropagatesEvaluationErrors(string $expression): void
    {
        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('page evaluation failed');

        $this->page->evaluate($expression);
    }

    /** @return iterable<string, array{string}> */
    public static function failingEvaluationExpressions(): iterable
    {
        yield 'synchronous throw' => ['() => { throw new Error("page evaluation failed"); }'];
        yield 'rejected promise' => ['() => Promise.reject(new Error("page evaluation failed"))'];
        yield 'runtime syntax error' => ['() => { throw new SyntaxError("page evaluation failed"); }'];
    }

    #[Test]
    public function itEvaluatesAPlainExpressionOnlyOnce(): void
    {
        $this->page->evaluate('window.evaluationCount = 0;');

        $this->assertSame(1, $this->page->evaluate('++window.evaluationCount'));
        $this->assertSame(1, $this->page->evaluate('window.evaluationCount'));
    }

    #[Test]
    public function itEvaluatesFunctionsAndScripts(): void
    {
        $this->assertSame(42, $this->page->evaluate('function (arg) { return arg * 2; }', 21));
        $this->assertSame(42, $this->page->evaluate('/* comment */ async /* comment */ function (arg) { return arg * 2; }', 21));
        $this->assertSame(42, $this->page->evaluate('var evaluationValue = 21; evaluationValue * 2;'));
        $this->assertSame(42, $this->page->evaluate('{ answer: 42 }'));
        $this->assertNull($this->page->evaluate('() => null'));
    }

    #[Test]
    public function itEvaluatesAHandle(): void
    {
        $handle = $this->page->evaluateHandle('() => ({ answer: 42 })');

        $this->assertSame(['answer' => 42], $handle->jsonValue());
        $handle->dispose();
    }

    #[Test]
    public function itEvaluatesAHandleWithAnArgument(): void
    {
        $handle = $this->page->evaluateHandle('(arg) => ({ doubled: arg.value * 2 })', ['value' => 21]);

        $this->assertSame(['doubled' => 42], $handle->jsonValue());
        $handle->dispose();
    }

    #[Test]
    public function itPerformsDragAndDrop(): void
    {
        $this->page->setContent(<<<'HTML'
            <div id="source" draggable="true">Source</div>
            <div id="target">Target</div>
            <script>
                const target = document.querySelector('#target');
                target.addEventListener('dragover', event => event.preventDefault());
                target.addEventListener('drop', event => target.dataset.dropped = 'true');
            </script>
            HTML);

        $this->page->dragAndDrop('#source', '#target');

        $this->assertSame('true', $this->page->locator('#target')->getAttribute('data-dropped'));
    }

    #[Test]
    public function itAddsInitScriptBeforeNavigation(): void
    {
        $this->page->addInitScript('window.pageInit = "ready";');
        $this->page->goto('data:text/html,<title>Init script</title>');

        $this->assertSame('ready', $this->page->evaluate('window.pageInit'));
    }

    #[Test]
    public function itSendsExtraHttpHeaders(): void
    {
        $requestHeaders = [];
        $this->page->events()->onRequest(static function ($request) use (&$requestHeaders): void {
            $requestHeaders = array_change_key_case($request->headers(), CASE_LOWER);
        });
        $this->page->setExtraHTTPHeaders(['X-Page-Test' => 'present']);

        $this->page->goto($this->routeUrl('/page2.html'));

        $this->assertSame('present', $requestHeaders['x-page-test'] ?? null);
    }

    #[Test]
    public function itCanNavigateBackAndForward(): void
    {
        $this->page->click('a');
        $this->page->waitForURL('**/page2.html');
        $this->assertStringContainsString('/page2.html', $this->page->url());

        $this->page->goBack();
        $this->page->waitForURL('**/index.html');
        $this->assertStringContainsString('/index.html', $this->page->url());

        $this->page->goForward();
        $this->page->waitForURL('**/page2.html');
        $this->assertStringContainsString('/page2.html', $this->page->url());
    }

    #[Test]
    public function itReloadsThePage(): void
    {
        $initialUrl = $this->page->url();

        $this->page->reload();

        $this->assertEquals($initialUrl, $this->page->url());
    }

    #[Test]
    public function itSetsTheViewportSize(): void
    {
        $this->page->setViewportSize(800, 600);
        $viewport = $this->page->viewportSize();
        $this->assertEquals(800, $viewport['width']);
        $this->assertEquals(600, $viewport['height']);
    }

    #[Test]
    public function itTakesAScreenshotAndReturnsPath(): void
    {
        $path = $this->page->screenshot();
        $this->assertIsString($path);
        $this->assertNotEmpty($path);

        $this->assertFileExists($path);

        $fileContent = file_get_contents($path);
        $this->assertStringStartsWith(base64_decode('iVBORw0KGgo='), $fileContent);

        unlink($path);
    }

    #[Test]
    public function itAddsAScriptTag(): void
    {
        $this->page->addScriptTag(['url' => '/script.js']);
        $this->assertEquals(123, $this->page->evaluate('window.myVar'));
    }

    #[Test]
    public function itAddsAStyleTag(): void
    {
        $this->page->addStyleTag(['url' => $this->routeUrl('/style.css')]);
        $this->page->waitForSelector('h1');

        $count = $this->page->locator('h1')->count();
        $this->assertGreaterThan(0, $count, 'H1 element should exist');

        $text = $this->page->locator('h1')->textContent();
        $this->assertEquals('Hello World', $text);

        $tagName = $this->page->locator('h1')->evaluate('element => element.tagName');
        $this->assertEquals('H1', $tagName);
        $color = $this->page->locator('h1')->evaluate('element => window.getComputedStyle(element).color');
        $this->assertEquals('rgb(255, 0, 0)', $color);
    }

    #[Test]
    public function itReturnsItsContext(): void
    {
        $this->assertSame($this->context, $this->page->context());
    }

    #[Test]
    public function itWaitsForAResponse(): void
    {
        $response = $this->page->waitForResponse('**/page2.html', ['action' => "document.querySelector('a').click()"]);

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertStringContainsString('/page2.html', $response->url());
        $this->assertEquals(200, $response->status());
    }

    #[Test]
    public function itWaitsForAGlobMatchedRequest(): void
    {
        $request = $this->page->waitForRequest('**/page2.html', ['action' => "document.querySelector('a').click()"]);

        $this->assertInstanceOf(RequestInterface::class, $request);
        $this->assertStringContainsString('/page2.html', $request->url());
        $this->assertSame('GET', $request->method());
    }

    #[Test]
    public function itListsRecentRequestSnapshots(): void
    {
        $requests = $this->page->requests();
        $urls = array_map(static fn (RequestInterface $request): string => $request->url(), $requests);

        $this->assertContains($this->routeUrl('/index.html'), $urls);
        $this->assertContains($this->routeUrl('/script.js'), $urls);
    }

    #[Test]
    public function itEmulatesMediaFeatures(): void
    {
        $this->page->emulateMedia([
            'media' => 'print',
            'colorScheme' => 'dark',
            'reducedMotion' => 'reduce',
        ]);

        $this->assertTrue($this->page->evaluate("matchMedia('print').matches"));
        $this->assertTrue($this->page->evaluate("matchMedia('(prefers-color-scheme: dark)').matches"));
        $this->assertTrue($this->page->evaluate("matchMedia('(prefers-reduced-motion: reduce)').matches"));

        $this->page->emulateMedia(['media' => 'no-override', 'colorScheme' => 'no-override']);

        $this->assertFalse($this->page->evaluate("matchMedia('print').matches"));
    }

    #[Test]
    public function itRequestsGarbageCollection(): void
    {
        $this->page->evaluate('() => { globalThis.__collected = new WeakRef({ payload: new Array(1024).fill(0) }); }');

        $result = $this->page->requestGC();

        $this->assertSame($this->page, $result);
        $this->assertNull($this->page->evaluate('() => globalThis.__collected.deref() ?? null'));
    }

    #[Test]
    public function itUsesTheTouchscreen(): void
    {
        $context = $this->browser->newContext(['hasTouch' => true, 'viewport' => ['width' => 200, 'height' => 200]]);
        $page = $context->newPage();

        try {
            $page->setContent(<<<'HTML'
                <button id="target" style="width: 80px; height: 80px">Tap</button>
                <script>
                    window.__tapped = false;
                    document.querySelector('#target').addEventListener('touchstart', () => { window.__tapped = true; });
                </script>
                HTML);

            $page->touchscreen()->tap(20, 20);

            $this->assertTrue($page->evaluate('window.__tapped'));
        } finally {
            $context->close();
        }
    }

    #[Test]
    public function itListsStoredConsoleMessages(): void
    {
        $this->page->evaluate("console.log('stored message from PHP')");

        $messages = $this->page->consoleMessages();
        $texts = array_map(static fn (ConsoleMessage $message): string => $message->text(), $messages);
        $index = array_search('stored message from PHP', $texts, true);

        $this->assertIsInt($index, 'The logged message should be part of the recorded history');
        $this->assertSame('log', $messages[$index]->type());
        $this->assertSame($this->page, $messages[$index]->page());
    }

    #[Test]
    public function itClearsStoredConsoleMessages(): void
    {
        $this->page->evaluate("console.log('about to be dropped')");
        $this->assertNotEmpty($this->page->consoleMessages());

        $result = $this->page->clearConsoleMessages();

        $this->assertSame($this->page, $result);
        $this->assertSame([], $this->page->consoleMessages());
    }

    #[Test]
    public function itClearsStoredPageErrors(): void
    {
        $this->page->evaluate('() => { setTimeout(() => { throw new Error("boom"); }, 0); }');

        $result = $this->page->clearPageErrors();

        $this->assertSame($this->page, $result);
    }

    #[Test]
    public function itRemovesEveryPageRoute(): void
    {
        $page = $this->context->newPage();

        try {
            $page->route('**/*', static function (RouteInterface $route): void {
                $route->fulfill(['body' => '<h1>Routed</h1>']);
            });
            $page->goto('https://page-unroute-all.example.test/');
            $this->assertSame('Routed', $page->locator('h1')->innerText());

            $page->unrouteAll();

            $intercepted = true;
            try {
                $page->goto('https://page-unroute-all.example.test/');
            } catch (PlaywrightException) {
                $intercepted = false;
            }

            $this->assertFalse($intercepted, 'Requests should no longer be intercepted');
        } finally {
            $page->close();
        }
    }

    #[Test]
    public function itWaitsForLoadState(): void
    {
        $this->page->click('a');
        $this->page->waitForLoadState();

        $this->assertStringContainsString('/page2.html', $this->page->url());
    }

    #[Test]
    public function itWaitsForFunction(): void
    {
        $this->page->setViewportSize(500, 500);

        $this->page->waitForFunction(
            'window.innerWidth < 600',
            null,
            ['timeout' => 100, 'polling' => 50]
        );

        $this->assertSame(['width' => 500, 'height' => 500], $this->page->viewportSize());
    }

    #[Test]
    public function itWaitsForFunctionSetTimeout(): void
    {
        $this->page->setContent('<div id="status">loading</div>');
        $this->page->evaluate('() => setTimeout(() => { document.getElementById("status").textContent = "ready"; }, 200)');

        $this->page->waitForFunction(
            'document.querySelector("#status").textContent === "ready"',
            null,
            ['timeout' => 300, 'polling' => 50]
        );

        $this->assertSame('ready', $this->page->evaluate('() => document.querySelector("#status").textContent'));
    }

    #[Test]
    public function itWaitsForFunctionWithRafPolling(): void
    {
        $this->page->setContent('<div id="x">0</div><script>requestAnimationFrame(() => { document.getElementById("x").textContent = "1"; });</script>');

        $this->page->waitForFunction(
            '() => document.querySelector("#x") && document.querySelector("#x").textContent === "1"',
            null,
            ['timeout' => 500, 'polling' => 'raf']
        );

        $this->assertSame('1', $this->page->evaluate('() => document.querySelector("#x").textContent'));
    }

    #[Test]
    public function itWaitsForFunctionWithArgument(): void
    {
        $this->page->setContent('<div id="status">loading</div>');
        $this->page->evaluate('() => setTimeout(() => { document.getElementById("status").textContent = "ready"; }, 100)');

        $this->page->waitForFunction(
            'arg => {
                const el = document.getElementById(arg.selector);
                return !!el && el.textContent === arg.text;
            }',
            ['selector' => 'status', 'text' => 'ready'],
            ['timeout' => 300, 'polling' => 50]
        );

        $this->assertSame('ready', $this->page->evaluate('() => document.querySelector("#status").textContent'));
    }

    #[Test]
    public function itKeepsPollingAFunctionUnderAContentSecurityPolicyWithoutUnsafeEval(): void
    {
        $this->page->setContent('<meta http-equiv="Content-Security-Policy" content="script-src \'self\'"><p>Strict</p>');
        $this->page->evaluate('() => { window.ready = false; setTimeout(() => { window.ready = true; }, 200); }');

        $this->assertSame($this->page, $this->page->waitForFunction(
            '() => window.ready === true',
            null,
            ['timeout' => 2000]
        ));
    }

    #[Test]
    public function itEvaluatesAWaitForFunctionExpressionInThePage(): void
    {
        $this->assertSame($this->page, $this->page->waitForFunction(
            'typeof window !== "undefined" && typeof process === "undefined"',
            null,
            ['timeout' => 300]
        ));
    }

    #[Test]
    public function itThrowsExceptionOnWaitForFunctionTimeout(): void
    {
        $this->expectException(\Playwright\Exception\TimeoutException::class);
        $this->expectExceptionMessage('page.waitForFunction: Timeout 100ms exceeded.');

        $this->page->waitForFunction(
            '() => false',
            null,
            ['timeout' => 100]
        );
    }

    #[Test]
    public function itThrowsExceptionOnInvalidWaitForFunctionPolling(): void
    {
        $this->expectException(PlaywrightException::class);
        $this->expectExceptionMessage('Unknown polling option: invalid');

        $this->page->waitForFunction(
            '() => true',
            null,
            ['polling' => 'invalid']
        );
    }

    #[Test]
    public function itCapturesAnAriaSnapshotOfTheWholePage(): void
    {
        $this->page->setContent('<button>Save</button><a href="/about">About</a>');

        $snapshot = $this->page->ariaSnapshot();

        $this->assertStringContainsString('button "Save"', $snapshot);
        $this->assertStringContainsString('link "About"', $snapshot);
    }

    #[Test]
    public function itHonoursTheAriaSnapshotTimeout(): void
    {
        $this->page->setContent('<h1>Title</h1>');

        $snapshot = $this->page->ariaSnapshot(['timeout' => 5000.0]);

        $this->assertStringContainsString('heading "Title"', $snapshot);
    }

    #[Test]
    public function itHidesEveryHighlightOnThePage(): void
    {
        $this->page->setContent('<input id="one"><input id="two">');
        $this->page->locator('#one')->highlight();
        $this->page->locator('#two')->highlight();

        $this->assertSame($this->page, $this->page->hideHighlight());
    }

    #[Test]
    public function itDrivesTheClockOfItsContext(): void
    {
        $this->assertSame($this->context->clock(), $this->page->clock());

        $fixedTime = 1_704_067_200_000;
        $this->page->clock()->install(['time' => 0]);
        $this->page->clock()->setFixedTime($fixedTime);
        $this->page->setContent('<output id="time"></output><script>document.querySelector("#time").textContent = String(Date.now());</script>');

        $this->assertSame((string) $fixedTime, $this->page->locator('#time')->textContent());
    }

    #[Test]
    public function itHasNoVideoWhenTheContextDoesNotRecord(): void
    {
        $this->assertNull($this->page->video());
    }

    #[Test]
    public function itExposesTheVideoRecordedForThePage(): void
    {
        $videosDir = sys_get_temp_dir().'/pw-php-page-video-'.bin2hex(random_bytes(6));
        $context = $this->browser->newContext(['recordVideo' => ['dir' => $videosDir]]);

        try {
            $page = $context->newPage();
            $page->setContent('<h1>recorded</h1>');

            $video = $page->video();
            $this->assertNotNull($video);
            $this->assertStringStartsWith($videosDir, $video->path());

            // The recording is only flushed once the page is gone.
            $page->close();

            $saved = $videosDir.'/saved.webm';
            $video->saveAs($saved);
            $this->assertFileExists($saved);
            $this->assertGreaterThan(0, (int) filesize($saved));

            $video->delete();
            $this->assertFileDoesNotExist($video->path());
        } finally {
            $context->close();
            foreach (glob($videosDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($videosDir);
        }
    }
}
