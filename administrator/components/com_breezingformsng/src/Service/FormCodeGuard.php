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

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Keeps the code of a form (the PHP pieces and the scripts run on the site)
 * away from users who may edit forms but do not hold the "code" permission.
 *
 * Three levels are guarded: the form itself (apply()), the elements of a form
 * (applyToElement()) and the QuickMode editor tree, which carries both plus the
 * file path of a payment download (applyToTree()). A change is never stored:
 * what the form already holds is kept, and the changed columns are reported so
 * the caller can warn.
 */
final class FormCodeGuard
{
    /** The columns of a form that hold code run by the site. */
    public const CODE_COLUMNS = [
        'script1code', 'script2code',
        'piece1code', 'piece2code', 'piece3code', 'piece4code',
    ];

    /**
     * The columns of an element that hold code run in the browser. Choosing an existing library
     * script (the cond and id columns) or the message of a validation writes no code: not guarded.
     */
    public const ELEMENT_CODE_COLUMNS = ['script1code', 'script2code', 'script3code'];

    /** Stored values needed to guard every executable value and server attachment. */
    public const ELEMENT_GUARDED_COLUMNS = [...self::ELEMENT_CODE_COLUMNS, 'type', 'data1', 'data2', 'data3', 'mailbackfile'];

    /** Every editor alias for a shared storage column, including non-executable element types. */
    private const VALUE_COLUMNS = [
        'value' => 'data1', 'uploadDirectory' => 'data1', 'image' => 'data1',
        'list' => 'data2', 'group' => 'data2', 'allowedFileExtensions' => 'data2',
        'data1' => 'data1', 'data2' => 'data2', 'data3' => 'data3', 'mailbackfile' => 'mailbackfile',
    ];

    /** The option of a payment element that names a file of the server to hand out. */
    public const FILEPATH_OPTION = 'filepath';

    /** The properties of an element of the QuickMode tree, by the column they are stored in. */
    private const ELEMENT_TREE_PROPERTIES = [
        'validationCode' => 'script3code', 'initCode' => 'script1code', 'actionCode' => 'script2code',
    ];

    /**
     * @param array<string, mixed> $data     What the user sent
     * @param object|null          $existing The form as stored, null for a new form
     *
     * @return array{data: array<string, mixed>, ignored: list<string>} The data to store,
     *         and the code columns whose change was not kept
     */
    public function apply(array $data, ?object $existing, bool $mayEditCode): array
    {
        if ($mayEditCode) {
            return ['data' => $data, 'ignored' => []];
        }

        $ignored = [];

        foreach (self::CODE_COLUMNS as $column) {
            $stored = $existing === null ? '' : (string) ($existing->$column ?? '');

            // A field the screen did not post arrives as null: that is no change.
            if (($data[$column] ?? null) !== null && $this->normalise(Cast::string($data[$column])) !== $this->normalise($stored)) {
                $ignored[] = $column;
            }

            // An existing form keeps its code; a new form starts without any.
            if ($existing === null) {
                $data[$column] = '';
            } else {
                unset($data[$column]);
            }
        }

        return ['data' => $data, 'ignored' => $ignored];
    }

    /**
     * The code columns of one element row (the choice of a library script is the user's), as the element is about to be stored.
     *
     * @param array<string, mixed>      $row    The element as it would be stored
     * @param array<string, mixed>|null $stored The element as stored, null for a new element
     *
     * @return array{data: array<string, mixed>, ignored: list<string>} The row with the stored
     *         code, and the columns whose change was not kept
     */
    public function applyToElement(array $row, ?array $stored, bool $mayEditCode): array
    {
        self::assertScalarValues($row, self::ELEMENT_GUARDED_COLUMNS);
        if ($mayEditCode) {
            return ['data' => $row, 'ignored' => []];
        }

        $ignored = [];

        foreach (self::ELEMENT_CODE_COLUMNS as $column) {
            $kept = Cast::string($stored[$column] ?? '');

            if (!$this->sameElementValue($row[$column] ?? null, $kept)) {
                $ignored[] = $column;
            }

            $row[$column] = $kept;
        }

        foreach (['data1', 'data2', 'data3', 'mailbackfile'] as $column) {
            $kept = $this->storedValue($stored ?? [], $column, isset($row['type']) ? Cast::string($row['type']) : null);
            $posted = Cast::string($row[$column] ?? '');

            if ($column === 'mailbackfile' || $this->containsPhp($posted) || $this->containsPhp($kept)) {
                if (!$this->sameElementValue($row[$column] ?? null, $kept)) {
                    $ignored[] = $column;
                }

                $row[$column] = $kept;
            }
        }

        return ['data' => $row, 'ignored' => $ignored];
    }

