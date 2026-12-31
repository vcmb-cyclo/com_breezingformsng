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

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// The help of the form editor: one tab per tab of the editor, plus the tree and some tips.
/** @var \Joomla\CMS\Application\CMSApplication $app */
$app = Factory::getApplication();
$document = $app->getDocument() ?? throw new \RuntimeException('The document is not available.');
$language = $app->getLanguage();
$prefix = 'COM_BREEZINGFORMSNG_HELP_EDITOR_';

/** HTMLHelper returns mixed: only a string can be echoed. */
$html = static function (string $method, mixed ...$arguments): string {
    $output = HTMLHelper::_($method, ...$arguments);

    return is_string($output) ? $output : '';
};

/** Tab id => [label key, content suffix, icon]. The labels of the editor tabs are those of the editor. */
$tabs = [
    'overview'     => [$prefix . 'TAB_OVERVIEW', 'OVERVIEW', 'fa-compass'],
    'tree'         => [$prefix . 'TAB_TREE', 'TREE', 'fa-sitemap'],
    'elements'     => [$prefix . 'TAB_ELEMENTS', 'ELEMENTS', 'fa-shapes'],
    'properties'   => ['COM_BREEZINGFORMSNG_PROPERTIES', 'PROPERTIES', 'fa-sliders'],
    'availability' => ['COM_BREEZINGFORMSNG_AVAILABILITY', 'AVAILABILITY', 'fa-calendar-check'],
    'advanced'     => ['COM_BREEZINGFORMSNG_ADVANCED', 'ADVANCED', 'fa-gears'],
    'options'      => ['COM_BREEZINGFORMSNG_OPTIONS', 'OPTIONS', 'fa-list-check'],
    'preview'      => [$prefix . 'TAB_PREVIEW', 'PREVIEW', 'fa-eye'],
    'debug'        => ['COM_BREEZINGFORMSNG_DEBUG_MODE', 'DEBUG', 'fa-bug'],
    'tips'         => [$prefix . 'TAB_TIPS', 'TIPS', 'fa-lightbulb'],
];

