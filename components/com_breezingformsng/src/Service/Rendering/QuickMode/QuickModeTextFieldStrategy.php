<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetFieldBuilder;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetOptions;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Applies the shared QuickMode semantics for text and number controls.
 *
 * Renderers remain responsible for their surrounding markup and assets. This
 * strategy owns only field metadata that was previously repeated by every
 * renderer: translations, input type, length and numeric bounds.
 */
final class QuickModeTextFieldStrategy
{
    /**
     * @param array<string, mixed> $field
     */
    public function textfield(
        array $field,
        string $languageTag,
        string $class,
        string $attributesBeforeLength,
        string $attributesAfterLength = ''
    ): string {
        $field = $this->translatedField($field, $languageTag, ['value', 'placeholder']);
        if (WidgetOptions::widget($field) !== '') {
            return WidgetFieldBuilder::textControl($field, $class, $attributesBeforeLength . $attributesAfterLength);
        }

        $maxlength = is_numeric($field['maxLength'] ?? null)
            ? 'maxlength="' . intval($field['maxLength']) . '" '
            : '';

        return (new QuickModeInputBuilder())->build(
            $class,
            !empty($field['password']) ? 'password' : 'text',
            Cast::string($field['bfName']),
            Cast::string($field['value'] ?? ''),
            Cast::int($field['dbId']),
            $attributesBeforeLength . $maxlength . $attributesAfterLength,
            Cast::string($field['placeholder'] ?? '')
        );
    }

    /**
     * @param array<string, mixed> $field
     */
    public function numberInput(
        array $field,
        string $languageTag,
        string $class,
        string $attributesBeforeLength,
        string $attributesAfterLength = '',
        string $lengthAttribute = 'maxlength',
        bool $bootstrapPlaceholderCompatibility = false,
        bool $includeBounds = true
    ): string {
        $field = $this->translatedField($field, $languageTag, ['placeholder']);
        if ($bootstrapPlaceholderCompatibility && !empty($field['placeholder_translation' . $languageTag])) {
            $field['placeholder'] = '000';
        }

        if (WidgetOptions::widget($field) === 'rating') {
            return WidgetFieldBuilder::textControl($field, $class, $attributesBeforeLength . $attributesAfterLength);
        }

        $length = is_numeric($field['maxLength'] ?? null)
            ? $lengthAttribute . '="' . intval($field['maxLength']) . '" '
            : '';

        $attributes = $attributesBeforeLength . $length . $attributesAfterLength;
        $percentId = 'ff_elem' . Cast::int($field['dbId']) . '_percent';
        if (!empty($field['percent'])) {
            // Keep any help/error descriptions already attached by the renderer.
            $attributes = preg_replace_callback(
                '/\baria-describedby\s*=\s*([\'"])(.*?)\1/i',
                static fn (array $match): string => 'aria-describedby=' . $match[1]
                    . trim($match[2] . ' ' . $percentId) . $match[1],
                $attributes,
                1,
                $descriptionCount
            ) ?? throw new \LogicException('Unable to attach the percentage description.');
            if ($descriptionCount === 0) {
                $attributes .= ' aria-describedby="' . $percentId . '" ';
            }
        }

        $input = (new QuickModeInputBuilder())->build(
            $class,
            !empty($field['range']) ? 'range' : 'number',
            Cast::string($field['bfName']),
            Cast::string($field['value'] ?? ''),
            Cast::int($field['dbId']),
            $attributes,
            Cast::string($field['placeholder'] ?? ''),
            $includeBounds
                ? ' step="' . Cast::string($this->step($field)) . '" max="' . (Cast::string($field['max'] ?? ''))
                    . '" min="' . (Cast::string($field['min'] ?? '')) . '"'
                : ''
        );

        // A percentage is only shown as such: the value typed is the value kept.
        if (empty($field['percent'])) {
            return $input;
        }

        return rtrim($input, "\n")
            . '<span id="' . $percentId . '" class="bfng-number-percent" style="margin-inline-start:.35em">%</span>'
            . "\n";
    }

    /**
     * The step given, else the one the decimals allow: 2 decimals step by 0.01.
     *
     * @param array<string, mixed> $field
     */
    private function step(array $field): string
    {
        $step = Cast::string($field['step'] ?? '');
        $decimals = $field['decimals'] ?? '';

        if ($step !== '' || !is_numeric($decimals) || (int) $decimals < 0 || (int) $decimals > 10) {
            return $step;
        }

        $digits = (int) $decimals;

        return $digits === 0 ? '1' : '0.' . str_repeat('0', $digits - 1) . '1';
    }

    /**
     * @param array<string, mixed> $field
     * @param list<string> $translations
     * @return array<string, mixed>
     */
    private function translatedField(array $field, string $languageTag, array $translations): array
    {
        foreach ($translations as $key) {
            $translationKey = $key . '_translation' . $languageTag;
            if (!empty($field[$translationKey])) {
                $field[$key] = $field[$translationKey];
            }
        }

        return $field;
    }
}
