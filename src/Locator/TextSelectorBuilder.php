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

namespace Playwright\Locator;

use Playwright\Regex;

/** @internal */
final class TextSelectorBuilder
{
    public static function buildTextSelector(string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:text=%s', $text->pattern);
        }

        if ($exact) {
            return 'internal:text='.LiteralSelector::text($text).'s';
        }

        return \sprintf('internal:text=/%s/i', preg_quote($text, '/'));
    }

    public static function buildAttrSelector(string $attr, string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:attr=[%s=%s]', $attr, $text->pattern);
        }

        if ($exact) {
            return \sprintf('internal:attr=[%s="%s"]', $attr, addcslashes($text, '\\"'));
        }

        return \sprintf('internal:attr=[%s=/%s/i]', $attr, preg_quote($text, '/'));
    }

    public static function buildLabelSelector(string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:label=%s', $text->pattern);
        }

        if ($exact) {
            return \sprintf('internal:label="%s"', addcslashes($text, '\\"'));
        }

        return \sprintf('internal:label=/%s/i', preg_quote($text, '/'));
    }
}
