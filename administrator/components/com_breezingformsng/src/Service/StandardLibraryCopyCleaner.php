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

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

\defined('_JEXEC') or die;

/**
 * Copies of the standard library scripts and pieces ("FF" package), made by earlier imports of
 * packages that carried their own. Their names belong to the standard library, so the forms
 * using a copy are pointed to the item of the library and the copy is deleted.
 *
 * Only an active copy whose code is the one of an active library item of the same name goes: a
 * copy that was edited, or switched off, stays where it is. Nothing is changed before the backup
 * is on disk, and a second run finds nothing left to do.
 */
final class StandardLibraryCopyCleaner
{
    public const STANDARD_LIBRARY = 'FF';

    /** Library tables, by kind of item. */
    public const LIBRARIES = ['script' => 'facileforms_scripts', 'piece' => 'facileforms_pieces'];

    /** Columns of a form or an element that hold the id of a script or a piece. */
    public const REFERENCES = [
        'facileforms_forms' => ['script' => ['script1id', 'script2id'], 'piece' => ['piece1id', 'piece2id', 'piece3id', 'piece4id']],
        'facileforms_elements' => ['script' => ['script1id', 'script2id', 'script3id'], 'piece' => []],
    ];

    /**
     * @param list<array<string, mixed>> $items    Every script, or every piece, of the site.
     * @param list<string>|null          $packages Packages searched for copies; null for every package but the library.
     * @return array{copies: array<int, int>, kept: array<int, string>} Library id by id of copy, and why the others stay.
     */
    public static function planCopies(array $items, ?array $packages = null): array
    {
        $code = static fn (array $item): string => trim(str_replace("\r\n", "\n", (string) $item['code']));
        $library = [];

        foreach ($items as $item) {
            if ($item['package'] === self::STANDARD_LIBRARY && Cast::int($item['published']) === 1) {
                $library[mb_strtolower(Cast::string($item['name']))][] = $item;
            }
        }

        $plan = ['copies' => [], 'kept' => []];

        foreach ($items as $item) {
            if ($item['package'] === self::STANDARD_LIBRARY || ($packages !== null && !in_array($item['package'], $packages, true))) {
                continue;
            }

            $label = Cast::string($item['package']) . '/' . Cast::string($item['name']);
            $originals = $library[mb_strtolower(Cast::string($item['name']))] ?? [];

            if (Cast::int($item['published']) !== 1) {
                $plan['kept'][Cast::int($item['id'])] = $label . ': not active';
            } elseif ($originals === []) {
                $plan['kept'][Cast::int($item['id'])] = $label . ': no active FF item of this name';
            } else {
                foreach ($originals as $original) {
                    if ($code($original) === $code($item)) {
                        $plan['copies'][Cast::int($item['id'])] = Cast::int($original['id']);
                        continue 2;
                    }
                }

                $plan['kept'][Cast::int($item['id'])] = $label . ': code differs from FF';
            }
        }

        return $plan;
    }

    /**
     * The columns of one form or element row which point to a copy.
     *
     * @param array<string, mixed>           $row
     * @param array<string, array<int, int>> $copies  Library id by id of copy, by kind.
     * @param array<string, list<string>>    $columns Reference columns, by kind.
     * @return array<string, array{old: string, new: string}>
     */
    public static function rowChanges(array $row, array $copies, array $columns): array
    {
        $changes = [];

        foreach ($columns as $kind => $names) {
            foreach ($names as $column) {
                $id = Cast::int($row[$column] ?? 0);

                if (isset($copies[$kind][$id])) {
                    $changes[$column] = ['old' => Cast::string($row[$column]), 'new' => Cast::string($copies[$kind][$id])];
                }
            }
        }

        // The QuickMode structure repeats the script ids, and writes them back at each save.
        if (isset($row['template_code']) && ($copies['script'] ?? []) !== []) {
            $code = PackageTemplateCode::remapIds(Cast::string($row['template_code']), [], $copies['script']);

            if ($code !== Cast::string($row['template_code'])) {
                $changes['template_code'] = ['old' => Cast::string($row['template_code']), 'new' => $code];
            }
        }

        return $changes;
    }

