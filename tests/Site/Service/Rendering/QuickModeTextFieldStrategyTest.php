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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeTextFieldStrategy;

final class QuickModeTextFieldStrategyTest extends TestCase
{
    public function testTextfieldUsesTranslatedValueAndPlaceholderAndPasswordType(): void
    {
        $html = (new QuickModeTextFieldStrategy())->textfield([
            'bfName' => 'customer',
            'dbId' => 12,
            'value' => 'old',
            'value_translationfr-FR' => 'new & value',
            'placeholder' => 'old placeholder',
            'placeholder_translationfr-FR' => 'Your name',
            'password' => true,
            'maxLength' => 40,
        ], 'fr-FR', 'ff_elem', 'tabindex="1" ');

        self::assertStringContainsString('placeholder="Your name"', $html);
        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('value="new &amp; value"', $html);
        self::assertStringContainsString('tabindex="1" maxlength="40"', $html);
    }

    public function testNumberInputKeepsRangeBoundsAndRendererSpecificLengthAttribute(): void
    {
        $html = (new QuickModeTextFieldStrategy())->numberInput([
            'bfName' => 'age',
            'dbId' => 13,
            'value' => '10',
            'range' => true,
            'maxLength' => 3,
            'step' => '1',
            'max' => '120',
            'min' => '0',
        ], 'en-GB', 'ff_elem', '', '', 'max');

        self::assertStringContainsString('type="range"', $html);
        self::assertStringContainsString('max="3"', $html);
        self::assertStringContainsString('id="ff_elem13" step="1" max="120" min="0"', $html);
    }

    public function testBootstrapNumberPlaceholderCompatibilityIsExplicit(): void
    {
        $html = (new QuickModeTextFieldStrategy())->numberInput([
            'bfName' => 'amount',
            'dbId' => 14,
            'value' => '5',
            'placeholder_translationen-GB' => 'Amount',
            'step' => '1',
            'max' => '10',
            'min' => '0',
        ], 'en-GB', 'form-control', '', '', 'maxlength', true);

        self::assertStringContainsString('placeholder="000"', $html);
    }

    public function testNumberInputDecimalsSetTheStepOnlyWhenNoStepIsGiven(): void
    {
        $strategy = new QuickModeTextFieldStrategy();
        $field = ['bfName' => 'rate', 'dbId' => 15, 'value' => '', 'max' => '10', 'min' => '0'];

        self::assertStringContainsString('step="0.01"', $strategy->numberInput($field + ['decimals' => '2'], 'en-GB', 'ff_elem', '', '', 'max'));
        self::assertStringContainsString('step="0.1"', $strategy->numberInput($field + ['decimals' => 1], 'en-GB', 'ff_elem', '', '', 'max'));
        self::assertStringContainsString('step="1"', $strategy->numberInput($field + ['decimals' => '0'], 'en-GB', 'ff_elem', '', '', 'max'));
        self::assertStringContainsString('step="5"', $strategy->numberInput($field + ['decimals' => '2', 'step' => '5'], 'en-GB', 'ff_elem', '', '', 'max'));
        self::assertStringContainsString('step=""', $strategy->numberInput($field + ['decimals' => ''], 'en-GB', 'ff_elem', '', '', 'max'));
        self::assertStringContainsString('step=""', $strategy->numberInput($field + ['decimals' => 'abc'], 'en-GB', 'ff_elem', '', '', 'max'));
    }

    public function testNumberInputShowsAPercentSignAfterTheFieldOnly(): void
    {
        $strategy = new QuickModeTextFieldStrategy();
        $field = ['bfName' => 'rate', 'dbId' => 16, 'value' => '25', 'step' => '1', 'max' => '100', 'min' => '0'];

        $plain = $strategy->numberInput($field, 'en-GB', 'ff_elem', '', '', 'max');
        $percent = $strategy->numberInput($field + ['percent' => true], 'en-GB', 'ff_elem', '', '', 'max');

        self::assertStringNotContainsString('%', $plain);
        self::assertStringContainsString('value="25"', $percent);
        self::assertStringNotContainsString('aria-describedby', $plain);
        self::assertStringContainsString('aria-describedby="ff_elem16_percent"', $percent);
        self::assertMatchesRegularExpression(
            '#/><span id="ff_elem16_percent" class="bfng-number-percent"[^>]*>%</span>#',
            $percent
        );
        self::assertStringNotContainsString('aria-hidden', $percent);
    }

    public function testPercentagePreservesExistingDescriptionsInEitherAttributeFragment(): void
    {
        $strategy = new QuickModeTextFieldStrategy();
        $field = ['bfName' => 'rate', 'dbId' => 17, 'value' => '25', 'percent' => true];

        foreach (['"', "'"] as $quote) {
            $description = 'aria-describedby=' . $quote . 'help error' . $quote . ' ';
            foreach ([[$description, ''], ['', $description]] as [$before, $after]) {
                $html = $strategy->numberInput($field, 'en-GB', 'ff_elem', $before, $after);

                self::assertSame(1, substr_count($html, 'aria-describedby='));
                self::assertStringContainsString(
                    'aria-describedby=' . $quote . 'help error ff_elem17_percent' . $quote,
                    $html
                );
                self::assertStringContainsString('id="ff_elem17_percent"', $html);
                self::assertStringNotContainsString('aria-hidden', $html);
            }
        }
    }
}
