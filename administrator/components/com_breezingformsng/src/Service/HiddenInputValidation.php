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
        $properties = is_array($node['properties'] ?? null) ? $node['properties'] : null;
        if ($properties !== null && ($properties['bfType'] ?? '') === 'bfHidden') {
            $defaults = [
                'validationCondition' => 0,
                'validationId' => 0,
                'validationCode' => '',
                'validationMessage' => '',
                'validationFunctionName' => '',
            ];
            foreach ($defaults as $key => $value) {
                if (array_key_exists($key, $properties)) {
                    $properties[$key] = $value;
                }
            }
            $node['properties'] = $properties;
        }
        if (is_array($node['children'] ?? null)) {
            $children = $node['children'];
            foreach ($children as $key => $child) {
                if (is_array($child)) {
                    /** @var array<string, mixed> $child */
                    $children[$key] = self::tree($child);
                }
            }
            $node['children'] = $children;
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
        /** @var array<string, mixed> $tree */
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
        foreach ($clean as $areaKey => $area) {
            if (!is_array($area) || !is_array($area['elements'] ?? null)) {
                continue;
            }
            $elements = $area['elements'];
            foreach ($elements as $key => $element) {
                if (is_array($element)) {
                    /** @var array<string, mixed> $element */
                    $elements[$key] = self::element($element);
                }
            }
            $area['elements'] = $elements;
            $clean[$areaKey] = $area;
        }

        return $clean === $areas ? $stored : json_encode($clean, JSON_THROW_ON_ERROR);
    }
}
