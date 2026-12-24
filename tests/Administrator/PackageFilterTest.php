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
use Vcmb\Component\BreezingformsNG\Administrator\Model\PackageFilter;

/**
 * The package filter of the lists of forms, menus, scripts and pieces offers
 * the items without package, and the forms list shows the package in a column
 * hidden by default.
 */
final class PackageFilterTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../administrator/components/com_breezingformsng';

    private const LANGUAGES = ['en-GB', 'fr-FR', 'de-DE', 'it-IT', 'es-ES', 'hu-HU', 'nl-NL', 'tr-TR'];

    private static function source(string $path): string
    {
        $source = file_get_contents($path);

        self::assertIsString($source, $path);

        return $source;
    }

    public function testTheNoPackageOptionIsTranslatedInEveryLanguage(): void
    {
        foreach (self::LANGUAGES as $language) {
            $ini = self::source(self::ADMIN . '/language/' . $language . '/com_breezingformsng.ini');

            self::assertSame(
                1,
                preg_match_all('/^COM_BREEZINGFORMSNG_NO_PACKAGE="-- [^"]+ --"\R/m', $ini),
                $language
            );
        }
    }

    public function testTheFormsListShowsAndFiltersTheCategoryInsteadOfThePackage(): void
    {
        $template = self::source(self::ADMIN . '/tmpl/forms/default.php');
        $model = self::source(self::ADMIN . '/src/Model/FormsModel.php');
        $filters = self::source(self::ADMIN . '/forms/filter_forms.xml');
        $script = self::source(__DIR__ . '/../../media/com_breezingformsng/js/admin/forms-columns.js');

        self::assertStringContainsString('data-name="bfng-forms"', $template);
        self::assertStringContainsString("'JCATEGORY', 'category_title'", $template);
        self::assertStringNotContainsString('->package', $template);
        self::assertStringNotContainsString('&pkg=', $template);
        // The Columns menu lists a first <th> as a column: the checkboxes header is a <td>.
        self::assertStringContainsString('<td class="w-1 text-center">', $template);
        self::assertStringContainsString("'name', 'category_title', 'pages'", $model);
        self::assertStringContainsString("getState('filter.category_id')", $model);
        self::assertStringContainsString('name="category_id"', $filters);
        self::assertStringNotContainsString('name="package"', $filters);
        self::assertStringContainsString("forms: ['9', '10', '12'],", $script);
    }

    public function testRealPackageIdentifiersNeverCollideWithTheNoPackageControl(): void
    {
        foreach (['__none__', '__new__', 'package:YQ', 'a package'] as $package) {
            $encoded = PackageFilter::encode($package);

            self::assertNotSame(PackageFilter::NONE, $encoded);
            self::assertSame($package, PackageFilter::selectedPackage($encoded));
        }

        self::assertSame('', PackageFilter::selectedPackage(PackageFilter::NONE));
        self::assertSame('legacy', PackageFilter::selectedPackage('legacy'));
        self::assertSame('package:not_base64!', PackageFilter::selectedPackage('package:not_base64!'));
    }

    public function testALegacyRawValueSelectsTheOptionOfThatPackage(): void
    {
        self::assertSame(PackageFilter::encode('demo'), PackageFilter::toSelectorValue('demo'));
        self::assertSame(PackageFilter::NONE, PackageFilter::toSelectorValue(PackageFilter::NONE));
        self::assertSame('', PackageFilter::toSelectorValue(''));
        self::assertSame(PackageFilter::encode('demo'), PackageFilter::toSelectorValue(PackageFilter::encode('demo')));
        self::assertSame(PackageFilter::encode('package:not_base64!'), PackageFilter::toSelectorValue('package:not_base64!'));

        foreach (['demo', 'a package', '__new__'] as $package) {
            self::assertSame($package, PackageFilter::selectedPackage(PackageFilter::toSelectorValue($package)));
        }
    }

    public function testAnEmptyPayloadIsARawValueNeverAnEmptyPackage(): void
    {
        foreach (['package:', 'package:=', 'package:===='] as $value) {
            self::assertSame($value, PackageFilter::selectedPackage($value));
            self::assertSame(PackageFilter::encode($value), PackageFilter::toSelectorValue($value));
            self::assertSame($value, PackageFilter::selectedPackage(PackageFilter::toSelectorValue($value)));
        }
    }

    public function testTheSelectorDisplaysTheLegacyValue(): void
    {
        $field = self::source(self::ADMIN . '/src/Field/PackagefilterField.php');

        self::assertStringContainsString('PackageFilter::toSelectorValue($this->value)', $field);
        self::assertStringContainsString("#[\\Override]\n    protected function getInput()", $field);
    }
}
