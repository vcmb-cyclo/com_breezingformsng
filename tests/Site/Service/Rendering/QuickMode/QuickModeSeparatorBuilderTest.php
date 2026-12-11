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

        self::assertStringContainsString(
            '--bfng-sep-width:1px;--bfng-sep-top:16px;--bfng-sep-right:0px;--bfng-sep-bottom:16px;--bfng-sep-left:0px;',
            $html
        );
        self::assertStringContainsString('class="bfSeparator" role="separator"', $html);
        self::assertSame(1, substr_count($html, 'class="bfSeparatorLine"'));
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

        self::assertStringContainsString(
            '--bfng-sep-width:3px;--bfng-sep-color:#336699;--bfng-sep-top:4px;--bfng-sep-right:20px;'
            . '--bfng-sep-bottom:8px;--bfng-sep-left:12px;',
            $html
        );
        self::assertSame(2, substr_count($html, 'class="bfSeparatorLine"'));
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
            '--bfng-sep-width:' . $expected . ';',
            QuickModeSeparatorBuilder::build(['borderWidth' => $width], 'zz-ZZ')
        );
    }

    public function testOnlyAHexadecimalColourReachesTheStyle(): void
    {
        foreach (['red;position:fixed', '#12345', 'url(x)', ['#336699']] as $color) {
            self::assertStringNotContainsString(
                '--bfng-sep-color',
                QuickModeSeparatorBuilder::build(['borderColor' => $color], 'zz-ZZ')
            );
        }
    }

    public function testOnlyUsableClassNamesAreAdded(): void
    {
        $html = QuickModeSeparatorBuilder::build(
            ['cssClass' => "  my-line  wide_2\tx\"onclick=alert(1) 9px <b> -ok "],
            'zz-ZZ'
        );

        self::assertStringContainsString('class="bfSeparator my-line wide_2 -ok" role="separator"', $html);
    }
}
