# Advanced Recipes

This page contains recipes for common but more advanced automation scenarios. Use these examples to leverage the full
power of Playwright for PHP.

## Table of Contents

* [File Uploads](#file-uploads)
* [Network Interception](#network-interception)
* [Handling Dialogs](#handling-dialogs)
* [Inspecting JavaScript Errors](#inspecting-javascript-errors)
* [Observing DOM events](#observing-dom-events)
* [Working with Frames](#working-with-frames)
* [Connecting to External Browsers](#connecting-to-external-browsers)
* [Browser Configuration with `PlaywrightConfigBuilder`](#browser-configuration-with-playwrightconfigbuilder)
* [Page and Locator Logging](#page-and-locator-logging)

## File Uploads

You can upload one or more files to an `<input type="file">` element using the `setInputFiles()` method on a `Locator`.

```php
// Find the file input element
$fileChooser = $this->page->locator('#upload-input');

// Upload a single file
$fileChooser->setInputFiles(__DIR__.'/fixtures/avatar.jpg');

// Upload multiple files
$fileChooser->setInputFiles([
    __DIR__.'/fixtures/document1.pdf',
    __DIR__.'/fixtures/document2.docx',
]);
```

## Network Interception

Playwright allows you to intercept, inspect, and modify network requests made by the page. This is incredibly useful for
testing edge cases, mocking API responses, or blocking unwanted resources.

You can use `$page->route()` to intercept requests that match a specific URL pattern.

```php
// Mock an API response
$this->page->route('**/api/v1/users/me', function ($route) {
    $route->fulfill([
        'status' => 200,
        'contentType' => 'application/json',
        'body' => json_encode([
            'id' => 123,
            'name' => 'Mock User',
            'email' => 'mock@example.com',
        ]),
    ]);
});

// Navigate to the page that makes the API call
$this->page->goto('/profile');

// Assert that the mocked data is displayed
expect($this->page->locator('.username'))->toHaveText('Mock User');
```

You can also use `$route->abort()` to block requests, for example, to test how your site behaves without analytics
scripts or third-party fonts.

## Handling Dialogs

Your application might trigger JavaScript dialogs like `alert`, `confirm`, or `prompt`. Playwright can listen for these
and handle them automatically.

```php
// Listen for the next dialog that appears
$this->page->events()->onDialog(function ($dialog) {
    // Assert the dialog message is correct
    $this->assertSame('Are you sure you want to delete this item?', $dialog->message());

    // Accept the dialog
    $dialog->accept();
});

// Perform the action that triggers the dialog
$this->page->locator('#delete-item-button')->click();
```

## Inspecting JavaScript Errors

Use `pageErrors()` to read uncaught JavaScript errors recorded by the page, including errors raised before
you inspect them. Each `PageErrorInterface` exposes the JavaScript error's `name()`, `message()` and `stack()`.
The stack is `null` when unavailable.

```php
use Playwright\Page\Options\PageErrorsOptions;

// Include errors from earlier navigations in this page.
$errors = $this->page->pageErrors(new PageErrorsOptions(filter: 'all'));

foreach ($errors as $error) {
    echo $error->name().': '.$error->message().PHP_EOL;
    if (null !== $error->stack()) {
        echo $error->stack().PHP_EOL;
    }
}

$this->page->clearPageErrors();
```

An array works too: `$this->page->pageErrors(['filter' => 'all'])`. Without options, the filter defaults to
`'since-navigation'`, returning errors since the last navigation. Playwright retains up to 200 recent errors
per page; reading them does not clear the history. `clearPageErrors()` clears the entire recorded history,
including errors from previous navigations.

`pageErrors()` reads errors already recorded; it does not wait for a future error. After triggering an asynchronous
action, wait for the relevant application state before reading its errors. Messages logged with `console.error()`
belong to `consoleMessages()` instead.

To observe new errors, register a listener before navigating or triggering an action.
The built-in page event handler delivers one `PageErrorInterface` per uncaught error
while PHP communicates with the browser. The listener leaves the recorded history intact.

```php
use Playwright\Page\PageEventHandler;
use Playwright\PageError\PageErrorInterface;

$events = $this->page->events();
self::assertInstanceOf(PageEventHandler::class, $events);
$messages = [];
$events->on('pageerror', static function (PageErrorInterface $error) use (&$messages): void {
    $messages[] = $error->message();
});
$this->page->setContent('<script>throw new Error("Missing configuration")</script>');
self::assertSame(['Missing configuration'], $messages);
```

## Observing DOM events

Use `DomEvents::during()` to observe a single event type on an exact target.
The result describes the interval from listener installation until the callback
returns. Playwright runs the callback once. Place the wait for an asynchronous
result inside the callback.

```php
use Playwright\Testing\DomEvents;
use Playwright\Testing\PlaywrightTestCase;

final class CartTest extends PlaywrightTestCase
{
    public function testQuantityUpdates(): void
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

        self::assertSame([['value' => 1], ['value' => 2]], $events->details());
        self::assertSame(2, $events->countAt('cart'));
        self::assertSame(2, $events->countAt('outer'));
    }
}
```

The two events reached the cart. The visible total separately verifies the
application's response. A zero count only covers the observed interval.
A count at an unregistered point throws.

* `details()` returns one snapshot per dispatch, in order. An ordinary event
  contributes `null`. In `records()`, only a custom event has a `detail` key.
* Each record contains a zero-based `index`, `type`, `bubbles`, `cancelable`,
  `composed` and ordered `visits`. Each visit gives the point name, phase
  (`capture`, `target` or `bubble`) and `defaultPrevented` **at that listener**.
  Another listener can still cancel the event later.
* Register a locator, `'document'` or `'window'` under a unique name in `at`
  or `captureAt`. All locators must match one connected element in the main
  document. Navigation or removing an observed element invalidates the run.
* A passive window capture listener identifies dispatches by `event.target`.
  Descendant events are ignored. Elements inside a shadow root are rejected
  before the callback. Observe the host to see composed events retargeted to
  it. Events hidden from this listener by an earlier `stopImmediatePropagation()` or a
  shadow boundary cannot be observed. Listeners are removed after the action.
* Use plain JSON detail. Cycles, getters, nonfinite numbers and DOM objects
  fail the observation. Each run accepts at most 1,000 dispatches, 20 levels
  of nested detail and a total budget of 100,000 values and UTF-16 code units
  across keys and strings.

## Working with Frames

If your page uses `<iframe>` elements, you can interact with their content using `$page->frameLocator()`. This returns a
`FrameLocator`, which has a `.locator()` method to find elements specifically within that frame.

```php
// Create a locator for the iframe
$frame = $this->page->frameLocator('#my-iframe');

// Now find elements within that frame
$frameInput = $frame->locator('#name-input');
$frameInput->fill('This is inside a frame');

$frameButton = $frame->locator('button:has-text("Submit")');
$frameButton->click();
```

## Connecting to External Browsers

This topic has its own page: **[Connecting to External Browsers](connect-browser.md)**.

## Browser Configuration with `PlaywrightConfigBuilder`

For advanced browser setups, such as using a proxy server or setting custom launch arguments, you can use the
`PlaywrightConfigBuilder`.

This is typically done outside of the test case itself, when you are creating your `PlaywrightClient` instance.

```php
use Playwright\PlaywrightFactory;
use Playwright\Configuration\PlaywrightConfigBuilder;

// Create a custom configuration
$config = PlaywrightConfigBuilder::create()
    ->withHeadless(false)
    ->withSlowMoMs(50)
    ->addArg('--start-maximized')
    ->withProxy('http://myproxy.com:8080')
    ->build();

// Create a Playwright client with the custom config
$playwright = PlaywrightFactory::create($config);

// Now launch the browser, which will use these settings
$browser = $playwright->chromium()->launch();
```

## Page and Locator Logging

Set a PSR-3 logger on `PlaywrightConfig` to log page operations and locator failures, including locators inside frames.

```php
use Playwright\Configuration\PlaywrightConfig;
use Playwright\PlaywrightFactory;

$config = new PlaywrightConfig(logger: $logger);
$playwright = PlaywrightFactory::create($config);
```

Use the factory's second argument to configure client and transport logging. You can pass the same logger in both places.
