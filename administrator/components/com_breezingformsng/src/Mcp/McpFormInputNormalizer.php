<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;
use Vcmb\Component\BreezingformsNG\Site\Service\User\UserValueExpression;

/** Validates and normalizes MCP form and field input at the write boundary. */
final class McpFormInputNormalizer
{
    /** Widgets that are safe to configure as bounded text fields through MCP. */
    /** Field types created from a label and a hint only (an upload also takes its extensions). */
    public const SIMPLE_TYPES = ['calendar', 'file', 'separator', 'signature'];

    /** Library validations a text field can use, by script name. */
    public const LIBRARY_VALIDATIONS = ['ff_validemail', 'ff_url_validation', 'ff_validate_date', 'ff_validate_date_DDMMYYYY', 'ff_integer', 'ff_integer_or_empty', 'ff_realamount'];

    public const DATETIME_MODES = ['datetime', 'date', 'time'];

    public const DEFAULT_EXTENSIONS = 'pdf,jpg,jpeg,png,doc,docx,odt';

    /** @var list<string> */
    public const SAFE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'doc', 'docx', 'odt', 'rtf', 'txt', 'csv', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp', 'zip'];

    private const EDITABLE_WIDGETS = ['email', 'url', 'phone', 'datetime', 'country', 'address'];

