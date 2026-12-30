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
    'properties'   => ['COM_BREEZINGFORMSNG_PROPERTIES', 'PROPERTIES', 'fa-sliders'],
    'availability' => ['COM_BREEZINGFORMSNG_AVAILABILITY', 'AVAILABILITY', 'fa-calendar-check'],
    'advanced'     => ['COM_BREEZINGFORMSNG_ADVANCED', 'ADVANCED', 'fa-gears'],
    'options'      => ['COM_BREEZINGFORMSNG_OPTIONS', 'OPTIONS', 'fa-list-check'],
    'tips'         => [$prefix . 'TAB_TIPS', 'TIPS', 'fa-lightbulb'],
];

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
