<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\User;

\defined('_JEXEC') or die;

/**
 * The stored call that gives a field a value taken from the current user, as the form editor writes it.
 *
 * Only the keys the editor proposes are accepted, so no free PHP is ever built or recognised here.
 */
final class UserValueExpression
{
    private const KEY = '(?:user\.(?:id|name|username|email)|profile\.(?:address1|city|postal_code|phone|dob)|date\.datetime|field\.[A-Za-z0-9_-]{1,100}|piece\.[A-Za-z_][A-Za-z0-9_]{0,99})';

    /** Type of the library pieces whose function the editor proposes as a value. */
    public const PIECE_TYPE = 'User Value';

    /** True for a key the editor can propose; a custom field is only checked for its name here. */
    public static function isKey(string $key): bool
    {
        return preg_match('/^' . self::KEY . '$/D', $key) === 1;
    }

    /** The key of a field.* value, or null for any other key. */
    public static function customFieldName(string $key): ?string
    {
        return str_starts_with($key, 'field.') ? substr($key, 6) : null;
    }

    /** The function name of a piece.* value, or null for any other key. */
    public static function pieceName(string $key): ?string
    {
        return str_starts_with($key, 'piece.') && self::isKey($key) ? substr($key, 6) : null;
    }

    /** @throws \InvalidArgumentException For a key the editor does not propose. */
    public static function forKey(string $key): string
    {
        if (!self::isKey($key)) {
            throw new \InvalidArgumentException('Unknown user value key.');
        }

        return '<?php return UserValueResolver::current(' . json_encode($key, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . '); ?>';
    }

    /** The key of a stored value that is exactly such a call, or null for any other value. */
    public static function keyOf(string $value): ?string
    {
        if (preg_match('/^<\?php return UserValueResolver::current\("([^"\\\\]+)"\); \?>$/D', $value, $match) !== 1) {
            return null;
        }

        return self::isKey($match[1]) ? $match[1] : null;
    }
}
