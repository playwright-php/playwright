# Upgrading from 1.6 to 1.7

If you use `expect()`, start with partial text matches. If you maintain a
custom assertion class or a test double, also check the interface changes
below. PHP checks method signatures when it loads the class.

## Check partial text matches

In 1.6, `expect($status)->toHaveText('Order')` could pass for
`Order confirmed`. In 1.7 it waits for the whole text to match.
Use `toContainText('Order')` if only that word matters.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Playwright\Playwright;
use function Playwright\Testing\expect;

$context = Playwright::chromium();

try {
    $page = $context->newPage();
    $page->setContent('<p role="status">Order   confirmed</p>');
    $status = $page->getByRole('status');

    expect($status)->toHaveText('Order confirmed');
    expect($status)->toContainText('Order');
    expect($status)->toHaveExactText('Order   confirmed');
} finally {
    $context->close();
}
```

Both `toHaveText()` and `toContainText()` normalize whitespace in strings.
Use `toHaveExactText()` to check the three spaces in this example.

## Update custom assertions

If you implement one of these interfaces, widen the first parameter of
each method listed for it. Keep the existing options and return types.
Import `Playwright\Regex` in the implementation.

| Method | First parameter |
| --- | --- |
| `Playwright\Assertions\LocatorAssertionsInterface::toHaveText()` | `string\|Regex\|array $expected` |
| `Playwright\Assertions\PageAssertionsInterface::toHaveURL()` | `string\|\Stringable\|Regex $expected` |
| `Playwright\Testing\ExpectInterface::toHaveText()` | `string\|Regex\|array $text` |
| `Playwright\Testing\ExpectInterface::toHaveURL()` | `string\|\Stringable\|Regex $url` |

With `toHaveText()`, a `Regex` checks the original text, including whitespace.
An array checks one expectation per element in order. With `toHaveURL()`, a
relative string resolves against the context's `baseURL` when configured.
A regular expression runs against the full URL, including its origin.
See the [assertion examples](assertions-reference.md#locator-assertions)
for patterns and ordered lists.

## Update handwritten test doubles

If you implement either interface yourself, add the corresponding
[download method](downloads.md) even if your tests never download files.

| Interface | New method |
| --- | --- |
| `Playwright\Page\PageInterface` | `public function waitForDownload(callable $action, array\|WaitForDownloadOptions $options = []): DownloadInterface` |
| `Playwright\Page\PageEventHandlerInterface` | `public function onDownload(callable $handler): void` |

Import `Playwright\Page\Options\WaitForDownloadOptions` and
`Playwright\Download\DownloadInterface`. A fake that cannot download files
can throw `LogicException` when asked to download. A fake that models a
download should run the action and return the corresponding download object.

## Review stored files and browser settings

- Keep unrelated images outside the screenshot directory. Cleanup now removes
  old JPEG and WebP files as well as PNGs.
- Saved storage state is replaced with owner-only permissions. Check which
  user reads it if separate CI steps run as different accounts.
- Generated screenshot and PDF filenames omit credentials, query strings
  and fragments. Update scripts that depend on the old names.
- Debug output omits request payloads and redacts server launch options.
  Avoid relying on those values when diagnosing failures.
- If you set `chromiumSandbox: true`, verify the runner supports Chromium's
  sandbox. The bridge now honors this option.
- If you use `--no-shell`, select full Chromium at launch. See the
  [browser installation options](browsers.md).
