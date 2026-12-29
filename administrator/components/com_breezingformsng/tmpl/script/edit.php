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

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Script\HtmlView $this */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

$saved = (int) $this->item->id > 0;
$hasUnitTests = $saved && trim((string) $this->item->unit_tests) !== '';
$action = Route::_('index.php?option=com_breezingformsng&view=script&layout=edit&id=' . (int) $this->item->id);
?>
<form action="<?= $action; ?>" method="post" name="adminForm" id="adminForm">
  <?php if (!$this->canEdit) : ?>
    <div class="alert alert-info"><?= Text::_('COM_BREEZINGFORMSNG_READ_ONLY_NOTICE'); ?></div>
  <?php endif; ?>

  <div class="card mb-3">
      <div class="card-header d-flex flex-wrap align-items-center gap-3">
          <?php if ($this->canEditState) : ?>
            <div class="d-inline-flex align-items-center gap-2">
              <span class="fw-semibold" title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_SCRIPTS_TIPPUBLISHED'), ENT_QUOTES, 'UTF-8'); ?>">
                <?= Text::_('COM_BREEZINGFORMSNG_SCRIPTS_PUBLISHED'); ?>
              </span>
              <button type="button"
                class="tbody-icon js-bf-form-state<?= $this->item->published ? ' active' : ''; ?>"
                data-item-task="scripts.setPublished"
                data-item-form-id="<?= (int) $this->item->id; ?>"
                data-state-type="published"
                title="<?= Text::_($this->item->published ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>"
                aria-pressed="<?= $this->item->published ? 'true' : 'false'; ?>"
                aria-label="<?= Text::_($this->item->published ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>">
                <span class="<?= $this->item->published ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
              </button>
            </div>
          <?php endif; ?>
          <?php if ($saved) : ?>
            <span class="d-inline-flex flex-wrap align-items-baseline gap-3">
                <span class="fw-bold"><?= htmlspecialchars((string) $this->item->title, ENT_QUOTES, 'UTF-8'); ?></span>
                <code><?= htmlspecialchars((string) $this->item->name, ENT_QUOTES, 'UTF-8'); ?></code>
            </span>
                <?php $usageLabel = Text::plural('COM_BREEZINGFORMSNG_SCRIPTS_USED_IN_FORMS', $this->formCount); ?>
            <span class="badge rounded-pill border bg-transparent text-body-secondary fw-normal<?= $this->formCount > 0 ? '' : ' opacity-50'; ?>" title="<?= htmlspecialchars($usageLabel, ENT_QUOTES, 'UTF-8'); ?>">
                <?= (int) $this->formCount; ?><span class="visually-hidden"> <?= htmlspecialchars($usageLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            </span>
          <?php endif; ?>
          <div class="bfng-edit-history bfng-edit-history--inline" role="toolbar" aria-label="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES'), ENT_QUOTES, 'UTF-8'); ?>">
            <button type="button" id="bfEditUndoButton" class="btn btn-outline-secondary btn-sm" disabled hidden title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNDO'), ENT_QUOTES, 'UTF-8'); ?>">
              <span class="fa-solid fa-rotate-left" aria-hidden="true"></span><span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_UNDO'); ?></span>
            </button>
            <button type="button" id="bfEditRedoButton" class="btn btn-outline-secondary btn-sm" disabled hidden title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_REDO'), ENT_QUOTES, 'UTF-8'); ?>">
              <span class="fa-solid fa-rotate-right" aria-hidden="true"></span><span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_REDO'); ?></span>
            </button>
            <span id="bf-edit-script-dirty-badge" class="bfng-edit-history__badge badge text-bg-warning" role="status" hidden></span>
          </div>
          <?php if ($this->itemPagination !== '') :
                ?><div class="ms-auto"><?= $this->itemPagination; ?></div><?php
          endif; ?>
      </div>
      <div class="card-body">
        <?= Cast::string(HTMLHelper::_('uitab.startTabSet', 'bf-edit-tabs', ['active' => $saved ? 'bf-tab-code' : 'bf-tab-details', 'breakpoint' => 0])); ?>

        <?= Cast::string(HTMLHelper::_('uitab.addTab', 'bf-edit-tabs', 'bf-tab-details', Text::_('COM_BREEZINGFORMSNG_PROPERTIES'))); ?>
        <fieldset class="border-0 p-0 m-0"<?= $this->canEdit ? '' : ' disabled'; ?>>
          <?= $this->form->renderFieldset('details'); ?>
        </fieldset>
        <?php if ($saved) : ?>
              <?= LayoutHelper::render('audit.accordion', [
                'id' => 'bf-script-audit',
                'created' => $this->item->created ?? null,
                'createdBy' => $this->auditCreatedBy,
                'modified' => $this->item->modified ?? null,
                'modifiedBy' => $this->auditModifiedBy,
                'timezone' => $this->timezone,
                'viewRight' => 'COM_BREEZINGFORMSNG_ACTION_CODE',
                'editRight' => 'COM_BREEZINGFORMSNG_ACTION_CODE',
          ], JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts'); ?>
        <?php endif; ?>
        <?= Cast::string(HTMLHelper::_('uitab.endTab')); ?>

        <?= Cast::string(HTMLHelper::_('uitab.addTab', 'bf-edit-tabs', 'bf-tab-description', Text::_('COM_BREEZINGFORMSNG_SCRIPTS_DESCRIPTION'))); ?>
        <fieldset class="border-0 p-0 m-0 bfng-stacked-field"<?= $this->canEdit ? '' : ' disabled'; ?>>
          <?= $this->form->renderField('description', null, null, ['hiddenLabel' => true]); ?>
        </fieldset>
        <?= Cast::string(HTMLHelper::_('uitab.endTab')); ?>

        <?= Cast::string(HTMLHelper::_('uitab.addTab', 'bf-edit-tabs', 'bf-tab-code', Text::_('COM_BREEZINGFORMSNG_CODE'))); ?>
        <fieldset class="border-0 p-0 m-0 bfng-code-field"<?= $this->canEdit ? '' : ' disabled'; ?>>
          <?= $this->form->renderField('code', null, null, ['hiddenLabel' => true]); ?>
        </fieldset>
        <?= Cast::string(HTMLHelper::_('uitab.endTab')); ?>

        <?= Cast::string(HTMLHelper::_('uitab.addTab', 'bf-edit-tabs', 'bf-tab-tests', Text::_('COM_BREEZINGFORMSNG_TESTS'))); ?>
        <fieldset class="border-0 p-0 m-0"<?= $this->canEdit ? '' : ' disabled'; ?>>
          <div class="row g-4">
            <div class="col-lg-6 bfng-stacked-field">
              <?= $this->form->renderField('unit_tests'); ?>

              <div class="text-muted">
                <?= Text::_('COM_BREEZINGFORMSNG_TEST_UNIT_TESTS_FORMAT_HINT'); ?>:
                <code>'12/ 02/2023 ' -> '12/02/2023'</code><br>
                <code>' abc ' -> 'abc'</code><br>
                <code>'' -> ''</code><br>
                <?= Text::_('COM_BREEZINGFORMSNG_TEST_UNIT_TESTS_TYPES_HINT'); ?>
              </div>
              <div class="mt-3">
                <button type="button" id="bf-edit-unit-tests-button" class="btn btn-secondary"
                  onclick="return runUnitTestsFromEdit();"<?= $hasUnitTests ? '' : ' disabled aria-disabled="true"'; ?>>
                  <span class="icon-play" aria-hidden="true"></span>
                  <?= Text::_('COM_BREEZINGFORMSNG_TEST_UNIT_TESTS'); ?>
                </button>
              </div>
            </div>
            <div class="col-lg-6">
              <div id="bf-edit-script-unit-tests-status" class="alert mt-3" style="display:none;">
                <strong><?= Text::_('COM_BREEZINGFORMSNG_TEST_UNIT_TESTS'); ?>:</strong>
                <div id="bf-edit-script-unit-tests-summary"></div>
                <div id="bf-edit-script-unit-tests-details-wrap" style="display:none;">
                  <div><strong><?= Text::_('COM_BREEZINGFORMSNG_TEST_DETAIL'); ?>:</strong></div>
                  <pre id="bf-edit-script-unit-tests-details"></pre>
                </div>
              </div>
            </div>
          </div>
        </fieldset>
        <?= Cast::string(HTMLHelper::_('uitab.endTab')); ?>

        <?= Cast::string(HTMLHelper::_('uitab.endTabSet')); ?>
      </div>
  </div>

  <input type="hidden" name="task" value="">
  <input type="hidden" name="test_mode" value="">
  <?= Cast::string(HTMLHelper::_('form.token')); ?>
</form>
