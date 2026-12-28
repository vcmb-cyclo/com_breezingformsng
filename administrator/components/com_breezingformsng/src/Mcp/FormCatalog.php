<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueExpression;

/**
 * Reads the forms and their elements for the MCP tools.
 *
 * Credentials for third-party integrations and notification addresses never
 * leave the site. QuickMode templates are read only to extract a strict
 * allowlist of field settings. Such a setting may itself hold PHP, as a default
 * value does: it is hidden unless the code is asked for, which needs the
 * permission to edit it.
 */
final class FormCatalog
{
    /** Texts longer than this are cut, and said to be. */
    public const MAX_TEXT = 2000;

    private const FORM_COLUMNS = ['id', 'name', 'title', 'description', 'published', 'package', 'pages', 'created', 'modified', 'version'];

    private const FORM_SETTINGS = ['emailntf', 'emaillog', 'emailxml', 'dblog', 'double_opt', 'prevmode', 'width', 'widthmode', 'height', 'heightmode', 'autoheight'];

    private const FORM_CODE = [
        'script1cond', 'script1id', 'script1code', 'script2cond', 'script2id', 'script2code',
        'piece1cond', 'piece1id', 'piece1code', 'piece2cond', 'piece2id', 'piece2code',
        'piece3cond', 'piece3id', 'piece3code', 'piece4cond', 'piece4id', 'piece4code',
    ];

    private const ELEMENT_COLUMNS = ['id', 'name', 'title', 'type', 'page', 'ordering', 'published', 'logging', 'flag1', 'flag2', 'data1', 'data2', 'data3', 'mailback'];

    private const ELEMENT_CODE = [
        'script1cond', 'script1id', 'script1code', 'script2cond', 'script2id', 'script2code',
        'script3cond', 'script3id', 'script3code', 'script3msg',
    ];

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * @return array{total: int, forms: list<array<string, mixed>>}
     */
    public function listForms(string $search, ?bool $published, int $limit, int $offset): array
    {
        $db = $this->db;
        $query = $db->createQuery()->from($db->quoteName('#__facileforms_forms', 'f'));
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where('(' . $db->quoteName('f.name') . ' LIKE :search1 OR ' . $db->quoteName('f.title') . ' LIKE :search2)')
                ->bind(':search1', $like)
                ->bind(':search2', $like);
        }
        if ($published !== null) {
            $state = $published ? 1 : 0;
            $query->where($db->quoteName('f.published') . ' = :published')->bind(':published', $state, ParameterType::INTEGER);
        } else {
            $query->where($db->quoteName('f.published') . ' >= 0');
        }

        $count = clone $query;
        $total = self::intValue($db->setQuery($count->select('COUNT(*)'))->loadResult());

        $columns = array_map(static fn (string $column): string => 'f.' . $column, ['id', 'name', 'title', 'published', 'package', 'pages', 'modified']);
        $query->select($db->quoteName($columns))
            ->select('(CASE WHEN ' . $db->quoteName('f.template_code') . " <> '' THEN 1 ELSE 0 END) AS " . $db->quoteName('quickmode'))
            ->order($db->quoteName('f.ordering') . ', ' . $db->quoteName('f.id'));
        $query->setLimit($limit, $offset);

        $db->setQuery($query);
        $rows = $this->loadAssocRows();
        $ids = array_values(array_map(static fn (array $row): int => self::intValue($row['id'] ?? null), $rows));
        $elements = $this->countBy('#__facileforms_elements', $ids);
        $records = $this->countBy('#__facileforms_records', $ids);

        $forms = [];
        foreach ($rows as $row) {
            $id = self::intValue($row['id'] ?? null);
            $forms[] = [
                'id' => $id,
                'name' => self::stringValue($row['name'] ?? null),
                'title' => self::stringValue($row['title'] ?? null),
                'published' => self::intValue($row['published'] ?? null) === 1,
                'package' => self::stringValue($row['package'] ?? null),
                'pages' => self::intValue($row['pages'] ?? null),
                'editor' => self::intValue($row['quickmode'] ?? null) === 1 ? 'quickmode' : 'classic',
                'element_count' => $elements[$id] ?? 0,
                'record_count' => $records[$id] ?? 0,
                'modified' => $row['modified'] === null ? null : self::stringValue($row['modified']),
            ];
        }

