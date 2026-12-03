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

namespace Vcmb\Component\BreezingformsNG\Tests\Scripts;

use PHPUnit\Framework\TestCase;

use function Vcmb\BreezingformsNG\Maintenance\planCopies;
use function Vcmb\BreezingformsNG\Maintenance\planMoves;
use function Vcmb\BreezingformsNG\Maintenance\rowChanges;

/** What the clean up of the library copies deletes, repoints, moves and leaves alone. */
final class CleanupLibraryCopiesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        \defined('_JEXEC') || \define('_JEXEC', 1);
        require_once __DIR__ . '/../../scripts/cleanup-library-copies.php';
    }

    public function testOnlyActiveCopiesWithTheCodeOfAnActiveStandardItemAreDeleted(): void
    {
        $plan = planCopies([
            self::item(1, 'FF', 'ff_a', "a\nb"),
            self::item(2, 'Sample', 'ff_a', "a\r\nb\r\n"),
            self::item(3, 'QuickModeForms', 'ff_a', 'changed'),
            self::item(4, 'BFNG Samples', 'ff_own', 'x'),
            self::item(5, 'Sample', 'ff_a', "a\nb", 0),
            self::item(6, 'Mine', 'ff_a', "a\nb"),
            self::item(7, 'FF', 'ff_off', 'y', -2),
            self::item(8, 'Sample', 'ff_off', 'y'),
        ], ['QuickModeForms', 'Sample', 'BFNG Samples']);

        self::assertSame([2 => 1], $plan['copies']);
        self::assertSame([3, 4, 5, 8], array_keys($plan['kept']));
    }

    public function testEveryReferenceToACopyIsPointedToTheStandardItem(): void
    {
        $tree = ['properties' => ['type' => 'form'], 'children' => [
            ['properties' => ['type' => 'element', 'validationId' => 2, 'actionId' => '2', 'initId' => 9]],
        ]];
        $changes = rowChanges(
            ['id' => 1, 'script1id' => '2', 'script2id' => '9', 'piece1id' => '2', 'template_code' => base64_encode((string) json_encode($tree))],
            ['script' => [2 => 1], 'piece' => []],
            ['script' => ['script1id', 'script2id'], 'piece' => ['piece1id']]
        );

        self::assertSame(['script1id', 'template_code'], array_keys($changes));
        self::assertSame(['old' => '2', 'new' => '1'], $changes['script1id']);
        $new = json_decode((string) base64_decode($changes['template_code']['new']), true);
        self::assertSame([1, 1, 9], array_values(array_intersect_key($new['children'][0]['properties'], ['validationId' => 1, 'actionId' => 1, 'initId' => 1])));
    }

    public function testSamplesAndTheFormerSamplePackageMoveToSample(): void
    {
        $plan = planMoves([
            'facileforms_forms' => [
                self::item(1, 'QuickModeForms', 'Sample_Contact'),
                self::item(2, 'QuickModeForms', 'mine'),
                self::item(3, 'BFNG Samples', 'anything'),
                self::item(4, 'Sample', 'Sample_Quote'),
                self::item(5, 'QuickModeForms', 'Sample_Quote'),
            ],
            'facileforms_scripts' => [
                self::item(10, 'BFNG Samples', 'ff_copy'),
                self::item(11, 'BFNG Samples', 'ff_own'),
                self::item(12, 'QuickModeForms', 'Sample_Contact'),
            ],
        ], ['facileforms_scripts' => [10 => 1]], ['Sample_Contact', 'Sample_Quote']);

        self::assertSame([1 => 'QuickModeForms', 3 => 'BFNG Samples'], $plan['moves']['facileforms_forms']);
        self::assertSame([11 => 'BFNG Samples'], $plan['moves']['facileforms_scripts']);
        self::assertCount(1, $plan['kept']);
        self::assertStringContainsString('#5', $plan['kept'][0]);
    }

    /** @return array<string, mixed> */
    private static function item(int $id, string $package, string $name, string $code = '', int $published = 1): array
    {
        return ['id' => $id, 'package' => $package, 'name' => $name, 'code' => $code, 'published' => $published];
    }
}