    /**
     * The QuickMode tree posted by the editor, with every guarded value put back
     * to what is stored: the code of the elements, the file path of a payment
     * download, and the script run after the form is submitted.
     *
     * The tree is saved with the form and read again by the editor, so a value
     * left in it would be written to the elements by the next save of a user
     * who may edit code.
     *
     * @param array<string, mixed>            $tree        What the editor sent
     * @param array<int, array<string, mixed>> $elements   The code columns of the stored elements, by element id
     * @param array<string, mixed>|null       $form        The script2cond and script2code of the stored form, null for a new form
     * @param array<int, string>              $filepaths   The stored file path of each payment element, by element id
     *
     * @return array{tree: array<string, mixed>, ignored: list<string>}
     */
    public function applyToTree(array $tree, array $elements, ?array $form, array $filepaths, bool $mayEditCode): array
    {
        self::assertTreeValues($tree);
        if ($mayEditCode) {
            return ['tree' => $tree, 'ignored' => []];
        }

        $ignored = [];
        $tree = $this->guardNode($tree, $elements, $form, $filepaths, $ignored);

        return ['tree' => $tree, 'ignored' => array_values(array_unique($ignored))];
    }

    /**
     * Translations and choice defaults live in the editor tree, not element columns.
     * Only rows already known to belong to this form may receive stored metadata.
     *
     * @param array<int, array<string, mixed>> $elements
     * @return array<int, array<string, mixed>>
     */
    public function withStoredTree(array $elements, string $templateCode): array
    {
        $json = base64_decode($templateCode, true);
        $tree = $json === false ? null : json_decode($json, true);
        if (!is_array($tree)) {
            return $elements;
        }

        $collect = function (array $node) use (&$collect, &$elements): void {
            $properties = (array) ($node['properties'] ?? []);
            $id = (int) ($properties['dbId'] ?? 0);
            if (($properties['type'] ?? '') === 'element' && isset($elements[$id])) {
                $elements[$id]['options'] = $properties;
            }

            foreach ((array) ($node['children'] ?? []) as $child) {
                if (is_array($child)) {
                    $collect($child);
                }
            }
        };
        $collect($tree);

        return $elements;
    }

