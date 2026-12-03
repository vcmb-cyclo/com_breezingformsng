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

/*
 * Maintenance of one site, run by its administrator: the copies of standard
 * library scripts and pieces that earlier imports of the sample forms made.
 * The forms using a copy are pointed to the item of the FF package, then the
 * copy is deleted. Only an active copy whose code is the one of an active FF item
 * of the same name is deleted. The sample forms left under QuickModeForms, and all
 * that is under "BFNG Samples", are moved to the Sample package, unless an item of
 * the same name is already there.
 *
 *   php cleanup-library-copies.php --root=/var/www/html                      report only, nothing written
 *   php cleanup-library-copies.php --root=... --apply --backup=file.json     clean up
 *   php cleanup-library-copies.php --root=... --restore=file.json            put back what a clean up changed
 *
 * --packages="A,B" replaces the packages searched. The older versions of a form,
 * kept in the Joomla history, are not rewritten: restore the clean up before
 * restoring a version older than it.
 */

declare(strict_types=1);

namespace Vcmb\BreezingformsNG\Maintenance;

use Vcmb\Component\BreezingformsNG\Administrator\Service\PackageTemplateCode;
use Vcmb\Component\BreezingformsNG\Administrator\Service\SampleFormService;

const COPY_PACKAGES = ['QuickModeForms', 'Sample', 'BFNG Samples'];
const SAMPLE_PACKAGE = 'Sample';
/** The former package of the samples, moved whole. */
const RENAMED_PACKAGE = 'BFNG Samples';
/** The former package of the samples which also holds other forms: only the samples leave it. */
const SHARED_PACKAGE = 'QuickModeForms';
const PACKAGED = ['facileforms_forms', 'facileforms_scripts', 'facileforms_pieces', 'facileforms_compmenus'];
const LIBRARIES = ['script' => 'facileforms_scripts', 'piece' => 'facileforms_pieces'];
const REFERENCES = [
    'facileforms_forms' => ['script' => ['script1id', 'script2id'], 'piece' => ['piece1id', 'piece2id', 'piece3id', 'piece4id']],
    'facileforms_elements' => ['script' => ['script1id', 'script2id', 'script3id'], 'piece' => []],
];

/**
 * @param list<array<string, mixed>> $items    Every script, or every piece, of the site.
 * @param list<string>               $packages Packages searched for copies.
 * @return array{copies: array<int, int>, kept: array<int, string>} FF id by id of copy, and why the others stay.
 */
function planCopies(array $items, array $packages): array
{
    $code = static fn (array $item): string => trim(str_replace("\r\n", "\n", (string) $item['code']));
    $library = [];
    foreach ($items as $item) {
        if ($item['package'] === 'FF' && (int) $item['published'] === 1) {
            $library[mb_strtolower((string) $item['name'])][] = $item;
        }
    }
    $plan = ['copies' => [], 'kept' => []];
    foreach ($items as $item) {
        if ($item['package'] === 'FF' || !in_array($item['package'], $packages, true)) {
            continue;
        }
        $label = $item['package'] . '/' . $item['name'];
        $originals = $library[mb_strtolower((string) $item['name'])] ?? [];
        if ((int) $item['published'] !== 1) {
            $plan['kept'][(int) $item['id']] = $label . ': not active';
        } elseif ($originals === []) {
            $plan['kept'][(int) $item['id']] = $label . ': no active FF item of this name';
        } else {
            foreach ($originals as $original) {
                if ($code($original) === $code($item)) {
                    $plan['copies'][(int) $item['id']] = (int) $original['id'];
                    continue 2;
                }
            }
            $plan['kept'][(int) $item['id']] = $label . ': code differs from FF';
        }
    }

    return $plan;
}

/**
 * The items which go to the Sample package.
 *
 * @param array<string, list<array<string, mixed>>> $tables      Rows with their id, package and name, by table.
 * @param array<string, array<int, mixed>>          $deleted     Ids of the copies which are deleted, by table.
 * @param list<string>                              $sampleNames Names of the shipped sample forms.
 * @return array{moves: array<string, array<int, string>>, kept: list<string>} Former package by id, and why others stay.
 */
