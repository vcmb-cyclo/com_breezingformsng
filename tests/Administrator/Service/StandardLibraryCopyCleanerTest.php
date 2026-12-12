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
use Vcmb\Component\BreezingformsNG\Administrator\Service\StandardLibraryCopyCleaner;

/** What the update replaces by the standard library, and what it leaves alone. */
final class StandardLibraryCopyCleanerTest extends TestCase
{
    public function testACopyInAnyPackageWithTheCodeOfTheLibraryItemIsReplaced(): void
    {
        $plan = StandardLibraryCopyCleaner::planCopies([
            self::item(1, 'FF', 'ff_resetForm', "a\nb"),
            self::item(2, 'Sample', 'ff_resetForm', "a\r\nb\r\n"),
            self::item(3, 'Mine', 'FF_RESETFORM', "a\nb"),
            self::item(4, '', 'ff_resetForm', 'a' . "\n" . 'b'),
        ]);

        self::assertSame([2 => 1, 3 => 1, 4 => 1], $plan['copies']);
        self::assertSame([], $plan['kept']);
    }

    public function testAnEditedOrSwitchedOffCopyStaysAndIsReported(): void
    {
        $plan = StandardLibraryCopyCleaner::planCopies([
            self::item(1, 'FF', 'ff_a', 'standard'),
            self::item(2, 'Sample', 'ff_a', 'edited by the administrator'),
            self::item(3, 'Sample', 'ff_a', 'standard', 0),
            self::item(4, 'Sample', 'ff_without_library', 'x'),
        ]);

        self::assertSame([], $plan['copies']);
        self::assertSame('Sample/ff_a: code differs from FF', $plan['kept'][2]);
        self::assertSame('Sample/ff_a: not active', $plan['kept'][3]);
        self::assertSame('Sample/ff_without_library: no active FF item of this name', $plan['kept'][4]);
    }

    public function testASwitchedOffLibraryItemIsNeverTheTarget(): void
    {
        $plan = StandardLibraryCopyCleaner::planCopies([
            self::item(1, 'FF', 'ff_a', 'standard', 0),
            self::item(2, 'Sample', 'ff_a', 'standard'),
        ]);

        self::assertSame([], $plan['copies']);
    }

    public function testThePackagesSearchedCanBeLimited(): void
    {
        $items = [
            self::item(1, 'FF', 'ff_a', 'x'),
            self::item(2, 'Sample', 'ff_a', 'x'),
            self::item(3, 'Mine', 'ff_a', 'x'),
        ];

        self::assertSame([2 => 1], StandardLibraryCopyCleaner::planCopies($items, ['Sample'])['copies']);
    }

    public function testFormsAndElementsAreRepointedAndOtherReferencesAreKept(): void
    {
        $columns = StandardLibraryCopyCleaner::REFERENCES['facileforms_elements'];
        $changes = StandardLibraryCopyCleaner::rowChanges(
            ['id' => 7, 'script1id' => 125, 'script2id' => 44, 'script3id' => 0],
            ['script' => [125 => 24], 'piece' => []],
            $columns
        );

        self::assertSame(['script1id' => ['old' => '125', 'new' => '24']], $changes);
    }

    public function testTheQuickModeStructureFollowsTheNewScriptIds(): void
    {
        $tree = ['properties' => ['type' => 'root'], 'children' => [
            ['properties' => ['type' => 'element', 'dbId' => 5, 'validationId' => 125, 'initId' => '0', 'actionId' => 0]],
        ]];
        $stored = base64_encode((string) json_encode($tree));
        $row = ['id' => 4, 'script1id' => 0, 'script2id' => 0, 'piece1id' => 0, 'piece2id' => 0, 'piece3id' => 0, 'piece4id' => 0, 'template_code' => $stored];
        $changes = StandardLibraryCopyCleaner::rowChanges($row, ['script' => [125 => 24], 'piece' => []], StandardLibraryCopyCleaner::REFERENCES['facileforms_forms']);

        self::assertSame(['template_code'], array_keys($changes));
        self::assertSame($stored, $changes['template_code']['old']);
        $children = json_decode((string) base64_decode($changes['template_code']['new']), true)['children'];
        self::assertSame(24, $children[0]['properties']['validationId']);
    }

    /** @return array<string, mixed> */
    private static function item(int $id, string $package, string $name, string $code, int $published = 1): array
    {
        return ['id' => $id, 'package' => $package, 'name' => $name, 'code' => $code, 'published' => $published];
    }
}
