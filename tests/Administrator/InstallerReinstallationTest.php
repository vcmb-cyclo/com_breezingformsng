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

final class InstallerReinstallationTest extends TestCase
{
    public function testInstallerUsesAuditCollationWithoutChangingTheTableConversionPreference(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');
        $start = strpos($source, '    private function detectUtf8mb4Support(): void');
        $end = strpos($source, '    private function announceUtf8mb4Capability()', $start);
        $method = substr($source, $start, $end - $start);
        $installer = eval('return new class { public $db; public $utf8mb4Supported = false;'
            . ' public $utf8mb4SupportChecked = false; public $utf8mb4Collation = "utf8mb4_general_ci";'
            . ' public $auditTextCollation = "utf8mb4_unicode_ci";'
            . ' public static $database; public static function getDatabase() { return self::$database; }'
            . str_replace('private function detectUtf8mb4Support', 'public function detectUtf8mb4Support', $method)
            . ' };');
        $db = new class {
            public array $collations = [];
            public function setQuery(string $query): void
            {
            }
            public function loadAssoc(): array
            {
                return ['Charset' => 'utf8mb4'];
            }
            public function loadAssocList(): array
            {
                return array_map(static fn (string $name): array => ['Collation' => $name], $this->collations);
            }
        };
        $installer::$database = $db;

        foreach (
            [
                [['utf8mb4_unicode_ci', 'utf8mb4_unicode_520_ci', 'utf8mb4_0900_ai_ci'], 'utf8mb4_0900_ai_ci'],
                [['utf8mb4_unicode_ci', 'utf8mb4_unicode_520_ci'], 'utf8mb4_unicode_520_ci'],
                [['utf8mb4_unicode_ci'], 'utf8mb4_unicode_ci'],
            ] as [$available, $expected]
        ) {
            $db->collations = $available;
            $installer->utf8mb4SupportChecked = false;
            $installer->detectUtf8mb4Support();
            self::assertSame($expected, $installer->auditTextCollation);
            self::assertSame('utf8mb4_unicode_ci', $installer->utf8mb4Collation);
        }
    }

    public function testColumnComparisonDetectsOnlyActualDefinitionChanges(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');
        $start = strpos($source, '    private static function columnDefinitionMatches(');
        $end = strpos($source, '    private function migrateQuickmodeIconPaths()', $start);
        $method = substr($source, $start, $end - $start);
        $comparison = eval('return new class { '
            . str_replace('private static function', 'public static function', $method) . ' };');

        $date = (object) ['Type' => 'datetime', 'Null' => 'YES', 'Default' => null, 'Collation' => null];
        self::assertTrue($comparison::columnDefinitionMatches($date, 'datetime', true, null));
        $date->Null = 'NO';
        self::assertFalse($comparison::columnDefinitionMatches($date, 'datetime', true, null));

        $audit = (object) [
            'Type' => 'varchar(255)', 'Null' => 'NO', 'Default' => '', 'Collation' => 'utf8mb4_unicode_ci',
        ];
        self::assertTrue($comparison::columnDefinitionMatches($audit, 'varchar(255)', false, '', 'utf8mb4_unicode_ci'));
        self::assertFalse($comparison::columnDefinitionMatches($audit, 'varchar(255)', false, '', 'utf8mb4_bin'));
        $audit->Default = null;
        self::assertFalse($comparison::columnDefinitionMatches($audit, 'varchar(255)', false, ''));

        $ip = (object) ['Type' => 'varchar(45)', 'Null' => 'NO', 'Default' => '', 'Collation' => 'utf8mb4_unicode_ci'];
        self::assertTrue($comparison::columnDefinitionMatches($ip, 'varchar(45)', false, ''));
        $ip->Type = 'varchar(255)';
        self::assertFalse($comparison::columnDefinitionMatches($ip, 'varchar(45)', false, ''));
    }

    public function testPluginActivationRestoresExistingStatesAndEnablesNewPlugins(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');
        $start = strpos($source, '        foreach ($this->getPlugins() as $folder => $plugins)');
        $end = strpos($source, "\n    private function removeOldUpdateSite()", $start);
        // Execute the activation block with a query recorder instead of Joomla.
        $block = substr($source, $start, $end - $start);
        $block = substr($block, 0, strrpos($block, '}'));
        $runner = eval('return new class { public array $logs = [];'
            . 'public function getPlugins() { return ["system" => ["bfcompat"], "content" => ["breezingformsng"]]; }'
            . 'public function log($message) { $this->logs[] = $message; }'
            . 'public function run($standardDb, $existingPlugins) { ' . $block . ' } };');
        $db = new class {
            public array $states = [];
            public string $state;
            public function createQuery(): self
            {
                return $this;
            }
            public function update($table): self
            {
                return $this;
            }
            public function set($value): self
            {
                $this->state = $value;
                return $this;
            }
            public function where($value): self
            {
                return $this;
            }
            public function quote($value): string
            {
                return "'" . $value . "'";
            }
            public function setQuery($query): self
            {
                return $this;
            }
            public function execute(): void
            {
                $this->states[] = $this->state;
            }
        };

        $runner->run($db, ['system' => ['bfcompat' => 0], 'content' => ['breezingformsng' => 1]]);
        self::assertSame(['enabled = 0', 'enabled = 1'], $db->states);
        self::assertSame([], $runner->logs);
        $db->states = [];
        $runner->run($db, []);
        self::assertSame(['enabled = 1', 'enabled = 1'], $db->states);
        self::assertCount(2, $runner->logs);
    }
}
