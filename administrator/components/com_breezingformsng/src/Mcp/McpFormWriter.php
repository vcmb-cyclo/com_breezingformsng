<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormOptionsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\QuickmodeModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ContentBuilderFormSync;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ItemName;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Creates forms and applies bounded, permission-checked updates through MCP.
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
final class McpFormWriter
{
    private readonly McpFormInputNormalizer $input;
    private readonly McpQuickModeTree $tree;
    private readonly McpFieldUpdateValidator $fieldUpdates;
    private readonly McpPageSectionEditor $pageEditor;

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly FormOptionsModel $options,
        private readonly FormModel $forms,
        private readonly QuickmodeModel $quickmode
    ) {
        $this->input = new McpFormInputNormalizer($db);
        $this->tree = new McpQuickModeTree($options, $quickmode, $this->input);
        $this->fieldUpdates = new McpFieldUpdateValidator($this->input);
        $this->pageEditor = new McpPageSectionEditor($this->input);
    }

    private function stringValue(mixed $value): string
    {
        return $this->input->stringValue($value);
    }

    private function intValue(mixed $value): int
    {
        return $this->input->intValue($value);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{id: int, name: string, title: string, published: false, field_count: int, versioned: bool, warnings?: list<string>}
     * @throws ToolException
     */
    public function create(array $arguments, User $user): array
    {
        if (!$user->authorise('core.create', 'com_breezingformsng')) {
            throw new ToolException('You are not allowed to create forms.');
        }

        $name = trim($this->stringValue($arguments['name'] ?? null));
        $title = trim($this->stringValue($arguments['title'] ?? null));
        if ($name === '' || $title === '') {
            throw new ToolException('Form name and title must not be empty.');
        }

        if (ItemName::problem($name) !== null) {
            throw new ToolException('The form name may only contain letters, digits and underscores.');
        }

        $description = trim($this->stringValue($arguments['description'] ?? ''));
        $pageIntro = $this->normalizePageIntro($arguments['page_intro'] ?? '');
        $fields = $this->normalizeFields($arguments['fields'] ?? []);
        $pageCount = $arguments['pages'] ?? 0;
        if (!is_int($pageCount) || $pageCount < 0 || $pageCount > 10) {
            throw new ToolException('The number of pages must be between 1 and 10.');
        }
        $pageIntros = [];
        $introItems = $arguments['page_intros'] ?? [];
        if (!is_array($introItems) || !array_is_list($introItems) || count($introItems) > 10) {
            throw new ToolException('Page intros must be a list of at most 10 items.');
        }
        foreach ($introItems as $item) {
            if (
                !is_array($item) || !is_int($item['page'] ?? null) || $item['page'] < 1 || $item['page'] > 10
                || !array_key_exists('intro', $item) || isset($pageIntros[$item['page']])
            ) {
                throw new ToolException('Each page intro must give a different page number from 1 to 10 and its intro text.');
            }
            $pageIntros[$item['page']] = $this->normalizePageIntro($item['intro']);
        }
        foreach ($fields as $field) {
            if ($field['page'] > 10) {
                throw new ToolException('A form can be created with at most 10 pages.');
            }
        }
        $warnings = [];
        $this->db->transactionStart();
        try {
            $id = $this->quickmode->save(0, $this->quickmodeTree($name, $title, $description, $fields, $pageIntro, $pageIntros, $pageCount), 0, false);
            $warnings = $this->codeWarnings();
            $versioned = $this->recordVersion($id);
            $this->db->transactionCommit();
        } catch (\Throwable $e) {
            $this->db->transactionRollback();
            throw $e;
        }

        return [
            'id' => $id,
            'name' => $name,
            'title' => $title,
            'published' => false,
            'field_count' => count($fields),
            'versioned' => $versioned,
        ] + $warnings;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{id: int, name: string, title: string, published: bool, settings: array{width: int, widthmode: int, height: int, heightmode: int, autoheight: bool, email_notifications: bool}, versioned: bool}
     * @throws ToolException
     */
    public function update(array $arguments, User $user): array
    {
        if (!$user->authorise('core.edit', 'com_breezingformsng')) {
            throw new ToolException('You are not allowed to edit forms.');
        }

        $id = $this->intValue($arguments['id'] ?? null);
        $form = $this->options->getForm($id);
        if ($form === null || (int) $form->published === -2) {
            throw new ToolException('Form not found or cannot be edited.');
        }

        $data = ['id' => $id];
        foreach (['name', 'title', 'description'] as $field) {
            if (!array_key_exists($field, $arguments)) {
                continue;
            }

            $value = trim($this->stringValue($arguments[$field]));
            if ($field !== 'description' && $value === '') {
                throw new ToolException(sprintf('Form %s must not be empty.', $field));
            }
            $data[$field] = $value;
        }

        foreach (['width', 'widthmode', 'height', 'heightmode', 'autoheight'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $data[$field] = $arguments[$field];
            }
        }

        if (array_key_exists('email_notifications', $arguments)) {
            $data['emailntf'] = $arguments['email_notifications'] ? 1 : 0;
        }
        if (array_key_exists('notification_recipient', $arguments)) {
            $recipient = trim($this->stringValue($arguments['notification_recipient']));
            if ($recipient !== '' && filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw new ToolException('The notification recipient must be one valid email address.');
            }
            $data['emailadr'] = $recipient;
        }
        if (array_key_exists('email_notifications', $arguments) || array_key_exists('notification_recipient', $arguments)) {
            $notificationsEnabled = (bool) ($data['emailntf'] ?? $form->emailntf);
            $recipient = $this->stringValue($data['emailadr'] ?? $form->emailadr);
            if ($notificationsEnabled && filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw new ToolException('Set one valid notification recipient before enabling administrator notification emails.');
            }
        }

        if (array_key_exists('published', $arguments)) {
            if (!$user->authorise('core.edit.state', 'com_breezingformsng')) {
                throw new ToolException('You are not allowed to publish or unpublish forms.');
            }
            $data['published'] = $arguments['published'] ? 1 : 0;
        }

        if (array_key_exists('width', $data) || array_key_exists('widthmode', $data)) {
            $width = $this->intValue($data['width'] ?? $form->width);
            $widthMode = $this->intValue($data['widthmode'] ?? $form->widthmode);
            $minimumWidth = $widthMode === 1 ? 1 : 100;
            $maximumWidth = $widthMode === 1 ? 100 : 2000;
            if ($width < $minimumWidth || $width > $maximumWidth) {
                throw new ToolException(sprintf('The width must be between %d and %d for the selected width mode.', $minimumWidth, $maximumWidth));
            }
        }

        $theme = null;
        if (array_key_exists('theme', $arguments)) {
            $theme = $this->normalizeTheme($arguments['theme'], $id);
        }

        if (count($data) === 1 && $theme === null) {
            throw new ToolException('Give at least one form metadata or settings change to update.');
        }

        if ((int) ($form->checked_out ?? 0) > 0) {
            throw new ToolException('The form is already checked out and cannot be edited now.');
        }

        if (!$this->forms->checkout($id)) {
            throw new ToolException('The form is checked out by another user and cannot be edited now.');
        }

        try {
            $versioning = new FormVersioning($this->db, $this->forms);
            $versioning->keepOrigin($id);
            $this->options->saveForm($data);
            $this->syncQuickModeRoot($id, $data, $theme);

            try {
                $versioning->record($id);
                $versioned = true;
            } catch (\Throwable) {
                // The metadata has been saved; report the history failure without
                // claiming that the mutation itself failed.
                $versioned = false;
            }
        } finally {
            $this->forms->checkin($id);
        }

        return [
            'id' => $id,
            'name' => array_key_exists('name', $data) ? $data['name'] : (string) $form->name,
            'title' => array_key_exists('title', $data) ? $data['title'] : (string) $form->title,
            'published' => (int) ($data['published'] ?? $form->published) === 1,
            'settings' => [
                'width' => (int) ($data['width'] ?? $form->width),
                'widthmode' => (int) ($data['widthmode'] ?? $form->widthmode),
                'height' => (int) ($data['height'] ?? $form->height),
                'heightmode' => (int) ($data['heightmode'] ?? $form->heightmode),
                'autoheight' => (bool) ($data['autoheight'] ?? $form->autoheight),
                'email_notifications' => (bool) ($data['emailntf'] ?? $form->emailntf),
            ],
            'theme' => $theme ?? $this->currentTheme($id),
            'versioned' => $versioned,
        ];
    }

    /**
     * The Bootstrap theme to apply: one installed on this site, or an empty string for the default look.
     *
     * @throws ToolException
     */
    private function normalizeTheme(mixed $theme, int $formId): string
    {
        if (!is_string($theme)) {
            throw new ToolException('The theme must be a text value.');
        }
        $theme = trim($theme);
        $available = $this->quickmode->getThemesBootstrap();
        if ($theme !== '' && !in_array($theme, $available, true)) {
            throw new ToolException(sprintf('Unknown theme. Available themes: %s.', implode(', ', $available)));
        }
        $tree = json_decode($this->quickmode->getTemplateCode($formId), true);
        if (!is_array($tree) || !is_array($tree['properties'] ?? null)) {
            throw new ToolException('Only QuickMode forms can use a theme.');
        }

        return $theme;
    }

    private function currentTheme(int $formId): string
    {
        $tree = json_decode($this->quickmode->getTemplateCode($formId), true);
        $properties = is_array($tree) && is_array($tree['properties'] ?? null) ? $tree['properties'] : [];

        return ($properties['themebootstrapThemeEngine'] ?? '') === 'bootstrap'
            ? $this->stringValue($properties['themebootstrap'] ?? '')
            : '';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{id: int, added: list<string>, updated: list<string>, removed: list<string>, pages_added: int, pages_updated: list<int>, pages_removed: list<int>, sections_updated: list<string>, visibility_rules_updated: bool, visibility_rule_count: int, pages_reordered: bool, field_pages_reordered: list<int>, field_count: int, version: ?int, versioned: bool, contentbuilder_synced: bool, warnings?: list<string>}
     * @throws ToolException
     */
    public function manageFields(array $arguments, User $user): array
    {
        if (!$user->authorise('core.edit', 'com_breezingformsng')) {
            throw new ToolException('You are not allowed to edit forms.');
        }

        $id = $this->intValue($arguments['id'] ?? null);
        $pagesToAdd = $arguments['add_pages'] ?? 0;
        if (!is_int($pagesToAdd) || $pagesToAdd < 0 || $pagesToAdd > 10) {
            throw new ToolException('At most 10 QuickMode pages can be added per call.');
        }
        $pagesToRemove = $arguments['remove_pages'] ?? [];
        if (!is_array($pagesToRemove) || !array_is_list($pagesToRemove) || count($pagesToRemove) > 10) {
            throw new ToolException('Page removals must be a list of at most 10 page numbers.');
        }
        if ($pagesToAdd > 0 && $pagesToRemove !== []) {
            throw new ToolException('Add pages and remove pages in separate calls so page numbers remain unambiguous.');
        }
        $pageUpdates = $arguments['update_pages'] ?? [];
        if (!is_array($pageUpdates) || !array_is_list($pageUpdates) || count($pageUpdates) > 10) {
            throw new ToolException('Page updates must be a list of at most 10 items.');
        }
        $visibilityRulesProvided = array_key_exists('visibility_rules', $arguments);
        $visibilityRules = $arguments['visibility_rules'] ?? [];
        if (!is_array($visibilityRules) || !array_is_list($visibilityRules) || count($visibilityRules) > 30) {
            throw new ToolException('Visibility rules must be a list of at most 30 rules.');
        }
        $form = $this->options->getForm($id);
        if ($form === null || (int) $form->published === -2) {
            throw new ToolException('Form not found or cannot be edited.');
        }

        $reorderPages = array_key_exists('page_order', $arguments);
        $reorderFields = array_key_exists('field_order', $arguments);
        $reorder = $reorderPages || $reorderFields;
        // The server fills the arguments left out with their empty default: only a real change counts.
        $changes = array_filter(
            array_diff_key($arguments, ['id' => 1, 'expected_version' => 1, 'page_order' => 1, 'field_order' => 1]),
            static fn (mixed $value, string $name): bool => $name === 'visibility_rules' || ($value !== 0 && $value !== []),
            ARRAY_FILTER_USE_BOTH
        );
        if ($reorder && $changes !== []) {
            throw new ToolException('Reorder in a call of its own, without other field or page changes.');
        }
        if ($reorderPages && $reorderFields) {
            throw new ToolException('Reorder pages and fields in separate calls so page numbers remain unambiguous.');
        }
        if (array_key_exists('expected_version', $arguments)) {
            if (!is_int($arguments['expected_version']) || $arguments['expected_version'] < 0) {
                throw new ToolException('The expected version must be the version number returned when reading the form.');
            }
            if ($arguments['expected_version'] !== (int) ($form->version ?? 0)) {
                throw new ToolException(sprintf(
                    'The form is now at version %d; read it again and retry.',
                    (int) ($form->version ?? 0)
                ));
            }
        } elseif ($reorder) {
            throw new ToolException('Give the expected_version returned when reading the form to reorder it.');
        }

        $tree = $this->managedTree($id);
        $originalTree = $tree;
        // The fields are handled on their page, whatever their section; the sections are put back when saving.
        [$tree, $sectionNodes] = $this->tree->flatten($tree);
        $flatTree = $tree;
        $current = [];
        $currentPages = [];
        $currentNodeIds = [];
        $currentFieldNames = [];
        foreach ($tree['children'] as $pageIndex => $page) {
            foreach ($page['children'] as $node) {
                $properties = $node['properties'];
                $key = strtolower($this->stringValue($properties['bfName'] ?? null));
                if (isset($current[$key])) {
                    throw new ToolException('This form has duplicate field names and cannot be safely edited through MCP.');
                }
                $current[$key] = $properties;
                $currentPages[$key] = $pageIndex + 1;
                $currentNodeIds[$key] = $this->stringValue($node['attributes']['id'] ?? null);
                $currentFieldNames[] = $this->stringValue($properties['bfName'] ?? null);
            }
        }
        $existingVisibility = McpVisibilityRules::read(
            $tree['properties']['toggleFields'] ?? '',
            $currentFieldNames
        );
        if ($visibilityRulesProvided && !$existingVisibility['supported']) {
            throw new ToolException('This form has visibility rules that MCP cannot safely preserve. Edit them in the QuickMode editor.');
        }

        $add = $this->normalizeFields($arguments['add'] ?? []);
        $targetPageCount = count($tree['children']) + $pagesToAdd;
        $pageIntroByNumber = [];
        foreach ($pageUpdates as $pageUpdate) {
            if (
                !is_array($pageUpdate) || !is_int($pageUpdate['page'] ?? null)
                || $pageUpdate['page'] < 1 || $pageUpdate['page'] > $targetPageCount
                || !array_key_exists('intro', $pageUpdate)
            ) {
                throw new ToolException('Each page update must identify an existing or newly added page and provide its intro text.');
            }
            $pageNumber = $pageUpdate['page'];
            if (isset($pageIntroByNumber[$pageNumber])) {
                throw new ToolException('A page can only be updated once per call.');
            }
            $pageIntroByNumber[$pageNumber] = $this->normalizePageIntro($pageUpdate['intro']);
        }
        foreach ($add as $field) {
            if ($field['page'] > $targetPageCount) {
                throw new ToolException(sprintf('Page %d does not exist on this form.', $field['page']));
            }
        }
        $sectionUpdates = $arguments['update_sections'] ?? [];
        if (!is_array($sectionUpdates) || !array_is_list($sectionUpdates) || count($sectionUpdates) > 30) {
            throw new ToolException('Section updates must be a list of at most 30 items.');
        }
        foreach ($sectionUpdates as $sectionUpdate) {
            if (
                !is_array($sectionUpdate) || !is_int($sectionUpdate['page'] ?? null)
                || $sectionUpdate['page'] < 1 || $sectionUpdate['page'] > $targetPageCount
                || !is_string($sectionUpdate['title'] ?? null)
                || !array_key_exists('new_title', $sectionUpdate) && !array_key_exists('description', $sectionUpdate)
            ) {
                throw new ToolException('Each section update must give the page and the current title of the section, and a new title or a description.');
            }
        }
        $updates = $arguments['update'] ?? [];
        $removals = $arguments['remove'] ?? [];
        if (
            !is_array($updates) || !array_is_list($updates) || count($updates) > 30
            || !is_array($removals) || !array_is_list($removals) || count($removals) > 30
        ) {
            throw new ToolException('Field updates and removals must be lists of at most 30 items.');
        }
        if (
            $add === [] && $updates === [] && $removals === [] && $pagesToAdd === 0
            && $pagesToRemove === [] && $pageIntroByNumber === [] && $sectionUpdates === []
            && !$visibilityRulesProvided && !$reorder
        ) {
            throw new ToolException('Give at least one field or page change to make.');
        }

        $addedNameKeys = array_fill_keys(array_map(static fn (array $field): string => strtolower($field['name']), $add), true);
        [$updateByName, $renameTargets] = $this->fieldUpdates->validate($updates, $current, $currentNodeIds, $addedNameKeys, $targetPageCount);

        if ($renameTargets !== []) {
            $this->assertFieldsCanBeRenamed($form, $tree);
            if ($this->submissionCount($id) > 0) {
                throw new ToolException('Fields cannot be renamed while the form has submissions.');
            }
        }

        $removeByName = [];
        foreach ($removals as $name) {
            if (!is_string($name)) {
                throw new ToolException('Field removals must identify fields by name.');
            }
            $name = trim($name);
            $key = strtolower($name);
            if (!isset($current[$key]) || isset($removeByName[$key])) {
                throw new ToolException('Every removed field must identify a different existing field by name.');
            }
            if (isset($updateByName[$key])) {
                throw new ToolException('A field cannot be updated and removed in the same call.');
            }
            if (!in_array($current[$key]['bfType'] ?? '', McpQuickModeTree::EDITABLE_TYPES, true)) {
                throw new ToolException('Hidden fields, buttons, calendars, file uploads and separators cannot be removed through MCP; edit them in the QuickMode editor.');
            }
            $removeByName[$key] = $name;
        }

        foreach ($add as $field) {
            $key = strtolower($field['name']);
            if (isset($current[$key])) {
                throw new ToolException('A field with that name already exists.');
            }
        }

        if ($removeByName !== []) {
            $recordCount = $this->submissionCount($id);
            if ($recordCount > 0) {
                throw new ToolException('Fields cannot be removed while the form has submissions; existing records are preserved.');
            }
        }
        if (
            array_filter($updateByName, static fn (array $change): bool => array_key_exists('options', $change)
            || array_key_exists('multiple', $change) || array_key_exists('value', $change)) !== []
            && $this->submissionCount($id) > 0
        ) {
            throw new ToolException('Choice settings and checkbox values cannot be changed while the form has submissions; historical values are preserved.');
        }

        $removePageSet = [];
        foreach ($pagesToRemove as $pageNumber) {
            if (
                !is_int($pageNumber) || $pageNumber < 1 || $pageNumber > count($tree['children'])
                || isset($removePageSet[$pageNumber])
            ) {
                throw new ToolException('Every removed page must identify a different existing page number.');
            }
            $removePageSet[$pageNumber] = true;
        }
        if (count($removePageSet) >= count($tree['children'])) {
            throw new ToolException('A QuickMode form must keep at least one page.');
        }
        if (array_intersect_key($pageIntroByNumber, $removePageSet) !== []) {
            throw new ToolException('A page cannot be updated and removed in the same call.');
        }
        if ($removePageSet !== [] && $this->submissionCount($id) > 0) {
            throw new ToolException('Pages cannot be removed while the form has submissions; historical page structure is preserved.');
        }

        /** @var list<QuickModePage> $resultPages */
        $resultPages = [];
        /** @var array<int, list<QuickModeElement>> $movedFields */
        $movedFields = [];
        /** @var list<string> $allFields */
        $allFields = [];
        /** @var list<string> $updated */
        $updated = [];
        /** @var list<string> $removed */
        $removed = [];
        foreach ($tree['children'] as $pageIndex => $page) {
            $result = [];
            foreach ($page['children'] as $node) {
                $key = strtolower($this->stringValue($node['properties']['bfName'] ?? null));
                if (isset($removeByName[$key])) {
                    $removed[] = $this->stringValue($node['properties']['bfName'] ?? null);
                    continue;
                }
                if (isset($updateByName[$key])) {
                    $change = $updateByName[$key];
                    if (isset($change['type'])) {
                        $node['properties']['bfType'] = $change['type'] === 'text' ? 'bfTextfield' : 'bfTextarea';
                    }
                    foreach (['label', 'placeholder'] as $property) {
                        if (array_key_exists($property, $change)) {
                            $node['properties'][$property] = $change[$property];
                        }
                    }
                    if (array_key_exists('label', $change)) {
                        $node['data']['title'] = $change['label'];
                        if (($node['properties']['bfType'] ?? '') === 'bfSubmitButton') {
                            // The text shown on a button is its value.
                            $node['properties']['value'] = $change['label'];
                        }
                    }
                    if (array_key_exists('hint', $change)) {
                        $node['properties']['hint'] = $change['hint'];
                    }
                    if (array_key_exists('allowed_extensions', $change)) {
                        $node['properties']['allowedFileExtensions'] = $change['allowed_extensions'];
                    }
                    if (array_key_exists('widget', $change)) {
                        $node['properties']['widget'] = $change['widget'];
                    }
                    if (isset($change['widgetOptions'])) {
                        /** @var array<string, string|int> $widgetOptions */
                        $widgetOptions = $change['widgetOptions'];
                        $node['properties'] = [...$node['properties'], ...$widgetOptions];
                    }
                    if (array_key_exists('mailback', $change)) {
                        $node['properties']['mailback'] = $change['mailback'];
                    }
                    if (isset($change['requiredConfig'])) {
                        /**
                         * @var array{required: bool, message: string, requested: bool, library?: bool} $requiredConfig
                         */
                        $requiredConfig = $change['requiredConfig'];
                        $this->applyRequiredConfiguration($node['properties'], $requiredConfig);
                    }
                    // As on creation, an explicit library validation takes precedence over the required check.
                    if (array_key_exists('validation', $change)) {
                        if ($change['validation'] === '') {
                            $node['properties']['validationId'] = 0;
                            $node['properties']['validationCode'] = '';
                            $node['properties']['validationFunctionName'] = '';
                            $node['properties']['validationCondition'] = 0;
                            $node['properties']['validationMessage'] = '';
                            if (($node['properties']['required'] ?? false) === true) {
                                // The field stays required: the standard check takes the validation's place.
                                $requiredCheck = RequiredAnswerValidator::requiredCheck($this->stringValue($node['properties']['bfType'] ?? ''));
                                $node['properties']['validationId'] = $this->requiredValidationScriptId($requiredCheck);
                                $node['properties']['validationFunctionName'] = $requiredCheck;
                                $node['properties']['validationCondition'] = 1;
                            }
                        } else {
                            $node['properties']['validationId'] = $this->requiredValidationScriptId(
                                Cast::string($change['validation'])
                            );
                            $node['properties']['validationCode'] = '';
                            $node['properties']['validationFunctionName'] = $change['validation'];
                            $node['properties']['validationCondition'] = 1;
                            $node['properties']['validationMessage'] = $change['validation_message'];
                        }
                    }
                    foreach (['size', 'width', 'height', 'min', 'max', 'step'] as $property) {
                        if (array_key_exists($property, $change)) {
                            $node['properties'][$property] = $change[$property];
                        }
                    }
                    if (array_key_exists('readonly', $change)) {
                        $node['properties']['readonly'] = $change['readonly'];
                    }
                    if (array_key_exists('default_value', $change)) {
                        $node['properties']['value'] = $change['default_value'];
                    }
                    if (array_key_exists('max_length', $change) || isset($change['type'])) {
                        $oldType = $current[$key]['bfType'];
                        $newType = $change['type'] ?? ($oldType === 'bfTextfield' ? 'text' : 'textarea');
                        $length = $change['max_length'] ?? $this->intValue($node['properties'][$oldType === 'bfTextfield' ? 'maxLength' : 'maxlength'] ?? 0);
                        if ($newType === 'text') {
                            $node['properties']['maxLength'] = $length > 0 ? $length : '';
                            unset($node['properties']['maxlength']);
                        } else {
                            $node['properties']['maxlength'] = $length;
                            $node['properties']['showMaxlengthCounter'] = (bool) ($node['properties']['showMaxlengthCounter'] ?? true);
                            unset($node['properties']['maxLength']);
                        }
                    }
                    if (array_key_exists('options', $change)) {
                        $choiceProperty = $node['properties']['bfType'] === 'bfSelect' ? 'list' : 'group';
                        /** @var list<array{label: string, value: string, selected: bool}> $choices */
                        $choices = $change['options'];
                        $node['properties'][$choiceProperty] = $this->serializeChoices($choices);
                    }
                    foreach (['multiple', 'checked', 'value'] as $property) {
                        if (array_key_exists($property, $change)) {
                            $node['properties'][$property] = $change[$property];
                        }
                    }
                    if (isset($change['new_name'])) {
                        $node['properties']['bfName'] = $change['new_name'];
                        if (preg_match('/^(bfQuickModeElement[1-9][0-9]*)_/', $this->stringValue($node['attributes']['id'] ?? null), $matches) === 1) {
                            $node['attributes']['id'] = $matches[1] . '_' . strtolower(Cast::string($change['new_name']));
                        }
                    }
                    $targetPage = $change['page'] ?? $currentPages[$key];
                    $sectionChange = array_key_exists('section', $change);
                    if ($targetPage !== $pageIndex + 1 || $sectionChange) {
                        // A field that changes page or section leaves its section; it joins another one by title.
                        unset($node['section']);
                        if ($sectionChange && $change['section'] !== '') {
                            $node['sectionTitle'] = $change['section'];
                        }
                        $movedFields[Cast::int($targetPage) - 1][] = $node;
                        $updated[] = $this->stringValue($node['properties']['bfName'] ?? null);
                        continue;
                    }
                    $updated[] = $this->stringValue($node['properties']['bfName'] ?? null);
                }
                $result[] = $node;
            }
            $page['children'] = $result;
            $resultPages[] = $page;
        }

        $resultPages = $this->pageEditor->appendBlankPages($resultPages, $pagesToAdd);
        [$resultPages, $pagesUpdated] = $this->pageEditor->updateIntros($resultPages, $pageIntroByNumber);

        foreach ($resultPages as $pageKey => &$page) {
            $pageIndex = (int) $pageKey;
            $pageNodes = $page['children'] ?? [];
            foreach ($movedFields[$pageIndex] ?? [] as $node) {
                $this->tree->place($pageNodes, $node, $sectionNodes);
            }
            foreach ($add as $field) {
                if ($field['page'] === $pageIndex + 1) {
                    $node = $this->elementNode($field, count($pageNodes) + 1);
                    if ($field['section'] !== '') {
                        $node['sectionTitle'] = $field['section'];
                        $node['sectionDescription'] = $field['section_description'];
                    }
                    $this->tree->place($pageNodes, $node, $sectionNodes);
                }
            }
            $page['children'] = $pageNodes;
            if (!isset($page['children']) || !is_array($page['children'])) {
                throw new ToolException('This form has a malformed page that cannot be safely saved.');
            }
            foreach ($page['children'] as $index => &$node) {
                if (!is_array($node) || !is_array($node['properties'] ?? null)) {
                    throw new ToolException('This form has a malformed field that cannot be safely saved.');
                }
                $node['properties']['orderNumber'] = $index + 1;
                $allFields[] = $this->stringValue($node['properties']['bfName'] ?? null);
            }
            unset($node);
        }
        unset($page);

        $sectionsUpdated = $this->pageEditor->updateSections($sectionUpdates, $resultPages, $sectionNodes);
        [$resultPages, $pagesRemoved] = $this->pageEditor->removePages($resultPages, $removePageSet);
        if ($visibilityRulesProvided) {
            $tree['properties']['toggleFields'] = McpVisibilityRules::serialize($visibilityRules, $allFields);
        } elseif ($renameTargets !== [] || $removeByName !== []) {
            // A rename or deletion must not silently leave references to missing fields.
            // Unknown legacy syntax cannot be inspected safely, so preserve it by refusing the change.
            if (!$existingVisibility['supported']) {
                throw new ToolException('This form has visibility rules that MCP cannot safely preserve. Edit them in the QuickMode editor.');
            }
            try {
                $rewritten = McpVisibilityRules::serialize($existingVisibility['rules'], $allFields);
            } catch (ToolException) {
                throw new ToolException('Update visibility rules when renaming or removing a field referenced by them.');
            }
            // The form script matches names with their case: a rename of the case only must follow.
            if ($existingVisibility['rules'] !== []) {
                $tree['properties']['toggleFields'] = $rewritten;
            }
        }
        if ($reorder) {
            /** @var list<QuickModePage> $resultPages Nothing was added or removed: a reorder comes alone. */
            $before = $resultPages;
            if ($reorderPages) {
                $this->assertPagesCanBeReordered($form, $flatTree, $arguments['page_order']);
                $resultPages = McpReorder::pages($resultPages, $arguments['page_order']);
            } else {
                $resultPages = McpReorder::fields($resultPages, $arguments['field_order']);
            }
            if (trim($this->stringValue($tree['properties']['toggleFields'] ?? '')) !== '') {
                McpReorder::assertRulesKept($before, $resultPages, $existingVisibility);
            }
        }
        $tree['properties']['name'] = (string) $form->name;
        $tree['properties']['title'] = (string) $form->title;
        $tree['data']['title'] = (string) $form->title;
        $tree['properties']['description'] = (string) $form->description;
        $tree['properties']['mailNotification'] = (int) ($form->emailntf ?? 0) > 0;
        $tree['properties']['mailRecipient'] = (string) ($form->emailadr ?? '');
        foreach ($resultPages as $pageKey => $page) {
            $resultPages[$pageKey]['children'] = $this->tree->nest($page['children'], $sectionNodes);
        }
        $tree['children'] = $resultPages;

        if ((int) ($form->checked_out ?? 0) > 0 || !$this->forms->checkout($id)) {
            throw new ToolException('The form is checked out and cannot be edited now.');
        }

        $transactionStarted = false;
        $warnings = [];
        $version = null;

        try {
            $lockedForm = $this->options->getForm($id);
            $lockedTree = json_decode($this->quickmode->getTemplateCode($id), true);
            if (
                $lockedForm === null || (int) ($lockedForm->version ?? -1) !== (int) ($form->version ?? -2)
                || (string) ($lockedForm->modified ?? '') !== (string) ($form->modified ?? '')
                || $lockedTree !== $originalTree
            ) {
                throw new ToolException('The form changed while this request was being prepared; read it again and retry.');
            }

            $historySensitiveChange = $removeByName !== [] || $removePageSet !== [] || $renameTargets !== []
                || array_filter($updateByName, static fn (array $change): bool => array_key_exists('options', $change)
                    || array_key_exists('multiple', $change) || array_key_exists('value', $change)) !== [];
            if ($historySensitiveChange && $this->submissionCount($id, true) > 0) {
                throw new ToolException('This change is no longer safe because the form now has submissions.');
            }

            $this->db->transactionStart();
            $transactionStarted = true;
            $versioning = new FormVersioning($this->db, $this->forms);
            $versioning->keepOrigin($id);
            $this->quickmode->save($id, $tree, (int) $form->published, false);
            $warnings = $this->codeWarnings();
            try {
                $version = $versioning->record($id);
                $versioned = true;
            } catch (\Throwable) {
                $versioned = false;
            }
            $this->db->transactionCommit();
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                $this->db->transactionRollback();
            }
            throw $e;
        } finally {
            // Whatever failed after the checkout, the form is released.
            $this->forms->checkin($id);
        }

        $contentBuilderSynced = (new ContentBuilderFormSync(\Joomla\CMS\Factory::getApplication(), $this->db))->sync($id);

        return [
            'id' => $id,
            'added' => array_column($add, 'name'),
            'updated' => $updated,
            'removed' => $removed,
            'pages_added' => $pagesToAdd,
            'pages_updated' => $pagesUpdated,
            'pages_removed' => $pagesRemoved,
            'sections_updated' => $sectionsUpdated,
            'visibility_rules_updated' => $visibilityRulesProvided,
            'visibility_rule_count' => $visibilityRulesProvided ? count($visibilityRules) : 0,
            'pages_reordered' => $reorderPages,
            'field_pages_reordered' => $reorderFields ? array_column((array) $arguments['field_order'], 'page') : [],
            'field_count' => count($allFields),
            'version' => $version,
            'versioned' => $versioned,
            'contentbuilder_synced' => $contentBuilderSynced,
        ] + $warnings;
    }

    /**
     * What the last QuickMode save left out for lack of the "code" permission: validation scripts, code of
     * the elements, payment download files. The change is made without them, which the caller is told.
     *
     * @return array{warnings?: list<string>}
     */
    private function codeWarnings(): array
    {
        if ($this->quickmode->getIgnoredCodeColumns() === []) {
            return [];
        }

        return ['warnings' => ['Scripts, validation scripts and download file paths need the code permission: they were left as they were stored (none for a new field).']];
    }

    /** @param array<string, mixed> $arguments
     *  @return array{id: int, state: string}
     *  @throws ToolException
     */
    public function trashForm(array $arguments, User $user): array
    {
        if (
            !$user->authorise('core.delete', 'com_breezingformsng')
            || !$user->authorise('core.edit.state', 'com_breezingformsng')
        ) {
            throw new ToolException('You are not allowed to move forms to the trash.');
        }

        $id = $this->intValue($arguments['id'] ?? null);
        $form = $this->options->getForm($id);
        if ($form === null || (int) $form->published === -2) {
            throw new ToolException('Form not found or already in the trash.');
        }
        if ((int) ($form->checked_out ?? 0) > 0) {
            throw new ToolException('The form is checked out and cannot be moved to the trash now.');
        }

        $ids = [$id];
        if (!$this->forms->publish($ids, -2)) {
            throw new ToolException('The form could not be moved to the trash.');
        }

        return ['id' => $id, 'state' => 'trashed'];
    }

    /** @param array<string, mixed> $arguments
     *  @return array{id: int, state: string}
     *  @throws ToolException
     */
    public function restoreForm(array $arguments, User $user): array
    {
        if (!$user->authorise('core.edit.state', 'com_breezingformsng')) {
            throw new ToolException('You are not allowed to restore forms.');
        }

        $id = $this->intValue($arguments['id'] ?? null);
        $form = $this->options->getForm($id);
        if ($form === null || (int) $form->published !== -2) {
            throw new ToolException('No trashed form has this id.');
        }
        if ((int) ($form->checked_out ?? 0) > 0) {
            throw new ToolException('The form is checked out and cannot be restored now.');
        }

        $ids = [$id];
        if (!$this->forms->publish($ids, 0)) {
            throw new ToolException('The form could not be restored.');
        }

        return ['id' => $id, 'state' => 'unpublished'];
    }

    private function recordVersion(int $id): bool
    {
        try {
            (new FormVersioning($this->db, $this->forms))->record($id, Text::_('COM_BREEZINGFORMSNG_FORM_VERSION_NOTE_CREATION'));

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return list<array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>}> */
    private function normalizeFields(mixed $fields): array
    {
        return $this->input->normalizeFields($fields);
    }

    /** @param list<array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>}> $fields
     *  @param array<int, string> $pageIntros
     *  @return array<string, mixed>
     */
    private function quickmodeTree(string $name, string $title, string $description, array $fields, string $pageIntro, array $pageIntros, int $pageCount): array
    {
        return $this->tree->create($name, $title, $description, $fields, $pageIntro, $pageIntros, $pageCount);
    }

    /** @param array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>} $field
     *  @return array<string, mixed>
     */
    private function elementNode(array $field, int $order): array
    {
        return $this->tree->element($field, $order);
    }

    /**
     * @return QuickModeTree
     * @throws ToolException
     */
    private function managedTree(int $formId): array
    {
        return $this->tree->managed($formId);
    }

    private function normalizePageIntro(mixed $intro): string
    {
        return $this->input->normalizePageIntro($intro);
    }

    /**
     * Page numbers are what the thank-you page and custom code refer to.
     *
     * @param QuickModeTree $tree
     * @throws ToolException
     */
    private function assertPagesCanBeReordered(\stdClass $form, array $tree, mixed $order): void
    {
        $pageCount = count($tree['children']);
        if (
            $pageCount > 1 && !empty($tree['properties']['lastPageThankYou'])
            && (!is_array($order) || end($order) !== $pageCount)
        ) {
            throw new ToolException('The last page is the thank-you page of this form and must stay last.');
        }

        $code = trim($this->stringValue($tree['properties']['submittedScriptCode'] ?? ''));
        foreach (['script1', 'script2', 'piece1', 'piece2', 'piece3', 'piece4'] as $slot) {
            $code .= empty($form->{$slot . 'id'}) ? '' : 'library';
            $code .= trim((string) ($form->{$slot . 'code'} ?? ''));
        }
        foreach ($tree['children'] as $page) {
            foreach ($page['children'] as $node) {
                foreach (['validationCode', 'initCode', 'actionCode'] as $property) {
                    $code .= trim($this->stringValue($node['properties'][$property] ?? ''));
                }
            }
        }
        if ($code !== '') {
            throw new ToolException(
                'Pages cannot be reordered while the form has custom scripts or pieces, which may refer to page numbers.'
            );
        }
    }

    /** @param list<array{label: string, value: string, selected: bool}> $choices */
    private function serializeChoices(array $choices): string
    {
        return $this->input->serializeChoices($choices);
    }

    /**
     * The QuickMode editor rewrites the form row from the root of its tree on every
     * save: the tree must carry the identity and notification changes made here.
     *
     * @param array<string, mixed> $data
     */
    private function syncQuickModeRoot(int $id, array $data, ?string $theme = null): void
    {
        $tree = json_decode($this->quickmode->getTemplateCode($id), true);
        if (!is_array($tree) || !isset($tree['properties']) || !is_array($tree['properties'])) {
            return;
        }

        $map = ['name' => 'name', 'title' => 'title', 'description' => 'description', 'emailadr' => 'mailRecipient'];
        foreach ($map as $column => $property) {
            if (array_key_exists($column, $data)) {
                $tree['properties'][$property] = $this->stringValue($data[$column]);
            }
        }
        if (array_key_exists('emailntf', $data)) {
            $tree['properties']['mailNotification'] = $this->intValue($data['emailntf']) > 0;
        }
        if ($theme !== null) {
            // The same properties as the Bootstrap theme choice of the editor; no theme returns to the default look.
            $tree['properties']['themebootstrapThemeEngine'] = $theme === '' ? '' : 'bootstrap';
            $tree['properties']['themebootstrap'] = $theme;
            $tree['properties']['themebootstrapbefore'] = $theme;
        }

        $encoded = base64_encode(json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $column = $this->db->quoteName('template_code');
        $this->db->setQuery(
            $this->db->createQuery()
                ->update($this->db->quoteName('#__facileforms_forms'))
                ->set($column . " = ''")
                ->where($this->db->quoteName('id') . ' = :form')
                ->bind(':form', $id, ParameterType::INTEGER)
        )->execute();

        // Written in chunks, as the QuickMode model does, to stay under the packet limit.
        foreach (str_split($encoded, 60000) as $chunk) {
            $this->db->setQuery(
                $this->db->createQuery()
                    ->update($this->db->quoteName('#__facileforms_forms'))
                    ->set($column . ' = CONCAT(' . $column . ', :chunk)')
                    ->where($this->db->quoteName('id') . ' = :form')
                    ->bind(':chunk', $chunk)
                    ->bind(':form', $id, ParameterType::INTEGER)
            )->execute();
        }
    }

    /** Submission counts already read in this request; the checks after the form lock ask for a fresh one. */
    /** @var array<int, int> */
    private array $submissionCounts = [];

    private function submissionCount(int $formId, bool $fresh = false): int
    {
        if (!$fresh && isset($this->submissionCounts[$formId])) {
            return $this->submissionCounts[$formId];
        }

        return $this->submissionCounts[$formId] = $this->intValue($this->db->setQuery(
            $this->db->createQuery()
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__facileforms_records'))
                ->where($this->db->quoteName('form') . ' = :form')
                ->bind(':form', $formId, ParameterType::INTEGER)
        )->loadResult());
    }

    /** @param array<string, mixed> $properties
     *  @param array{required: bool, message: string, requested: bool, library?: bool} $configuration
     */
    private function applyRequiredConfiguration(array &$properties, array $configuration): void
    {
        $properties['required'] = $configuration['required'];
        if (in_array($properties['bfType'] ?? '', RequiredAnswerValidator::TYPES, true)) {
            if ($configuration['requested']) {
                $properties[RequiredAnswerValidator::MARKER] = true;
            } elseif (!$configuration['required']) {
                unset($properties[RequiredAnswerValidator::MARKER]);
            }
        }

        if ($configuration['library'] ?? false) {
            // The library validation stays: the flag alone keeps the asterisk.
            $properties['required'] = $configuration['required'];

            return;
        }

        $requiredCheck = RequiredAnswerValidator::requiredCheck($this->stringValue($properties['bfType'] ?? ''));
        if ($configuration['required']) {
            $properties['validationId'] = $this->requiredValidationScriptId($requiredCheck);
            $properties['validationCode'] = '';
            $properties['validationFunctionName'] = $requiredCheck;
            $properties['validationCondition'] = 1;
            $properties['validationMessage'] = $configuration['message'];

            return;
        }

        if (
            ($properties['validationFunctionName'] ?? '') === $requiredCheck
            && $this->intValue($properties['validationCondition'] ?? 0) === 1
            && $this->stringValue($properties['validationCode'] ?? '') === ''
        ) {
            $properties['validationId'] = 0;
            $properties['validationCode'] = '';
            $properties['validationFunctionName'] = '';
            $properties['validationCondition'] = 0;
            $properties['validationMessage'] = '';
        }
    }

    private function requiredValidationScriptId(string $scriptName = 'ff_valuenotempty'): int
    {
        return $this->input->requiredValidationScriptId($scriptName);
    }

    /** @param QuickModeTree $tree
     */
    private function assertFieldsCanBeRenamed(\stdClass $form, array $tree): void
    {
        foreach (['script1id', 'script2id', 'piece1id', 'piece2id', 'piece3id', 'piece4id'] as $column) {
            if (!empty($form->$column)) {
                throw new ToolException('Fields cannot be renamed while the form has a script or piece that may reference field names.');
            }
        }
        foreach (['script1code', 'script2code', 'piece1code', 'piece2code', 'piece3code', 'piece4code'] as $column) {
            if (trim((string) ($form->$column ?? '')) !== '') {
                throw new ToolException('Fields cannot be renamed while the form has custom script code.');
            }
        }
        foreach (
            [
            'email_custom_template', 'mb_email_custom_template', 'mailchimp_email_field',
            'mailchimp_checkbox_field', 'mailchimp_text_html_mobile_field',
            'mailchimp_unsubscribe_field', 'salesforce_fields',
            ] as $column
        ) {
            if (trim((string) ($form->$column ?? '')) !== '') {
                throw new ToolException('Fields cannot be renamed while a form template or integration may reference field names.');
            }
        }

        $root = $tree['properties'];
        if (
            trim($this->stringValue($root['submittedScriptCode'] ?? '')) !== ''
            || $this->intValue($root['submittedScriptCondidtion'] ?? -1) !== -1
        ) {
            throw new ToolException('Fields cannot be renamed while a submitted script is configured.');
        }
        foreach ($tree['children'] as $page) {
            foreach ($page['children'] as $node) {
                $properties = $node['properties'];
                if (
                    $this->intValue($properties['validationId'] ?? 0) !== 0
                    || $this->intValue($properties['initId'] ?? 0) !== 0
                    || $this->intValue($properties['actionId'] ?? 0) !== 0
                    || trim($this->stringValue($properties['validationCode'] ?? '')) !== ''
                    || trim($this->stringValue($properties['initCode'] ?? '')) !== ''
                    || trim($this->stringValue($properties['actionCode'] ?? '')) !== ''
                    || !empty($properties['validationFunctionName'])
                    || !empty($properties['initFunctionName'])
                    || !empty($properties['actionFunctionName'])
                    || !empty($properties['password']) || !empty($properties['mailback'])
                    || !empty($properties['mailbackAsSender']) || !empty($properties['mailbackfile'])
                    || !empty($properties['mailbackAccept']) || !empty($properties['mailbackConnectWith'])
                ) {
                    throw new ToolException('Fields cannot be renamed while any field has scripts, validation, password or mailback settings.');
                }
            }
        }
    }
}
