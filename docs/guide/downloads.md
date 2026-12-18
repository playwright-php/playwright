# Check a download

In Playwright PHP 1.7, pass the action that starts a download to
`waitForDownload()`. Playwright starts listening before the click, so it
can catch a download that starts immediately.

This example creates a CSV link in Chromium without a web server.
After [installing Chromium](browsers.md#choose-what-to-install), save the
script next to your project's `vendor` directory and run it with PHP.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Playwright\Playwright;

$context = Playwright::chromium();

try {
    $page = $context->newPage();
    $page->setContent('<a download="report.csv" href="data:text/csv,id%2Cname%0A1%2CAda%0A">Export</a>');

    $download = $page->waitForDownload(
        fn () => $page->getByRole('link', ['name' => 'Export'])->click(),
    );

    $stream = $download->createReadStream();
    if (!is_resource($stream)) {
        throw new RuntimeException('Could not read the exported file.');
    }

    try {
        echo $download->suggestedFilename(), PHP_EOL;
        echo stream_get_contents($stream);
    } finally {
        fclose($stream);
    }
} finally {
    $context->close();
}
```

Expected output

```text
report.csv
id,name
1,Ada
```

To keep a copy, call `$download->saveAs(__DIR__.'/report.csv')` before
closing the context. Choose the destination yourself. The website controls
the name returned by `suggestedFilename()`.

## Observe more than one download

Register `onDownload()` before the first action to record each download
as it starts. The listener receives a `DownloadInterface` for each file.
Read or save the files before closing the context.

```php
<?php

require __DIR__.'/vendor/autoload.php';

use Playwright\Download\DownloadInterface;
use Playwright\Playwright;

$context = Playwright::chromium();

try {
    $page = $context->newPage();
    $names = [];
    $page->events()->onDownload(static function (DownloadInterface $file) use (&$names): void {
        $names[] = $file->suggestedFilename();
    });

    $page->setContent('<a download="one.txt" href="data:text/plain,1">First</a>
        <a download="two.txt" href="data:text/plain,2">Second</a>');
    foreach (['First', 'Second'] as $label) {
        $page->waitForDownload(fn () => $page->getByRole('link', ['name' => $label])->click());
    }

    echo implode(', ', $names), PHP_EOL; // one.txt, two.txt
} finally {
    $context->close();
}
```