function planMoves(array $tables, array $deleted, array $sampleNames): array
{
    $plan = ['moves' => [], 'kept' => []];
    foreach ($tables as $table => $items) {
        // Menus are not found by their name: they all follow.
        $named = $table !== 'facileforms_compmenus';
        $taken = [];
        foreach ($items as $item) {
            if ($item['package'] === SAMPLE_PACKAGE && !isset($deleted[$table][(int) $item['id']])) {
                $taken[mb_strtolower((string) $item['name'])] = true;
            }
        }
        foreach ($items as $item) {
            $moved = $item['package'] === RENAMED_PACKAGE || ($item['package'] === SHARED_PACKAGE
                && $table === 'facileforms_forms' && in_array($item['name'], $sampleNames, true));
            if (!$moved || isset($deleted[$table][(int) $item['id']])) {
                continue;
            }
            $name = mb_strtolower((string) $item['name']);
            if ($named && isset($taken[$name])) {
                $plan['kept'][] = "{$item['package']}/{$item['name']} ({$table} #{$item['id']}): the name is taken in " . SAMPLE_PACKAGE;
                continue;
            }
            $taken[$name] = true;
            $plan['moves'][$table][(int) $item['id']] = (string) $item['package'];
        }
    }

    return $plan;
}

/**
 * The columns of one form or element row which point to a copy.
 *
 * @param array<string, mixed>               $row
 * @param array<string, array<int, int>>     $copies FF id by id of copy, by kind.
 * @param array<string, list<string>>        $columns Reference columns, by kind.
 * @return array<string, array{old: string, new: string}>
 */
function rowChanges(array $row, array $copies, array $columns): array
{
    $changes = [];
    foreach ($columns as $kind => $names) {
        foreach ($names as $column) {
            $id = (int) ($row[$column] ?? 0);
            if (isset($copies[$kind][$id])) {
                $changes[$column] = ['old' => (string) $row[$column], 'new' => (string) $copies[$kind][$id]];
            }
        }
    }
    // The QuickMode structure repeats the script ids, and writes them back at each save.
    if (isset($row['template_code']) && ($copies['script'] ?? []) !== []) {
        $code = PackageTemplateCode::remapIds((string) $row['template_code'], [], $copies['script']);
        if ($code !== (string) $row['template_code']) {
            $changes['template_code'] = ['old' => (string) $row['template_code'], 'new' => $code];
        }
    }

    return $changes;
}

/** @return list<array<string, mixed>> */
function rows(\mysqli $db, string $sql): array
{
    return $db->query($sql)->fetch_all(MYSQLI_ASSOC);
}

/** @param list<mixed> $values */
function execute(\mysqli $db, string $sql, array $values): int
{
    $statement = $db->prepare($sql);
    $statement->execute($values);

    return $statement->affected_rows;
}

/** @param list<string> $packages */
function collect(\mysqli $db, string $prefix, array $packages): array
{
    $copies = [];
    $deleted = [];
    $deletedIds = [];
    $kept = [];
    foreach (LIBRARIES as $kind => $table) {
        $items = rows($db, "SELECT * FROM `{$prefix}{$table}` ORDER BY id");
        $plan = planCopies($items, $packages);
        $copies[$kind] = $plan['copies'];
        $deletedIds[$table] = $plan['copies'];
        $kept = array_merge($kept, array_values($plan['kept']));
        $deleted[$table] = array_values(array_filter($items, static fn (array $item): bool => isset($plan['copies'][(int) $item['id']])));
    }
    $changes = [];
    foreach (REFERENCES as $table => $columns) {
        $select = array_merge(['id'], $columns['script'], $columns['piece'], $table === 'facileforms_forms' ? ['template_code'] : []);
        foreach (rows($db, 'SELECT ' . implode(', ', $select) . " FROM `{$prefix}{$table}` ORDER BY id") as $row) {
            $rowChanges = rowChanges($row, $copies, $columns);
            if ($rowChanges !== []) {
                $changes[$table][(int) $row['id']] = $rowChanges;
            }
        }
    }

    $tables = [];
    foreach (PACKAGED as $table) {
        $tables[$table] = rows($db, "SELECT id, package, name FROM `{$prefix}{$table}` ORDER BY id");
    }
    $moves = planMoves($tables, $deletedIds, array_column(SampleFormService::SAMPLES, 'name'));
    $kept = array_merge($kept, $moves['kept']);
    foreach ($moves['moves'] as $table => $byId) {
        foreach ($byId as $id => $former) {
            $changes[$table][$id]['package'] = ['old' => $former, 'new' => SAMPLE_PACKAGE];
        }
    }

    // The description of the former package goes with it once nothing is left there.
    $created = null;
    $left = 0;
    foreach ($tables as $table => $items) {
        foreach ($items as $item) {
            $left += (int) ($item['package'] === RENAMED_PACKAGE
                && !isset($deletedIds[$table][(int) $item['id']]) && !isset($moves['moves'][$table][(int) $item['id']]));
        }
    }
    $profiles = array_column(rows($db, "SELECT * FROM `{$prefix}facileforms_packages`"), null, 'id');
    if ($left === 0 && isset($profiles[RENAMED_PACKAGE])) {
        $deleted['facileforms_packages'] = [$profiles[RENAMED_PACKAGE]];
        if (!isset($profiles[SAMPLE_PACKAGE])) {
            $created = array_merge($profiles[RENAMED_PACKAGE], ['id' => SAMPLE_PACKAGE]);
        }
    }

    return ['deleted' => $deleted, 'changes' => $changes, 'created' => $created, 'kept' => $kept, 'copies' => $copies];
}

