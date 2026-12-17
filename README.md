<div align="center">
<img src="https://github.com/playwright-php/.github/raw/main/profile/playwright-php.png" alt="Playwright PHP" />

&nbsp; ![PHP Version](https://img.shields.io/badge/PHP-8.2+-05971B?labelColor=09161E&color=1D8D23&logoColor=FFFFFF)
&nbsp; ![CI](https://img.shields.io/github/actions/workflow/status/playwright-php/playwright/CI.yaml?branch=main&label=Tests&color=1D8D23&labelColor=09161E&logoColor=FFFFFF)
&nbsp; ![Release](https://img.shields.io/github/v/release/playwright-php/playwright?label=Stable&labelColor=09161E&color=1D8D23&logoColor=FFFFFF)
&nbsp; ![License](https://img.shields.io/github/license/playwright-php/playwright?label=License&labelColor=09161E&color=1D8D23&logoColor=FFFFFF)

</div>

# Playwright PHP

Automate Chromium, Firefox, and WebKit from PHP for browser testing, scraping,
screenshots, and other browser-driven workflows.

- Familiar browser, context, page, and locator model
- Auto-waiting interactions
- PHPUnit integration with fluent `expect()` assertions
- No separate server to manage: the package starts its bundled Node server

Requirements:

- PHP 8.2+
- Node.js 20+ (used by the bundled Playwright server and browsers)

## Installation

Add the library to your project:

```bash
composer require --dev playwright-php/playwright
```

Install the Playwright browsers (Chromium, Firefox, WebKit):

```bash
# Run after composer install in your application or in this repository
vendor/bin/playwright-install --browsers

# Or install only the browser targets your project uses
vendor/bin/playwright-install chromium

# On fresh machines/CI where you need Playwright's OS dependencies too
vendor/bin/playwright-install --with-deps

# Preview commands without changes
vendor/bin/playwright-install --dry-run --with-deps
```

For targeted installation, browser cache location, and Chrome or Edge channels,
see [Browsers, Browser Types, and Channels](docs/guide/browsers.md).


## Quick Start

Open a page and print its title:

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Playwright\Playwright;

$context = Playwright::chromium(['headless' => true]);
$page = $context->newPage();
$page->goto('https://example.com');

echo $page->title().PHP_EOL; // Example Domain

$context->close();
```

## Documentation

- [Quick Start Guide](docs/guide.md)
- [Check a download](docs/guide/downloads.md)
- [Observe DOM events during an action](docs/guide/advanced-recipes.md#observing-dom-events)
- [Upgrade from 1.6 to 1.7](docs/guide/upgrading-from-1.6.md)
- [Playwright Inspector](docs/inspector.md)
- [Contributing: Testing](docs/contributing/testing.md)

## Usage

### Browser

- Choose a browser: `Playwright::chromium()`, `Playwright::firefox()`, or `Playwright::webkit()`.
- `Playwright::safari()` is an alias of `webkit()`.
- Supported launch options: `headless` (bool), `slowMo` (ms), `args` (array of CLI args), and an optional `context` array with context options.

```php
$context = Playwright::webkit([
    'headless' => false,
    'slowMo'   => 200,
    'args'     => ['--no-sandbox'],
    // 'context' => [ ... context options ... ],
]);
```

Unknown launch option names throw `InvalidArgumentException`. For options such as `channel` and `proxy`, use [`PlaywrightConfigBuilder` with `PlaywrightFactory`](docs/guide/advanced-recipes.md#browser-configuration-with-playwrightconfigbuilder).

### Page

Create pages, navigate, evaluate scripts, and take screenshots:

```php
$page = $context->newPage();
$page->goto('https://example.com');

$html  = $page->content();
$title = $page->title();

$path = $page->screenshot(__DIR__.'/screenshot.png');
```

### Locators and interactions

```php
$button = $page->locator('text=Sign in');
$button->click();

$username = $page->locator('#username');
$username->fill('alice@example.com');

$password = $page->locator('#password');
$password->fill('s3cret');
$password->press('Enter');
```

### Storage state and context reuse

```php
$context->storageState(__DIR__.'/state.json');

// Later in another process
$ctx = Playwright::chromium([
  'context' => ['storageState' => __DIR__.'/state.json'],
]);
```

## PHPUnit integration

The package provides a testing trait and fluent `expect()` assertions to write robust E2E tests.

**Requirements**: PHPUnit 10.0 or higher is required to use the `PlaywrightTestCaseTrait`.

Minimal example:

```php
<?php

use PHPUnit\Framework\TestCase;
use Playwright\Testing\PlaywrightTestCaseTrait;

final class HomePageTest extends TestCase
{
    use PlaywrightTestCaseTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlaywright();
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
        parent::tearDown();
    }

    public function test_title_is_correct(): void
    {
        $this->page->goto('https://example.com');

        $this->expect($this->page)->toHaveTitle('Example Domain');
    }
}
```

Notes:

- The trait provides `$this->playwright`, `$this->browser`, `$this->context`, and `$this->page` properties.
- Call `setUpPlaywright()` in `setUp()` and `tearDownPlaywright()` in `tearDown()` for proper lifecycle management.
- Use `$this->expect($locator)` or `$this->expect($page)` for fluent assertions with auto-waiting.
- If you prefer full control, you can skip the trait and use the static `Playwright` facade directly.

## GitHub Actions

Example workflow snippet:

```yaml
jobs:
  tests:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'

      - uses: actions/setup-node@v4
        with:
          node-version: '20'

      - run: composer install --no-interaction --prefer-dist

      # Install browsers for Playwright PHP
      - run: vendor/bin/playwright-install --with-deps

      - run: vendor/bin/phpunit --colors=always
```

Tips:

- Cache Node and Composer if you need faster builds.
- You can also cache Playwright browsers under `~/.cache/ms-playwright`.

## Contributing

Include tests for behavior changes and update documentation or examples when
their public behavior changes. Set up the repository with:

```bash
composer install                                # installs PHP deps and the bundled Playwright server
bin/playwright-install --with-deps              # downloads browsers + optional system deps
make ci                                         # runs code style, static analysis, and tests
```

See `docs/contributing/testing.md` for more details on the local workflow.

## License

This package is released by the [Playwright PHP](https://playwright-php.dev)
project under the MIT License. See the [LICENSE](LICENSE) file for details.
