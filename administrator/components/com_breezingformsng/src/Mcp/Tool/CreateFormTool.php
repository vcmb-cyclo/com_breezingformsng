<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp\Tool;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpFormWriter;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpTool;

/** Creates a blank, unpublished form with safe default settings. */
final class CreateFormTool implements McpTool
{
    public function __construct(private readonly McpFormWriter $writer)
    {
    }

    #[\Override]
    public function name(): string
    {
        return 'bfng_create_form';
    }

    #[\Override]
    public function title(): string
    {
        return 'Create form';
    }

    #[\Override]
    public function description(): string
    {
        return 'Creates an unpublished BreezingForms NG form with up to 10 pages, an optional plain-text introduction for each page and up to 30 text, textarea, number, select, radio, checkbox-group or checkbox fields, optionally grouped in titled sections (give consecutive fields the same section title; a section is a framed group with its title as legend). Text fields can use safe email, URL, phone, date/time, country or address widgets. '
            . 'Text, textarea, number, select and radio fields can use the standard non-empty validation; custom scripts, other validations, integrations, file uploads, payments and notification destinations are not configured.';
    }

    #[\Override]
    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Internal form name.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Title shown to administrators and visitors.'],
                'description' => ['type' => 'string', 'maxLength' => 10000, 'default' => '', 'description' => 'Optional form description.'],
                'page_intro' => ['type' => 'string', 'maxLength' => 1000, 'default' => '', 'description' => 'Optional plain-text introduction for the first page. Markup and module/plugin syntax are rejected.'],
                'pages' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'Optional number of pages; by default the highest page given to a field, or 1. Pages without field are created empty.'],
                'page_intros' => [
                    'type' => 'array',
                    'maxItems' => 10,
                    'default' => [],
                    'description' => 'Optional plain-text introduction of pages, by page number (page 1 can also use page_intro). Markup and module/plugin syntax are rejected.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'description' => 'Page number, starting at 1.'],
                            'intro' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Plain-text intro; an empty string means none.'],
                        ],
                        'required' => ['page', 'intro'],
                        'additionalProperties' => false,
                    ],
                ],
                'fields' => [
                    'type' => 'array',
                    'maxItems' => 30,
                    'default' => [],
                    'description' => 'Optional fields. Names must be unique; labels, placeholders, initial values and choice labels/values are plain text. Text fields support a maximum length.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['text', 'textarea', 'number', 'select', 'radio', 'checkbox_group', 'checkbox', 'calendar', 'file', 'separator', 'signature'], 'description' => 'Field type. Calendar, file (upload), separator and signature take only a name, label, hint, page and section; an upload also takes allowed_extensions.'],
                            'widget' => ['type' => 'string', 'enum' => ['email', 'url', 'phone', 'datetime', 'country', 'address'], 'description' => 'Optional email, URL, phone, date/time, country or address widget for a text field. Widget-specific options are not configured through MCP.'],
                            'validation' => ['type' => 'string', 'enum' => ['', 'ff_validemail', 'ff_url_validation', 'ff_validate_date', 'ff_validate_date_DDMMYYYY', 'ff_integer', 'ff_integer_or_empty', 'ff_realamount'], 'description' => 'Library validation of a text field without widget, such as ff_validemail for an email address; with required it also shows the required mark. An empty string removes it.'],
                            'validation_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Plain-text message shown when the validation fails; needs validation.'],
                            'mailback' => ['type' => 'boolean', 'description' => 'Send the visitor a copy of the answers at this address; only on a text field with the ff_validemail validation.'],
                            'widget_mode' => ['type' => 'string', 'enum' => ['date', 'datetime', 'time'], 'description' => 'Mode of a datetime widget: date only, date and time, or time only.'],
                            'widget_min' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Earliest value of a datetime widget: "now", an empty string (none) or a value of its mode, such as 2026-12-31 or 2026-12-31T09:00.'],
                            'widget_max' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Latest value of a datetime widget: "now", an empty string (none) or a value of its mode.'],
                            'widget_step' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1440, 'description' => 'Minutes between the times a datetime widget offers; 0 for any.'],
                            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Field name, starting with a letter; letters, numbers and underscores only.'],
                            'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Plain-text field label.'],
                            'placeholder' => ['type' => 'string', 'maxLength' => 255, 'default' => '', 'description' => 'Optional plain-text placeholder.'],
                            'hint' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional plain-text help shown with the field.'],
                            'size' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional text-field width, for example 240px, 80%, 18rem or auto.'],
                            'width' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional textarea width, for example 480px, 100% or 30rem.'],
                            'height' => ['type' => 'string', 'maxLength' => 20, 'description' => 'Optional textarea height, for example 120px or 8rem.'],
                            'default_value' => ['type' => 'string', 'maxLength' => 4000, 'description' => 'Optional initial value of a text, textarea or number field; plain text, or a decimal number.'],
                            'default_from_user' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Optional key of a value taken from the logged-in user when the form is shown, instead of default_value: user.id, user.name, user.username, user.email, profile.address1, profile.city, profile.postal_code, profile.phone, profile.dob, date.datetime, field.<name> of a published user custom field, or piece.<name> of a published library piece of type User Value, whose function is called without argument. Text and textarea fields only; empty for a visitor, except date.datetime and piece functions, which decide.'],
                            'min' => ['type' => 'string', 'maxLength' => 32, 'description' => 'Optional decimal minimum of a number field, such as "0" or "-1.5".'],
                            'max' => ['type' => 'string', 'maxLength' => 32, 'description' => 'Optional decimal maximum of a number field.'],
                            'step' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 32, 'description' => 'Positive decimal step of a number field; defaults to "1".'],
                            'max_length' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000, 'description' => 'Optional maximum characters for a text or textarea field; 0 means unlimited.'],
                            'readonly' => ['type' => 'boolean', 'description' => 'Whether a text, textarea or number field is read-only.'],
                            'multiple' => ['type' => 'boolean', 'description' => 'Allow multiple selected values on a select field.'],
                            'checked' => ['type' => 'boolean', 'description' => 'Initial checked state for a checkbox field.'],
                            'value' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Submitted value for a checkbox field; defaults to "1".'],
                            'required' => ['type' => 'boolean', 'description' => 'Make a text, textarea, number, select, radio or checkbox field required; a required checkbox must be ticked. A required radio field needs at least two choices.'],
                            'required_message' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional plain-text message shown when a required field is empty.'],
                            'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 1, 'description' => 'Page of the field, starting at 1; pages are created up to the highest number used.'],
                            'allowed_extensions' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Comma-separated extensions an upload field accepts, from: pdf, jpg, jpeg, png, gif, webp, doc, docx, odt, rtf, txt, csv, xls, xlsx, ods, ppt, pptx, odp, zip. Default: pdf,jpg,jpeg,png,doc,docx,odt. File fields only.'],
                            'section' => ['type' => 'string', 'maxLength' => 255, 'description' => 'Optional title of a section (a titled visual separation inside the page) that holds this field. Consecutive fields with the same title share one section.'],
                            'section_description' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional plain-text description of the section, used when the section is created; needs section.'],
                            'options' => [
                                'type' => 'array',
                                'maxItems' => 30,
                                'default' => [],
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
                            ],
                        ],
                        'required' => ['type', 'name', 'label'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['name', 'title'],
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
            && $user->authorise('core.create', 'com_breezingformsng');
    }

    #[\Override]
    public function call(array $arguments, User $user): array
    {
        return $this->writer->create($arguments, $user);
    }
}
