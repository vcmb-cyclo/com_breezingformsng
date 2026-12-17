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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class QuickmodeOptionsEditorSyncTest extends TestCase
{
    public function testEditorValuesAreSynchronizedBeforeOptionsFieldsAreSubmitted(): void
    {
        // The save lives in its own module; the app announces the editor as ready.
        $source = file_get_contents(
            __DIR__ . '/../../media/com_breezingformsng/js/admin/quickmode-save.js'
        );
        $app = file_get_contents(
            __DIR__ . '/../../media/com_breezingformsng/js/admin/quickmode-app.js'
        );

        self::assertIsString($source);
        self::assertIsString($app);

        $syncCall = strpos($source, 'syncOptionsEditors(wrap);');
        $copyFields = strpos($source, "wrap.find(':input').serializeArray()");

        self::assertIsInt($syncCall);
        self::assertIsInt($copyFields);
        self::assertLessThan($copyFields, $syncCall);
        self::assertStringContainsString("wrap.find('textarea').each", $source);
        self::assertStringContainsString('var instance = editor.get(field.id);', $source);
        self::assertStringContainsString('instance = editor.get(field.name);', $source);
        self::assertStringContainsString('field.value = readEditorValue(instance, field);', $source);
        self::assertStringContainsString("window.dispatchEvent(new CustomEvent('bfqm:ready'));", $app);
    }
}