    /**
     * The stored areas of a form (the elements as QuickMode saves them, with their options), with the
     * file path of each payment download put back to the one the element of that name had, or none.
     * For an imported form, whose element ids are not those of the file path it came with.
     *
     * @param array<string, string> $filepathsByName
     * @param array<int, array<string, mixed>> $elements
     *
     * @return string The JSON to store, the one given when no file path was found or none changes
     */
    public function applyToAreas(string $areas, array $filepathsByName, array $elements = []): string
    {
        $decoded = json_decode($areas, true);

        $firstArea = is_array($decoded) && is_array($decoded[0] ?? null) ? $decoded[0] : [];
        if (!is_array($firstArea['elements'] ?? null)) {
            return $areas;
        }

        $changed = false;
        $areaElements = $firstArea['elements'];

        foreach ($areaElements as $position => $element) {
            if (is_array($element)) {
                /** @var array<string, mixed> $element */
                $updated = $element;
                $ignored = [];
                $stored = $elements[Cast::int($element['dbId'] ?? 0)] ?? [];
                $guarded = $this->applyToElement($element, $stored, false)['data'];
                foreach (array_intersect(array_keys($element), self::ELEMENT_GUARDED_COLUMNS) as $column) {
                    if ($guarded[$column] !== $element[$column]) {
                        $updated[$column] = $guarded[$column];
                        $changed = true;
                    }
                }
                /** @var array<string, mixed> $currentOptions */
                $currentOptions = (array) ($element['options'] ?? []);
                $options = $this->guardValues($currentOptions, $stored, $ignored);

                if ($options !== ($element['options'] ?? [])) {
                    $updated['options'] = $options;
                    $changed = true;
                }
                $areaElements[$position] = $updated;
            }

            if (!is_array($element) || !is_array($element['options'] ?? null) || !array_key_exists(self::FILEPATH_OPTION, $element['options'])) {
                continue;
            }

            $kept = $filepathsByName[Cast::string($element['name'] ?? '')] ?? '';

            if ($element['options'][self::FILEPATH_OPTION] !== $kept) {
                $current = is_array($areaElements[$position]) ? $areaElements[$position] : [];
                $currentOptions = is_array($current['options'] ?? null) ? $current['options'] : [];
                $currentOptions[self::FILEPATH_OPTION] = $kept;
                $current['options'] = $currentOptions;
                $areaElements[$position] = $current;
                $changed = true;
            }
        }

        if (!$changed) {
            return $areas;
        }
        $firstArea['elements'] = $areaElements;
        $decoded[0] = $firstArea;

        return (string) json_encode($decoded);
    }

