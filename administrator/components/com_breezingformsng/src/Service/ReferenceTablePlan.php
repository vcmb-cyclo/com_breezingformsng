<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * What a new table of an Integrator rule is made of: a free name carrying the
 * prefix of the site, and one column for each input field of the form.
 */
final class ReferenceTablePlan
{
    /** The element types a visitor fills, with the column type keeping their value. */
    private const COLUMN_TYPES = [
        'Text' => 'TEXT',
        'Textarea' => 'TEXT',
        'Number Input' => 'TEXT',
        'Calendar' => 'TEXT',
        'Hidden Input' => 'TEXT',
        'Checkbox' => 'TEXT',
        'Checkbox Group' => 'TEXT',
        'Radio Button' => 'TEXT',
        'Radio Group' => 'TEXT',
        'Select List' => 'TEXT',
        'File Upload' => 'MEDIUMTEXT',
        'Signature' => 'MEDIUMTEXT',
    ];

    /** Columns every new table starts with. */
    private const OWN_COLUMNS = ['id', 'created_at'];

    /**
     * @param string       $name       Typed name, without the prefix
     * @param string       $prefix     Table prefix of the site
     * @param list<string> $existing   Tables of the database
     * @param list<string> $components Elements of the installed components
     *
     * @return string The full name of the table to create
     *
     * @throws \InvalidArgumentException With the language key telling why the name is refused
     */
    public static function tableName(string $name, string $prefix, array $existing, array $components): string
    {
        $name = trim($name);
        $table = $prefix . $name;

        if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name) !== 1 || \strlen($table) > 64) {
            throw new \InvalidArgumentException('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_INVALID');
        }

        if (\in_array(strtolower($table), array_map('strtolower', $existing), true)) {
            throw new \InvalidArgumentException('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_EXISTS');
        }

        // A name of Joomla or of an extension could be taken by it later.
        if (TableOwner::of($table, $prefix, $components) !== TableOwner::FREE) {
            throw new \InvalidArgumentException('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_RESERVED');
        }

        return $table;
    }

    /**
     * @param list<\stdClass> $elements Elements of the form (id, name, type)
     *
     * @return list<array{element: int, column: string, type: string}>
     */
    public static function columns(array $elements): array
    {
        $columns = [];
        $names = [];
        $taken = self::OWN_COLUMNS;

        foreach ($elements as $element) {
            $field = (string) $element->name;
            $type = self::COLUMN_TYPES[(string) $element->type] ?? null;

            // The elements of one group share a name; "bfFakeName" ones are no field.
            if ($type === null || str_starts_with($field, 'bfFakeName') || isset($names[$field])) {
                continue;
            }

            $names[$field] = true;
            $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($field)), '_');

            if (preg_match('/^[a-z]/', $base) !== 1) {
                $base = 'field_' . ($base === '' ? (int) $element->id : $base);
            }

            $base = substr($base, 0, 56);
            $column = $base;

            for ($i = 2; \in_array($column, $taken, true); $i++) {
                $column = $base . '_' . $i;
            }

            $taken[] = $column;
            $columns[] = ['element' => (int) $element->id, 'column' => $column, 'type' => $type];
        }

        return $columns;
    }

    /**
     * Never "IF NOT EXISTS": an existing table makes the statement fail.
     *
     * @param list<array{element: int, column: string, type: string}> $columns
     * @param callable(string): string                                 $quote   Quotes an identifier
     */
    public static function createStatement(string $table, array $columns, callable $quote): string
    {
        $lines = [
            $quote('id') . ' INT UNSIGNED NOT NULL AUTO_INCREMENT',
            $quote('created_at') . ' DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ];

        foreach ($columns as $column) {
            $lines[] = $quote($column['column']) . ' ' . $column['type'] . ' NULL';
        }

        $lines[] = 'PRIMARY KEY (' . $quote('id') . ')';

        return 'CREATE TABLE ' . $quote($table) . ' (' . implode(', ', $lines) . ')'
            . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    }
}
