<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;
use Vcmb\Component\BreezingformsNG\Site\Service\Widget\WidgetOptions;

/**
 * Checks the field updates of a manage-fields call against the fields the form holds, and normalizes each change.
 */
final class McpFieldUpdateValidator
{
    public function __construct(private readonly McpFormInputNormalizer $input)
    {
    }

    /**
     * @param array<mixed> $updates The raw updates given by the caller.
     * @param array<string, array<string, mixed>> $current Properties of the fields of the form, by lower-case name.
     * @param array<string, string> $currentNodeIds Node id of each field, by lower-case name.
     * @param array<string, true> $addedNameKeys Lower-case names of the fields added in the same call.
     * @param int $targetPageCount Number of pages once the pages to add exist.
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, string>} The normalized change of each field
     *     by lower-case name, and the new-name keys of the renamed fields with the key of the field they come from.
     * @throws ToolException
     */
    public function validate(array $updates, array $current, array $currentNodeIds, array $addedNameKeys, int $targetPageCount): array
    {
        $updateByName = [];
        $renameTargets = [];
        foreach ($updates as $change) {
            if (!is_array($change)) {
                throw new ToolException('Each field update must be an object.');
            }
            $name = trim($this->input->stringValue($change['name'] ?? ''));
            $key = strtolower($name);
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,99}$/D', $name) || !isset($current[$key])) {
                throw new ToolException('Every updated field must identify an existing field by name.');
            }
            if (isset($updateByName[$key])) {
                throw new ToolException('A field can be updated only once per call.');
            }
            unset($change['name']);
            if (!in_array($current[$key]['bfType'] ?? '', McpQuickModeTree::EDITABLE_TYPES, true)) {
                // Only the label, and for a calendar, an upload, a separator or a signature the hint (and the extensions of an upload):
                // the value of a hidden field may be PHP code, and a button carries its actions.
                $type = $this->input->stringValue($current[$key]['bfType'] ?? '');
                $allowedKeys = ['label'];
                if (in_array($type, ['bfCalendar', 'bfFile', 'bfSeparator', 'bfSignature'], true)) {
                    $allowedKeys[] = 'hint';
                }
                if ($type === 'bfFile') {
                    $allowedKeys[] = 'allowed_extensions';
                }
                if ($change === [] || array_diff(array_keys($change), $allowedKeys) !== []) {
                    throw new ToolException('Only the label of a hidden field, a button, a calendar, a file upload, a separator or a signature can be changed through MCP (and the hint or allowed extensions of the last four); edit anything else in the QuickMode editor.');
                }
                $simple = [];
                if (array_key_exists('label', $change)) {
                    if (!is_string($change['label'])) {
                        throw new ToolException('Field labels are required and field text is limited to 255 characters.');
                    }
                    $label = trim($change['label']);
                    if ($label === '' || mb_strlen($label) > 255) {
                        throw new ToolException('Field labels are required and field text is limited to 255 characters.');
                    }
                    $this->input->assertPlainText($label);
                    $simple['label'] = $label;
                }
                if (array_key_exists('hint', $change)) {
                    if (!is_string($change['hint']) || mb_strlen($change['hint']) > 1000) {
                        throw new ToolException('Field hints must be plain text limited to 1000 characters.');
                    }
                    $simple['hint'] = trim($change['hint']);
                    $this->input->assertPlainText($simple['hint']);
                }
                if (array_key_exists('allowed_extensions', $change)) {
                    $simple['allowed_extensions'] = $this->input->normalizeExtensions($change['allowed_extensions']);
                }
                $updateByName[$key] = $simple;
                continue;
            }
            if (array_key_exists('new_name', $change)) {
                if (!is_string($change['new_name'])) {
                    throw new ToolException('A new field name must be text.');
                }
                $newName = trim($change['new_name']);
                if (
                    !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,99}$/D', $newName)
                    || preg_match('/^bfFakeName(?:[2-4])?$/iD', $newName)
                ) {
                    throw new ToolException('New field names must be valid and cannot use reserved submit-control names.');
                }
                $newKey = strtolower($newName);
                if (($newKey !== $key && isset($current[$newKey])) || isset($addedNameKeys[$newKey])) {
                    throw new ToolException('A field with that new name already exists.');
                }
                if ($newName !== $this->input->stringValue($current[$key]['bfName'] ?? null)) {
                    if (isset($renameTargets[$newKey]) && $renameTargets[$newKey] !== $key) {
                        throw new ToolException('Each field must have a different new name.');
                    }
                    if (!preg_match('/^(bfQuickModeElement[1-9][0-9]*)_/D', $currentNodeIds[$key])) {
                        throw new ToolException('This field has an unsupported QuickMode identity and cannot be renamed.');
                    }
                    $renameTargets[$newKey] = $key;
                    $change['new_name'] = $newName;
                } else {
                    unset($change['new_name']);
                }
            }
            if ($change === []) {
                throw new ToolException('Give a new name, type, label, placeholder or field setting for each field update.');
            }
            $isNumber = ($current[$key]['bfType'] ?? '') === 'bfNumberInput';
            if (!$isNumber && array_intersect_key($change, ['min' => 1, 'max' => 1, 'step' => 1]) !== []) {
                throw new ToolException('Minimum, maximum and step settings are only supported on number fields.');
            }
            if ($isNumber && array_intersect_key($change, ['min' => 1, 'max' => 1, 'step' => 1, 'default_value' => 1]) !== []) {
                $change = $this->normalizeNumberChange($change, $current[$key]);
            }
            if (isset($change['type'])) {
                if (
                    !in_array($change['type'], ['text', 'textarea'], true)
                    || !in_array($current[$key]['bfType'] ?? '', ['bfTextfield', 'bfTextarea'], true)
                ) {
                    throw new ToolException('Existing fields can only change between text and textarea types.');
                }
            }
            if (array_key_exists('widget', $change)) {
                if (($current[$key]['bfType'] ?? '') !== 'bfTextfield') {
                    throw new ToolException('Widgets can only be used on text fields.');
                }
                $change['widget'] = $this->input->normalizeEditableWidget($change['widget']);
                // A consent box, an anti-robot or a rating would be lost with its settings.
                $storedWidget = WidgetOptions::widget($current[$key]);
                if (!$this->input->mayReplaceWidget($storedWidget)) {
                    throw new ToolException('The consent, anti-robot and rating widgets cannot be changed or removed through MCP; edit the field in the QuickMode editor.');
                }
            }
            $targetWidget = array_key_exists('widget', $change)
                ? $change['widget']
                : WidgetOptions::widget($current[$key]);
            if (
                $targetWidget !== ''
                && array_intersect_key($change, ['type' => 1, 'size' => 1, 'max_length' => 1]) !== []
            ) {
                throw new ToolException('A field that uses a widget (phone, date and time, country or address) cannot change type, size or maximum length through MCP; edit it in the QuickMode editor.');
            }
            if (array_key_exists('section', $change)) {
                $change['section'] = $this->input->normalizeSectionTitle($change['section']);
            }
            if (
                array_key_exists('page', $change)
                && (!is_int($change['page']) || $change['page'] < 1 || $change['page'] > $targetPageCount)
            ) {
                throw new ToolException('A field can only be assigned to a page that already exists on the form.');
            }
            if (array_key_exists('options', $change)) {
                if (!in_array($current[$key]['bfType'] ?? '', ['bfSelect', 'bfRadioGroup', 'bfCheckboxGroup'], true)) {
                    throw new ToolException('Choice options can only be changed on select, radio or checkbox-group fields.');
                }
                $choiceType = $current[$key]['bfType'];
                $allowMultipleSelections = $choiceType === 'bfCheckboxGroup'
                    || ($choiceType === 'bfSelect' && (bool) ($change['multiple'] ?? $current[$key]['multiple']));
                $change['options'] = $this->input->normalizeChoices(
                    $change['options'],
                    $allowMultipleSelections,
                    $choiceType === 'bfSelect' && !$allowMultipleSelections
                );
                if ($change['options'] === []) {
                    throw new ToolException('Choice fields must keep at least one option.');
                }
            }
            if (array_key_exists('multiple', $change)) {
                if (($current[$key]['bfType'] ?? '') !== 'bfSelect' || !is_bool($change['multiple'])) {
                    throw new ToolException('Only select fields support the multiple setting.');
                }
                if (
                    !$change['multiple'] && !array_key_exists('options', $change)
                    && (bool) ($current[$key]['multiple'] ?? false)
                ) {
                    throw new ToolException('When disabling multiple selection, include the options so the single default can be validated.');
                }
            }
            if (array_key_exists('default_value', $change)) {
                if (
                    !in_array($current[$key]['bfType'] ?? '', ['bfTextfield', 'bfTextarea', 'bfNumberInput'], true)
                    || !is_string($change['default_value']) || mb_strlen($change['default_value']) > 4000
                ) {
                    throw new ToolException('A default value can only be set on text, textarea or number fields and is limited to 4000 characters.');
                }
                $this->input->assertPlainText($change['default_value']);
            }
            if (array_key_exists('default_from_user', $change)) {
                if (
                    array_key_exists('default_value', $change)
                    || !in_array($current[$key]['bfType'] ?? '', ['bfTextfield', 'bfTextarea'], true)
                    || (isset($change['type']) && !in_array($change['type'], ['text', 'textarea'], true))
                ) {
                    throw new ToolException('A value from the user can only be set on a text or textarea field, and not together with a default value.');
                }
                // The server writes the call itself; it replaces the stored value like a default value does.
                $change['default_value'] = $this->input->normalizeDefaultFromUser($change['default_from_user']);
                unset($change['default_from_user']);
            }
            if (array_key_exists('max_length', $change)) {
                if (
                    !in_array($current[$key]['bfType'] ?? '', ['bfTextfield', 'bfTextarea'], true)
                    || !is_int($change['max_length']) || $change['max_length'] < 0 || $change['max_length'] > 10000
                ) {
                    throw new ToolException('Maximum length must be from 0 to 10000 and can only be set on text or textarea fields.');
                }
            }
            if (
                array_key_exists('readonly', $change)
                && (!in_array($current[$key]['bfType'] ?? '', ['bfTextfield', 'bfTextarea', 'bfNumberInput'], true)
                    || !is_bool($change['readonly']))
            ) {
                throw new ToolException('Only text, textarea and number fields support the read-only setting.');
            }
            $currentFieldType = $current[$key]['bfType'] ?? '';
            $targetFieldType = $change['type'] ?? match ($currentFieldType) {
                'bfTextfield' => 'text',
                'bfTextarea' => 'textarea',
                default => '',
            };
            foreach (['size' => 'text', 'width' => 'textarea', 'height' => 'textarea'] as $property => $supportedType) {
                if (!array_key_exists($property, $change)) {
                    continue;
                }
                if ($targetFieldType !== $supportedType) {
                    throw new ToolException(sprintf('The %s setting is only supported on %s fields.', $property, $supportedType));
                }
                $change[$property] = $this->input->normalizeCssDimension($change[$property], $property);
            }
            if (array_key_exists('checked', $change) || array_key_exists('value', $change)) {
                if (($current[$key]['bfType'] ?? '') !== 'bfCheckbox') {
                    throw new ToolException('Only checkbox fields support checked and value settings.');
                }
                if (array_key_exists('checked', $change) && !is_bool($change['checked'])) {
                    throw new ToolException('A checkbox checked setting must be boolean.');
                }
                if (array_key_exists('value', $change)) {
                    $change['value'] = $this->input->normalizeCheckboxValue($change['value']);
                }
            }
            $change = $this->normalizeValidationChange($change, $current[$key]);
            if (array_key_exists('required', $change) || array_key_exists('required_message', $change)) {
                $change['requiredConfig'] = $this->normalizeRequiredChange($change, $current[$key]);
                unset($change['required'], $change['required_message']);
            }
            if (
                isset($change['type'])
                && $change['type'] !== ($current[$key]['bfType'] === 'bfTextfield' ? 'text' : 'textarea')
                    && ($this->input->intValue($current[$key]['validationId'] ?? 0) !== 0
                    || $this->input->intValue($current[$key]['initId'] ?? 0) !== 0
                    || $this->input->intValue($current[$key]['actionId'] ?? 0) !== 0
                    || $this->input->stringValue($current[$key]['validationCode'] ?? '') !== ''
                    || $this->input->stringValue($current[$key]['initCode'] ?? '') !== ''
                    || $this->input->stringValue($current[$key]['actionCode'] ?? '') !== ''
                    || !empty($current[$key]['password']) || !empty($current[$key]['mailback'])
                    || !empty($current[$key]['mailbackAsSender']) || !empty($current[$key]['mailbackfile']))
            ) {
                throw new ToolException('A field with scripts, validation, password or mailback settings cannot change type through MCP.');
            }
            if (($current[$key]['bfType'] ?? '') === 'bfRadioGroup') {
                $requiredConfig = $change['requiredConfig'] ?? null;
                $isRequired = (is_array($requiredConfig) ? ($requiredConfig['required'] ?? null) : null)
                    ?? ($current[$key][RequiredAnswerValidator::MARKER] ?? false) === true;
                if ($isRequired && (isset($change['options']) || isset($change['requiredConfig']))) {
                    $this->input->assertRequirableRadio(
                        isset($change['options'])
                            ? count((array) $change['options'])
                            : $this->storedChoiceCount($current[$key])
                    );
                }
            }
            foreach (['label', 'placeholder'] as $property) {
                if (array_key_exists($property, $change)) {
                    $change[$property] = trim($this->input->stringValue($change[$property]));
                    if (($property === 'label' && $change[$property] === '') || mb_strlen($change[$property]) > 255) {
                        throw new ToolException('Field labels are required and field text is limited to 255 characters.');
                    }
                    $this->input->assertPlainText($change[$property]);
                }
            }
            if (array_key_exists('hint', $change)) {
                if (!is_string($change['hint']) || mb_strlen($change['hint']) > 1000) {
                    throw new ToolException('Field hints must be plain text limited to 1000 characters.');
                }
                $change['hint'] = trim($change['hint']);
                $this->input->assertPlainText($change['hint']);
            }
            $updateByName[$key] = $change;
        }

        return [$updateByName, $renameTargets];
    }

    /**
     * Checks the number settings a change leaves behind. A field badly configured in
     * the editor stays editable as long as its number settings are not touched.
     *
     * @param array<mixed> $change
     * @param array<string, mixed> $current
     * @return array<mixed>
     * @throws ToolException
     */
    private function normalizeNumberChange(array $change, array $current): array
    {
        if (WidgetOptions::widget($current) !== '') {
            throw new ToolException('The bounds and value of a number field that uses a widget are set in the QuickMode editor.');
        }
        foreach (['min' => 'minimum', 'max' => 'maximum', 'step' => 'step'] as $property => $setting) {
            if (array_key_exists($property, $change)) {
                $change[$property] = McpNumberSettings::number($change[$property], $setting, $property !== 'step');
            }
        }
        if (array_key_exists('default_value', $change)) {
            $change['default_value'] = McpNumberSettings::number($change['default_value'], 'initial value');
        }
        McpNumberSettings::assertConsistent(
            $this->input->stringValue($change['min'] ?? $current['min'] ?? ''),
            $this->input->stringValue($change['max'] ?? $current['max'] ?? ''),
            $this->input->stringValue($change['step'] ?? $current['step'] ?? '1'),
            $this->input->stringValue($change['default_value'] ?? $current['value'] ?? '')
        );

        return $change;
    }

    /** @param array<string, mixed> $properties */
    private function storedChoiceCount(array $properties): int
    {
        $lines = explode("\n", str_replace("\r", '', $this->input->stringValue($properties['group'] ?? '')));

        return count(array_filter($lines, static fn (string $line): bool => count(explode(';', $line)) === 3));
    }

    /** @param array<string, mixed> $change
     *  @param array<string, mixed> $current
     *  @return array{required: bool, message: string, requested: bool, library: bool}
     */
    private function normalizeRequiredChange(array $change, array $current): array
    {
        if (!in_array($current['bfType'] ?? '', ['bfTextfield', 'bfTextarea', 'bfNumberInput', 'bfSelect', 'bfRadioGroup', 'bfCheckbox'], true)) {
            throw new ToolException('Only text, textarea, number, select, radio and checkbox fields can use the required setting.');
        }
        $requiredCheck = RequiredAnswerValidator::requiredCheck($this->input->stringValue($current['bfType'] ?? ''));
        if (($current['bfType'] ?? '') === 'bfNumberInput' && WidgetOptions::widget($current) !== '') {
            throw new ToolException('The required setting of a number field that uses a widget is set in the QuickMode editor.');
        }

        $validationFunction = $this->input->stringValue($current['validationFunctionName'] ?? '');
        // As on creation, a library validation takes the place of the required check and the flag keeps the asterisk.
        $libraryAfter = array_key_exists('validation', $change)
            ? $change['validation'] !== ''
            : in_array($validationFunction, McpFormInputNormalizer::LIBRARY_VALIDATIONS, true);
        $isRequired = $libraryAfter
            ? ($current['required'] ?? false) === true
            : $validationFunction === $requiredCheck
                && $this->input->intValue($current['validationCondition'] ?? 0) === 1
                && $this->input->stringValue($current['validationCode'] ?? '') === '';
        $hasValidation = $this->input->intValue($current['validationId'] ?? 0) !== 0
            || $this->input->stringValue($current['validationCode'] ?? '') !== ''
            || $validationFunction !== ''
            || $this->input->intValue($current['validationCondition'] ?? 0) !== 0;

        if (array_key_exists('required', $change) && !is_bool($change['required'])) {
            throw new ToolException('A required setting must be boolean.');
        }
        $required = $change['required'] ?? $isRequired;
        if (array_key_exists('required_message', $change) && !is_string($change['required_message'])) {
            throw new ToolException('A required message must be plain text.');
        }
        $message = array_key_exists('required_message', $change)
            ? trim($change['required_message'])
            : ($isRequired ? $this->input->stringValue($current['validationMessage'] ?? '') : '');
        if (mb_strlen($message) > 255) {
            throw new ToolException('A required message must be plain text of at most 255 characters.');
        }
        $this->input->assertPlainText($message);

        if (array_key_exists('required_message', $change) && !$required) {
            throw new ToolException('A required message can only be set when the field is required.');
        }
        if ($libraryAfter && array_key_exists('required_message', $change) && $message !== '') {
            throw new ToolException('With a library validation, the message shown when it fails is validation_message.');
        }
        if ($required && $hasValidation && !$isRequired && !$libraryAfter) {
            throw new ToolException('A field with another validation cannot be made required through MCP.');
        }
        if ($required) {
            $this->input->requiredValidationScriptId($requiredCheck);
        }

        return [
            'required' => $required,
            'message' => $message,
            'requested' => ($change['required'] ?? null) === true,
            'library' => $libraryAfter,
        ];
    }

    /**
     * The library validation, the mailback setting and the date/time options of a change, checked against the field.
     *
     * @param array<string, mixed> $change
     * @param array<string, mixed> $current
     * @return array<string, mixed>
     * @throws ToolException
     */
    private function normalizeValidationChange(array $change, array $current): array
    {
        $isText = ($current['bfType'] ?? '') === 'bfTextfield';
        $widget = array_key_exists('widget', $change) ? $this->input->stringValue($change['widget']) : WidgetOptions::widget($current);
        $function = $this->input->stringValue($current['validationFunctionName'] ?? '');
        $isLibrary = in_array($function, McpFormInputNormalizer::LIBRARY_VALIDATIONS, true);
        $isRequiredCheck = $isText
            && $function === RequiredAnswerValidator::requiredCheck('bfTextfield')
            && $this->input->intValue($current['validationCondition'] ?? 0) === 1
            && $this->input->stringValue($current['validationCode'] ?? '') === '';
        if (array_key_exists('validation_message', $change) && !array_key_exists('validation', $change)) {
            throw new ToolException('A validation message is given together with the validation.');
        }
        if (array_key_exists('validation', $change)) {
            $validation = $this->input->normalizeValidation($change['validation']);
            if (!$isText || $widget !== '') {
                throw new ToolException('A library validation can only be set on a text field without widget.');
            }
            $hasOther = !$isLibrary && !$isRequiredCheck && (
                $this->input->intValue($current['validationId'] ?? 0) !== 0
                || $this->input->stringValue($current['validationCode'] ?? '') !== ''
                || $function !== ''
                || $this->input->intValue($current['validationCondition'] ?? 0) !== 0
            );
            if ($hasOther) {
                throw new ToolException('This field already has another validation that MCP cannot replace.');
            }
            $message = $this->input->normalizeValidationMessage($change['validation_message'] ?? '');
            if ($validation === '' && $message !== '') {
                throw new ToolException('A validation message needs a validation.');
            }
            if ($validation === '' && !$isLibrary) {
                unset($change['validation'], $change['validation_message']);
            } else {
                $change['validation'] = $validation;
                $change['validation_message'] = $message;
                if ($validation !== '') {
                    $this->input->requiredValidationScriptId($validation);
                    if ($isRequiredCheck && !array_key_exists('required', $change)) {
                        // Keep the obligation represented by the standard check, including older trees without the flag.
                        $change['required'] = true;
                    }
                }
            }
        }
        if (array_key_exists('mailback', $change)) {
            $target = array_key_exists('validation', $change) ? $change['validation'] : ($isLibrary ? $function : '');
            if (!is_bool($change['mailback']) || !$isText || ($change['mailback'] && $target !== 'ff_validemail')) {
                throw new ToolException('The mailback setting is only supported on a text field with the ff_validemail validation.');
            }
        }
        if (array_key_exists('validation', $change) && $change['validation'] !== 'ff_validemail' && ($current['mailback'] ?? false)) {
            $change['mailback'] = false;
        }
        $datetimeChange = $change;
        if ($widget === 'datetime' && array_key_exists('widget_mode', $change)) {
            // A mode change must also validate bounds retained from the stored field.
            foreach (['widget_min' => 'widgetMin', 'widget_max' => 'widgetMax'] as $input => $property) {
                if (!array_key_exists($input, $datetimeChange)) {
                    $datetimeChange[$input] = $this->input->stringValue($current[$property] ?? '');
                }
            }
        }
        $options = $this->input->normalizeDatetimeOptions($datetimeChange, $widget, $this->input->stringValue($current['widgetMode'] ?? 'datetime'));
        foreach (['widget_mode', 'widget_min', 'widget_max', 'widget_step'] as $input) {
            unset($change[$input]);
        }
        if ($options !== []) {
            $change['widgetOptions'] = $options;
        }

        return $change;
    }
}
