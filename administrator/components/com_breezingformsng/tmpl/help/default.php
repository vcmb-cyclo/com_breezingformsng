<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Help\HtmlView $this */
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

$section = $this->section;
$language = Factory::getApplication()->getLanguage();
$keys = [
    'records'         => 'RECORDS',
    'configuration'   => 'CONFIGURATION',
    'forms'           => 'FORMS',
    'editor'          => 'EDITOR',
    'record'          => 'RECORD',
    'menus'           => 'MENUS',
    'menu'            => 'MENU',
    'packages'        => 'PACKAGES',
    'dashboard'       => 'DASHBOARD',
    'recordsimport'   => 'RECORDSIMPORT',
    'recordstransfer' => 'RECORDSTRANSFER',
    'script'          => 'SCRIPT',
    'piece'           => 'PIECE',
    'rule'            => 'RULE',
];

$k = $keys[$section] ?? null;

if ($section === 'editor') {
    echo $this->loadTemplate('editor');

    return;
}
?>
<div class="container-fluid p-3">
<?php if ($k !== null) : ?>
    <h1 class="h3 mb-3"><?php echo Text::_('COM_BREEZINGFORMSNG_HELP_' . $k . '_TITLE'); ?></h1>
    <p class="mb-3"><?php echo Text::_('COM_BREEZINGFORMSNG_HELP_' . $k . '_INTRO'); ?></p>
    <ul class="mb-3">
        <?php for ($i = 1; $language->hasKey('COM_BREEZINGFORMSNG_HELP_' . $k . '_POINT_' . $i); $i++) : ?>
            <li><?php echo Text::_('COM_BREEZINGFORMSNG_HELP_' . $k . '_POINT_' . $i); ?></li>
        <?php endfor; ?>
    </ul>
<?php else : ?>
    <p class="text-muted"><?php echo Text::_('COM_BREEZINGFORMSNG_HELP_NOT_FOUND'); ?></p>
<?php endif; ?>
</div>