function report(array $work): void
{
    foreach (LIBRARIES as $kind => $table) {
        echo count($work['deleted'][$table]), " copies to delete in {$table}\n";
        foreach ($work['deleted'][$table] as $item) {
            echo "  #{$item['id']} {$item['package']}/{$item['name']} -> FF #{$work['copies'][$kind][(int) $item['id']]}\n";
        }
    }
    foreach ($work['changes'] as $table => $byId) {
        $pointed = array_keys(array_filter($byId, static fn (array $columns): bool => array_diff_key($columns, ['package' => 1]) !== []));
        $moved = array_keys(array_filter($byId, static fn (array $columns): bool => isset($columns['package'])));
        if ($pointed !== []) {
            echo count($pointed), " rows of {$table} to point to FF: ", implode(', ', $pointed), "\n";
        }
        if ($moved !== []) {
            echo count($moved), " rows of {$table} to move to ", SAMPLE_PACKAGE, ': ', implode(', ', $moved), "\n";
        }
    }
    if (isset($work['deleted']['facileforms_packages'])) {
        echo 'the description of the package ', RENAMED_PACKAGE, " is removed", $work['created'] === null ? '' : ' and given to ' . SAMPLE_PACKAGE, "\n";
    }
    foreach ($work['kept'] as $reason) {
        echo "kept: {$reason}\n";
    }
}

