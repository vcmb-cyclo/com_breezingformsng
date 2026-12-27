<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormOptionsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\QuickmodeModel;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;

/**
 * Builds and validates the bounded QuickMode tree handled by MCP writes.
 *
 * @phpstan-type QuickModeElement array{
 *     attributes: array{class?: string, id: string, mdata?: string},
 *     properties: array<string, mixed>,
 *     children: list<never>,
 *     section?: string,
 *     sectionTitle?: string,
 *     sectionDescription?: string
 * }
 * @phpstan-type QuickModePage array{
 *     attributes: array{class?: string, id: string, mdata?: string},
 *     properties: array<string, mixed>,
 *     children: list<QuickModeElement>
 * }
 * @phpstan-type QuickModeTree array{
 *     attributes: array{class?: string, id: string, mdata?: string},
 *     properties: array<string, mixed>,
 *     children: list<QuickModePage>
 * }
 */
final class McpQuickModeTree
{
    /** Field types the MCP editor can add, change and remove. */
    public const EDITABLE_TYPES = ['bfTextfield', 'bfTextarea', 'bfNumberInput', 'bfSelect', 'bfRadioGroup', 'bfCheckboxGroup', 'bfCheckbox'];

    /** Types kept untouched when saving: they never block the other fields of the form. */
    public const PRESERVED_TYPES = ['bfHidden', 'bfSubmitButton', 'bfCalendar', 'bfCalendarResponsive', 'bfFile', 'bfSeparator'];

    public function __construct(
        private readonly FormOptionsModel $options,
        private readonly QuickmodeModel $quickmode,
        private readonly McpFormInputNormalizer $input
    ) {
    }

    /**
     * @param list<array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>}> $fields
     * @param array<int, string> $pageIntros Plain-text intro of each page, by page number.
     * @return array<string, mixed>
     */
    public function create(string $name, string $title, string $description, array $fields, string $pageIntro, array $pageIntros = [], int $pageCount = 0): array
    {
        $highest = max(1, $pageCount, ...array_map(static fn (array $field): int => $field['page'], $fields), ...array_keys($pageIntros));
        if ($highest > 10) {
            throw new ToolException('A form can be created with at most 10 pages.');
        }
        $pageIntros[1] = $pageIntros[1] ?? $pageIntro;
        $nodesByPage = array_fill(1, $highest, []);
        $sections = [];
        foreach ($fields as $index => $field) {
            $node = $this->element($field, $index + 1);
            if ($field['section'] !== '') {
                // Consecutive fields of a page with the same title share one section.
                $previousNodes = $nodesByPage[$field['page']];
                $previous = $previousNodes === [] ? '' : (string) ($previousNodes[array_key_last($previousNodes)]['sectionTitle'] ?? '');
                if (mb_strtolower($previous) !== mb_strtolower($field['section'])) {
                    $id = 'bfQuickModeSection' . (count($sections) + 1);
                    $sections[$id] = $this->section($id, $field['section'], $field['section_description']);
                }
                $node['section'] = array_key_last($sections);
                $node['sectionTitle'] = $field['section'];
            }
            $nodesByPage[$field['page']][] = $node;
        }
        $pages = [];
        foreach ($nodesByPage as $number => $nodes) {
            foreach ($nodes as $key => $node) {
                unset($nodes[$key]['sectionTitle']);
            }
            $pages[] = [
                'attributes' => [
                    'class' => 'bfQuickModePageClass',
                    'id' => 'bfQuickModePage' . $number,
                    'mdata' => '{"deletable":true,"type":"page"}',
                ],
                'state' => 'open',
                'data' => ['title' => trim(Text::_('COM_BREEZINGFORMSNG_PAGE')) . ' ' . $number],
                'properties' => ['type' => 'page', 'pageNumber' => $number, 'pageIntro' => $pageIntros[$number] ?? ''],
                'children' => $this->nest($nodes, $sections),
            ];
        }

        return [
            // The editor chooses the properties panel from the class: a node without it shows an empty panel.
            'attributes' => ['class' => 'bfQuickModeRootClass', 'id' => 'bfQuickModeRoot', 'mdata' => '{"type":"root"}'],
            'state' => 'open',
            'data' => ['title' => $title],
            'properties' => [
                'type' => 'root',
                'name' => $name,
                'title' => $title,
                'description' => $description,
                'mailNotification' => false,
                'mailRecipient' => '',
                'submittedScriptCondidtion' => -1,
                'bfngManaged' => true,
                // Without these the site prints no button: same defaults and labels as a new form of the editor.
                'submitInclude' => true,
                'submitLabel' => Text::_('COM_BREEZINGFORMSNG_QM_DEFAULT_SUBMIT'),
                'cancelInclude' => false,
                'cancelLabel' => Text::_('COM_BREEZINGFORMSNG_QM_DEFAULT_RESET'),
                // Pages may be added later: the buttons only appear once there is a page to go to.
                'pagingInclude' => true,
                'pagingNextLabel' => Text::_('COM_BREEZINGFORMSNG_PROCESS_PAGENEXT'),
                'pagingPrevLabel' => Text::_('COM_BREEZINGFORMSNG_PROCESS_PAGEPREV'),
                'useDefaultErrors' => true,
            ],
            'children' => $pages,
        ];
    }

