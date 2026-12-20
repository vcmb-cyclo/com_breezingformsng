<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

/** Applies an explicit choice default while retaining the legacy option format. */
final class ChoiceDefaultValue
{
    public static function apply(string $options, string $value, bool $multiple): string
    {
        if (trim($value) === '') {
            return $options;
        }
        $wanted = array_values(array_filter(array_map('trim', explode(';', $value)), static fn (string $part): bool => $part !== ''));
        $lines = explode("\n", str_replace("\r", '', $options));
        $selected = [];
        foreach ($lines as $line) {
            $parts = explode(';', $line, 3);
            if (count($parts) === 3 && in_array(trim($parts[2]), $wanted, true)) {
                $selected[] = trim($parts[2]);
                if (!$multiple) {
                    break;
                }
            }
        }
        if ($selected === []) {
            return $options;
        }
        foreach ($lines as &$line) {
            $parts = explode(';', $line, 3);
            if (count($parts) === 3) {
                $parts[0] = in_array(trim($parts[2]), $selected, true) ? '1' : '0';
                $line = implode(';', $parts);
            }
        }
        return implode("\n", $lines);
    }
}
