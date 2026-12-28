<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * Typed reading of an untyped value (database row, request, decoded JSON, parameter).
 *
 * A scalar is converted exactly as a PHP cast would; anything else (null, array,
 * object without a string form) gives the empty value instead of a warning.
 */
final class Cast
{
    /**
     * Track each caller's input independently; conversion does not sanitize strings.
     *
     * @psalm-taint-specialize
     */
    public static function string(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return '';
    }

    /**
     * A number carries no markup, quote or path: taint analysis stops here, as it does for a PHP int cast.
     *
     * @psalm-taint-escape input
     */
    public static function float(mixed $value): float
    {
        if (\is_float($value)) {
            return $value;
        }

        if (\is_scalar($value)) {
            return (float) $value;
        }

        return 0.0;
    }

    /**
     * A number carries no markup, quote or path: taint analysis stops here, as it does for a PHP int cast.
     *
     * @psalm-taint-escape input
     */
    public static function int(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_scalar($value)) {
            return (int) $value;
        }

        return 0;
    }
}