    /**
     * @param array<string, mixed>            $node
     * @param array<int, array<string, mixed>> $elements
     * @param array<string, mixed>|null       $form
     * @param array<int, string>              $filepaths
     * @param list<string>                    $ignored
     *
     * @return array<string, mixed>
     */
    private function guardNode(array $node, array $elements, ?array $form, array $filepaths, array &$ignored): array
    {
        if (is_array($node['properties'] ?? null)) {
            $properties = $node['properties'];
            $type       = $properties['type'] ?? null;

            if ($type === 'element') {
                $id = Cast::int($properties['dbId'] ?? 0);
                $properties = $this->guardValues($properties, $elements[$id] ?? [], $ignored);

                foreach (self::ELEMENT_TREE_PROPERTIES as $property => $column) {
                    $kept = Cast::string($elements[$id][$column] ?? '');

                    if (!$this->sameElementValue($properties[$property] ?? null, $kept)) {
                        $ignored[] = $column;
                    }

                    $properties[$property] = $kept;
                }

                if (array_key_exists(self::FILEPATH_OPTION, $properties)) {
                    $kept = $filepaths[$id] ?? '';

                    if ($properties[self::FILEPATH_OPTION] !== null && Cast::string($properties[self::FILEPATH_OPTION]) !== $kept) {
                        $ignored[] = self::FILEPATH_OPTION;
                    }

                    $properties[self::FILEPATH_OPTION] = $kept;
                }
            } elseif ($type === 'root' && Cast::int($properties['submittedScriptCondidtion'] ?? -1) !== -1) {
                // -1 is "do not write the script run after the submission": nothing to guard.
                // The condition alone selects nothing new; the code is the stored one.
                $keptCode = Cast::string($form['script2code'] ?? '');

                if ($this->normalise(Cast::string($properties['submittedScriptCode'] ?? '')) !== $this->normalise($keptCode)) {
                    $ignored[] = 'script2code';
                }

                $properties['submittedScriptCode'] = $keptCode;
            }

            $node['properties'] = $properties;
        }

        if (is_array($node['children'] ?? null)) {
            $children = $node['children'];
            foreach ($children as $position => $child) {
                if (is_array($child)) {
                    /** @var array<string, mixed> $child */
                    $children[$position] = $this->guardNode($child, $elements, $form, $filepaths, $ignored);
                }
            }
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * Guard both editor trees and rendering metadata; imports carry both copies.
     * Stored PHP cannot be replaced even with plain text without the code right.
     *
     * @param array<string, mixed> $properties
     * @param array<string, mixed> $stored
     * @param list<string>         $ignored
     * @return array<string, mixed>
     */
    private function guardValues(array $properties, array $stored, array &$ignored): array
    {
        // Rendering options also contain generated widgetOptions objects. The
        // complete editor properties are validated at the tree boundary; here
        // only values read as executable text are consumed.
        $textKeys = [];
        foreach (array_keys($properties) as $key) {
            if (isset(self::VALUE_COLUMNS[$key]) || self::isTranslatedValue((string) $key)) {
                $textKeys[] = $key;
            }
        }
        self::assertScalarValues($properties, $textKeys);
        $options = (array) ($stored['options'] ?? []);
        $columns = self::VALUE_COLUMNS;

        foreach (array_unique([...array_keys($properties), ...array_keys($options)]) as $key) {
            if (!isset($columns[$key]) && !self::isTranslatedValue((string) $key)) {
                continue;
            }

            $storedProperty = $options[$key] ?? '';
            $kept = isset($columns[$key]) ? $this->storedValue($stored, $columns[$key])
                : (is_scalar($storedProperty) ? (string) $storedProperty : '');
            $posted = Cast::string($properties[$key] ?? '');

            if ($key !== 'mailbackfile' && !$this->containsPhp($posted) && !$this->containsPhp($kept)) {
                continue;
            }

            if (!$this->sameElementValue($properties[$key] ?? null, $kept)) {
                $ignored[] = (string) $key;
            }

            $properties[$key] = $kept;
        }

        return $properties;
    }

    /**
     * PHP in an upload path, image or other inert column is not an authorised default.
     * Never promote such a value to executable code after an element type change.
     *
     * @param array<string, mixed> $stored
     */
    private function storedValue(array $stored, string $column, ?string $targetType = null): string
    {
        $value = Cast::string($stored[$column] ?? '');
        if (!$this->containsPhp($value) || $column === 'mailbackfile') {
            return $value;
        }

        $type = Cast::string($stored['type'] ?? '');
        foreach ([$type, $targetType ?? $type] as $checkedType) {
            $executable = $column === 'data1'
                ? in_array($checkedType, ['Text', 'Textarea', 'Checkbox', 'Regular Button', 'Hidden Input', 'Number Input', 'Calendar'], true)
                : ($column === 'data2' && in_array($checkedType, ['Select List', 'Radio Group', 'Checkbox Group'], true));
            if (!$executable) {
                return '';
            }
        }

        return $value;
    }

    /** @param array<string, mixed> $properties */
    public static function assertProperties(array $properties): void
    {
        QuickmodePropertySchema::assertProperties($properties);
    }

    /** @param array<string, mixed> $tree */
    public static function assertTreeValues(array $tree): void
    {
        if (array_key_exists('properties', $tree)) {
            if (!is_array($tree['properties'])) {
                throw new \UnexpectedValueException('Editor properties must be an object.');
            }
            /** @var array<string, mixed> $properties */
            $properties = $tree['properties'];
            self::assertProperties($properties);
        }
        foreach ((array) ($tree['children'] ?? []) as $child) {
            if (is_array($child)) {
                /** @var array<string, mixed> $child */
                self::assertTreeValues($child);
            }
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param list<string> $keys
     */
    private static function assertScalarValues(array $values, array $keys): void
    {
        foreach ($keys as $key) {
            if (isset($values[$key]) && !is_scalar($values[$key])) {
                throw new \UnexpectedValueException('An element text value must be scalar.');
            }
        }
    }

    private static function isTranslatedValue(string $key): bool
    {
        return preg_match('/^(value|list|group|choiceDefaultValue)(?:_translation.*)?$/D', $key) === 1;
    }

    private function containsPhp(string $value): bool
    {
        return str_contains($value, '<?');
    }

    /** Absent or null is no change, as for the form: the screen did not post it. */
    private function sameElementValue(mixed $posted, string $kept): bool
    {
        return $posted === null || $this->normalise(Cast::string($posted)) === $this->normalise($kept);
    }

    /** A browser posts line breaks as CRLF: the same code is not a change. */
    private function normalise(string $code): string
    {
        return str_replace("\r\n", "\n", $code);
    }
}