    /**
     * @param array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>} $field
     * @return array<string, mixed>
     */
    public function element(array $field, int $order): array
    {
        $type = match ($field['type']) {
            'text' => 'bfTextfield',
            'textarea' => 'bfTextarea',
            'number' => 'bfNumberInput',
            'select' => 'bfSelect',
            'radio' => 'bfRadioGroup',
            'checkbox_group' => 'bfCheckboxGroup',
            'checkbox' => 'bfCheckbox',
            'calendar' => 'bfCalendar',
            'file' => 'bfFile',
            'separator' => 'bfSeparator',
            'signature' => 'bfSignature',
            default => throw new ToolException('Unsupported field type.'),
        };
        if (in_array($field['type'], McpFormInputNormalizer::SIMPLE_TYPES, true)) {
            return $this->simpleElement($type, $field, $order);
        }
        $properties = [
            'type' => 'element',
            'bfType' => $type,
            'value' => $type === 'bfCheckbox' ? $field['value'] : $field['default_value'],
            'placeholder' => $field['placeholder'],
            'hint' => $field['hint'],
            'readonly' => $field['readonly'],
            'label' => $field['label'],
            'bfName' => $field['name'],
            'orderNumber' => $order,
            'tabIndex' => 0,
            'logging' => 1,
            'validationId' => 0,
            'validationCode' => '',
            'validationMessage' => '',
            'validationFunctionName' => '',
            'validationCondition' => 0,
            'initId' => 0,
            'initCode' => '',
            'initFunctionName' => '',
            'initCondition' => 0,
            'actionId' => 0,
            'actionCode' => '',
            'actionFunctionName' => '',
            'actionCondition' => 0,
            'dbId' => 0,
        ];
        if ($type === 'bfTextfield') {
            $properties['maxLength'] = $field['max_length'] > 0 ? $field['max_length'] : '';
            $properties['size'] = $field['size'];
            if ($field['widget'] !== '') {
                $properties['widget'] = $field['widget'];
                $properties = [...$properties, ...$field['widget_options']];
            }
            if ($field['mailback']) {
                $properties['mailback'] = true;
            }
        } elseif ($type === 'bfTextarea') {
            $properties['maxlength'] = $field['max_length'];
            $properties['showMaxlengthCounter'] = true;
            $properties['width'] = $field['width'];
            $properties['height'] = $field['height'];
        } elseif ($type === 'bfNumberInput') {
            $properties['maxLength'] = '';
            $properties['size'] = '';
            $properties['range'] = false;
            $properties['min'] = $field['min'];
            $properties['max'] = $field['max'];
            $properties['step'] = $field['step'];
        }
        if ($type === 'bfSelect') {
            $properties['multiple'] = $field['multiple'];
            $properties['list'] = $this->input->serializeChoices($field['options']);
            $properties['mailback'] = false;
        } elseif (in_array($type, ['bfRadioGroup', 'bfCheckboxGroup'], true)) {
            $properties['group'] = $this->input->serializeChoices($field['options']);
        } elseif ($type === 'bfCheckbox') {
            $properties['checked'] = $field['checked'];
            $properties['mailbackAccept'] = false;
            $properties['mailbackConnectWith'] = '';
        }
        if ($field['required']) {
            $check = RequiredAnswerValidator::requiredCheck($type);
            $properties['validationId'] = $this->input->requiredValidationScriptId($check);
            $properties['validationFunctionName'] = $check;
            $properties['validationCondition'] = 1;
            $properties['validationMessage'] = $field['required_message'];
            if (in_array($type, RequiredAnswerValidator::TYPES, true)) {
                // Shows the asterisk, and asks the server to check the answer as well as the browser.
                $properties['required'] = true;
                $properties[RequiredAnswerValidator::MARKER] = true;
            }
        }

        if ($field['validation'] !== '') {
            // A library validation takes the place of the standard non-empty check; the required flag keeps the asterisk.
            $properties['validationId'] = $this->input->requiredValidationScriptId($field['validation']);
            $properties['validationCode'] = '';
            $properties['validationFunctionName'] = $field['validation'];
            $properties['validationCondition'] = 1;
            $properties['validationMessage'] = $field['validation_message'] !== '' ? $field['validation_message'] : $field['required_message'];
            $properties['required'] = $field['required'];
        }

        return [
            'attributes' => [
                'class' => 'bfQuickModeElementClass',
                'id' => 'bfQuickModeElement' . $order . '_' . strtolower($field['name']),
                'mdata' => '{"deletable":true,"type":"element"}',
            ],
            'data' => ['title' => $field['label']],
            'properties' => $properties,
            'children' => [],
        ];
    }

