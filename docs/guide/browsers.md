# Browsers, Browser Types, and Channels

Playwright PHP can launch Playwright-managed Chromium, Firefox, and WebKit. It
can also launch supported Google Chrome and Microsoft Edge distributions through
Chromium channels. Installation and launch configuration are separate choices.

## Choose what to install

Install Playwright's default managed browser set:

```bash
vendor/bin/playwright-install --browsers
```

This installs Chromium, Firefox, and WebKit, together with the support binaries
required by the bundled Playwright version.

Install only the browser targets your project needs by passing their names:

```bash
vendor/bin/playwright-install chromium
vendor/bin/playwright-install chromium webkit
```

The installer accepts these targets:

| Target | Installation |
| --- | --- |
| `chromium` | Playwright-managed Chromium |
| `firefox` | Playwright-managed Firefox |
| `webkit` | Playwright-managed WebKit |
| `chrome` | Google Chrome stable |
| `chrome-beta` | Google Chrome Beta |
| `msedge` | Microsoft Edge stable |
| `msedge-beta` | Microsoft Edge Beta |

`--browsers` cannot be combined with explicit targets. Use one form or the
other.

The installer does not treat browser names as aliases. In particular, `chrome`
installs Google Chrome and does not install Playwright-managed Chromium. There
is no `safari` target because Playwright uses a patched WebKit build, not the
installed Safari application.

## Install Chromium with or without the headless shell

The `chromium` target, and the default set, install two Chromium builds: the
full browser and Chromium headless shell. Playwright picks one at launch:

| Launch | Build used |
| --- | --- |
| Headless, the default | Chromium headless shell |
| Headed (`headless: false`) | Full Chromium |
| `channel: 'chromium'` | Full Chromium, in headless or headed mode |

Skip the build your project does not launch to save download time and disk
space:

```bash
# Headless runs only, for example in CI
vendor/bin/playwright-install chromium --only-shell

# Headed runs, or the 'chromium' channel
vendor/bin/playwright-install chromium --no-shell
```

Both options also apply without a target, to the default set. They cannot be
used together. With `--no-shell`, a default headless launch fails because the
headless shell is missing: launch headed or with the `chromium` channel.

## Understand branded browser installation

Google Chrome and Microsoft Edge are installed in the operating system's global
location. Playwright warns that this can replace an existing installation.
`PLAYWRIGHT_BROWSERS_PATH` does not redirect branded browser installations.

Use a branded browser when the test specifically needs its stable or beta
distribution. For general automation, Playwright recommends its managed
Chromium build.

## Choose a browser type at runtime

Browser types are the three Playwright API families used to launch browsers:

| PHP method | Browser type | Default installation |
| --- | --- | --- |
| `$playwright->chromium()` | Chromium | `chromium` |
| `$playwright->firefox()` | Firefox | `firefox` |
| `$playwright->webkit()` | WebKit | `webkit` |

`Playwright::safari()` is an existing alias for WebKit. It does not automate
Apple Safari.

Installing several browsers does not make a script run in all of them. Each
launch still selects one browser type.

## Set browser context defaults

Use the option names accepted by Playwright's `browser.newContext()`.
The initial context and each new context inherit these settings.
Override an option for a single context by passing it to `newContext()`.

```php
use Playwright\Configuration\PlaywrightConfig;
use Playwright\PlaywrightFactory;

$client = PlaywrightFactory::create(new PlaywrightConfig(contextOptions: [
    'locale' => 'fr-FR',
    'timezoneId' => 'Europe/Paris',
]));

try {
    $browser = $client->chromium()->launch();
    $page = $browser->newPage();
    $italian = $browser->newContext(['locale' => 'it-IT'])->newPage();

    echo $page->evaluate('() => navigator.language'); // fr-FR
    echo $italian->evaluate('() => navigator.language'); // it-IT
} finally {
    $client->close();
}
```

To keep your environment settings, call `withContextOptions()` before `build()`.

```php
use Playwright\Configuration\PlaywrightConfigBuilder;

$config = PlaywrightConfigBuilder::fromEnv()
    ->withContextOptions(['locale' => 'fr-FR'])
    ->build();
```

Options replace the entire value for that key. For example, an explicit
`recordVideo` replaces the recording settings derived from `videosDir`.
Connecting to an existing CDP context leaves that context unchanged.

