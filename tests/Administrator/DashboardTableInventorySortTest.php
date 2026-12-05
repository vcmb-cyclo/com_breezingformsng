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

final class DashboardTableInventorySortTest extends TestCase
{
    public function testInventoryHeadersUseTheClientSideSortControls(): void
    {
        $template = file_get_contents(__DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/statistics.php');
        $script = file_get_contents(__DIR__ . '/../../media/com_breezingformsng/js/admin/dashboard.js');

        self::assertIsString($template);
        self::assertIsString($script);
        self::assertStringContainsString('data-bf-sortable-table', $template);
        self::assertStringContainsString('data-bf-table-sort="number"', $template);
        self::assertStringContainsString('data-bf-sort-value', $template);
        self::assertStringContainsString('initialiseTableInventorySorting', $script);
        self::assertStringContainsString('aria-sort', $script);
    }
}