    /** @var array<string, int> The id of each standard validation script, by name. */
    private array $requiredValidationIds = [];

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    public function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value) || is_bool($value)) {
            return (string) $value;
        }

        if ($value === null) {
            return '';
        }

        throw new ToolException('Expected a scalar text value.');
    }

    public function intValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value)) {
            return (int) $value;
        }

        throw new ToolException('Expected an integer value.');
    }

    /**
     * @return list<array{type: string, name: string, label: string, placeholder: string, hint: string, size: string, width: string, height: string, default_value: string, max_length: int, min: string, max: string, step: string, readonly: bool, widget: string, options: list<array{label: string, value: string, selected: bool}>, multiple: bool, checked: bool, value: string, required: bool, required_message: string, page: int, section: string, section_description: string, extensions: string, validation: string, validation_message: string, mailback: bool, widget_options: array<string, string|int>}>
     * @throws ToolException
     */
    public function normalizeFields(mixed $fields): array
    {
        if (!is_array($fields) || !array_is_list($fields) || count($fields) > 30) {
            throw new ToolException('Fields must be a list of at most 30 simple fields.');
        }

        $normalized = [];
        $names = [];
        foreach ($fields as $field) {
            if (!is_array($field)) {
                throw new ToolException('Each field must be an object.');
            }

            $type = $this->stringValue($field['type'] ?? '');
            $name = trim($this->stringValue($field['name'] ?? ''));
            $label = trim($this->stringValue($field['label'] ?? ''));
            $placeholder = trim($this->stringValue($field['placeholder'] ?? ''));
            $hint = $this->stringValue($field['hint'] ?? '');
            $size = $this->stringValue($field['size'] ?? '');
            $width = $this->stringValue($field['width'] ?? '');
            $height = $this->stringValue($field['height'] ?? '');
            $defaultValue = $this->stringValue($field['default_value'] ?? '');
            $maxLength = $field['max_length'] ?? 0;
            $readOnly = $field['readonly'] ?? false;
            $widget = $this->normalizeEditableWidget($field['widget'] ?? '');
            if (!in_array($type, ['text', 'textarea', 'number', 'select', 'radio', 'checkbox_group', 'checkbox', ...self::SIMPLE_TYPES], true)) {
                throw new ToolException('Supported field types are text, textarea, number, select, radio, checkbox_group, checkbox, calendar, file, separator and signature.');
            }
            if (in_array($type, self::SIMPLE_TYPES, true) && $placeholder !== '') {
                throw new ToolException('Calendar, file, separator and signature fields do not support a placeholder.');
            }
            $extensions = '';
            if (array_key_exists('allowed_extensions', $field)) {
                if ($type !== 'file') {
                    throw new ToolException('Only file fields support allowed extensions.');
                }
            }
            if ($type === 'file') {
                $extensions = $this->normalizeExtensions($field['allowed_extensions'] ?? self::DEFAULT_EXTENSIONS);
            }
            $validation = $this->normalizeValidation($field['validation'] ?? '');
            if ($validation !== '' && ($type !== 'text' || $widget !== '')) {
                throw new ToolException('A library validation can only be set on a text field without widget.');
            }
            $validationMessage = $this->normalizeValidationMessage($field['validation_message'] ?? '');
            if ($validationMessage !== '' && $validation === '') {
                throw new ToolException('A validation message needs a validation.');
            }
            $mailback = $field['mailback'] ?? false;
            if (!is_bool($mailback) || ($mailback && ($type !== 'text' || $validation !== 'ff_validemail'))) {
                throw new ToolException('The mailback setting (a copy of the answers sent to the visitor) is only supported on a text field with the ff_validemail validation.');
            }
            $widgetOptions = $this->normalizeDatetimeOptions($field, $widget);
            if (
                mb_strlen($defaultValue) > 4000
                || (array_key_exists('default_value', $field) && !in_array($type, ['text', 'textarea', 'number'], true))
            ) {
                throw new ToolException('Default values are limited to 4000 characters and are only supported on text, textarea or number fields.');
            }
            if ($type !== 'number' && array_intersect_key($field, ['min' => 1, 'max' => 1, 'step' => 1]) !== []) {
                throw new ToolException('Minimum, maximum and step settings are only supported on number fields.');
            }
            $minimum = McpNumberSettings::number($field['min'] ?? '', 'minimum');
            $maximum = McpNumberSettings::number($field['max'] ?? '', 'maximum');
            $step = McpNumberSettings::number($field['step'] ?? '1', 'step', false);
            if ($type === 'number') {
                McpNumberSettings::assertConsistent($minimum, $maximum, $step, $defaultValue);
                $defaultValue = trim($defaultValue);
            }
            if ($widget !== '' && $type !== 'text') {
                throw new ToolException('Widgets can only be used on text fields.');
            }
            if ($widget !== '' && (array_key_exists('size', $field) || array_key_exists('max_length', $field))) {
                throw new ToolException('Widget fields cannot set a size or maximum length through MCP.');
            }
            $this->assertPlainText($defaultValue);
            if (array_key_exists('default_from_user', $field)) {
                if (array_key_exists('default_value', $field) || !in_array($type, ['text', 'textarea'], true)) {
                    throw new ToolException('A value from the user can only be set on a text or textarea field, and not together with a default value.');
                }
                $defaultValue = $this->normalizeDefaultFromUser($field['default_from_user']);
            }
            if (mb_strlen($hint) > 1000) {
                throw new ToolException('Field hints must be plain text limited to 1000 characters.');
            }
            $hint = trim($hint);
            $this->assertPlainText($hint);
            foreach (['size' => $size, 'width' => $width, 'height' => $height] as $property => $dimension) {
                if (!array_key_exists($property, $field)) {
                    continue;
                }
                if (
                    ($property === 'size' && $type !== 'text')
                    || (in_array($property, ['width', 'height'], true) && $type !== 'textarea')
                ) {
                    throw new ToolException(sprintf('The %s setting is not supported on this field type.', $property));
                }
                $dimension = $this->normalizeCssDimension($dimension, $property);
                if ($property === 'size') {
                    $size = $dimension;
                } elseif ($property === 'width') {
                    $width = $dimension;
                } else {
                    $height = $dimension;
                }
            }
            if (
                !is_int($maxLength) || $maxLength < 0 || $maxLength > 10000
                || (array_key_exists('max_length', $field) && !in_array($type, ['text', 'textarea'], true))
            ) {
                throw new ToolException('Maximum length must be from 0 to 10000 and can only be set on text or textarea fields.');
            }
            if (!is_bool($readOnly) || (array_key_exists('readonly', $field) && !in_array($type, ['text', 'textarea', 'number'], true))) {
                throw new ToolException('Only text, textarea and number fields support the read-only setting.');
            }
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,99}$/D', $name)) {
                throw new ToolException('Field names must start with a letter and contain only letters, numbers and underscores.');
            }
            if (preg_match('/^bfFakeName(?:[2-4])?$/iD', $name)) {
                throw new ToolException('That field name is reserved for a QuickMode submit control.');
            }
            if ($label === '' || mb_strlen($label) > 255 || mb_strlen($placeholder) > 255) {
                throw new ToolException('Field labels are required and field text is limited to 255 characters.');
            }
            $this->assertPlainText($label);
            $this->assertPlainText($placeholder);
            $multiple = $field['multiple'] ?? false;
            if (!is_bool($multiple) || (array_key_exists('multiple', $field) && $type !== 'select')) {
                throw new ToolException('Only select fields support the multiple setting.');
            }
            $checked = $field['checked'] ?? false;
            if (!is_bool($checked) || (array_key_exists('checked', $field) && $type !== 'checkbox')) {
                throw new ToolException('Only checkbox fields support the checked setting.');
            }
            $checkboxValue = array_key_exists('value', $field) ? $this->normalizeCheckboxValue($field['value']) : '1';
            if (array_key_exists('value', $field) && $type !== 'checkbox') {
                throw new ToolException('Only checkbox fields support a submitted value setting.');
            }
            $required = $field['required'] ?? false;
            if (
                !is_bool($required) || ((array_key_exists('required', $field) || array_key_exists('required_message', $field))
                && !in_array($type, ['text', 'textarea', 'number', 'select', 'radio', 'checkbox'], true))
            ) {
                throw new ToolException('Only text, textarea, number, select, radio and checkbox fields can use the required setting.');
            }
            $requiredMessage = $field['required_message'] ?? '';
            if (!is_string($requiredMessage) || mb_strlen($requiredMessage) > 255) {
                throw new ToolException('A required message must be plain text of at most 255 characters.');
            }
            $requiredMessage = trim($requiredMessage);
            if (array_key_exists('required_message', $field) && !$required) {
                throw new ToolException('A required message can only be set when the field is required.');
            }
            $this->assertPlainText($requiredMessage);
            if ($required) {
                $this->requiredValidationScriptId(RequiredAnswerValidator::requiredCheck($type === 'checkbox' ? 'bfCheckbox' : ''));
            }
            $allowMultipleSelections = $type === 'checkbox_group' || ($type === 'select' && $multiple);
            $choices = $this->normalizeChoices($field['options'] ?? [], $allowMultipleSelections, $type === 'select' && !$multiple);
            if (in_array($type, ['select', 'radio', 'checkbox_group'], true) && $choices === []) {
                throw new ToolException('Select, radio and checkbox_group fields need at least one choice.');
            }
            if (in_array($type, ['text', 'textarea', 'number', 'checkbox'], true) && $choices !== []) {
                throw new ToolException('Text, textarea, number and checkbox fields cannot have choice options.');
            }
            if ($required && $type === 'radio') {
                $this->assertRequirableRadio(count($choices));
            }
            $page = $field['page'] ?? 1;
            if (!is_int($page) || $page < 1) {
                throw new ToolException('A field page must be a positive page number.');
            }

            $section = $this->normalizeSectionTitle($field['section'] ?? '');
            $sectionDescription = $this->normalizeSectionDescription($field['section_description'] ?? '');
            if ($section === '' && $sectionDescription !== '') {
                throw new ToolException('A section description needs the section title in the same field.');
            }

            $key = strtolower($name);
            if (isset($names[$key])) {
                throw new ToolException('Field names must be unique within the form.');
            }
            $names[$key] = true;
            $normalized[] = [
                'type' => $type,
                'name' => $name,
                'label' => $label,
                'placeholder' => $placeholder,
                'hint' => $hint,
                'size' => $size,
                'width' => $width,
                'height' => $height,
                'default_value' => $defaultValue,
                'max_length' => $maxLength,
                'min' => $minimum,
                'max' => $maximum,
                'step' => $step,
                'readonly' => $readOnly,
                'widget' => $widget,
                'options' => $choices,
                'multiple' => $multiple,
                'checked' => $checked,
                'value' => $checkboxValue,
                'required' => $required,
                'required_message' => $requiredMessage,
                'page' => $page,
                'section' => $section,
                'section_description' => $sectionDescription,
                'extensions' => $extensions,
                'validation' => $validation,
                'validation_message' => $validationMessage,
                'mailback' => $mailback,
                'widget_options' => $widgetOptions,
            ];
        }

        return $normalized;
    }

    /** @throws ToolException */
    public function normalizeValidation(mixed $validation): string
    {
        if (!is_string($validation) || ($validation !== '' && !in_array($validation, self::LIBRARY_VALIDATIONS, true))) {
            throw new ToolException('Supported validations are ' . implode(', ', self::LIBRARY_VALIDATIONS) . '; an empty string means none.');
        }

        return $validation;
    }

    /** @throws ToolException */
    public function normalizeValidationMessage(mixed $message): string
    {
        if (!is_string($message) || mb_strlen($message) > 255) {
            throw new ToolException('A validation message must be plain text of at most 255 characters.');
        }
        $message = trim($message);
        $this->assertPlainText($message);

        return $message;
    }

    /**
     * The options of a date/time widget: mode (date, datetime, time), earliest and latest value ("now" or a value of
     * the shape of the mode) and the minute step. Only the keys given are returned. $currentMode is the mode the
     * field has now, for a change that gives bounds without a mode.
     *
     * @param array<string, mixed> $field
     * @return array<string, string|int>
     * @throws ToolException
     */
    public function normalizeDatetimeOptions(array $field, string $widget, string $currentMode = 'datetime'): array
    {
        $keys = array_intersect_key($field, ['widget_mode' => 1, 'widget_min' => 1, 'widget_max' => 1, 'widget_step' => 1]);
        if ($keys === []) {
            return [];
        }
        if ($widget !== 'datetime') {
            throw new ToolException('The widget_mode, widget_min, widget_max and widget_step settings need the datetime widget.');
        }
        // Without a new mode, the bounds are of the mode the field already has.
        $mode = $keys['widget_mode'] ?? (in_array($currentMode, self::DATETIME_MODES, true) ? $currentMode : 'datetime');
        if (!is_string($mode) || !in_array($mode, self::DATETIME_MODES, true)) {
            throw new ToolException('The widget mode must be date, datetime or time.');
        }
        $options = array_key_exists('widget_mode', $keys) ? ['widgetMode' => $mode] : [];
        foreach (['widget_min' => 'widgetMin', 'widget_max' => 'widgetMax'] as $input => $property) {
            if (!array_key_exists($input, $keys)) {
                continue;
            }
            $value = $keys[$input];
            if (!is_string($value) || ($value !== '' && $value !== 'now' && !\Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetValueValidator::isShape($mode, $value))) {
                throw new ToolException(sprintf('The %s setting must be empty, "now" or a value of the %s mode.', $input, $mode));
            }
            $options[$property] = $value;
        }
        if (array_key_exists('widget_step', $keys)) {
            if (!is_int($keys['widget_step']) || $keys['widget_step'] < 0 || $keys['widget_step'] > 1440) {
                throw new ToolException('The widget step is a number of minutes from 0 to 1440.');
            }
            $options['widgetStep'] = $keys['widget_step'];
        }

        return $options;
    }

    /**
     * The extensions an upload field accepts, from a closed list of document and image types: nothing that a server
     * could run or a browser could execute.
     *
     * @throws ToolException
     */
    public function normalizeExtensions(mixed $extensions): string
    {
        if (!is_string($extensions) || mb_strlen($extensions) > 200) {
            throw new ToolException('Allowed extensions must be a comma-separated text.');
        }
        $list = [];
        foreach (explode(',', strtolower($extensions)) as $extension) {
            $extension = ltrim(trim($extension), '.');
            if ($extension === '') {
                continue;
            }
            if (!in_array($extension, self::SAFE_EXTENSIONS, true)) {
                throw new ToolException(sprintf('The extension "%s" is not allowed through MCP. Allowed: %s.', $extension, implode(', ', self::SAFE_EXTENSIONS)));
            }
            $list[$extension] = true;
        }
        if ($list === []) {
            throw new ToolException('Give at least one allowed extension.');
        }

        return implode(',', array_keys($list));
    }

    /** Whether MCP may replace or remove this widget: none, or one it can configure itself. */
    public function mayReplaceWidget(string $widget): bool
    {
        return $widget === '' || in_array($widget, self::EDITABLE_WIDGETS, true);
    }

    public function normalizeEditableWidget(mixed $widget): string
    {
        if (!is_string($widget) || !in_array($widget, [...self::EDITABLE_WIDGETS, ''], true)) {
            throw new ToolException('Supported text-field widgets are email, url, phone, datetime, country and address.');
        }

        return $widget;
    }

    /** The title of a section of a page; an empty string means the field is not in a section. */
    public function normalizeSectionTitle(mixed $title): string
    {
        if (!is_string($title) || mb_strlen(trim($title)) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $title) === 1) {
            throw new ToolException('A section title must be single-line plain text of at most 255 characters.');
        }
        $title = trim($title);
        $this->assertPlainText($title);

        return $title;
    }

    public function normalizeSectionDescription(mixed $description): string
    {
        if (!is_string($description) || mb_strlen($description) > 1000) {
            throw new ToolException('A section description must be plain text of at most 1000 characters.');
        }
        $description = trim($description);
        if (strpbrk($description, '<>{}') !== false) {
            throw new ToolException('A section description cannot contain markup or module/plugin syntax.');
        }

        return $description;
    }

    public function normalizePageIntro(mixed $intro): string
    {
        if (!is_string($intro) || mb_strlen($intro) > 1000) {
            throw new ToolException('Page intro text must be plain text limited to 1000 characters.');
        }

        $intro = trim($intro);
        if (strpbrk($intro, '<>{}') !== false) {
            throw new ToolException('Page intro text cannot contain markup or module/plugin syntax.');
        }

        return $intro;
    }

    /**
     * The browser reads the value of a lone radio button even when it is not ticked,
     * so the non-empty validation would always pass.
     *
     * @throws ToolException
     */
    public function assertRequirableRadio(int $choiceCount): void
    {
        if ($choiceCount < 2) {
            throw new ToolException('A required radio field needs at least two choices.');
        }
    }

    /**
     * @param bool $allowEmptyFirst Whether the first choice may have an empty value: the "choose" entry of a
     *                              single select, which does not count as an answer.
     * @return list<array{label: string, value: string, selected: bool}>
     */
    public function normalizeChoices(mixed $choices, bool $allowMultipleSelections = true, bool $allowEmptyFirst = false): array
    {
        if (!is_array($choices) || !array_is_list($choices) || count($choices) > 30) {
            throw new ToolException('Choice options must be a list of at most 30 items.');
        }

        $normalized = [];
        $values = [];
        $selectedCount = 0;
        foreach ($choices as $choice) {
            if (!is_array($choice)) {
                throw new ToolException('Each choice option must be an object.');
            }
            $label = trim($this->stringValue($choice['label'] ?? ''));
            $value = trim($this->stringValue($choice['value'] ?? ''));
            $selected = $choice['selected'] ?? false;
            if (!is_bool($selected)) {
                throw new ToolException('Choice selected flags must be boolean.');
            }
            $selectedCount += $selected ? 1 : 0;
            if (!$allowMultipleSelections && $selectedCount > 1) {
                throw new ToolException('Select fields and radio groups can have at most one initially selected choice.');
            }
            $emptyChoose = $allowEmptyFirst && $normalized === [] && $value === '';
            foreach ($emptyChoose ? [$label] : [$label, $value] as $text) {
                if ($text === '' || mb_strlen($text) > 255 || preg_match('/[;\r\n\x00]/u', $text)) {
                    throw new ToolException('Choice labels and values must be non-empty plain text of at most 255 characters without semicolons or line breaks.');
                }
                $this->assertPlainText($text);
            }
            if (isset($values[$value])) {
                throw new ToolException('Choice values must be unique within a field.');
            }
            $values[$value] = true;
            $normalized[] = ['label' => $label, 'value' => $value, 'selected' => $selected];
        }

        return $normalized;
    }

    /** @param list<array{label: string, value: string, selected: bool}> $choices */
    public function serializeChoices(array $choices): string
    {
        return implode('', array_map(static fn (array $choice): string => ($choice['selected'] ? '1;' : '0;') . $choice['label'] . ';' . $choice['value'] . "\n", $choices));
    }

    public function normalizeCheckboxValue(mixed $value): string
    {
        if (!is_string($value)) {
            throw new ToolException('A checkbox submitted value must be text.');
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255 || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
            throw new ToolException('A checkbox submitted value must be non-empty text of at most 255 characters without control characters.');
        }
        $this->assertPlainText($value);

        return $value;
    }

    public function normalizeCssDimension(mixed $value, string $property): string
    {
        if (!is_string($value)) {
            throw new ToolException(sprintf('The %s setting must be a CSS dimension string.', $property));
        }

        $value = trim($value);
        if ($value !== '' && !preg_match('/^(?:[0-9]+(?:\.[0-9]+)?(?:px|%|em|rem|ch|vw|vh)|auto)$/iD', $value)) {
            throw new ToolException(sprintf('The %s setting must be a simple CSS dimension such as 240px, 80%%, 18rem or auto.', $property));
        }

        return $value;
    }

    /**
     * The stored value for a key the editor proposes: the server writes the call itself, never free PHP.
     *
     * @throws ToolException
     */
    public function normalizeDefaultFromUser(mixed $key): string
    {
        if (!is_string($key) || !UserValueExpression::isKey($key)) {
            throw new ToolException('Unknown user value key. Use user.id, user.name, user.username, user.email, profile.address1, profile.city, profile.postal_code, profile.phone, profile.dob, date.datetime, field.<name> of a published user custom field or piece.<name> of a published piece of type User Value.');
        }
        $customField = UserValueExpression::customFieldName($key);
        if ($customField !== null && !$this->userCustomFieldExists($customField)) {
            throw new ToolException('That user custom field does not exist or is not published.');
        }
        $pieceName = UserValueExpression::pieceName($key);
        if ($pieceName !== null && !$this->userValuePieceExists($pieceName)) {
            throw new ToolException('That piece does not exist, is not published or is not of type User Value.');
        }

        return UserValueExpression::forKey($key);
    }

    private function userValuePieceExists(string $name): bool
    {
        $type = UserValueExpression::PIECE_TYPE;
        $query = $this->db->createQuery()
            ->select('1')
            ->from($this->db->quoteName('#__facileforms_pieces'))
            ->where($this->db->quoteName('type') . ' = :type')
            ->where($this->db->quoteName('published') . ' = 1')
            ->where($this->db->quoteName('name') . ' = :name')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':name', $name, ParameterType::STRING);

        return $this->db->setQuery($query, 0, 1)->loadResult() !== null;
    }

    private function userCustomFieldExists(string $name): bool
    {
        $context = 'com_users.user';
        $query = $this->db->createQuery()
            ->select('1')
            ->from($this->db->quoteName('#__fields'))
            ->where($this->db->quoteName('context') . ' = :context')
            ->where($this->db->quoteName('state') . ' = 1')
            ->where($this->db->quoteName('name') . ' = :name')
            ->bind(':context', $context, ParameterType::STRING)
            ->bind(':name', $name, ParameterType::STRING);

        return $this->db->setQuery($query, 0, 1)->loadResult() !== null;
    }

    public function assertPlainText(string $text): void
    {
        if (str_contains($text, '<') || str_contains($text, '>')) {
            throw new ToolException('Field text must be plain text without markup.');
        }
    }

    public function requiredValidationScriptId(string $scriptName = 'ff_valuenotempty'): int
    {
        if (isset($this->requiredValidationIds[$scriptName])) {
            return $this->requiredValidationIds[$scriptName];
        }

        $scriptType = 'Element Validation';
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__facileforms_scripts'))
            ->where($this->db->quoteName('published') . ' = 1')
            ->where($this->db->quoteName('type') . ' = :type')
            ->where($this->db->quoteName('name') . ' = :name')
            ->order($this->db->quoteName('id') . ' DESC')
            ->bind(':type', $scriptType, ParameterType::STRING)
            ->bind(':name', $scriptName, ParameterType::STRING);
        $id = $this->intValue($this->db->setQuery($query, 0, 1)->loadResult());
        if ($id <= 0) {
            throw new ToolException('The standard ' . Cast::string($scriptName) . ' validation is unavailable or unpublished.');
        }
        $this->requiredValidationIds[Cast::string($scriptName)] = $id;

        return $id;
    }
}
