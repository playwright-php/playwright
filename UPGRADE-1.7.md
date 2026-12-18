# Upgrading from 1.6 to 1.7

## Text assertions

`expect($locator)->toHaveText()` now matches the entire normalized string.
For partial matches, use `toContainText()`.

```php
$status = $this->page->getByRole('status'); // Order confirmed

$this->expect($status)->toHaveText('Order confirmed');
$this->expect($status)->toContainText('Order');
```

Both methods normalize whitespace. Use `toHaveExactText()` to preserve it.

## Custom implementations and test doubles

### Assertion interfaces

Widen the first parameter of these methods. Import `Playwright\Regex`.

| Method | First parameter |
| --- | --- |
| `Playwright\Assertions\LocatorAssertionsInterface::toHaveText()` | `string\|Regex\|array $expected` |
| `Playwright\Assertions\PageAssertionsInterface::toHaveURL()` | `string\|\Stringable\|Regex $expected` |
| `Playwright\Testing\ExpectInterface::toHaveText()` | `string\|Regex\|array $text` |
| `Playwright\Testing\ExpectInterface::toHaveURL()` | `string\|\Stringable\|Regex $url` |

### Download events

Add these methods to classes implementing the corresponding interfaces.
Import `Playwright\Download\DownloadInterface` and `Playwright\Page\Options\WaitForDownloadOptions`.

| Interface | New method |
| --- | --- |
| `Playwright\Page\PageInterface` | `public function waitForDownload(callable $action, array\|WaitForDownloadOptions $options = []): DownloadInterface` |
| `Playwright\Page\PageEventHandlerInterface` | `public function onDownload(callable $handler): void` |

## Files and browser settings

- Screenshot cleanup now deletes old JPEG and WebP files alongside PNGs.
- Saved storage state files now have owner-only permissions (`0600`).
- Generated screenshot and PDF filenames omit credentials, query strings and fragments.
- Debug logs omit request payloads and redact server launch options.
- `chromiumSandbox: true` now enables the sandbox. Check runner support.
- With `--no-shell`, set `channel: 'chromium'` to launch full Chromium.
