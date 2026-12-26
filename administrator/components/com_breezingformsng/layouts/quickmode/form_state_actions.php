<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var int $debugMode */
/** @var int $formId */
/** @var int $published */
use Joomla\CMS\Language\Text;
?>
<div id="bfFormStateActions" class="d-flex align-items-center gap-3 ms-auto">
    <button type="button" id="bfToggleTree" class="d-inline-flex align-items-center gap-2 border-0 bg-transparent text-body p-0" aria-controls="bfQuickModeLeft"
            aria-expanded="true" title="<?= Text::_('JTOGGLE_HIDE_SIDEBAR'); ?>"
            data-hide="<?= Text::_('JTOGGLE_HIDE_SIDEBAR'); ?>" data-show="<?= Text::_('JTOGGLE_SHOW_SIDEBAR'); ?>">
        <span class="fw-semibold"><?= Text::_('JTOGGLE_SIDEBAR_LABEL'); ?></span>
        <span class="tbody-icon" aria-hidden="true"><span class="fa-solid fa-chevron-left fa-sm text-muted"></span></span>
    </button>
    <?php if ($formId > 0) : // A form that is not saved yet has no state to change. ?>
    <div class="d-inline-flex align-items-center gap-2">
        <span id="bfFormNotPublishedNotice" class="bfng-badge bfng-badge--unpublished" role="status"<?php echo $debugMode && !$published ? '' : ' hidden'; ?>>
            <?php echo Text::_('COM_BREEZINGFORMSNG_FORM_NOT_PUBLISHED'); ?>
        </span>
        <span class="fw-semibold" data-bfng-help title="<?php echo Text::_('COM_BREEZINGFORMSNG_PUBLISH_TIP'); ?>">
            <?php echo Text::_('COM_BREEZINGFORMSNG_PUBLISHED'); ?>
        </span>
        <a href="#"
            id="bfFormPublishedToggle"
            class="js-grid-item-action tbody-icon js-bf-form-state<?php echo $published ? ' active' : ''; ?>"
            data-item-id="bfformstate<?php echo (int) $formId; ?>"
            data-item-task="forms.setPublished"
            data-item-form-id="<?php echo (int) $formId; ?>"
            data-state-type="published"
            title="<?php echo $published ? Text::_('JPUBLISHED') : Text::_('JUNPUBLISHED'); ?>">
            <span class="<?php echo $published ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
        </a>
        <input type="checkbox" name="cid[]" id="bfformstate<?php echo (int) $formId; ?>" value="<?php echo (int) $formId; ?>" hidden />
    </div>
    <div class="d-inline-flex align-items-center gap-2">
        <span class="fw-semibold" data-bfng-help title="<?php echo Text::_('COM_BREEZINGFORMSNG_DEBUG_MODE_TIP'); ?>">
            <?php echo Text::_('COM_BREEZINGFORMSNG_DEBUG_MODE'); ?>
        </span>
        <a href="#"
            id="bfFormDebugToggle"
            class="js-grid-item-action tbody-icon js-bf-form-state<?php echo $debugMode ? ' active' : ''; ?>"
            data-item-id="bfdebugstate<?php echo (int) $formId; ?>"
            data-item-task="forms.setDebug"
            data-item-form-id="<?php echo (int) $formId; ?>"
            data-state-type="debug"
            title="<?php echo $debugMode ? Text::_('COM_BREEZINGFORMSNG_DEBUG_MODE_ENABLED') : Text::_('COM_BREEZINGFORMSNG_DEBUG_MODE_DISABLED'); ?>">
            <span class="<?php echo $debugMode ? 'fa-solid fa-bug' : 'fa-solid fa-bug text-muted'; ?>" aria-hidden="true"></span>
        </a>
        <input type="checkbox" name="cid[]" id="bfdebugstate<?php echo (int) $formId; ?>" value="<?php echo (int) $formId; ?>" hidden />
    </div>
    <?php endif; ?>
</div>
