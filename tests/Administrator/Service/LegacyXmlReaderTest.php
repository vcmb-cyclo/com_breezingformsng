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

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LegacyXmlReader;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LegacyXmlPackage;

final class LegacyXmlReaderTest extends TestCase
{
    public function testParsesWellFormedXml(): void
    {
        $xml = LegacyXmlReader::parse('<FacileFormsPackage id="demo"><name>Demo</name></FacileFormsPackage>');

        self::assertSame('FacileFormsPackage', $xml->getName());
        self::assertSame('Demo', LegacyXmlReader::text($xml->name));
    }

    public function testMalformedXmlReportsFirstErrorAndLine(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessageMatches('/\(line \d+\)$/');

        LegacyXmlReader::parse("<a>\n<b></a>");
    }

    public function testExternalEntitiesAreNotResolved(): void
    {
        $xml = LegacyXmlReader::parse(
            '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a><v>&x;</v></a>'
        );

        self::assertStringNotContainsString('root:', (string) $xml->v);
    }

    public function testTextDecodesCStyleEscapesAndDropsNulBytes(): void
    {
        $xml = LegacyXmlReader::parse('<a><v> one\x2Ctwo\nthree\0 </v></a>');

        self::assertSame("one,two\nthree", LegacyXmlReader::text($xml->v));
    }

    public function testTextUsesDefaultForMissingNode(): void
    {
        $xml = LegacyXmlReader::parse('<a/>');

        self::assertSame('', LegacyXmlReader::text($xml->missing));
        self::assertSame('x', LegacyXmlReader::text($xml->missing, 'x'));
    }

    public function testLegacyPackageRejectsAnotherRootWithItsOwnMessage(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Not a FacileForms XML package.');

        LegacyXmlPackage::toPayload('<other/>');
    }

    public function testLegacyPackageRejectsMalformedXmlWithItsOwnMessage(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Not a FacileForms XML package.');

        LegacyXmlPackage::toPayload('<FacileFormsPackage>');
    }
}
