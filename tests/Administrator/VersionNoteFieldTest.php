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

final class VersionNoteFieldTest extends TestCase
{
    private const BASE = __DIR__ . '/../../administrator/components/com_breezingformsng';

    /** Joomla's Versionable behaviour stores jform[version_note] with the version a save creates. */
    public function testScriptsAndPiecesTakeANoteForTheVersionTheirSaveCreates(): void
    {
        foreach (['script', 'piece'] as $name) {
            $xml = simplexml_load_file(self::BASE . '/forms/' . $name . '.xml');
            self::assertNotFalse($xml);

            $field = $xml->xpath('//field[@name="version_note"]');
            self::assertIsArray($field);
            self::assertCount(1, $field, $name . ' form');
            self::assertSame('text', (string) $field[0]['type']);
            self::assertSame('255', (string) $field[0]['maxlength']);
            self::assertSame('JGLOBAL_FIELD_VERSION_NOTE_LABEL', (string) $field[0]['label']);
        }
    }

    public function testTheFormOptionsPostTheNoteAndTheNextSaveStartsWithoutOne(): void
    {
        $layout = file_get_contents(self::BASE . '/layouts/forms/advanced_options.php');
        $controller = file_get_contents(self::BASE . '/src/Controller/FormsController.php');
        $script = file_get_contents(__DIR__ . '/../../media/com_breezingformsng/js/admin/quickmode-save.js');

        self::assertIsString($layout);
        self::assertIsString($controller);
        self::assertIsString($script);
        self::assertStringContainsString('id="jf_version_note" name="version_note" maxlength="255"', $layout);
        // The note opens the "General" tab, on a whole line.
        self::assertLessThan(strpos($layout, 'id="jf_package"'), strpos($layout, 'id="jf_version_note"'));
        self::assertStringContainsString('row mb-3 bfng-wide-row', $layout);
        self::assertStringContainsString("post->getString('version_note', '')", $controller);
        self::assertStringContainsString('->record($id, mb_substr($versionNote, 0, 255))', $controller);
        self::assertStringContainsString("JQuery('#jf_version_note').val('');", $script);
    }

    /**
     * The QuickMode properties hold the title, the name and the description; the Options tab of the editor keeps them
     * only as hidden copies filled at save time, while the standalone options screen still shows them.
     */
    public function testTheEditorShowsTheTitleNameAndDescriptionOnlyOnce(): void
    {
        $layout = file_get_contents(self::BASE . '/layouts/forms/advanced_options.php');

        self::assertIsString($layout);

        foreach (['title' => 'jf_title', 'name' => 'jf_name', 'description' => 'jf_description'] as $name => $id) {
            self::assertStringContainsString('<input type="hidden" id="' . $id . '" name="' . $name . '"', $layout);
        }

        self::assertStringContainsString('<?php if (!empty($quickMode)) :', $layout);
        // Three parts are for the standalone screen only: the description, the number of pages and the order.
        self::assertSame(3, substr_count($layout, '<?php if (empty($quickMode)) : ?>'));
        self::assertStringContainsString('<label class="col-sm-3 col-form-label" for="jf_description"', $layout);
        self::assertStringContainsString('<input type="hidden" id="jf_ordering" name="ordering"', $layout);
    }
}