/** Element types by family, in the order of the editor's "Type" list: [label, suffix of the description key, icon of the type]. */
$elementFamilies = [
    'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_INPUT' => [
        [Text::_('COM_BREEZINGFORMSNG_TEXTFIELD'), 'TEXT', 'Text'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_PASSWORD'), 'PASSWORD', 'Password'],
        [Text::_('COM_BREEZINGFORMSNG_TEXTAREA'), 'TEXTAREA', 'Textarea'],
        [Text::_('COM_BREEZINGFORMSNG_HIDDEN'), 'HIDDEN', 'Hidden'],
        [Text::_('COM_BREEZINGFORMSNG_NUMBER_INPUT'), 'NUMBERINPUT', 'NumberInput'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_DATETIME'), 'DATETIME', 'DateTime'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_EMAIL'), 'EMAIL', 'Email'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_PHONE'), 'PHONE', 'Phone'],
        [Text::_('COM_BREEZINGFORMSNG_FILE'), 'FILE', 'File'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_ADDRESS'), 'ADDRESS', 'Address'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_COUNTRY'), 'COUNTRY', 'Country'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_URL'), 'URL', 'Url'],
        [Text::_('COM_BREEZINGFORMSNG_CALENDAR'), 'CALENDAR', 'Calendar'],
        [Text::_('COM_BREEZINGFORMSNG_CALENDAR_RESPONSIVE'), 'CALENDARRESPONSIVE', 'CalendarResponsive'],
    ],
    'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_CHOICE' => [
        [Text::_('COM_BREEZINGFORMSNG_RADIO_GROUP'), 'RADIOGROUP', 'RadioGroup'],
        [Text::_('COM_BREEZINGFORMSNG_SELECT'), 'SELECT', 'Select'],
        [Text::_('COM_BREEZINGFORMSNG_CHECKBOX'), 'CHECKBOX', 'Checkbox'],
        [Text::_('COM_BREEZINGFORMSNG_CHECKBOX_GROUP'), 'CHECKBOXGROUP', 'CheckboxGroup'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_CONSENT'), 'CONSENT', 'Consent'],
        ['Slider', 'SLIDER', 'Slider'],
    ],
    'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_SECURITY_PAYMENT' => [
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_ROBOT'), 'ROBOT', 'Robot'],
        [Text::_('COM_BREEZINGFORMSNG_STRIPE'), 'STRIPE', 'Stripe'],
        [Text::_('COM_BREEZINGFORMSNG_PAYPAL'), 'PAYPAL', 'PayPal'],
        [Text::_('COM_BREEZINGFORMSNG_SIGNATURE'), 'SIGNATURE', 'Signature'],
    ],
    'COM_BREEZINGFORMSNG_ELEMENT_FAMILY_ACTION_VIEW' => [
        [Text::_('COM_BREEZINGFORMSNG_SUBMIT_BUTTON'), 'SUBMITBUTTON', 'SubmitButton'],
        [Text::_('COM_BREEZINGFORMSNG_SUMMARIZE'), 'SUMMARIZE', 'Summarize'],
        [Text::_('COM_BREEZINGFORMSNG_ELEMENT_SEPARATOR'), 'SEPARATOR', 'Separator'],
    ],
];

$assets = $document->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_breezingformsng');
$assets->useStyle('com_breezingformsng.tokens')->useStyle('com_breezingformsng.field-type-icons')->addInlineStyle(
    '.bfng-help-type-icon{background:var(--bfng-type-color);display:inline-block;height:20px;margin-inline-end:.5rem;'
    . 'mask:var(--bfng-type-icon) center / 20px 20px no-repeat;vertical-align:text-bottom;width:20px}'
);

// The help opens on the tab the editor shows (fragment-N): the editor and its help share the origin.
$document->getWebAssetManager()->addInlineScript(
    <<<'JS'
document.addEventListener('DOMContentLoaded', () => {
    const map = {'fragment-1-tab': 'properties', 'fragment-4-tab': 'availability', 'fragment-2-tab': 'advanced', 'fragment-3-tab': 'options'};
    let id = '';
    try {
        id = window.parent.document.querySelector('#menutab .nav-link.active')?.id ?? '';
    } catch (e) {
        return;
    }
    if (map[id]) {
        document.querySelector('joomla-tab button[aria-controls="' + map[id] + '"]')?.click();
    }
});
JS
);
?>
<div class="container-fluid p-3">
    <h1 class="h3 mb-3"><?php echo Text::_($prefix . 'TITLE'); ?></h1>
    <?php echo $html('uitab.startTabSet', 'bfng-editor-help', ['active' => 'overview', 'recall' => false, 'breakpoint' => 768]); ?>
    <?php foreach ($tabs as $tabId => [$labelKey, $suffix, $icon]) : ?>
        <?php
        $k = $prefix . $suffix;
        echo $html(
            'uitab.addTab',
            'bfng-editor-help',
            $tabId,
            '<span class="fa-solid ' . $icon . ' me-1" aria-hidden="true"></span>' . Text::_($labelKey)
        );
        ?>
        <?php if ($tabId === 'elements') : ?>
            <p class="lead fs-6 mb-3"><?php echo Text::_($k . '_PURPOSE'); ?></p>
            <?php foreach ($elementFamilies as $familyKey => $familyTypes) : ?>
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <h2 class="h6"><?php echo Text::_($familyKey); ?></h2>
                        <dl class="mb-0">
                            <?php foreach ($familyTypes as [$typeLabel, $typeSuffix, $typeIcon]) : ?>
                                <dt><span class="bfng"><span class="bfng-help-type-icon bfng-type-icon--bfElementType<?php echo $typeIcon; ?>" aria-hidden="true"></span></span><?php echo htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8'); ?></dt>
                                <dd><?php echo Text::_($prefix . 'ELEMENT_' . $typeSuffix); ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php echo Cast::string(HTMLHelper::_('uitab.endTab')); ?>
            <?php continue; ?>
        <?php endif; ?>
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <p class="lead fs-6 mb-3"><?php echo Text::_($k . '_PURPOSE'); ?></p>
                <h2 class="h6"><?php echo Text::_($prefix . 'HOW'); ?></h2>
                <ul class="mb-0">
                    <?php /** @psalm-suppress PossiblyNullReference The editor language is always loaded. */ for ($i = 1; $language->hasKey($k . '_STEP_' . $i); $i++) : ?>
                        <li><?php echo Text::_($k . '_STEP_' . $i); ?></li>
                    <?php endfor; ?>
                </ul>
            </div>
        </div>
        <?php /** @psalm-suppress PossiblyNullReference The editor language is always loaded. */ if ($language->hasKey($k . '_WARNING')) : ?>
            <div class="alert alert-warning mb-0">
                <span class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></span>
                <?php echo Text::_($k . '_WARNING'); ?>
            </div>
        <?php endif; ?>
        <?php echo $html('uitab.endTab'); ?>
    <?php endforeach; ?>
    <?php echo $html('uitab.endTabSet'); ?>
</div>
