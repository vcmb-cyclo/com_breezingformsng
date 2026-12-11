<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

/**
 * The markup of a "separator" element: a horizontal line, with or without a centred text.
 *
 * It holds no form control, so nothing of it is ever submitted. The styles are inline
 * because every QuickMode theme renders it the same way, and an empty colour keeps the
 * text colour of the theme, which stays readable on a dark background.
 */
final class QuickModeSeparatorBuilder
{
    private const MAX_WIDTH = 20;
    private const MAX_MARGIN = 200;

    /** @param array<string, mixed> $mdata */
    public static function build(array $mdata, string $languageTag): string
    {
        $width = self::pixels($mdata['borderWidth'] ?? null, 1, self::MAX_WIDTH);
        $color = \is_string($mdata['borderColor'] ?? null) ? trim($mdata['borderColor']) : '';
        $color = preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : 'currentColor';

        $text = self::text($mdata['text_translation' . $languageTag] ?? null);
        $text = $text !== '' ? $text : self::text($mdata['text'] ?? null);
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // A side margin never takes more than a quarter of the column, so a phone keeps a line.
        // The whole row, also where a theme keeps a column for the labels (grid or floats).
        $style = 'display:flex;align-items:center;flex:1 1 100%;grid-column:1/-1;clear:both;min-width:0;'
            . 'margin:' . self::pixels($mdata['marginTop'] ?? null, 16, self::MAX_MARGIN) . 'px '
            . 'min(' . self::pixels($mdata['marginRight'] ?? null, 0, self::MAX_MARGIN) . 'px,25%) '
            . self::pixels($mdata['marginBottom'] ?? null, 16, self::MAX_MARGIN) . 'px '
            . 'min(' . self::pixels($mdata['marginLeft'] ?? null, 0, self::MAX_MARGIN) . 'px,25%);';

        $line = '<span class="bfSeparatorLine" aria-hidden="true" style="flex:1 1 0;min-width:1em;'
            . 'border-top:' . $width . 'px solid ' . $color . ';"></span>';

        $content = $line;

        if ($text !== '') {
            $content = $line
                . '<span class="bfSeparatorText" style="flex:0 1 auto;min-width:0;padding:0 .75em;'
                . 'text-align:center;overflow-wrap:anywhere;">' . $escaped . '</span>'
                . $line;
        }

        return '<div class="bfSeparator" role="separator"'
            . ($text !== '' ? ' aria-label="' . $escaped . '"' : '')
            . ' style="' . $style . '">' . $content . '</div>' . "\n";
    }

    private static function pixels(mixed $value, int $default, int $maximum): int
    {
        return is_numeric($value) ? (int) max(0, min($maximum, round((float) $value))) : $default;
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? trim($value) : '';
    }
}
