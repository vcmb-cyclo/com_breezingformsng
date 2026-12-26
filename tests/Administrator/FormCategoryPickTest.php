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
use Vcmb\Component\BreezingformsNG\Administrator\Service\Categories\FormCategory;

/** The default category of a new item must be one the site can open. */
final class FormCategoryPickTest extends TestCase
{
    public function testTheRequestedCategoryIsKept(): void
    {
        self::assertSame(7, FormCategory::pick(7, [
            ['id' => '2', 'alias' => 'uncategorised', 'published' => '1'],
            ['id' => '7', 'alias' => 'hidden', 'published' => '0'],
        ]));
    }

    public function testThePublishedUncategorisedIsTheDefault(): void
    {
        self::assertSame(2, FormCategory::pick(0, [
            ['id' => '5', 'alias' => 'contact', 'published' => '1'],
            ['id' => '2', 'alias' => 'uncategorised', 'published' => '1'],
        ]));
    }

    public function testAnUnpublishedUncategorisedGivesWayToAPublishedCategory(): void
    {
        self::assertSame(5, FormCategory::pick(0, [
            ['id' => '2', 'alias' => 'uncategorised', 'published' => '-2'],
            ['id' => '5', 'alias' => 'contact', 'published' => '1'],
            ['id' => '6', 'alias' => 'events', 'published' => '1'],
        ]));
    }

    public function testAMissingRequestedCategoryFallsBackToTheDefault(): void
    {
        self::assertSame(2, FormCategory::pick(99, [
            ['id' => '2', 'alias' => 'uncategorised', 'published' => '1'],
        ]));
    }

    public function testNoPublishedCategoryGivesNone(): void
    {
        self::assertSame(0, FormCategory::pick(0, [
            ['id' => '2', 'alias' => 'uncategorised', 'published' => '0'],
        ]));
        self::assertSame(0, FormCategory::pick(0, []));
    }
}
