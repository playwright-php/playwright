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

namespace Playwright\Tests\Functional\Browser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\Browser\BrowserBuilder;
use Playwright\PlaywrightFactory;

#[CoversClass(BrowserBuilder::class)]
final class ChromiumLaunchTest extends TestCase
{
    public function testChromiumCanKeepItsOriginChecks(): void
    {
        $playwright = PlaywrightFactory::create();
        try {
            $browser = $playwright->chromium()->launch([
                'ignoreDefaultArgs' => ['--disable-web-security'],
            ]);
            $page = $browser->newPage();
            $page->setContent('<iframe sandbox srcdoc="<p>Isolated</p>"></iframe>');

            $this->assertTrue($page->evaluate("() => document.querySelector('iframe').contentDocument === null"));
        } finally {
            $playwright->close();
        }
    }
}
