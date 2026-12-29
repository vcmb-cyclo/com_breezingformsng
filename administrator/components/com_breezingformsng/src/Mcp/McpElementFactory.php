<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Builds the QuickMode node of a field created through MCP, with the settings the editor gives a new one.
 */
final class McpElementFactory
{
    public function __construct(private readonly McpFormInputNormalizer $input)
    {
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
                'id' => 'bfQuickModeElement' . $order . '_' . strtolower(Cast::string($field['name'])),
                'mdata' => '{"deletable":true,"type":"element"}',
            ],
            'data' => ['title' => $field['label']],
            'properties' => $properties,
            'children' => [],
        ];
    }
}
