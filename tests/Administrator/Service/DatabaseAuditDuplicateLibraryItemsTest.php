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
use Vcmb\Component\BreezingformsNG\Administrator\Service\DatabaseAuditService;

final class DatabaseAuditDuplicateLibraryItemsTest extends TestCase
{
    public function testNamesHeldByTwoPackagesAreReported(): void
    {
        $groups = DatabaseAuditService::groupDuplicateLibraryItems('script', [
            ['id' => 24, 'name' => 'ff_resetForm', 'package' => 'FF', 'published' => 1, 'code' => 'reset();'],
            ['id' => 125, 'name' => 'ff_resetForm', 'package' => 'Sample', 'published' => 1, 'code' => 'reset();'],
            ['id' => 46, 'name' => 'ff_validemail', 'package' => 'FF', 'published' => 1, 'code' => 'mail();'],
        ]);

        self::assertCount(1, $groups);
        self::assertSame('script', $groups[0]['kind']);
        self::assertSame('ff_resetForm', $groups[0]['name']);
        self::assertTrue($groups[0]['identical']);
        self::assertSame([24, 125], array_column($groups[0]['items'], 'id'));
        self::assertSame(['FF', 'Sample'], array_column($groups[0]['items'], 'package'));
        self::assertArrayNotHasKey('code_hash', $groups[0]['items'][0]);
    }

    public function testDifferentCodeIsNotIdentical(): void
    {
        $groups = DatabaseAuditService::groupDuplicateLibraryItems('piece', [
            ['id' => 1, 'name' => 'gn_initlib', 'package' => '', 'published' => 1, 'code' => 'a'],
            ['id' => 2, 'name' => 'gn_initlib', 'package' => '', 'published' => 0, 'code' => 'b'],
        ]);

        self::assertCount(1, $groups);
        self::assertFalse($groups[0]['identical']);
        self::assertSame('piece', $groups[0]['kind']);
    }

    public function testNamesAreComparedWithoutCaseOrSurroundingSpaces(): void
    {
        $groups = DatabaseAuditService::groupDuplicateLibraryItems('script', [
            ['id' => 1, 'name' => 'FF_Check', 'package' => 'A', 'published' => 1, 'code' => "x\n"],
            ['id' => 2, 'name' => ' ff_check ', 'package' => 'B', 'published' => 1, 'code' => 'x'],
        ]);

        self::assertCount(1, $groups);
        self::assertTrue($groups[0]['identical']);
    }

    public function testUniqueAndUnnamedItemsAreIgnored(): void
    {
        self::assertSame([], DatabaseAuditService::groupDuplicateLibraryItems('script', [
            ['id' => 1, 'name' => 'a', 'package' => '', 'published' => 1, 'code' => ''],
            ['id' => 2, 'name' => '', 'package' => '', 'published' => 1, 'code' => ''],
            ['id' => 3, 'name' => '  ', 'package' => '', 'published' => 1, 'code' => ''],
        ]));
    }
}
