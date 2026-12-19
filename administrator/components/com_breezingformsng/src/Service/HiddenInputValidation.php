<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/** Removes inaccessible validation settings while preserving hidden field values and scripts. */
final class HiddenInputValidation
{
    /**
     * @param array<string, mixed> $element
     * @return array<string, mixed>
     */
    public static function element(array $element): array
    {
        if (($element['type'] ?? $element['bfType'] ?? '') === 'Hidden Input') {
            $defaults = [
                'script3cond' => 0,
                'script3id' => 0,
                'script3code' => '',
                'script3msg' => '',
                'functionNameScript3' => '',
            ];
            foreach ($defaults as $key => $value) {
                if (array_key_exists($key, $element)) {
                    $element[$key] = $value;
                }
            }
        }

        return $element;
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    public static function tree(array $node): array
    {
        if (($node['properties']['bfType'] ?? '') === 'bfHidden') {
            $defaults = [
                'validationCondition' => 0,
                'validationId' => 0,
                'validationCode' => '',
                'validationMessage' => '',
                'validationFunctionName' => '',
            ];
            foreach ($defaults as $key => $value) {
                if (array_key_exists($key, $node['properties'])) {
                    $node['properties'][$key] = $value;
                }
            }
        }
        foreach ($node['children'] ?? [] as $key => $child) {
            if (is_array($child)) {
                $node['children'][$key] = self::tree($child);
            }
        }

        return $node;
    }

    public static function storedTemplate(?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }

        $decoded = base64_decode($stored, true);
        $tree = $decoded === false ? null : json_decode($decoded, true);
        if (!is_array($tree)) {
            return $stored;
        }
        $clean = self::tree($tree);

        return $clean === $tree ? $stored : base64_encode(json_encode($clean, JSON_THROW_ON_ERROR));
    }

    public static function areas(?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }

        $areas = json_decode($stored, true);
        if (!is_array($areas)) {
            return $stored;
        }
        $clean = $areas;
        foreach ($clean as &$area) {
            if (!is_array($area)) {
                continue;
            }
            foreach ($area['elements'] ?? [] as $key => $element) {
                if (is_array($element)) {
                    $area['elements'][$key] = self::element($element);
                }
            }
        }
        unset($area);

        return $clean === $areas ? $stored : json_encode($clean, JSON_THROW_ON_ERROR);
    }
}
