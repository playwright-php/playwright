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

namespace Playwright\Tests\Integration\Browser;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Playwright\Frame\Frame;
use Playwright\Frame\FrameInterface;
use Playwright\Testing\PlaywrightTestCaseTrait;
use Playwright\Tests\Support\EvaluationSemanticsTrait;

#[CoversClass(Frame::class)]
final class FrameEvaluationSemanticsTest extends TestCase
{
    use PlaywrightTestCaseTrait;
    use EvaluationSemanticsTrait;

    protected function setUp(): void
    {
        $this->setUpPlaywright();
        $nested = '<button>Nested</button>';
        $child = '<button>Child</button><iframe name="nested" srcdoc="'.htmlspecialchars($nested, ENT_QUOTES).'"></iframe>';
        $this->page->setContent('<button>Main</button><iframe name="child" srcdoc="'.htmlspecialchars($child, ENT_QUOTES).'"></iframe>');
    }

    protected function tearDown(): void
    {
        $this->tearDownPlaywright();
    }

    protected function target(string $scope): FrameInterface
    {
        if ('main' === $scope) {
            return $this->page->mainFrame();
        }
        $frame = $this->page->frame(['name' => $scope]);
        $this->assertNotNull($frame);

        return $frame;
    }

    /** @return iterable<string, array{string}> */
    public static function scopes(): iterable
    {
        yield 'main frame' => ['main'];
        yield 'child frame' => ['child'];
        yield 'nested frame' => ['nested'];
    }
}
