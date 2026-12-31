<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Help button of the screens that had none.
 */
final class HelpButtonTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../administrator/components/com_breezingformsng/';

    /** Section of the help, and the files that put its button on a toolbar. */
    private const SCREENS = [
        'forms' => ['src/View/Forms/HtmlView.php'],
        'editor' => ['src/Helper/QuickmodeHtml.php'],
        'record' => ['src/View/Record/HtmlView.php'],
        'menus' => ['src/View/Menus/HtmlView.php'],
        'menu' => ['src/View/Menu/HtmlView.php'],
        'packages' => ['src/View/Packages/HtmlView.php'],
        'dashboard' => ['src/View/Dashboard/HtmlView.php'],
        'recordsimport' => ['src/View/Recordsimport/HtmlView.php'],
        'recordstransfer' => ['src/View/Recordstransfer/HtmlView.php'],
        'script' => ['src/View/Script/HtmlView.php'],
        'piece' => ['src/View/Piece/HtmlView.php'],
        'rule' => ['src/View/Integrator/HtmlView.php'],
    ];

    private function read(string $path): string
    {
        $source = file_get_contents(self::ADMIN . $path);
        self::assertIsString($source);

        return $source;
    }

    public function testEachScreenHasItsButtonAndTheHelpViewKnowsItsSection(): void
    {
        $template = $this->read('tmpl/help/default.php');

        foreach (self::SCREENS as $section => $files) {
            self::assertMatchesRegularExpression("/'" . $section . "'\\s+=> '" . strtoupper($section) . "',/", $template);

            foreach ($files as $file) {
                self::assertMatchesRegularExpression(
                    "/HelpButton::add\\([^;]*'" . $section . "'\\s*\\)/s",
                    $this->read($file),
                    $file . ' ' . $section
                );
            }
        }

        // The script and piece screens build three toolbars: edit, test and the read-only view.
        foreach (['Script' => 'script', 'Piece' => 'piece'] as $view => $section) {
            self::assertSame(
                3,
                substr_count($this->read('src/View/' . $view . '/HtmlView.php'), "HelpButton::add(\$toolbar, '" . $section . "')")
            );
        }
    }

    public function testThePagesOfTheItemsAreInThePageAndThePublicationOnTheLeft(): void
    {
        foreach (['script', 'piece'] as $item) {
            $edit = $this->read('tmpl/' . $item . '/edit.php');
            self::assertMatchesRegularExpression('/js-bf-form-state.*\$this->itemPagination;/s', $edit, $item);
            self::assertStringNotContainsString('gap-2 ms-auto', $edit, $item);
            self::assertStringContainsString('echo $this->itemPagination;', $this->read('tmpl/' . $item . '/test.php'));
        }

        self::assertStringContainsString('$this->itemPagination;', $this->read('tmpl/integrator/edit.php'));
        // The toolbar keeps its end for the Help button.
        self::assertStringNotContainsString(
            "customButton('item-pagination')",
            $this->read('src/View/BreezingformsNG/HtmlView.php')
        );
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testEveryHelpIsComplete(string $tag): void
    {
        $strings = parse_ini_file(self::ADMIN . 'language/' . $tag . '/com_breezingformsng.ini');
        self::assertIsArray($strings);

        foreach (array_keys(self::SCREENS) as $section) {
            $parts = ['TITLE', 'INTRO', 'POINT_1', 'POINT_2', 'POINT_3', 'POINT_4', 'POINT_5'];

            // The package screens have three points: the rest is in the help of the Dashboard.
            if ($section === 'packages') {
                $parts = array_slice($parts, 0, -2);
            }

            // The editor help has one tab per part of the editor, each with a purpose and steps.
            if ($section === 'editor') {
                $parts = ['TITLE', 'HOW', 'TAB_OVERVIEW', 'TAB_TREE', 'TAB_ELEMENTS', 'TAB_PREVIEW', 'TAB_TIPS', 'ELEMENTS_PURPOSE'];

                foreach (
                    ['OVERVIEW', 'TREE', 'PROPERTIES', 'AVAILABILITY', 'ADVANCED', 'OPTIONS', 'PREVIEW', 'DEBUG', 'TIPS'] as $tab
                ) {
                    $parts[] = $tab . '_PURPOSE';
                    $parts[] = $tab . '_STEP_1';
                }
            }

            foreach ($parts as $part) {
                $key = 'COM_BREEZINGFORMSNG_HELP_' . strtoupper($section) . '_' . $part;
                self::assertNotEmpty($strings[$key] ?? '', $key);
                // A label quoted from the screen has been replaced by its text.
                self::assertDoesNotMatchRegularExpression('/\{[A-Z_]+\}/', $strings[$key], $key);
            }
        }
    }
}
