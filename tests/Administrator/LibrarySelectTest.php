<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

require_once __DIR__ . '/../Site/Service/Rendering/QuickMode/joomla-text-stub.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\FormsAdvancedOptionsHtml;

/**
 * The lists of library scripts and pieces of the form editor.
 */
final class LibrarySelectTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const ADMIN = self::ROOT . 'administrator/components/com_breezingformsng/';

    private function piece(int $id, string $package, string $name, string $title): \stdClass
    {
        return (object) [
            'id' => $id,
            'package' => $package,
            'name' => $name,
            'title' => $title,
            'text' => $package . '::' . $name,
            'description' => 'Does <b>this</b> & "that"',
        ];
    }

    public function testTheTitleLeadsTheEntryWhenItSaysMore(): void
    {
        self::assertSame(
            'Init Library',
            FormsAdvancedOptionsHtml::libraryTitle($this->piece(1, 'FF', 'ff_InitLib', 'Init Library'))
        );
        self::assertSame(
            'FF::ff_die',
            FormsAdvancedOptionsHtml::libraryTitle($this->piece(2, 'FF', 'ff_die', 'ff_die'))
        );
        self::assertSame(
            'FF::ff_die',
            FormsAdvancedOptionsHtml::libraryTitle($this->piece(3, 'FF', 'ff_die', ' '))
        );
    }

    public function testTheListIsFlatAndEscaped(): void
    {
        $html = FormsAdvancedOptionsHtml::bfSel([
            $this->piece(4, 'FF', 'ff_InitLib', 'Init Library'),
            $this->piece(5, 'FF', 'ff_die', 'Stop <the> form'),
            $this->piece(6, 'GN', 'gn_InitLib', 'Init Library'),
        ], 'piece1id', 6);

        self::assertStringContainsString('data-bf-library', $html);
        // "package::name" already tells the package: no section titles.
        self::assertStringNotContainsString('<optgroup', $html);
        self::assertStringContainsString('<option value="6" selected', $html);
        self::assertStringContainsString('>Stop &lt;the&gt; form</option>', $html);
        // The name goes on the second line, escaped twice: the list reads it as HTML.
        self::assertStringContainsString('data-label-description="FF::ff_die"', $html);
        self::assertStringContainsString('data-label-description="' . htmlspecialchars(htmlspecialchars('GN::gn_<x>')) . '"', FormsAdvancedOptionsHtml::bfSel([$this->piece(7, 'GN', 'gn_<x>', 'Title')], 'p', 0));
        self::assertStringContainsString(
            'data-bf-description="Does &lt;b&gt;this&lt;/b&gt; &amp; &quot;that&quot;"',
            $html
        );
    }

    public function testMissingPieceUsesItsStoredLibraryReference(): void
    {
        self::assertSame(
            'FF::ff_InitLib',
            FormsAdvancedOptionsHtml::missingPieceLabel(
                (object) ['piece1code' => 'FF::ff_InitLib'],
                1,
                42
            )
        );
        self::assertSame(
            '42',
            FormsAdvancedOptionsHtml::missingPieceLabel((object) [], 1, 42)
        );
    }

    public function testTheElementListsAndBothScreensUseTheSameList(): void
    {
        $script = file_get_contents(self::ROOT . 'media/com_breezingformsng/js/admin/quickmode-app-properties.js');
        self::assertIsString($script);
        self::assertSame(3, substr_count($script, 'window.bfLibrarySelect.fill('));

        foreach (['Forms', 'Quickmode'] as $view) {
            $source = file_get_contents(self::ADMIN . 'src/View/' . $view . '/HtmlView.php');
            self::assertIsString($source);
            self::assertStringContainsString("useScript('com_breezingformsng.library-select')", $source, $view);
        }
    }

    public function testTheElementListsAreSortedByPackageThenName(): void
    {
        $model = file_get_contents(self::ADMIN . 'src/Model/QuickmodeModel.php');
        self::assertIsString($model);
        self::assertMatchesRegularExpression(
            '/function getElementScripts\(\).*?->order\(\[\$this->db->quoteName\(\'package\'\), \$this->db->quoteName\(\'name\'\)/s',
            $model
        );
    }

    public function testValidationListLeadsWithTheRequiredValueCheck(): void
    {
        $script = file_get_contents(self::ROOT . 'media/com_breezingformsng/js/admin/quickmode-app-properties.js');
        self::assertIsString($script);

        self::assertMatchesRegularExpression(
            '/const validationScriptPriority = \{\s*ff_valuenotempty:\s*0,/',
            $script
        );
        self::assertStringContainsString(
            'orderedValidationScripts(appScope.elementScripts.validation)',
            $script
        );
    }

    public function testTheOpenListIsNotCutOffByTheTabsOfTheEditor(): void
    {
        $css = file_get_contents(self::ROOT . 'media/com_breezingformsng/css/bfng-admin.css');
        self::assertIsString($css);
        self::assertMatchesRegularExpression(
            '/\.bf-library-select \.choices__list\[aria-expanded="true"\] \{\s*position: relative;/',
            $css
        );
    }

    public function testEveryDescriptionIsLabelledAsTheDescriptionOfTheChoice(): void
    {
        foreach (['advanced_element.php' => 2, 'validation_element.php' => 1] as $layout => $count) {
            $source = file_get_contents(self::ADMIN . 'layouts/quickmode/' . $layout);
            self::assertIsString($source);
            self::assertSame($count, substr_count($source, 'class="bf-library-description" data-label='), $layout);
        }

        $script = file_get_contents(self::ROOT . 'media/com_breezingformsng/js/admin/library-select.js');
        self::assertIsString($script);
        self::assertStringContainsString("Joomla.Text._('COM_BREEZINGFORMSNG_LIBRARY_DESCRIPTION')", $script);
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testTheSearchTextIsTranslated(string $tag): void
    {
        $strings = parse_ini_file(self::ADMIN . 'language/' . $tag . '/com_breezingformsng.ini');
        self::assertIsArray($strings);
        self::assertNotEmpty($strings['COM_BREEZINGFORMSNG_LIBRARY_SEARCH'] ?? '');
        self::assertNotEmpty($strings['COM_BREEZINGFORMSNG_LIBRARY_DESCRIPTION'] ?? '');
    }
}