    /**
     * A calendar, an upload, a separator or a signature, with the settings the editor gives a new one. The scripts
     * and the required option are not set.
     *
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    private function simpleElement(string $type, array $field, int $order): array
    {
        $properties = [
            'type' => 'element',
            'bfType' => $type,
            'label' => $field['label'],
            'labelPosition' => 'left',
            'bfName' => $field['name'],
            'orderNumber' => $order,
            'tabIndex' => 0,
            'logging' => $type !== 'bfSeparator',
            'hideLabel' => $type === 'bfSeparator',
            'required' => false,
            'hint' => $field['hint'],
            'off' => false,
            'readonly' => false,
            'hideInMailback' => $type === 'bfSeparator',
            'validationId' => 0,
            'validationCode' => '',
            'validationMessage' => '',
            'validationFunctionName' => '',
            'validationCondition' => 0,
            'initId' => 0,
            'initCode' => '',
            'initFunctionName' => '',
            'initCondition' => 0,
            'actionId' => 0,
            'actionCode' => '',
            'actionFunctionName' => '',
            'actionCondition' => 0,
            'dbId' => 0,
        ];
        if ($type === 'bfCalendar') {
            $properties += [
                'value' => '', 'format' => '%Y-%m-%d', 'size' => '', 'showTime' => false, 'timeFormat' => true,
                'singleHeader' => false, 'todayButton' => true, 'weekNumbers' => true, 'minYear' => '', 'maxYear' => '',
                'firstDay' => '1',
            ];
        } elseif ($type === 'bfFile') {
            $properties += [
                'uploadDirectory' => '{ff_uploads}', 'timestamp' => false, 'allowedFileExtensions' => $field['extensions'],
                'attachToUserMail' => false, 'attachToAdminMail' => true, 'html5' => false, 'flashUploader' => false,
                'flashUploaderMulti' => false, 'flashUploaderBytes' => 0, 'flashUploaderTransparent' => true,
                'flashUploaderWidth' => 64, 'flashUploaderHeight' => 64, 'useUrl' => false, 'useUrlDownloadDirectory' => '',
                'resize_target_width' => 0, 'resize_target_height' => 0, 'resize_type' => '', 'resize_bgcolor' => '#ffffff',
                'dropZone' => true,
            ];
        } elseif ($type === 'bfSeparator') {
            $properties += [
                'borderWidth' => '1', 'borderColor' => '#cccccc', 'marginTop' => '16', 'marginBottom' => '16',
                'marginLeft' => '0', 'marginRight' => '0', 'text' => '',
            ];
        } else {
            $properties['mailback'] = 1;
        }

        return [
            'attributes' => [
                'class' => 'bfQuickModeElementClass',
                'id' => 'bfQuickModeElement' . $order . '_' . strtolower($field['name']),
                'mdata' => '{"deletable":true,"type":"element"}',
            ],
            'data' => ['title' => $field['label']],
            'properties' => $properties,
            'children' => [],
        ];
    }

    /**
     * A section of a page, without its fields: the node of the section button of the editor, but of the
     * "fieldset" type, the one that shows its title (the "normal" type only shows the description).
     *
     * @return array<string, mixed>
     */
    public function section(string $id, string $title, string $description): array
    {
        return [
            'attributes' => [
                'class' => 'bfQuickModeSectionClass',
                'id' => $id,
                'mdata' => '{"deletable":true,"type":"section"}',
            ],
            'state' => 'open',
            'data' => ['title' => $title],
            'properties' => [
                'bfType' => 'section',
                'type' => 'section',
                'displayType' => 'breaks',
                'title' => $title,
                'name' => $id,
                'description' => $description,
                'off' => false,
            ],
            'children' => [],
        ];
    }