## Launch a Chromium channel

A channel selects a Chromium distribution at launch. It is not another browser
type.

```php
<?php

declare(strict_types=1);

require __DIR__.'/vendor/autoload.php';

use Playwright\Configuration\PlaywrightConfigBuilder;
use Playwright\PlaywrightFactory;

$config = PlaywrightConfigBuilder::create()
    ->withChannel('chrome')
    ->build();

$playwright = PlaywrightFactory::create($config);
$browser = $playwright->chromium()->launch();
```

Install the matching branded target before using a channel on a machine where
that browser is absent:

```bash
vendor/bin/playwright-install chrome
```

`PW_CHANNEL=chrome` provides the same launch choice when configuration is built
with `PlaywrightConfigBuilder::fromEnv()`.

## Launch a browser from a custom path

An executable path launches a browser binary that Playwright does not manage,
such as a Chromium-based browser installed on the machine. Brave on macOS:

```php
$config = PlaywrightConfigBuilder::create()
    ->withExecutablePath('/Applications/Brave Browser.app/Contents/MacOS/Brave Browser')
    ->build();

$playwright = PlaywrightFactory::create($config);
$browser = $playwright->chromium()->launch();
```

The binary must match the launched browser type. Firefox and WebKit still need
Playwright's patched builds, so in practice this is for Chromium-based
browsers. Playwright does not guarantee that versions other than its bundled
one work.

`PW_EXECUTABLE_PATH` provides the same launch choice when configuration is
built with `PlaywrightConfigBuilder::fromEnv()`.

## Pass launch options directly

`launch()` accepts a `LaunchOptions` object or an array. Explicit options
override the builder settings, and array keys go to Playwright unchanged, so
launch options without a builder method work too:

```php
use Playwright\Browser\Options\LaunchOptions;

$browser = $playwright->chromium()->launch(new LaunchOptions(channel: 'chrome', slowMo: 50));

$browser = $playwright->chromium()->launch([
    'ignoreDefaultArgs' => ['--mute-audio'],
    'env' => ['TZ' => 'UTC'],
]);
```

### Keep Chromium's origin checks

The PHP bridge adds `--disable-web-security` to local Chromium launches.
This can let a test read a frame that would be isolated in a regular browser.
To keep Chromium's origin checks, omit that argument when launching the browser.

```php
use Playwright\PlaywrightFactory;

$playwright = PlaywrightFactory::create();
$browser = $playwright->chromium()->launch([
    'ignoreDefaultArgs' => ['--disable-web-security'],
]);
```

The bridge also adds `--disable-dev-shm-usage`, `--disable-background-timer-throttling`,
`--disable-backgrounding-occluded-windows`, `--disable-renderer-backgrounding`,
`--disable-field-trial-config`, `--disable-ipc-flooding-protection` and
`--disable-popup-blocking`. For a remote browser, configure launch arguments
on the server.

## Launch with a persistent profile

`launchPersistentContext()` starts a browser with the profile in the given
folder and returns its only context. The profile keeps cookies and storage
between launches. A Chromium profile can bring its own `Preferences` file or
extensions, a Firefox profile its own `user.js` or `prefs.js`. It takes launch and context options in one array, like
Playwright's `browserType.launchPersistentContext()`:

```php
$context = $playwright->chromium()->launchPersistentContext('/path/to/profile', [
    'channel' => 'chromium',
    'args' => ['--disable-extensions-except=/path/to/extension', '--load-extension=/path/to/extension'],
]);
$page = $context->newPage();
```

Closing the context closes the browser. Chromium headless shell ignores the
profile's preferences and extensions: use the `chromium` channel or a headed
launch. A persistent context can't be launched on a remote browser server.

## Keep the browser cache consistent

Set `PLAYWRIGHT_BROWSERS_PATH` during installation and at runtime when managed
browsers use a custom cache:

```bash
PLAYWRIGHT_BROWSERS_PATH=var/playwright-browsers vendor/bin/playwright-install chromium
```

Browser revisions are tied to the Playwright version. Run the installer again
after updating Playwright when its required browser revisions change.

See the official [Playwright browser guide](https://playwright.dev/docs/browsers)
for current browser behavior and platform support.
