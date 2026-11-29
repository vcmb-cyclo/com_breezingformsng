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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\DatabaseAuditService;

final class DatabaseAuditExpectedColumnsTest extends TestCase
{
    public function testInstallSchemaYieldsColumnsForEveryAuditedTable(): void
    {
        $root = __DIR__ . '/../../../administrator/components/com_breezingformsng';
        $sql = file_get_contents($root . '/sql/install.mysql.utf8.sql');
        self::assertIsString($sql);

        $expected = DatabaseAuditService::parseExpectedColumns($sql);

        self::assertCount(20, $expected);
        self::assertSame(
            ['id', 'source_version', 'target_version', 'install_type', 'status'],
            $expected['facileforms_migration_context']
        );
        self::assertSame(
            ['migration_id', 'version', 'description', 'status', 'started_at', 'finished_at', 'error_class'],
            $expected['facileforms_migrations']
        );
        self::assertSame(['operation', 'created'], $expected['facileforms_transfer_operations']);
        self::assertContains('connector_id', $expected['facileforms_integration_actions']);
        self::assertContains('event_id', $expected['facileforms_integration_events']);
        self::assertContains('action_id', $expected['facileforms_integration_executions']);
        self::assertSame(['id', 'value'], $expected['facileforms_config']);
        self::assertContains('debug_mode', $expected['facileforms_forms']);
        self::assertContains('modified', $expected['facileforms_forms']);
        self::assertContains('modified_user_id', $expected['facileforms_records']);
        self::assertContains('unit_tests', $expected['facileforms_scripts']);
        self::assertContains('unit_tests', $expected['facileforms_pieces']);

        foreach ($expected as $table => $columns) {
            self::assertNotSame([], $columns, $table);
            self::assertNotContains('PRIMARY', $columns, $table);
            self::assertNotContains('KEY', $columns, $table);
        }
    }

    public function testIndexDefinitionsAreNotReportedAsColumns(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS `#__demo` (\n"
            . "  `id` int(11) NOT NULL,\n"
            . "  `name` varchar(30) NOT NULL DEFAULT '',\n"
            . "  PRIMARY KEY (`id`),\n"
            . "  KEY `name` (`name`)\n"
            . ") ENGINE=InnoDB;";

        self::assertSame(['demo' => ['id', 'name']], DatabaseAuditService::parseExpectedColumns($sql));
    }
}
