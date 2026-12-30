<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp\Tool;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\DestructiveMcpTool;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpFormWriter;

/** Adds, edits and removes supported fields on compatible QuickMode forms. */
final class ManageFormFieldsTool implements DestructiveMcpTool
{
    public function __construct(private readonly McpFormWriter $writer)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'bfng_manage_form_fields';
    }

    #[\Override]
    public function title(): string
    {
        return 'Manage form fields';
    }

    #[\Override]
    public function description(): string
    {
        return 'Adds, updates, removes or reorders text, textarea, number, select, radio, checkbox-group and checkbox fields on compatible QuickMode forms; adds calendar, file upload, separator and signature fields; the label and hint of these four, and of existing hidden fields and buttons (label only), can be changed. Text fields can use safe email, URL, phone, date/time, country or address widgets. '
            . 'Pages can be added, have plain-text intro text updated or empty pages removed; new fields can target existing or new pages, and existing fields can move between pages. Updates can change safe field names, text/textarea type, labels, placeholders, help hints, dimensions, default values, maximum lengths, read-only and required state, checkbox values, select multiplicity or choice options. Renaming requires no submissions, scripts, validations, templates or integrations that could refer to the field. '
            . 'Fields of a page, or pages, can be reordered with a complete order and the expected_version of the form, also when it has submissions; a reorder that would break a visibility rule is refused. '
            . 'Existing custom scripts and settings are preserved; the required option uses only the standard non-empty validation. Fields cannot be removed after submissions exist. '
            . 'Fields can be grouped in titled sections inside a page: give a new field a section title, move a field with the section setting, rename or describe a section with update_sections; fields of a section must stay together when reordering, and a section left without field is removed. '
            . 'It can also replace the supported visibility rules between fields. Forms with other field types or other nested structures than sections are not changed. Choice options cannot be changed after submissions exist.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        $newField = [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'number', 'select', 'radio', 'checkbox_group', 'checkbox', 'calendar', 'file', 'separator', 'signature'], 'description' => 'Field type. Calendar, file (upload), separator and signature take only a name, label, hint, page and section; an upload also takes allowed_extensions.'],
                'widget' => ['type' => 'string', 'enum' => ['email', 'url', 'phone', 'datetime', 'country', 'address'], 'description' => 'Optional widget for a text field. Widget-specific options are not configured through MCP.'],
                'validation' => ['type' => 'string', 'enum' => ['', 'ff_validemail', 'ff_url_validation', 'ff_validate_date', 'ff_validate_date_DDMMYYYY', 'ff_integer', 'ff_integer_or_empty', 'ff_realamount'], 'description' => 'Library validation of a text field without widget, such as ff_validemail for an email address; with required it also shows the required mark. An empty string removes it.'],
                'validation_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Plain-text message shown when the validation fails; needs validation.'],
                'mailback' => ['type' => 'boolean', 'description' => 'Send the visitor a copy of the answers at this address; only on a text field with the ff_validemail validation.'],
                'widget_mode' => ['type' => 'string', 'enum' => ['date', 'datetime', 'time'], 'description' => 'Mode of a datetime widget: date only, date and time, or time only.'],
                'widget_min' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Earliest value of a datetime widget: "now", an empty string (none) or a value of its mode, such as 2026-12-31 or 2026-12-31T09:00.'],
                'widget_max' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Latest value of a datetime widget: "now", an empty string (none) or a value of its mode.'],
                'widget_step' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440, 'description' => 'Minutes between the times a datetime widget offers; 0 for any.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Unique field name.'],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Plain-text field label.'],
                'placeholder' => ['type' => 'string', 'maxLength' => 255, 'default' => '', 'description' => 'Optional plain-text placeholder.'],
                'hint' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional plain-text help shown with the field.'],
                'size' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional text-field width; only simple CSS dimensions are accepted.'],
                'width' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional textarea width; only simple CSS dimensions are accepted.'],
                'height' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional textarea height; only simple CSS dimensions are accepted.'],
                'default_value' => ['type' => 'string', 'maxLength' => 4000, 'description' => 'Optional initial value of a text, textarea or number field; plain text, or a decimal number.'],
                'default_from_user' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Optional key of a value taken from the logged-in user when the form is shown, instead of default_value: user.id, user.name, user.username, user.email, profile.address1, profile.city, profile.postal_code, profile.phone, profile.dob, date.datetime, field.<name> of a published user custom field, or piece.<name> of a published library piece of type User Value, whose function is called without argument. Text and textarea fields only; empty for a visitor, except date.datetime and piece functions, which decide.'],
                'min' => ['type' => 'string', 'maxLength' => 32, 'description' => 'Optional decimal minimum of a number field, such as "0" or "-1.5".'],
                'max' => ['type' => 'string', 'maxLength' => 32, 'description' => 'Optional decimal maximum of a number field.'],
                'step' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32, 'description' => 'Positive decimal step of a number field; defaults to "1".'],
                'max_length' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000, 'description' => 'Optional maximum characters for a text or textarea field; 0 means unlimited.'],
                'readonly' => ['type' => 'boolean', 'description' => 'Whether a text, textarea or number field is read-only.'],
                'multiple' => ['type' => 'boolean', 'description' => 'Allow multiple selected values on a select field.'],
                'checked' => ['type' => 'boolean', 'description' => 'Initial checked state for a checkbox field.'],
                'value' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Submitted value for a checkbox field.'],
                'required' => ['type' => 'boolean', 'description' => 'Make a text, textarea, number, select, radio or checkbox field required; a required checkbox must be ticked. A required radio field needs at least two choices.'],
                'required_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional plain-text required message.'],
                'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing or newly added QuickMode page number, starting at 1; defaults to the first page.'],
                'allowed_extensions' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Comma-separated extensions an upload field accepts, from: pdf, jpg, jpeg, png, gif, webp, doc, docx, odt, rtf, txt, csv, xls, xlsx, ods, ppt, pptx, odp, zip. Default: pdf,jpg,jpeg,png,doc,docx,odt. File fields only.'],
                'section' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional title of a section (a titled visual separation inside the page) that holds this field. Consecutive fields with the same title share one section.'],
                'section_description' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional plain-text description of the section, used when the section is created; needs section.'],
                'options' => self::choiceOptionsSchema(),
            ],
            'required' => ['type', 'name', 'label'],
            'additionalProperties' => false,
        ];
        $updateField = [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Existing field name.'],
                'new_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Optional new field name. Rename is refused if submissions, scripts, validations, templates or integrations could refer to the field.'],
                'type' => ['type' => 'string', 'enum' => ['text', 'textarea'], 'description' => 'Optional new text or textarea type.'],
                'widget' => ['type' => 'string', 'enum' => ['', 'email', 'url', 'phone', 'datetime', 'country', 'address'], 'description' => 'Optional widget for a text field. To remove a widget, provide an empty string. Widget-specific options are not configured through MCP.'],
                'validation' => ['type' => 'string', 'enum' => ['', 'ff_validemail', 'ff_url_validation', 'ff_validate_date', 'ff_validate_date_DDMMYYYY', 'ff_integer', 'ff_integer_or_empty', 'ff_realamount'], 'description' => 'Library validation of a text field without widget, such as ff_validemail for an email address; with required it also shows the required mark. An empty string removes it.'],
                'validation_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Plain-text message shown when the validation fails; needs validation.'],
                'mailback' => ['type' => 'boolean', 'description' => 'Send the visitor a copy of the answers at this address; only on a text field with the ff_validemail validation.'],
                'widget_mode' => ['type' => 'string', 'enum' => ['date', 'datetime', 'time'], 'description' => 'Mode of a datetime widget: date only, date and time, or time only.'],
                'widget_min' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Earliest value of a datetime widget: "now", an empty string (none) or a value of its mode, such as 2026-12-31 or 2026-12-31T09:00.'],
                'widget_max' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Latest value of a datetime widget: "now", an empty string (none) or a value of its mode.'],
                'widget_step' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440, 'description' => 'Minutes between the times a datetime widget offers; 0 for any.'],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Optional new plain-text label.'],
                'placeholder' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional new plain-text placeholder.'],
                'hint' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional new plain-text help shown with the field; an empty string clears it.'],
                'size' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Text-field width such as 240px, 80%, 18rem or auto; an empty string clears it.'],
                'width' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Textarea width as a simple CSS dimension; an empty string clears it.'],
                'height' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Textarea height as a simple CSS dimension; an empty string clears it.'],
                'default_value' => ['type' => 'string', 'maxLength' => 4000, 'description' => 'Optional new initial value of a text, textarea or number field; plain text, or a decimal number.'],
                'default_from_user' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Optional key of a value taken from the logged-in user when the form is shown, instead of default_value: user.id, user.name, user.username, user.email, profile.address1, profile.city, profile.postal_code, profile.phone, profile.dob, date.datetime, field.<name> of a published user custom field, or piece.<name> of a published library piece of type User Value, whose function is called without argument. Text and textarea fields only; empty for a visitor, except date.datetime and piece functions, which decide.'],
                'min' => ['type' => 'string', 'maxLength' => 32, 'description' => 'New decimal minimum of a number field; an empty string clears it.'],
                'max' => ['type' => 'string', 'maxLength' => 32, 'description' => 'New decimal maximum of a number field; an empty string clears it.'],
                'step' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32, 'description' => 'New positive decimal step of a number field.'],
                'max_length' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000, 'description' => 'Maximum characters for a text or textarea field; 0 means unlimited.'],
                'readonly' => ['type' => 'boolean', 'description' => 'Set whether the text, textarea or number field is read-only.'],
                'multiple' => ['type' => 'boolean', 'description' => 'Whether a select field accepts more than one choice.'],
                'checked' => ['type' => 'boolean', 'description' => 'New initial checked state for a checkbox field.'],
                'value' => ['type' => 'string', 'maxLength' => 255, 'description' => 'New submitted value for a checkbox field.'],
                'required' => ['type' => 'boolean', 'description' => 'Whether a text, textarea, number, select, radio or checkbox field is required; a required checkbox must be ticked. A required radio field needs at least two choices.'],
                'required_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'New plain-text required message.'],
                'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Move the field to an existing or newly added QuickMode page number, starting at 1.'],
                'allowed_extensions' => ['type' => 'string', 'maxLength' => 200, 'description' => 'New comma-separated extensions of a file (upload) field, from the same list as when adding one.'],
                'section' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Move the field into the section of that title on its page (created at the end of the page if missing); an empty string takes it out of its section.'],
                'options' => self::choiceOptionsSchema(false),
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];

        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Id of the MCP-managed form.'],
                'add_pages' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10, 'default' => 0, 'description' => 'Number of blank QuickMode pages to append before adding or moving fields.'],
                'update_pages' => [
                    'type' => 'array',
                    'maxItems' => 10,
                    'default' => [],
                    'description' => 'Set plain-text intro text on existing or newly added pages. Markup and module/plugin syntax are rejected.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page number, starting at 1.'],
                            'intro' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Plain-text intro; an empty string clears it.'],
                        ],
                        'required' => ['page', 'intro'],
                        'additionalProperties' => false,
                    ],
                ],
                'remove_pages' => ['type' => 'array', 'maxItems' => 10, 'default' => [], 'items' => ['type' => 'integer', 'minimum' => 1], 'description' => 'Existing empty page numbers to remove; submissions prevent page removal.'],
                'update_sections' => [
                    'type' => 'array',
                    'maxItems' => 30,
                    'default' => [],
                    'description' => 'Rename a section or change its plain-text description. A section left without field is removed.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page number, starting at 1.'],
                            'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Current title of the section.'],
                            'new_title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'New title.'],
                            'description' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'New plain-text description; an empty string clears it.'],
                        ],
                        'required' => ['page', 'title'],
                        'additionalProperties' => false,
                    ],
                ],
                'add' => ['type' => 'array', 'maxItems' => 30, 'default' => [], 'items' => $newField, 'description' => 'Fields to add.'],
                'update' => ['type' => 'array', 'maxItems' => 30, 'default' => [], 'items' => $updateField, 'description' => 'Existing fields to update.'],
                'remove' => ['type' => 'array', 'maxItems' => 30, 'default' => [], 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100], 'description' => 'Existing field names to remove.'],
                'expected_version' => ['type' => 'integer', 'minimum' => 0, 'description' => 'The version returned by bfng_get_form. The change is refused if the form has another version now. Required to reorder.'],
                'page_order' => ['type' => 'array', 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1], 'description' => 'New page order: every current page number exactly once, such as [2, 1, 3]. In a call of its own.'],
                'field_order' => [
                    'type' => 'array',
                    'maxItems' => 20,
                    'description' => 'New field order of one or more pages. In a call of its own.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page number, starting at 1.'],
                            'fields' => ['type' => 'array', 'maxItems' => 200, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100], 'description' => 'Every field name of the page exactly once, in the new order.'],
                        ],
                        'required' => ['page', 'fields'],
                        'additionalProperties' => false,
                    ],
                ],
                'visibility_rules' => [
                    'type' => 'array',
                    'maxItems' => 30,
                    'description' => 'Optional complete replacement for supported field visibility rules. An empty list clears them. A rule shows or hides one field when another equals or does not equal a plain-text value.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'target' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Existing field to show or hide.'],
                            'source' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Existing field whose value is tested.'],
                            'operator' => ['type' => 'string', 'enum' => ['equals', 'not_equals'], 'description' => 'Whether the source equals the value.'],
                            'value' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Plain-text value to compare.'],
                            'visible' => ['type' => 'boolean', 'description' => 'Whether the target is shown when the condition matches.'],
                        ],
                        'required' => ['target', 'source', 'operator', 'value', 'visible'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function readOnly(): bool
    {
        return false;
    }

    #[\Override]
    public function allows(User $user): bool
    {
        return $user->authorise('core.manage', 'com_breezingformsng')
            && $user->authorise('core.edit', 'com_breezingformsng');
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        return $this->writer->manageFields($arguments, $user);
    }

    /** @return array<string, mixed> */
    private static function choiceOptionsSchema(bool $withDefault = true): array
    {
        $schema = [
            'type' => 'array',
            'maxItems' => 30,
            'description' => 'Choices for select, radio and checkbox_group fields; each value must be unique. The first choice of a single select may have an empty value: a "choose" entry that does not count as an answer.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                    'value' => ['type' => 'string', 'maxLength' => 255],
                    'selected' => ['type' => 'boolean', 'default' => false],
                ],
                'required' => ['label', 'value'],
                'additionalProperties' => false,
            ],
        ];
        if ($withDefault) {
            $schema['default'] = [];
        }

        return $schema;
    }
}