    /**
     * Puts the fields of a page that name a section (their "section" key, the id of a section of $sections)
     * inside it. The fields of a section must follow one another.
     *
     * @param list<array<string, mixed>> $nodes
     * @param array<string, array<string, mixed>> $sections
     * @return list<array<string, mixed>>
     * @throws ToolException
     */
    public function nest(array $nodes, array $sections): array
    {
        $children = [];
        $closed = [];
        $open = null;
        foreach ($nodes as $node) {
            $id = $node['section'] ?? null;
            unset($node['section']);
            if (!is_string($id) || !isset($sections[$id])) {
                if ($open !== null) {
                    $closed[$open] = true;
                }
                $open = null;
                $children[] = $node;
                continue;
            }
            if ($open !== $id) {
                if (isset($closed[$id])) {
                    throw new ToolException(sprintf(
                        'The fields of the section "%s" must stay together: another field is between them.',
                        (string) ($sections[$id]['properties']['title'] ?? $id)
                    ));
                }
                if ($open !== null) {
                    $closed[$open] = true;
                }
                $open = $id;
                $children[] = $sections[$id];
            }
            $last = array_key_last($children);
            $children[$last]['children'][] = $node;
        }

        return $children;
    }

    /**
     * Adds a field to the children of a flat page. A field with a "sectionTitle" joins the section of that title on
     * the page, right after its last field, or starts a new section at the end of the page.
     *
     * @param list<array<string, mixed>> $children
     * @param array<string, mixed> $node
     * @param array<string, array<string, mixed>> $sections
     */
    public function place(array &$children, array $node, array &$sections): void
    {
        $title = $node['sectionTitle'] ?? null;
        $description = $node['sectionDescription'] ?? '';
        unset($node['sectionTitle'], $node['sectionDescription']);
        if (!is_string($title)) {
            $children[] = $node;

            return;
        }

        $id = null;
        $last = null;
        foreach ($children as $index => $child) {
            $childSection = $child['section'] ?? null;
            if (
                is_string($childSection) && isset($sections[$childSection])
                && ($id === null || $childSection === $id)
                && mb_strtolower((string) $sections[$childSection]['properties']['title']) === mb_strtolower($title)
            ) {
                $id = $childSection;
                $last = $index;
            }
        }
        if ($id === null) {
            $highest = 0;
            foreach (array_keys($sections) as $existing) {
                if (preg_match('/^bfQuickModeSection([0-9]+)$/D', (string) $existing, $matches) === 1) {
                    $highest = max($highest, (int) $matches[1]);
                }
            }
            $id = 'bfQuickModeSection' . ($highest + 1);
            $sections[$id] = $this->section($id, $title, is_string($description) ? $description : '');
        }
        $node['section'] = $id;
        array_splice($children, $last === null ? count($children) : $last + 1, 0, [$node]);
    }

    /**
     * The tree with the fields of each section back on their page, each marked with its section id,
     * and the sections themselves. A section left without field is dropped.
     *
     * @param QuickModeTree $tree
     * @return array{0: QuickModeTree, 1: array<string, array<string, mixed>>}
     */
    public function flatten(array $tree): array
    {
        $sections = [];
        foreach ($tree['children'] as $pageIndex => $page) {
            $flat = [];
            foreach ($page['children'] as $node) {
                if (($node['properties']['type'] ?? null) !== 'section') {
                    $flat[] = $node;
                    continue;
                }
                $id = (string) $node['attributes']['id'];
                $children = $node['children'];
                $node['children'] = [];
                $sections[$id] = $node;
                foreach ($children as $child) {
                    $child['section'] = $id;
                    $flat[] = $child;
                }
            }
            $tree['children'][$pageIndex]['children'] = $flat;
        }

        return [$tree, $sections];
    }

