<?php

/**
 * @package BreezingFormsNG
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\Helpers\Category;
use Joomla\CMS\Language\Text;

/** @var array{list: string, types: array<string, string>} $displayData */
$list = $displayData['list'];
$unchanged = Text::_('COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_UPDATE_NO_CHANGES');
?>
<template id="joomla-dialog-batch">
    <div class="p-3">
        <label class="form-label" for="bf-batch-type"><?= Text::_($list === 'pieces' ? 'COM_BREEZINGFORMSNG_PIECES_TYPE' : 'COM_BREEZINGFORMSNG_SCRIPTS_TYPE'); ?></label>
        <select class="form-select mb-3" id="bf-batch-type" name="batch_type" form="adminForm">
            <option value=""><?= $unchanged; ?></option>
            <?php foreach ($displayData['types'] as $type => $label) : ?>
                <option value="<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>"><?= Text::_($label); ?></option>
            <?php endforeach; ?>
        </select>
        <label class="form-label" for="bf-batch-category"><?= Text::_('JCATEGORY'); ?></label>
        <select class="form-select mb-3" id="bf-batch-category" name="batch_category" form="adminForm">
            <option value="0"><?= $unchanged; ?></option>
            <?php foreach (Category::options('com_breezingformsng.' . $list) as $category) : ?>
                <option value="<?= (int) $category->value; ?>"><?= htmlspecialchars((string) $category->text, ENT_QUOTES, 'UTF-8'); ?></option>
            <?php endforeach; ?>
        </select>
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary" data-bf-library-batch="cancel"><?= Text::_('JCANCEL'); ?></button>
            <button type="button" class="btn btn-primary" data-bf-library-batch="<?= htmlspecialchars($list, ENT_QUOTES, 'UTF-8'); ?>.batch"><?= Text::_('JTOOLBAR_SAVE'); ?></button>
        </div>
    </div>
</template>