    /**
     * Points the forms to the library and deletes the copies, after writing the backup.
     *
     * @param string $backupFile Path of a new file: an earlier backup is never overwritten.
     * @return array{deleted: int, edited: list<string>, backup: string} The copies kept because their code was edited, as "package/name"; the backup is empty when nothing was changed.
     */
    public function run(DatabaseInterface $db, string $backupFile): array
    {
        $db->transactionStart();

        try {
            $work = $this->collect($db);

            if ($work['changes'] === [] && array_sum(array_map('count', $work['deleted'])) === 0) {
                $db->transactionRollback();

                return ['deleted' => 0, 'edited' => $work['edited'], 'backup' => ''];
            }

            $saved = ['prefix' => $db->getPrefix(), 'deleted' => $work['deleted'], 'changes' => $work['changes'], 'created' => null];
            $json = json_encode($saved, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            $file = @fopen($backupFile, 'x');

            if ($file === false || fwrite($file, $json) !== strlen($json) || !fclose($file)) {
                throw new \RuntimeException('The backup could not be written: ' . $backupFile);
            }

            foreach ($work['changes'] as $table => $byId) {
                foreach ($byId as $id => $columns) {
                    $this->update($db, (string) $table, (int) $id, $columns);
                }
            }

            foreach ($work['deleted'] as $table => $items) {
                foreach ($items as $item) {
                    $this->delete($db, (string) $table, Cast::int($item['id']));
                }
            }

            $db->transactionCommit();
        } catch (\Throwable $exception) {
            $db->transactionRollback();

            throw $exception;
        }

        return ['deleted' => array_sum(array_map('count', $work['deleted'])), 'edited' => $work['edited'], 'backup' => $backupFile];
    }

    /**
     * @return array{deleted: array<string, list<array<string, mixed>>>, changes: array<string, array<int, array<string, array{old: string, new: string}>>>, edited: list<string>}
     */
    private function collect(DatabaseInterface $db): array
    {
        $copies = [];
        $deleted = [];
        $edited = [];

        foreach (self::LIBRARIES as $kind => $table) {
            $items = $this->rows($db, $table, ['*']);
            $plan = self::planCopies($items);
            $copies[$kind] = $plan['copies'];
            // The other reasons (switched off, no library item of that name) are items that are not copies.
            $edited = array_merge($edited, array_values(array_map(
                static fn (string $reason): string => substr($reason, 0, -strlen(': code differs from FF')),
                array_filter($plan['kept'], static fn (string $reason): bool => str_ends_with($reason, ': code differs from FF'))
            )));
            $deleted[$table] = array_values(array_filter($items, static fn (array $item): bool => isset($plan['copies'][Cast::int($item['id'])])));
        }

        $changes = [];

        foreach (self::REFERENCES as $table => $columns) {
            $select = array_merge(['id'], $columns['script'], $columns['piece'], $table === 'facileforms_forms' ? ['template_code'] : []);

            foreach ($this->rows($db, $table, $select) as $row) {
                $rowChanges = self::rowChanges($row, $copies, $columns);

                if ($rowChanges !== []) {
                    $changes[$table][Cast::int($row['id'])] = $rowChanges;
                }
            }
        }

        return ['deleted' => $deleted, 'changes' => $changes, 'edited' => $edited];
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, mixed>>
     */
    private function rows(DatabaseInterface $db, string $table, array $columns): array
    {
        $query = $db->createQuery()
            ->select($columns === ['*'] ? '*' : $db->quoteName($columns))
            ->from($db->quoteName('#__' . $table))
            ->order($db->quoteName('id') . ' ASC');

        return array_values($db->setQuery($query)->loadAssocList() ?: []);
    }

    /** @param array<string, array{old: string, new: string}> $columns */
    private function update(DatabaseInterface $db, string $table, int $id, array $columns): void
    {
        $query = $db->createQuery()->update($db->quoteName('#__' . $table))->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        $values = [];

        foreach ($columns as $column => $change) {
            $values[$column] = $column === 'template_code' ? $change['new'] : (int) $change['new'];
            $query->set($db->quoteName($column) . ' = :v_' . $column)->bind(':v_' . $column, $values[$column], $column === 'template_code' ? ParameterType::STRING : ParameterType::INTEGER);
        }

        $db->setQuery($query)->execute();
    }

    private function delete(DatabaseInterface $db, string $table, int $id): void
    {
        $query = $db->createQuery()->delete($db->quoteName('#__' . $table))->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        $db->setQuery($query)->execute();
    }
}