    /**
     * @return QuickModeTree
     * @throws ToolException
     */
    public function managed(int $formId): array
    {
        $form = $this->options->getForm($formId);
        $template = $this->quickmode->getTemplateCode($formId);
        if (
            $form === null
            || (string) ($form->template_code_processed ?? '') !== 'QuickMode' || strlen($template) > 500000
        ) {
            throw new ToolException('Only QuickMode forms with a supported simple field structure can be edited here.');
        }

        $tree = json_decode($template, true);
        if (
            !is_array($tree) || !is_array($tree['attributes'] ?? null)
            || ($tree['attributes']['id'] ?? null) !== 'bfQuickModeRoot'
            || !is_array($tree['properties'] ?? null) || !is_array($tree['children'] ?? null) || $tree['children'] === []
            || ($tree['properties']['type'] ?? null) !== 'root'
            || !is_array($tree['children'])
        ) {
            throw new ToolException('This QuickMode form has an unsupported root structure.');
        }
        if (
            ($tree['properties']['submittedScriptCondidtion'] ?? -1) != -1
            && !is_string($tree['properties']['submittedScriptCode'] ?? null)
        ) {
            throw new ToolException('This form has an incomplete submitted script configuration.');
        }

        $elementIds = [];
        $quickmodeIds = [];
        $pageIds = [];
        foreach ($tree['children'] as $pageIndex => $page) {
            if (!is_array($page) || !is_array($page['attributes'] ?? null) || !is_array($page['properties'] ?? null)) {
                throw new ToolException('This form has a malformed page that the MCP field editor cannot safely preserve.');
            }
            $pageId = $this->input->stringValue($page['attributes']['id'] ?? '');
            if (
                $pageId !== 'bfQuickModePage' . ((int) $pageIndex + 1)
                || !preg_match('/^bfQuickModePage[1-9][0-9]*$/D', $pageId)
                || isset($pageIds[$pageId])
                || ($page['properties']['type'] ?? null) !== 'page' || !is_array($page['children'] ?? null)
            ) {
                throw new ToolException('This form has a page structure that the MCP field editor cannot safely preserve.');
            }
            $pageIds[$pageId] = true;

            foreach ($this->pageElements($page['children'], $quickmodeIds) as $node) {
                if (!is_array($node)) {
                    throw new ToolException('This form contains a malformed field that cannot be safely preserved.');
                }
                $properties = $node['properties'] ?? null;
                if (!is_array($node['attributes'] ?? null) || !is_array($properties)) {
                    throw new ToolException('This form contains a malformed field that cannot be safely preserved.');
                }
                $nodeId = $node['attributes']['id'] ?? null;
                $requiredProperties = [
                    'type', 'bfType', 'label', 'bfName', 'orderNumber', 'tabIndex', 'logging',
                    'validationId', 'validationCode', 'validationMessage', 'validationFunctionName', 'validationCondition',
                    'initId', 'initCode', 'initFunctionName', 'initCondition', 'actionId', 'actionFunctionName', 'dbId',
                ];
                if (
                    !is_string($nodeId) || isset($quickmodeIds[$nodeId])
                    || ($properties['type'] ?? null) !== 'element'
                    || !in_array($properties['bfType'] ?? null, [...self::EDITABLE_TYPES, ...self::PRESERVED_TYPES], true)
                    || array_diff($requiredProperties, array_keys($properties)) !== []
                    || (in_array($properties['bfType'], self::EDITABLE_TYPES, true) && !array_key_exists('value', $properties))
                    || !is_array($node['children'] ?? null) || $node['children'] !== []
                ) {
                    throw new ToolException('This form contains an unsupported field or nested structure the MCP field editor cannot safely preserve.');
                }
                $dbId = $this->input->intValue($properties['dbId'] ?? 0);
                $fieldName = trim($this->input->stringValue($properties['bfName'] ?? ''));
                if (
                    $dbId <= 0 || isset($elementIds[$dbId]) || $fieldName === '' || mb_strlen($fieldName) > 255
                    || preg_match('/[\x00-\x1F\x7F]/u', $fieldName)
                    || (in_array($properties['bfType'], self::EDITABLE_TYPES, true)
                        && !(is_string($properties['value'])
                            || ($properties['bfType'] === 'bfNumberInput' && (is_int($properties['value']) || is_float($properties['value'])))))
                    || !is_string($properties['label'])
                    || mb_strlen($properties['label']) > 255
                    || mb_strlen($this->input->stringValue($properties['placeholder'] ?? '')) > 255
                ) {
                    throw new ToolException('This form has a field identity or text value that cannot be safely edited through MCP.');
                }
                $choiceProperty = match ($properties['bfType']) {
                    'bfSelect' => 'list',
                    'bfRadioGroup', 'bfCheckboxGroup' => 'group',
                    default => null,
                };
                if (
                    $choiceProperty !== null && (!is_string($properties[$choiceProperty] ?? null)
                    || ($properties['bfType'] === 'bfSelect'
                        && (!is_bool($properties['multiple'] ?? null) || !is_bool($properties['mailback'] ?? null))))
                ) {
                    throw new ToolException('This form has a malformed choice field that cannot be safely edited through MCP.');
                }
                if (
                    $properties['bfType'] === 'bfCheckbox'
                    && (!is_bool($properties['checked'] ?? null) || !is_string($properties['mailbackConnectWith'] ?? null)
                        || !is_bool($properties['mailbackAccept'] ?? null))
                ) {
                    throw new ToolException('This form has a malformed checkbox that cannot be safely edited through MCP.');
                }
                $elementIds[$dbId] = true;
                $quickmodeIds[$nodeId] = true;
            }
        }

        $this->assertManagedShape($tree);

        return $tree;
    }

