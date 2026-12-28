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

        return 'internal:text='.LiteralSelector::text($text).($exact ? 's' : 'i');
    }

    public static function buildAttrSelector(string $attr, string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:attr=[%s=%s]', $attr, $text->pattern);
        }

        return sprintf('internal:attr=[%s=%s%s]', $attr, '"'.addcslashes($text, '\\"').'"', $exact ? 's' : 'i');
    }

    public static function buildLabelSelector(string|Regex $text, bool $exact): string
    {
        if ($text instanceof Regex) {
            return \sprintf('internal:label=%s', $text->pattern);
        }

        return 'internal:label='.LiteralSelector::text($text).($exact ? 's' : 'i');
    }
}
