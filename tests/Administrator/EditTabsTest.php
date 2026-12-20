<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EditTabsTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../administrator/components/com_breezingformsng';

    /** @return array<string, array{string}> */
    public static function screens(): array
    {
        return ['piece' => ['piece'], 'script' => ['script']];
    }

    #[DataProvider('screens')]
    public function testEditScreenHasTheFourTabs(string $screen): void
    {
        $template = (string) file_get_contents(self::ADMIN . '/tmpl/' . $screen . '/edit.php');

        self::assertMatchesRegularExpression('/bf-tab-details.*bf-tab-description.*bf-tab-code.*bf-tab-tests/s', $template);
        self::assertStringContainsString("'active' => \$saved ? 'bf-tab-code' : 'bf-tab-details'", $template);
        self::assertStringContainsString("renderField('description', null, null, ['hiddenLabel' => true])", $template);
        self::assertStringContainsString("renderField('code', null, null, ['hiddenLabel' => true])", $template);
    }

    public function testTabsLabelIsTranslatedInEveryLanguage(): void
    {
        $files = glob(self::ADMIN . '/language/*/com_breezingformsng.ini') ?: [];

        self::assertCount(8, $files);

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);

            self::assertMatchesRegularExpression('/^COM_BREEZINGFORMSNG_TESTS=".+"$/m', $content, $file);
        }
    }
}