    /**
     * The fields of a page, those inside its sections included, once its sections are checked: a section holds
     * only fields, has a text title and an id of its own.
     *
     * @param array<mixed> $children
     * @param array<string, true> $ids Ids met so far.
     * @return list<mixed>
     * @throws ToolException
     */
    private function pageElements(array $children, array &$ids): array
    {
        $elements = [];
        foreach ($children as $node) {
            if (!is_array($node) || ($node['properties']['type'] ?? null) !== 'section') {
                $elements[] = $node;
                continue;
            }
            $id = $node['attributes']['id'] ?? null;
            $properties = $node['properties'];
            if (
                !is_array($node['attributes'] ?? null) || !is_string($id) || isset($ids[$id])
                || !in_array($properties['bfType'] ?? null, ['normal', 'section'], true)
                || !is_string($properties['title'] ?? null) || mb_strlen($properties['title']) > 255
                || !is_string($properties['description'] ?? '') || !is_array($node['children'] ?? null)
                || !array_is_list($node['children'])
            ) {
                throw new ToolException('This form has a section that the MCP field editor cannot safely preserve.');
            }
            foreach ($node['children'] as $child) {
                if (is_array($child) && ($child['properties']['type'] ?? null) === 'section') {
                    throw new ToolException('This form has sections inside sections, which the MCP field editor cannot safely preserve.');
                }
            }
            $ids[$id] = true;
            array_push($elements, ...$node['children']);
        }

        return $elements;
    }

    /**
     * @param array<string, mixed> $tree
     * @phpstan-assert QuickModeTree $tree
     * @throws ToolException
     */
    private function assertManagedShape(array $tree): void
    {
        if (
            !is_array($tree['attributes'] ?? null)
            || !is_string($tree['attributes']['id'] ?? null)
            || !is_array($tree['properties'] ?? null)
            || !is_array($tree['children'] ?? null)
            || !array_is_list($tree['children'])
        ) {
            throw new ToolException('This QuickMode form has an unsupported root structure.');
        }

        foreach ($tree['children'] as $page) {
            if (
                !is_array($page)
                || !is_array($page['attributes'] ?? null)
                || !is_string($page['attributes']['id'] ?? null)
                || !is_array($page['properties'] ?? null)
                || !is_array($page['children'] ?? null)
                || !array_is_list($page['children'])
            ) {
                throw new ToolException('This form has a malformed page that the MCP field editor cannot safely preserve.');
            }

            $nodes = [];
            foreach ($page['children'] as $node) {
                if (is_array($node) && ($node['properties']['type'] ?? null) === 'section' && is_array($node['children'] ?? null)) {
                    array_push($nodes, ...$node['children']);
                    continue;
                }
                $nodes[] = $node;
            }
            foreach ($nodes as $node) {
                if (
                    !is_array($node)
                    || !is_array($node['attributes'] ?? null)
                    || !is_string($node['attributes']['id'] ?? null)
                    || !is_array($node['properties'] ?? null)
                    || !is_array($node['children'] ?? null)
                    || $node['children'] !== []
                ) {
                    throw new ToolException('This form contains a malformed field that cannot be safely preserved.');
                }
            }
        }
    }
}
