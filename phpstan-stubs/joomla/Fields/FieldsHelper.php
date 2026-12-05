<?php

/**
 * Joomla component API stub for PHPStan.
 *
 * @package BreezingFormsNG
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Component\Fields\Administrator\Helper;

class FieldsHelper
{
    /**
     * @param string $context
     * @param object|null $item
     * @param int|bool $prepareValue
     * @param array<string, mixed>|null $valuesToOverride
     * @param bool $includeSubformFields
     * @return list<object>
     */
    public static function getFields(
        $context,
        $item = null,
        $prepareValue = false,
        ?array $valuesToOverride = null,
        bool $includeSubformFields = false
    ): array {
        return [];
    }
}