/** @param list<string> $packages */
function apply(\mysqli $db, string $prefix, array $packages, string $backup): void
{
    $db->begin_transaction();
    try {
        $work = collect($db, $prefix, $packages);
        report($work);
        if ($work['changes'] === [] && array_sum(array_map('count', $work['deleted'])) === 0) {
            $db->rollback();
            echo "Nothing to clean up.\n";
            return;
        }
        $saved = ['prefix' => $prefix, 'deleted' => $work['deleted'], 'changes' => $work['changes'], 'created' => $work['created']];
        $json = json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        // Never over an earlier backup, and on disk before anything is changed.
        $file = fopen($backup, 'x');
        if ($file === false || fwrite($file, $json) !== strlen($json) || !fclose($file)) {
            throw new \RuntimeException("The backup could not be written: {$backup}");
        }
        foreach ($work['changes'] as $table => $byId) {
            foreach ($byId as $id => $columns) {
                $set = implode(', ', array_map(static fn (string $column): string => "`{$column}` = ?", array_keys($columns)));
                execute($db, "UPDATE `{$prefix}{$table}` SET {$set} WHERE id = ?", [...array_values(array_column($columns, 'new')), $id]);
            }
        }
        foreach ($work['deleted'] as $table => $items) {
            foreach ($items as $item) {
                execute($db, "DELETE FROM `{$prefix}{$table}` WHERE id = ?", [$item['id']]);
            }
        }
        if ($work['created'] !== null) {
            insert($db, "{$prefix}facileforms_packages", $work['created']);
        }
        $db->commit();
        echo "Cleaned up. Backup: {$backup}\n";
    } catch (\Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

/** @param array<string, mixed> $row */
function insert(\mysqli $db, string $table, array $row): void
{
    $columns = '`' . implode('`, `', array_keys($row)) . '`';
    $marks = implode(', ', array_fill(0, count($row), '?'));
    execute($db, "INSERT INTO `{$table}` ({$columns}) VALUES ({$marks})", array_values($row));
}

/** The columns a clean up may have changed, and so the only ones a backup may put back. */
function restorable(string $table): array
{
    $references = REFERENCES[$table] ?? null;
    $columns = $references === null ? [] : [...$references['script'], ...$references['piece']];
    if ($table === 'facileforms_forms') {
        $columns[] = 'template_code';
    }
    if (in_array($table, PACKAGED, true)) {
        $columns[] = 'package';
    }

    return $columns;
}

function restore(\mysqli $db, string $prefix, string $backup): void
{
    $saved = json_decode((string) file_get_contents($backup), true, 512, JSON_THROW_ON_ERROR);
    if (($saved['prefix'] ?? null) !== $prefix) {
        throw new \RuntimeException('This backup is not the one of this site.');
    }
    $db->begin_transaction();
    try {
        if (($saved['created'] ?? null) !== null) {
            // Only as the clean up wrote it: a description edited since stays.
            $present = $db->execute_query("SELECT title, modified FROM `{$prefix}facileforms_packages` WHERE id = ?", [SAMPLE_PACKAGE])->fetch_assoc();
            if ($present !== null && $present === ['title' => $saved['created']['title'], 'modified' => $saved['created']['modified']]) {
                execute($db, "DELETE FROM `{$prefix}facileforms_packages` WHERE id = ?", [SAMPLE_PACKAGE]);
            }
        }
        foreach ([...array_values(LIBRARIES), 'facileforms_packages'] as $table) {
            foreach ($saved['deleted'][$table] ?? [] as $item) {
                $present = $db->execute_query("SELECT * FROM `{$prefix}{$table}` WHERE id = ?", [$item['id']])->fetch_assoc();
                if ($present !== null) {
                    foreach (['package', 'name', 'code'] as $column) {
                        if (($present[$column] ?? null) !== ($item[$column] ?? null)) {
                            throw new \RuntimeException("Id {$item['id']} of {$table} is now used by another item: nothing was restored.");
                        }
                    }
                    continue;
                }
                insert($db, "{$prefix}{$table}", $item);
                echo "restored {$table} #{$item['id']}\n";
            }
        }
        foreach ($saved['changes'] ?? [] as $table => $byId) {
            foreach ($byId as $id => $columns) {
                foreach ($columns as $column => $values) {
                    if (!in_array($column, restorable((string) $table), true)) {
                        throw new \RuntimeException("Unexpected column in the backup: {$table}.{$column}");
                    }
                    // A value changed since the clean up is left as it is.
                    $done = execute($db, "UPDATE `{$prefix}{$table}` SET `{$column}` = ? WHERE id = ? AND `{$column}` = ?", [$values['old'], (int) $id, $values['new']]);
                    echo $done === 1 ? 'restored' : 'left (changed or already restored)', " {$table} #{$id} {$column}\n";
                }
            }
        }
        $db->commit();
    } catch (\Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

// Loaded by a test: only the functions.
if (PHP_SAPI !== 'cli' || realpath($argv[0] ?? '') !== __FILE__) {
    return;
}

$options = getopt('', ['root:', 'apply', 'backup:', 'restore:', 'packages:']);
$root = rtrim((string) ($options['root'] ?? ''), '/');
if (!is_file($root . '/configuration.php')) {
    fwrite(STDERR, "Usage: php cleanup-library-copies.php --root=/path/to/joomla [--apply --backup=file.json | --restore=file.json]\n");
    exit(2);
}
\defined('_JEXEC') || \define('_JEXEC', 1);
require $root . '/administrator/components/com_breezingformsng/src/Service/PackageTemplateCode.php';
require $root . '/administrator/components/com_breezingformsng/src/Service/SampleFormService.php';
require $root . '/configuration.php';
$config = new \JConfig();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new \mysqli($config->host, $config->user, $config->password, $config->db);
$db->set_charset('utf8mb4');
$packages = isset($options['packages']) ? array_map('trim', explode(',', (string) $options['packages'])) : COPY_PACKAGES;

if (isset($options['restore'])) {
    restore($db, $config->dbprefix, (string) $options['restore']);
} elseif (isset($options['apply'])) {
    if (!isset($options['backup'])) {
        fwrite(STDERR, "--apply needs --backup=file.json\n");
        exit(2);
    }
    apply($db, $config->dbprefix, $packages, (string) $options['backup']);
} else {
    report(collect($db, $config->dbprefix, $packages));
    echo "Report only: nothing was written.\n";
}
