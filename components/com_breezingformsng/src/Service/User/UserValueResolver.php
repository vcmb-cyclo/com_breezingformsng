<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\User;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Component\Fields\Administrator\Helper\FieldsHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Resolves a permitted value from the current Joomla user for a form default. */
final class UserValueResolver
{
    /**
     * Gives the value of a piece.* key; bound by the stored code executor while
     * a form runs, so that the piece is run by that form's processor.
     *
     * @var (\Closure(string): string)|null
     */
    private static ?\Closure $pieceValue = null;

    /**
     * @param (\Closure(string): string)|null $pieceValue
     * @return (\Closure(string): string)|null The previous one, to restore after the call.
     */
    public static function bindPieceValue(?\Closure $pieceValue): ?\Closure
    {
        $previous = self::$pieceValue;
        self::$pieceValue = $pieceValue;

        return $previous;
    }

    /**
     * The value is resolved at form rendering time, never when the form is saved.
     * Keys are user fields, profile fields, custom fields, date.datetime and the
     * functions of the pieces of type User Value (piece.*).
     */
    public static function current(string $key, bool $raw = false): string
    {
        $pieceName = UserValueExpression::pieceName($key);

        // The function itself decides what a visitor gets.
        if ($pieceName !== null) {
            return self::$pieceValue === null ? '' : (self::$pieceValue)($pieceName);
        }

        $application = Factory::getApplication();

        if ($key === 'date.datetime') {
            $timezoneName = $application->get('offset', 'UTC');
            $timezone = new \DateTimeZone(is_string($timezoneName) && $timezoneName !== '' ? $timezoneName : 'UTC');

            return (new \DateTimeImmutable('now', $timezone))->format('Y-m-d\\TH:i');
        }

        $user = $application->getIdentity();

        if ($user === null || (int) $user->id === 0) {
            return '';
        }

        if (str_starts_with($key, 'user.')) {
            return self::userValue($user, substr($key, 5));
        }

        if (str_starts_with($key, 'profile.')) {
            return self::profileValue((int) $user->id, substr($key, 8));
        }

        if (str_starts_with($key, 'field.')) {
            return self::customFieldValue($user, substr($key, 6), $raw);
        }

        return '';
    }

    private static function userValue(User $user, string $property): string
    {
        if (!in_array($property, ['id', 'name', 'username', 'email'], true)) {
            return '';
        }

        return Cast::string($user->{$property});
    }

    private static function profileValue(int $userId, string $key): string
    {
        if ($key === '') {
            return '';
        }

        $profile = UserHelper::getProfile($userId);

        return self::profileOutputValue($key, $profile->profile[$key] ?? '');
    }

    private static function profileOutputValue(string $key, mixed $value): string
    {
        $value = self::stringValue($value);
        // Joomla may store a time with the birthday. Keep its calendar date,
        // without timezone conversion that could move it to the previous day.
        if ($key === 'dob' && preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T].*)?$/D', $value, $date)) {
            return $date[1];
        }

        return $value;
    }

    private static function customFieldValue(User $user, string $name, bool $raw): string
    {
        if ($name === '') {
            return '';
        }

        foreach (FieldsHelper::getFields('com_users.user', $user, true) as $field) {
            if (($field->name ?? '') === $name) {
                return self::customFieldOutputValue($field, $raw);
            }
        }

        return '';
    }

    private static function customFieldOutputValue(object $field, bool $raw = false): string
    {
        if ($raw) {
            return self::stringValue($field->rawvalue ?? '');
        }
        if (in_array((string) ($field->type ?? ''), ['list', 'radio', 'checkboxes'], true)) {
            return html_entity_decode(
                self::stringValue($field->value ?? ''),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
        }

        return self::stringValue($field->rawvalue ?? $field->value ?? '');
    }

    private static function stringValue(mixed $value): string
    {
        if (is_array($value)) {
            return implode(';', array_map(static fn (mixed $item): string => trim(Cast::string($item)), $value));
        }

        return trim(Cast::string($value));
    }
}