        return ['total' => $total, 'forms' => $forms];
    }

    /**
     * @return array<string, mixed>|null The form, or null when there is none of this id or name.
     */
    public function getForm(?int $id, ?string $name, bool $withCode): ?array
    {
        $db = $this->db;
        $columns = [...self::FORM_COLUMNS, ...self::FORM_SETTINGS, ...($withCode ? self::FORM_CODE : [])];
        $query = $db->createQuery()
            ->select($db->quoteName($columns))
            // Read only to extract an allowlist of non-code QuickMode settings;
            // the template itself is never included in the MCP response.
            ->select($db->quoteName('template_code'))
            ->select('(CASE WHEN ' . $db->quoteName('template_code') . " <> '' THEN 1 ELSE 0 END) AS " . $db->quoteName('quickmode'))
            ->select('(CASE WHEN ' . $db->quoteName('emailadr') . " <> '' THEN 1 ELSE 0 END) AS " . $db->quoteName('has_notification_address'))
            ->from($db->quoteName('#__facileforms_forms'))
            ->where($db->quoteName('published') . ' >= 0');
        if ($id !== null) {
            $query->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
        } else {
            $query->where($db->quoteName('name') . ' = :name')->bind(':name', $name);
        }
        // Names are unique only within a package. Never return an arbitrary
        // form if the same name identifies several forms on the site.
        $query->setLimit($id === null ? 2 : 1);
        $db->setQuery($query);
        $rows = $this->loadAssocRows();
        if ($id === null && count($rows) > 1) {
            throw new ToolException(Text::_('COM_BREEZINGFORMSNG_MCP_FORM_NAME_AMBIGUOUS'));
        }
        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            return null;
        }

        $form = [
            'id' => self::intValue($row['id'] ?? null),
            'name' => self::stringValue($row['name'] ?? null),
            'title' => self::stringValue($row['title'] ?? null),
            'description' => self::text($row['description']),
            'published' => self::intValue($row['published'] ?? null) === 1,
            'package' => self::stringValue($row['package'] ?? null),
            'pages' => self::intValue($row['pages'] ?? null),
            'editor' => self::intValue($row['quickmode'] ?? null) === 1 ? 'quickmode' : 'classic',
            'created' => $row['created'] === null ? null : self::stringValue($row['created']),
            'modified' => $row['modified'] === null ? null : self::stringValue($row['modified']),
            'version' => self::intValue($row['version'] ?? null),
            'settings' => [],
            'record_count' => $this->countBy('#__facileforms_records', [self::intValue($row['id'] ?? null)])[self::intValue($row['id'] ?? null)] ?? 0,
        ];
        foreach (self::FORM_SETTINGS as $setting) {
            $form['settings'][$setting] = $row[$setting] === null ? null : self::intValue($row[$setting]);
        }
        $form['settings']['notification_address_set'] = self::intValue($row['has_notification_address'] ?? null) === 1;
        if ($withCode) {
            $form['code'] = self::code($row, self::FORM_CODE);
        }
        $form['elements'] = $this->elements(self::intValue($row['id'] ?? null), $withCode);
        if (self::intValue($row['quickmode'] ?? null) === 1) {
            $form['quickmode_pages'] = $this->appendQuickModeSettings($form['elements'], $row['template_code'], $withCode);
            $visibility = $this->visibilityRules($row['template_code'], $form['elements']);
            $form['visibility_rules'] = $visibility['rules'];
            $form['visibility_rules_supported'] = $visibility['supported'];
        }
        if (!$withCode) {
            $hidden = [];
            $form = self::hidePhp($form, '', $hidden);
            if ($hidden !== []) {
                $form['hidden_code'] = $hidden;
            }
        }

        return $form;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function elements(int $formId, bool $withCode): array
    {
        $db = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName([...self::ELEMENT_COLUMNS, ...($withCode ? self::ELEMENT_CODE : [])]))
            ->from($db->quoteName('#__facileforms_elements'))
            ->where($db->quoteName('form') . ' = :form')
            ->bind(':form', $formId, ParameterType::INTEGER)
            ->order($db->quoteName('page') . ', ' . $db->quoteName('ordering') . ', ' . $db->quoteName('id'));

        $elements = [];
        $db->setQuery($query);
        foreach ($this->loadAssocRows() as $row) {
            $element = [
                'id' => self::intValue($row['id'] ?? null),
                'name' => self::stringValue($row['name'] ?? null),
                'title' => self::stringValue($row['title'] ?? null),
                'type' => self::stringValue($row['type'] ?? null),
                'page' => self::intValue($row['page'] ?? null),
                'ordering' => self::intValue($row['ordering'] ?? null),
                'published' => self::intValue($row['published'] ?? null) === 1,
                'logging' => self::intValue($row['logging'] ?? null) === 1,
                'flag1' => self::intValue($row['flag1'] ?? null),
                'flag2' => self::intValue($row['flag2'] ?? null),
                'data1' => self::text($row['data1']),
                'data2' => self::text($row['data2']),
                'data3' => self::text($row['data3']),
                'mailback' => self::intValue($row['mailback'] ?? null) === 1,
            ];
            if ($withCode) {
                $element['code'] = self::code($row, self::ELEMENT_CODE);
            }
            $elements[] = $element;
        }

        return $elements;
    }

    /**
     * Adds an allowlist of non-code QuickMode settings and safe page intros.
     * @param list<array<string, mixed>> $elements
     * @return list<array{page: int, intro_text: ?string, intro_is_rich: bool, sections: list<array{title: string, description: string}>}>
     */
    private function appendQuickModeSettings(array &$elements, mixed $templateCode, bool $withCode): array
    {
        if (!is_string($templateCode) || $templateCode === '' || strlen($templateCode) > 700000) {
            return [];
        }
        $json = base64_decode($templateCode, true);
        if ($json === false || strlen($json) > 500000) {
            return [];
        }
        $tree = json_decode($json, true);
        if (!is_array($tree) || !is_array($tree['properties'] ?? null) || !is_array($tree['children'] ?? null)) {
            return [];
        }

        $byId = [];
        $sectionOf = [];
        $quickModePages = [];
        foreach ($tree['children'] as $pageIndex => $page) {
            if (!is_array($page) || !is_array($page['children'] ?? null)) {
                continue;
            }
            $pageProperties = is_array($page['properties'] ?? null) ? $page['properties'] : [];
            $rawPageIntro = $pageProperties['pageIntro'] ?? null;
            $pageIntro = is_string($rawPageIntro) ? trim($rawPageIntro) : '';
            $introHasMarkup = strpbrk($pageIntro, '<>{}') !== false;
            $sections = [];
            $nodes = [];
            foreach ($page['children'] as $node) {
                if (is_array($node) && is_array($node['properties'] ?? null) && ($node['properties']['type'] ?? '') === 'section') {
                    $sectionProperties = is_array($node['properties']) ? $node['properties'] : [];
                    $title = self::text(is_string($sectionProperties['title'] ?? null) ? $sectionProperties['title'] : '');
                    $sections[] = [
                        'title' => $title,
                        'description' => self::text(
                            is_string($sectionProperties['description'] ?? null) ? $sectionProperties['description'] : ''
                        ),
                    ];
                    foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
                        if (is_array($child)) {
                            $child['sectionTitle'] = $title;
                            $nodes[] = $child;
                        }
                    }
                    continue;
                }
                $nodes[] = $node;
            }
            $quickModePages[] = [
                'page' => (int) $pageIndex + 1,
                'intro_text' => $introHasMarkup ? null : self::text($pageIntro),
                'intro_is_rich' => $introHasMarkup,
                'sections' => $sections,
            ];
            foreach ($nodes as $node) {
                if (!is_array($node)) {
                    continue;
                }
                $properties = $node['properties'] ?? null;
                if (!is_array($properties) || ($properties['type'] ?? '') !== 'element') {
                    continue;
                }
                $dbIdValue = $properties['dbId'] ?? null;
                $dbId = is_numeric($dbIdValue) ? (int) $dbIdValue : 0;
                if ($dbId > 0) {
                    $byId[$dbId] = $properties;
                    if (isset($node['sectionTitle'])) {
                        $sectionOf[$dbId] = $node['sectionTitle'];
                    }
                }
            }
        }

        foreach ($elements as &$element) {
            $properties = $byId[self::intValue($element['id'] ?? null)] ?? null;
            if (!is_array($properties)) {
                continue;
            }
            $type = is_string($properties['bfType'] ?? null) ? $properties['bfType'] : '';
            $elementId = self::intValue($element['id'] ?? null);
            $element['quickmode_settings'] = [
                'placeholder' => self::text(is_string($properties['placeholder'] ?? null) ? $properties['placeholder'] : ''),
                'help_hint' => self::text(is_string($properties['hint'] ?? null) ? $properties['hint'] : ''),
                'read_only' => !empty($properties['readonly']),
            ];
            if (isset($sectionOf[$elementId])) {
                $element['quickmode_settings']['section'] = $sectionOf[$elementId];
            }
            if ($type === 'bfNumberInput') {
                foreach (['initial_value' => 'value', 'minimum' => 'min', 'maximum' => 'max', 'step' => 'step'] as $setting => $property) {
                    $element['quickmode_settings'][$setting] = self::text($properties[$property] ?? '');
                }
            }
            if (in_array($type, ['bfTextfield', 'bfTextarea'], true)) {
                $length = $type === 'bfTextfield' ? ($properties['maxLength'] ?? 0) : ($properties['maxlength'] ?? 0);
                $initialValue = is_string($properties['value'] ?? null) ? $properties['value'] : '';
                // A value taken from the user is exactly the call the server writes: only its key is shown, unless the code is.
                $userKey = UserValueExpression::keyOf($initialValue);
                $element['quickmode_settings']['initial_value'] = self::text($userKey !== null && !$withCode ? '' : $initialValue);
                $element['quickmode_settings']['default_from_user'] = $userKey;
                $element['quickmode_settings']['maximum_length'] = is_numeric($length) ? (int) $length : 0;
            }
            if (in_array($type, ['bfTextfield', 'bfTextarea', 'bfNumberInput', 'bfSelect', 'bfRadioGroup', 'bfCheckbox'], true)) {
                $validationName = is_string($properties['validationFunctionName'] ?? null)
                    ? $properties['validationFunctionName'] : '';
                $validationCode = is_string($properties['validationCode'] ?? null)
                    ? trim($properties['validationCode']) : '';
                $validationId = is_numeric($properties['validationId'] ?? null)
                    ? (int) $properties['validationId'] : 0;
                $validationCondition = is_numeric($properties['validationCondition'] ?? null)
                    ? (int) $properties['validationCondition'] : 0;
                $standardRequired = $validationName === \Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator::requiredCheck($type)
                    && $validationCondition === 1 && $validationCode === '';
                $hasOtherValidation = $validationId !== 0 || $validationCode !== '' || $validationName !== '';
                $element['quickmode_settings']['required'] = $standardRequired ? true : ($hasOtherValidation ? null : false);
                $element['quickmode_settings']['required_message'] = self::text(
                    is_string($properties['validationMessage'] ?? null) ? $properties['validationMessage'] : ''
                );
            }
            if ($type === 'bfTextfield') {
                $element['quickmode_settings']['size'] = self::text(
                    is_string($properties['size'] ?? null) ? $properties['size'] : ''
                );
                $widget = \Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetOptions::widget($properties);
                if ($widget !== '') {
                    $element['quickmode_settings']['widget'] = $widget;
                }
            } elseif ($type === 'bfTextarea') {
                $element['quickmode_settings']['width'] = self::text(
                    is_string($properties['width'] ?? null) ? $properties['width'] : ''
                );
                $element['quickmode_settings']['height'] = self::text(
                    is_string($properties['height'] ?? null) ? $properties['height'] : ''
                );
            } elseif ($type === 'bfSelect') {
                $element['quickmode_settings']['multiple'] = (bool) ($properties['multiple'] ?? false);
            } elseif ($type === 'bfCheckbox') {
                $element['quickmode_settings']['checked'] = (bool) ($properties['checked'] ?? false);
            }
        }
        unset($element);

        return $quickModePages;
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return array{rules: list<array{target: string, source: string, operator: string, value: string, visible: bool}>,
     *                supported: bool}
     */
    private function visibilityRules(mixed $templateCode, array $elements): array
    {
        if (!is_string($templateCode) || $templateCode === '' || strlen($templateCode) > 700000) {
            return ['rules' => [], 'supported' => false];
        }
        $json = base64_decode($templateCode, true);
        $tree = $json === false ? null : json_decode($json, true);
        if (!is_array($tree) || !is_array($tree['properties'] ?? null)) {
            return ['rules' => [], 'supported' => false];
        }

        return McpVisibilityRules::read(
            $tree['properties']['toggleFields'] ?? '',
            array_values(array_filter(array_column($elements, 'name'), 'is_string'))
        );
    }

    /**
     * @param list<int> $formIds
     * @return array<int, int>
     */
    private function countBy(string $table, array $formIds): array
    {
        if ($formIds === []) {
            return [];
        }
        $db = $this->db;
        $query = $db->createQuery()
            ->select([$db->quoteName('form'), 'COUNT(*) AS ' . $db->quoteName('total')])
            ->from($db->quoteName($table))
            ->whereIn($db->quoteName('form'), $formIds)
            ->group($db->quoteName('form'));

        $counts = [];
        $db->setQuery($query);
        foreach ($this->loadAssocRows() as $row) {
            $counts[self::intValue($row['form'] ?? null)] = self::intValue($row['total'] ?? null);
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $columns
     * @return array<string, mixed>
     */
    private static function code(array $row, array $columns): array
    {
        $code = [];
        foreach ($columns as $column) {
            $value = $row[$column] ?? null;
            $code[$column] = str_ends_with($column, 'code') || $column === 'script3msg'
                ? self::stringValue($value)
                : ($value === null ? null : self::intValue($value));
        }

        return $code;
    }

    /** A text of the database, cut to MAX_TEXT characters with a marker. */
    public static function text(mixed $value): string
    {
        $text = self::stringValue($value);

        return mb_strlen($text) > self::MAX_TEXT ? mb_substr($text, 0, self::MAX_TEXT) . ' [truncated]' : $text;
    }

    /**
     * Replaces with null every text that holds PHP, as the site would run it.
     *
     * @param array<mixed> $values
     * @param list<string> $hidden The dotted paths of the texts replaced.
     * @return ($values is array<string, mixed> ? array<string, mixed> : array<mixed>)
     */
    private static function hidePhp(array $values, string $path, array &$hidden): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::hidePhp($value, $path . $key . '.', $hidden);
            } elseif (is_string($value) && (stripos($value, '<?php') !== false || str_contains($value, '<?='))) {
                $values[$key] = null;
                $hidden[] = $path . $key;
            }
        }

        return $values;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadAssocRows(): array
    {
        $rows = $this->db->loadAssocList();
        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $normalized[] = self::normalizeRow($row);
            }
        }

        return $normalized;
    }

    /**
     * @param array<mixed, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalizeRow(array $row): array
    {
        $normalized = [];
        foreach ($row as $key => $value) {
            if (is_string($key)) {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    private static function intValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_float($value)) {
            return (int) $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }

    private static function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }

        return '';
    }
}
