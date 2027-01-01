<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Scripts\HtmlView $this */

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\String\StringHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\ScriptModel;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

// StringHelper works whether or not the mbstring extension is installed.
$shorten = static fn (string $text): string => StringHelper::strlen($text) > 100
    ? (string) StringHelper::substr($text, 0, 97) . '...'
    : $text;
$listOrder = $this->escape((string) $this->state->get('list.ordering'));
$listDirn  = $this->escape((string) $this->state->get('list.direction'));
$user = Factory::getApplication()->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');
$userId = (int) $user->id;
$canManageCheckin = $user->authorise('core.manage', 'com_checkin');
$authorNames = $this->authorNames;
$view = $this;
$author = static function (mixed $value) use ($authorNames, $view): string {
    $value = Cast::string($value ?? '');

    return $value !== '' ? Cast::string($view->escape($authorNames[$value] ?? $value)) : '-';
};
?>
<form action="<?= Route::_('index.php?option=com_breezingformsng&view=scripts'); ?>" method="post" name="adminForm" id="adminForm" class="bf-list-filters">
  <div id="j-main-container" class="j-main-container">
    <?= LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

    <?php if ($this->items === []): ?>
      <div class="alert alert-info">
        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?= Text::_('INFO'); ?></span>
        <?= Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
      </div>
    <?php else: ?>
      <table class="table table-striped table-hover" id="scriptList" data-name="bfng-scripts">
        <caption class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_MANAGESCRIPTS'); ?></caption>
        <thead>
          <tr>
            <td class="w-1 text-center"><?= Cast::string(HTMLHelper::_('grid.checkall')); ?></td>
            <th scope="col" class="w-1"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'id', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="w-1 text-center"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JSTATUS', 'published', $listDirn, $listOrder)); ?></th>
            <th scope="col"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_SCRIPTS_TITLE', 'title', $listDirn, $listOrder)); ?></th>
            <th scope="col" title="<?= Cast::string($this->escape(Text::_('COM_BREEZINGFORMSNG_SCRIPTS_TIPNAME'))); ?>"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_SCRIPTS_NAME', 'name', $listDirn, $listOrder)); ?></th>
            <th scope="col"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JCATEGORY', 'category_title', $listDirn, $listOrder)); ?></th>
            <th scope="col" title="<?= Cast::string($this->escape(Text::_('COM_BREEZINGFORMSNG_SCRIPTS_TIPTYPE'))); ?>"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_SCRIPTS_TYPE', 'type', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="d-none"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_SCRIPTS_DESCRIPTION', 'description', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="d-none text-nowrap"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_CREATED', 'created', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="d-none"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_CREATED_BY', 'created_by', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="text-nowrap"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JGLOBAL_MODIFIED', 'modified', $listDirn, $listOrder)); ?></th>
            <th scope="col" class="d-none"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_MODIFIED_BY', 'modified_by', $listDirn, $listOrder)); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($this->items as $i => $row): ?>
            <?php $editUrl = Route::_('index.php?option=com_breezingformsng&task=script.edit&id=' . (int) $row->id); ?>
            <tr class="row<?= $i % 2; ?>">
              <td class="text-center"><?= Cast::string(HTMLHelper::_('grid.id', $i, (int) $row->id, false, 'cid', 'cb', (string) $row->title)); ?></td>
              <td><?= (int) $row->id; ?></td>
              <td class="text-center">
                <?php $isTrashed = (int) $row->published === PackageItemModel::TRASHED; ?>
                <?php $isPublished = (int) $row->published === 1; ?>
                <?php if ($isTrashed) : ?>
                  <span class="tbody-icon" title="<?= Text::_('JTRASHED'); ?>">
                    <span class="icon-trash text-danger" aria-hidden="true"></span>
                  </span>
                <?php elseif ($this->canEdit) : ?>
                  <button type="button"
                     class="tbody-icon js-bf-form-state<?= $isPublished ? ' active' : ''; ?>"
                     data-item-task="scripts.setPublished"
                     data-item-form-id="<?= (int) $row->id; ?>"
                     data-state-type="published"
                     title="<?= Text::_($isPublished ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>"
                     aria-pressed="<?= $isPublished ? 'true' : 'false'; ?>"
                     aria-label="<?= Text::_($isPublished ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>">
                    <span class="<?= $isPublished ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                  </button>
                <?php else: ?>
                  <span class="tbody-icon<?= $isPublished ? ' active' : ''; ?>" title="<?= Text::_($isPublished ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>">
                    <span class="<?= $isPublished ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                  </span>
                <?php endif; ?>
              </td>
              <th scope="row">
                <?php if ((int) $row->checked_out > 0): ?>
                  <?= Cast::string(HTMLHelper::_('jgrid.checkedout', $i, (string) $row->editor, $row->checked_out_time, 'scripts.', $canManageCheckin || (int) $row->checked_out === $userId)); ?>
                <?php endif; ?>
                <?php if ($this->canOpen): ?>
                  <a href="<?= Cast::string($editUrl); ?>" title="<?= Text::_('JACTION_EDIT'); ?>"><?= Cast::string($this->escape((string) $row->title)); ?></a>
                <?php else: ?>
                  <?= Cast::string($this->escape((string) $row->title)); ?>
                <?php endif; ?>
              </th>
              <?php if ($this->canOpen): ?>
                <td><a href="<?= Cast::string($editUrl); ?>" title="<?= Cast::string($this->escape((string) $row->name)); ?>"><?= Cast::string($this->escape((string) $row->name)); ?></a></td>
              <?php else: ?>
                <td><?= Cast::string($this->escape((string) $row->name)); ?></td>
              <?php endif; ?>
              <td><?= Cast::string($this->escape((string) $row->category_title)); ?></td>
              <td><?= isset(ScriptModel::TYPES[$row->type]) ? Text::_(ScriptModel::TYPES[$row->type]) : '???'; ?></td>
              <td class="d-none" title="<?= Cast::string($this->escape((string) $row->description)); ?>"><?= Cast::string($this->escape($shorten((string) $row->description))); ?></td>
              <td class="d-none text-nowrap"><?= Cast::string($row->created ? HTMLHelper::_('date', $row->created, 'Y-m-d') : '-'); ?></td>
              <td class="d-none"><?= $author($row->created_by); ?></td>
              <td class="text-nowrap">
                <?php $modified = $row->modified ?: $row->created; ?>
                <?= Cast::string($modified ? HTMLHelper::_('date', $modified, 'Y-m-d') : '-'); ?>
              </td>
              <td class="d-none"><?= $author($row->modified_by); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?= $this->pagination->getListFooter(); ?>
    <?php endif; ?>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <?= Cast::string(HTMLHelper::_('form.token')); ?>
  </div>
</form>

<?php if ($this->canBatch) : ?>
    <?= LayoutHelper::render('library.batch', ['list' => 'scripts', 'types' => ScriptModel::TYPES]); ?>
<?php endif; ?>
