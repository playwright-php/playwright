# Assertions Reference

Playwright for PHP includes a powerful assertion library accessible via the `expect()` function. This provides a fluent
and expressive way to write checks in your tests.

A key feature of these assertions is **auto-waiting**. When you write an assertion, Playwright will automatically wait
for a reasonable amount of time for the condition to be met. This eliminates a major source of flaky tests.

## Using `expect()`

The `expect()` function can be passed either a `Locator` or a `Page` object. It returns an assertion object that you can
use to make claims about the state of your application.

```php
use function Playwright\Testing\expect;

// Make an assertion about a locator
expect($this->page->locator('h1'))->toHaveText('Welcome!');

// Make an assertion about the page
expect($this->page)->toHaveURL('https://my-app.com/dashboard');
```

-----

## Modifiers

You can alter the behavior of any assertion using these chainable modifier methods.

### `.not()`

The `.not()` modifier negates any assertion that follows it.

```php
// Assert that an element is not visible
expect($this->page->locator('.loading-spinner'))->not()->toBeVisible();

// Assert that a checkbox is not checked
expect($this->page->locator('#terms-and-conditions'))->not()->toBeChecked();
```

### `.withTimeout()`

By default, assertions have a timeout of 5 seconds. You can override this for a specific assertion using
`withTimeout()`.

```php
// Wait up to 10 seconds for the success message to appear
expect($this->page->locator('.success-message'))
    ->withTimeout(10000)
    ->toBeVisible();
```

### `.withPollInterval()`

Assertions poll every 100 milliseconds by default. Use `withPollInterval()` to
override that interval for the next assertion.

-----

## Locator Assertions

These assertions are available when you pass a `Locator` to `expect()`.

* **`toBeVisible()`**: Asserts the locator resolves to a visible element.
* **`toBeHidden()`**: Asserts the locator resolves to a hidden element.
* **`toBeAttached()`**: Asserts the locator resolves to an element in the DOM.
* **`toBeEnabled()`**: Asserts the element is enabled.
* **`toBeDisabled()`**: Asserts the element is disabled.
* **`toBeChecked()`**: Asserts a checkbox or radio button is checked.
* **`toBeEmpty()`**: Checks that an input or textarea has an empty value. For other elements, checks that the text content is empty after trimming whitespace. Both `toBeEmpty()` and `not()->toBeEmpty()` wait for the element to exist. A direct `$locator->isEmpty()` call checks once and throws if the locator matches zero or multiple elements.
* **`toBeFocused()`**: Asserts the element is focused.
* **`toHaveFocus()`**: Alias for `toBeFocused()`.
* **`toHaveText(string|Regex|array $text)`**: Strings match the whole text with whitespace normalized. Patterns match the original text. An array matches one entry per element, in order.
* **`toContainText(string $text)`**: Asserts the element's text contains the given text, with the same whitespace normalization. Use it for a partial match.
* **`toHaveExactText(string $text)`**: Asserts the element's text is exactly the given string, whitespace included.
* **`toHaveValue(string $value)`**: Asserts an input element has a specific value.
* **`toHaveAttribute(string $name, string $value)`**: Asserts the element has the given attribute and value.
* **`toHaveCSS(string $name, string $value)`**: Asserts the element has the given computed CSS style.
* **`toHaveId(string $id)`**: Asserts the element has the given ID.
* **`toHaveClass(string|array $class)`**: Asserts the complete class list matches.
* **`toHaveCount(int $count)`**: Asserts the locator resolves to a specific number of elements.
* **`toHaveScreenshot(string $name, ?ToHaveScreenshotOptions $options = null)`**: Compares a stable screenshot of the element with a baseline image. See [Visual Regression](visual-regression.md).

Given `<h1>Order confirmed</h1>`, `expect($heading)->toHaveText('Order')`
used to pass and now fails. Use `toContainText()` to match just part of the text.

```php
use function Playwright\Testing\expect;

$heading = $this->page->locator('h1');
expect($heading)->toHaveText('Order confirmed');
expect($heading)->toContainText('Order');
```

Use `Playwright\Regex` for a JavaScript regular expression. A string such as
`/Paid/` is literal. In a list, each entry can be a string or a pattern.
Playwright locators and their decorators use the native matcher. A negated
single-element check still waits for the element to exist. An explicit
`AssertionOptions::$ignoreCase` overrides the pattern’s `i` flag for native
text and URL checks.

```php
use Playwright\Regex;
use function Playwright\Testing\expect;

$status = $this->page->getByRole('status');
expect($status)->toHaveText(new Regex('/^Order\s+#\d+$/'));

$items = $this->page->getByRole('listitem');
expect($items)->toHaveText(['Cart', new Regex('/^\d+ items$/')]);
```

-----

## Page Assertions

These assertions are available when you pass a `Page` object to `expect()`.

```php
use Playwright\PlaywrightFactory;
use function Playwright\Testing\expect;

$client = PlaywrightFactory::create();
try {
    $browser = $client->chromium()->launch();
    $context = $browser->newContext(['baseURL' => 'https://shop.example/store/']);
    $page = $context->newPage();
    $page->goto('./orders/42');

    expect($page)->toHaveURL('./orders/42');
    expect($page)->toHaveURL('/store/orders/42');
} finally {
    $client->close();
}
```

* **`toHaveURL(string|\Stringable|Regex $url)`**: Playwright resolves relative strings against the browser context's `baseURL` when configured. Patterns match the full URL.
* **`toHaveTitle(string $title)`**: Asserts the page's title is a match.
* **`toHaveScreenshot(string $name, ?ToHaveScreenshotOptions $options = null)`**: Compares a stable screenshot of the page with a baseline image. See [Visual Regression](visual-regression.md).

## Accessible descriptions

Use `Playwright\Assertions\Expect::locator()` to check the description of a form field.

```php
use Playwright\Assertions\Expect;

$this->page->setContent(<<<'HTML'
    <input id="note" aria-describedby="hint">
    <span id="hint">One line. <span aria-hidden="true">39/40</span>39 of 40 characters</span>
    HTML);

$note = $this->page->locator('#note');
Expect::locator($note)->toHaveAccessibleDescription('One line. 39 of 40 characters');
```

The matcher reads `aria-describedby` references in ID order. A hidden reference
contributes its text. Inside a visible reference, hidden descendants are skipped.
Without `aria-describedby`, the matcher checks `aria-description`, then `title`.
Native and decorated Playwright locators use the Playwright JS matcher. If the description
differs, the failure reports the text Playwright observed. Third-party
implementations of `LocatorInterface` retain the attribute and text comparison.
