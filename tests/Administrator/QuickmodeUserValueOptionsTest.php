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

use PHPUnit\Framework\TestCase;

final class QuickmodeUserValueOptionsTest extends TestCase
{
    public function testCustomFieldOptionsUseTheTitleAsTheirVisibleLabel(): void
    {
        $method = $this->userValueOptionsMethod();

        self::assertStringContainsString("'key' => 'user.id', 'labelKey' => 'COM_BREEZINGFORMSNG_QM_USER_VALUE_ID'", $method);
        self::assertStringContainsString("'key' => 'user.email', 'labelKey' => 'COM_BREEZINGFORMSNG_QM_USER_VALUE_EMAIL'", $method);
        self::assertStringContainsString("'key' => 'user.username'", $method);
        self::assertStringContainsString("'key' => 'profile.dob'", $method);
        self::assertStringContainsString("'key' => 'field.' . \$name,", $method);
        self::assertStringContainsString("'label' => (string) (\$field->title ?: \$name)", $method);
        self::assertStringContainsString("'subGroup' => (string) (\$field->group_title ?? '')", $method);
        self::assertStringNotContainsString('Text::_(', $method);
        self::assertStringNotContainsString('Text::sprintf(', $method);
    }

    private function userValueOptionsMethod(): string
    {
        $source = file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/Model/QuickmodeModel.php'
        );
        self::assertIsString($source);

        $start = strpos($source, 'public function getUserValueOptions(): array');
        $end = strpos($source, 'private function guardCode', $start);
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($source, $start, $end - $start);
    }
}
