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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Categories file scripts and pieces: only menus still show a package. */
final class PackageFieldVisibilityTest extends TestCase
{
    private const COMPONENT = __DIR__ . '/../../administrator/components/com_breezingformsng';

    /** @return iterable<string, array{string, bool}> */
    public static function editors(): iterable
    {
        yield 'script' => ['script', false];
        yield 'piece' => ['piece', false];
        yield 'menu' => ['menu', true];
    }

    #[DataProvider('editors')]
    public function testOnlyTheMenuEditorKeepsThePackageField(string $form, bool $shown): void
    {
        $xml = simplexml_load_file(self::COMPONENT . "/forms/$form.xml");

        self::assertInstanceOf(\SimpleXMLElement::class, $xml);
        self::assertCount($shown ? 1 : 0, $xml->xpath('//field[@name="package"]') ?: []);
    }

    /** @return iterable<string, array{string}> */
    public static function codeItems(): iterable
    {
        yield 'script' => ['script'];
        yield 'piece' => ['piece'];
    }

    #[DataProvider('codeItems')]
    public function testTheViewScreensDoNotShowThePackage(string $form): void
    {
        foreach (['view', 'test'] as $screen) {
            $template = (string) file_get_contents(self::COMPONENT . "/tmpl/$form/$screen.php");

            self::assertStringNotContainsString('->package', $template, "$form/$screen");
        }
    }
}
