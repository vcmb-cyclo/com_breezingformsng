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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Uri\Uri;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\RuntimeAssetLoader;

/**
 * The markup of a "separator" element: a horizontal line, with or without a centred text.
 *
 * It holds no form control, so nothing of it is ever submitted. The settings are written
 * as custom properties read by bfng-separator.css, whose weak rules let a class of the form
 * builder win. An empty colour keeps the text colour of the theme, which stays readable on
 * a dark background.
 */
final class QuickModeSeparatorBuilder
{
    private const MAX_WIDTH = 20;
    private const MAX_MARGIN = 200;

    public static function registerStyle(CMSApplication $application): void
    {
        RuntimeAssetLoader::style($application, Uri::root(true) . '/media/com_breezingformsng/css/bfng-separator.css');
    }

    /** @param array<string, mixed> $mdata */
    public static function build(array $mdata, string $languageTag): string
    {
        $color = \is_string($mdata['borderColor'] ?? null) ? trim($mdata['borderColor']) : '';
        $color = preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : '';

        $text = self::text($mdata['text_translation' . $languageTag] ?? null);
        $text = $text !== '' ? $text : self::text($mdata['text'] ?? null);
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // The whole row, also where a theme keeps a column for the labels (grid or floats):
        // inline, so that no theme rule can narrow it.
        $style = 'display:flex;align-items:center;flex:1 1 100%;grid-column:1/-1;clear:both;min-width:0;'
            . '--bfng-sep-width:' . self::pixels($mdata['borderWidth'] ?? null, 1, self::MAX_WIDTH) . 'px;'
            . ($color !== '' ? '--bfng-sep-color:' . $color . ';' : '')
            . '--bfng-sep-top:' . self::pixels($mdata['marginTop'] ?? null, 16, self::MAX_MARGIN) . 'px;'
            . '--bfng-sep-right:' . self::pixels($mdata['marginRight'] ?? null, 0, self::MAX_MARGIN) . 'px;'
            . '--bfng-sep-bottom:' . self::pixels($mdata['marginBottom'] ?? null, 16, self::MAX_MARGIN) . 'px;'
            . '--bfng-sep-left:' . self::pixels($mdata['marginLeft'] ?? null, 0, self::MAX_MARGIN) . 'px;';

        $line = '<span class="bfSeparatorLine" aria-hidden="true"></span>';
        $content = $text !== '' ? $line . '<span class="bfSeparatorText">' . $escaped . '</span>' . $line : $line;

        $classes = implode(' ', ['bfSeparator', ...self::classNames($mdata['cssClass'] ?? null)]);

        return '<div class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '"'
            . ' role="separator"' . ($text !== '' ? ' aria-label="' . $escaped . '"' : '')
            . ' style="' . $style . '">' . $content . '</div>' . "\n";
    }

    /**
     * The usable class names of the form builder: anything else is dropped.
     *
     * @return list<string>
     */
    private static function classNames(mixed $value): array
    {
        preg_match_all('/(?<!\S)-?[A-Za-z_][A-Za-z0-9_-]*(?!\S)/', self::text($value), $matches);

        return $matches[0];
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
