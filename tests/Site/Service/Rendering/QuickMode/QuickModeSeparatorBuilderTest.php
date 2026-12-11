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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering\QuickMode;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeSeparatorBuilder;

final class QuickModeSeparatorBuilderTest extends TestCase
{
    public function testDefaultsDrawOneThemeColouredLineWithoutAnyControl(): void
    {
        $html = QuickModeSeparatorBuilder::build([], 'zz-ZZ');

        self::assertStringContainsString('margin:16px min(0px,25%) 16px min(0px,25%);', $html);
        self::assertSame(1, substr_count($html, 'border-top:1px solid currentColor;'));
        self::assertStringNotContainsString('bfSeparatorText', $html);
        self::assertStringNotContainsString('aria-label', $html);
        self::assertDoesNotMatchRegularExpression('/<(input|select|textarea|button)\b/', $html);
    }

    public function testTextSitsBetweenTwoLinesAndIsEscaped(): void
    {
        $html = QuickModeSeparatorBuilder::build([
            'borderWidth' => '3',
            'borderColor' => '#336699',
            'marginTop' => '4',
            'marginBottom' => '8',
            'marginLeft' => '12',
            'marginRight' => '20',
            'text' => 'A & <b>"B"</b>',
        ], 'zz-ZZ');

        self::assertStringContainsString('margin:4px min(20px,25%) 8px min(12px,25%);', $html);
        self::assertSame(2, substr_count($html, 'border-top:3px solid #336699;'));
        self::assertStringContainsString('>A &amp; &lt;b&gt;&quot;B&quot;&lt;/b&gt;</span>', $html);
        self::assertStringContainsString('aria-label="A &amp; &lt;b&gt;&quot;B&quot;&lt;/b&gt;"', $html);
    }

    public function testTranslatedTextWinsUnlessEmpty(): void
    {
        $mdata = ['text' => 'Identity', 'text_translationfr-FR' => 'Identité'];

        self::assertStringContainsString('>Identité</span>', QuickModeSeparatorBuilder::build($mdata, 'fr-FR'));
        self::assertStringContainsString('>Identity</span>', QuickModeSeparatorBuilder::build($mdata, 'de-DE'));
        self::assertStringContainsString(
            '>Identity</span>',
            QuickModeSeparatorBuilder::build(['text' => 'Identity', 'text_translationfr-FR' => ' '], 'fr-FR')
        );
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function widths(): iterable
    {
        yield 'negative' => [-3, '0px'];
        yield 'too wide' => ['500', '20px'];
        yield 'not a number' => ['abc', '1px'];
        yield 'empty' => ['', '1px'];
        yield 'no line' => ['0', '0px'];
    }

    #[DataProvider('widths')]
    public function testWidthStaysWithinItsBounds(mixed $width, string $expected): void
    {
        self::assertStringContainsString(
            'border-top:' . $expected . ' solid',
            QuickModeSeparatorBuilder::build(['borderWidth' => $width], 'zz-ZZ')
        );
    }

    public function testOnlyAHexadecimalColourReachesTheStyle(): void
    {
        foreach (['red;position:fixed', '#12345', 'url(x)', ['#336699']] as $color) {
            self::assertStringContainsString(
                'solid currentColor;',
                QuickModeSeparatorBuilder::build(['borderColor' => $color], 'zz-ZZ')
            );
        }
    }
}
