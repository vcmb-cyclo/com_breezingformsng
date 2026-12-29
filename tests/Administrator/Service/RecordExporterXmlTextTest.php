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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\RecordExporter;

final class RecordExporterXmlTextTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function values(): array
    {
        return [
            'markup is escaped' => ['<a href="x">&\'</a>', '&lt;a href=&quot;x&quot;&gt;&amp;&#039;&lt;/a&gt;'],
            'control characters are dropped' => ["a\x00b\x01c\x1Fd\x7F", "abcd\x7F"],
            'tab and line breaks are kept' => ["a\tb\r\nc", "a\tb\r\nc"],
            'non-characters are dropped' => ["a\u{FFFE}b\u{FFFF}c", 'abc'],
            'accents and astral characters are kept' => ["é😀", "é😀"],
            'invalid UTF-8 keeps the valid part' => ["ok\xC3(", "ok?("],
        ];
    }

    #[DataProvider('values')]
    public function testXmlTextMakesWellFormedXml(string $input, string $expected): void
    {
        $method = new \ReflectionMethod(RecordExporter::class, 'xmlText');

        self::assertSame($expected, $method->invoke(null, $input));
    }

    public function testResultIsAcceptedByAnXmlParser(): void
    {
        $method = new \ReflectionMethod(RecordExporter::class, 'xmlText');
        $text = $method->invoke(null, "name\x00\x08 <b>&\x0B");

        self::assertInstanceOf(
            \SimpleXMLElement::class,
            simplexml_load_string('<v>' . $text . '</v>')
        );
    }
}
