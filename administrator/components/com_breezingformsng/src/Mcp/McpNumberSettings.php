<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

/** Validates the bounds, step and initial value of a QuickMode number field written through MCP. */
final class McpNumberSettings
{
    private const LIMIT = 1000000000000;

    /**
     * @return string The trimmed decimal text; an empty string clears an optional setting.
     * @throws ToolException
     */
    public static function number(mixed $value, string $setting, bool $emptyAllowed = true): string
    {
        if (!is_string($value)) {
            throw new ToolException(sprintf('The number %s must be given as decimal text.', $setting));
        }

        $value = trim($value);
        if ($value === '' && $emptyAllowed) {
            return '';
        }
        if (
            strlen($value) > 32 || preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]{1,12})?$/D', $value) !== 1
            || abs((float) $value) > self::LIMIT
        ) {
            throw new ToolException(sprintf(
                'The number %s must be a plain decimal number with at most 12 decimal places, between -1e12 and 1e12.',
                $setting
            ));
        }

        return $value;
    }

    /** @throws ToolException */
    public static function assertConsistent(string $minimum, string $maximum, string $step, string $initialValue): void
    {
        if ((float) self::number($step, 'step', false) <= 0) {
            throw new ToolException('The number step must be greater than zero.');
        }

        $minimum = self::number($minimum, 'minimum');
        $maximum = self::number($maximum, 'maximum');
        if ($minimum !== '' && $maximum !== '' && (float) $minimum > (float) $maximum) {
            throw new ToolException('The number minimum cannot exceed the maximum.');
        }

        $initialValue = self::number($initialValue, 'initial value');
        if (
            $initialValue !== ''
            && (($minimum !== '' && (float) $initialValue < (float) $minimum)
                || ($maximum !== '' && (float) $initialValue > (float) $maximum))
        ) {
            throw new ToolException('The number initial value must lie between the minimum and the maximum.');
        }
    }
}
