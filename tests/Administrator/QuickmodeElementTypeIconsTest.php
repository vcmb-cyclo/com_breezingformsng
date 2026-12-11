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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class QuickmodeElementTypeIconsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const COMPONENT = self::ROOT . '/administrator/components/com_breezingformsng';

    /** @var array<string, array{string, list<string>}> family key => [kind, types in menu order] */
    private const FAMILIES = [
        'INPUT' => ['input', ['Text', 'Password', 'Textarea', 'Hidden', 'NumberInput', 'DateTime', 'Email', 'Phone', 'File', 'Address', 'Country', 'Url', 'Calendar', 'CalendarResponsive']],
        'CHOICE' => ['struct', ['RadioGroup', 'Select', 'Checkbox', 'CheckboxGroup', 'Consent', 'Slider']],
        'SECURITY_PAYMENT' => ['logic', ['Captcha', 'Robot', 'ReCaptcha', 'Stripe', 'PayPal', 'Signature']],
        'ACTION_VIEW' => ['static', ['SubmitButton', 'Summarize', 'Separator']],
    ];

    public function testTypesAreGroupedByFamilyInTheSpecifiedOrder(): void
    {
        $layout = file_get_contents(self::COMPONENT . '/layouts/quickmode/properties_element.php');
        self::assertIsString($layout);
        self::assertStringContainsString('<option value="" disabled selected>', $layout);
        self::assertStringContainsString('<optgroup label=', $layout);

        preg_match_all("/'(COM_BREEZINGFORMSNG_ELEMENT_FAMILY_[A-Z_]+|bfElementType\\w+)' =>/", $layout, $matches);

        $expected = [];
        foreach (self::FAMILIES as $family => [, $types]) {
            $expected[] = 'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_' . $family;
            foreach ($types as $type) {
                $expected[] = 'bfElementType' . $type;
            }
        }

        self::assertSame($expected, $matches[1]);
    }

    public function testEveryTypeHasItsOwnIconTintedByItsFamily(): void
    {
        $css = file_get_contents(self::ROOT . '/media/com_breezingformsng/css/field-type-icons.css');
        self::assertIsString($css);

        $icons = [];
        foreach (self::FAMILIES as [, $types]) {
            foreach ($types as $type) {
                self::assertMatchesRegularExpression(
                    '/\.bfng-type-icon--bfElementType' . $type . ' \{\s*--bfng-type-icon: url\("(data:image\/svg\+xml,[^"]+)"\);\s*--bfng-type-color: var\(--bfng-type-' . strtolower($type) . '\);/',
                    $css,
                    $type
                );
                preg_match('/\.bfng-type-icon--bfElementType' . $type . ' \{\s*--bfng-type-icon: url\("([^"]+)"/', $css, $icon);
                $icons[] = $icon[1];
            }
        }

        self::assertCount(29, array_unique($icons));

        // One color per type, in the light theme and in the dark one.
        $tokens = (string) file_get_contents(__DIR__ . '/../../media/com_breezingformsng/css/bfng-tokens.css');
        preg_match_all('/--bfng-type-\w+: (#[0-9a-f]{6});/', $tokens, $colors);
        self::assertCount(58, $colors[1]);
        self::assertCount(29, array_unique(array_slice($colors[1], 0, 29)));
        self::assertCount(29, array_unique(array_slice($colors[1], 29)));
    }

    public function testFamilyLabelsAreTranslated(): void
    {
        foreach (['en-GB', 'fr-FR', 'de-DE', 'it-IT', 'es-ES', 'hu-HU', 'nl-NL', 'tr-TR'] as $language) {
            $ini = file_get_contents(self::COMPONENT . '/language/' . $language . '/com_breezingformsng.ini');
            self::assertIsString($ini);

            foreach (array_keys(self::FAMILIES) as $family) {
                self::assertMatchesRegularExpression('/^COM_BREEZINGFORMSNG_ELEMENT_FAMILY_' . $family . '="[^"]+"$/m', $ini, $language);
            }
        }
    }
}
