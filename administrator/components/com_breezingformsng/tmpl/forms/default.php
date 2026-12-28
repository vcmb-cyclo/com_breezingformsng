<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Forms\HtmlView $this */
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

$listOrder = $this->escape((string) $this->state->get('list.ordering'));
$listDirn  = $this->escape((string) $this->state->get('list.direction'));
$pagination = $this->pagination;
$itemCount  = count($this->items);
$saveOrder  = $listOrder === 'ordering' && strtolower(Cast::string($listDirn)) === 'asc';
$user = Factory::getApplication()->getIdentity() ?? throw new \RuntimeException('The current user is not loaded.');
$userId = (int) $user->id;
$canManageCheckin = $user->authorise('core.manage', 'com_checkin');
$date = static function (mixed $value): string {
    $value = Cast::string($value ?? '');

    return $value !== '' && $value !== '0000-00-00 00:00:00'
        ? HTMLHelper::_('date', $value, 'Y-m-d')
        : '-';
};
$authorNames = $this->authorNames;
$author = function (mixed $value) use ($authorNames): string {
    $value = Cast::string($value ?? '');

    return $value !== '' ? htmlspecialchars($authorNames[$value] ?? $value, ENT_QUOTES, 'UTF-8') : '-';
};
?>
<form action="index.php?option=com_breezingformsng&amp;view=forms" method="post" name="adminForm" id="adminForm" class="bf-list-filters">
  <div id="j-main-container" class="j-main-container">
  <?= LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>

  <?php if (empty($this->items)): ?>
    <div class="alert alert-info" role="status"><?= Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></div>
  <?php endif; ?>
  <table class="table table-striped table-hover" id="formList" data-name="bfng-forms">
    <caption class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_MANAGEFORMS'); ?></caption>
    <thead>
      <tr>
        <td class="w-1 text-center">
          <?= Cast::string(HTMLHelper::_('grid.checkall')); ?>
        </td>
        <th class="text-center"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'id', $listDirn, $listOrder)); ?></th>
        <th class="bfng-form-title"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_TITLE', 'title', $listDirn, $listOrder)); ?></th>
        <th class="bfng-form-name"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_NAME', 'name', $listDirn, $listOrder)); ?></th>
        <th><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JCATEGORY', 'category_title', $listDirn, $listOrder)); ?></th>
        <th class="text-center"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_PAGES', 'pages', $listDirn, $listOrder)); ?></th>
        <th class="text-center w-10" title="<?= Cast::string($this->escape(Text::_('COM_BREEZINGFORMSNG_FORMS_COLUMN_DEBUG_TIP'))); ?>"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_COLUMN_DEBUG', 'debug_mode', $listDirn, $listOrder)); ?></th>
        <th class="text-center w-10"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JPUBLISHED', 'published', $listDirn, $listOrder)); ?></th>
        <th class="text-center w-10"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ORDERING', 'ordering', $listDirn, $listOrder)); ?></th>
        <th class="d-none text-nowrap"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_CREATED', 'created', $listDirn, $listOrder)); ?></th>
        <th class="d-none"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_CREATED_BY', 'created_by', $listDirn, $listOrder)); ?></th>
        <th class="text-nowrap"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_MODIFIED', 'modified', $listDirn, $listOrder)); ?></th>
        <th class="d-none"><?= Cast::string(HTMLHelper::_('searchtools.sort', 'COM_BREEZINGFORMSNG_FORMS_MODIFIED_BY', 'modified_by', $listDirn, $listOrder)); ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (!empty($this->items)): ?>
        <?php foreach ($this->items as $i => $form): ?>
                <?php $debugLabel = Text::_((int) $form->debug_mode === 1 ? 'COM_BREEZINGFORMSNG_DEBUG_MODE_ENABLED' : 'COM_BREEZINGFORMSNG_DEBUG_MODE_DISABLED'); ?>
          <tr>
            <td class="text-center"><?= Cast::string(HTMLHelper::_('grid.id', $i, $form->id)); ?></td>
            <td class="text-center"><?= (int) $form->id; ?></td>
            <td class="bfng-form-title">
              <?php if ((int) $form->checked_out > 0): ?>
                <?= Cast::string(HTMLHelper::_('jgrid.checkedout', $i, (string) $form->editor, $form->checked_out_time, 'forms.', $canManageCheckin || (int) $form->checked_out === $userId)); ?>
              <?php endif; ?>
              <a href="index.php?option=com_breezingformsng&task=quickmode.display&form=<?= (int) $form->id; ?>"
                 title="<?= Text::_('COM_BREEZINGFORMSNG_FORMS_OPEN_EDITOR'); ?>">
                <?= htmlspecialchars($form->title); ?>
              </a>
            </td>
            <td class="bfng-form-name"><?= htmlspecialchars($form->name); ?></td>
            <td><?= Cast::string($this->escape((string) $form->category_title)); ?></td>
            <td class="text-center"><?= (int) $form->pages; ?></td>
            <td class="text-center">
                <?php if ((int) $form->published === -2 || !$user->authorise('core.edit', 'com_breezingformsng')) : ?>
                <span class="tbody-icon">
                  <span class="<?= (int) $form->debug_mode === 1 ? 'fa-solid fa-bug text-success' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                  <span class="visually-hidden"><?= $debugLabel; ?></span>
                </span>
                <?php else : ?>
                <button type="button"
                   class="tbody-icon js-bf-form-state<?= (int) $form->debug_mode === 1 ? ' active' : ''; ?>"
                   data-item-form-id="<?= (int) $form->id; ?>"
                   data-item-task="forms.setDebug"
                   data-state-type="debug"
                   data-icon-on="fa-solid fa-bug text-success"
                   data-icon-off="icon-unpublish"
                   title="<?= Cast::string($this->escape($debugLabel)); ?>"
                   aria-pressed="<?= (int) $form->debug_mode === 1 ? 'true' : 'false'; ?>"
                   aria-label="<?= Cast::string($this->escape($debugLabel)); ?>">
                  <span class="<?= (int) $form->debug_mode === 1 ? 'fa-solid fa-bug text-success' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                </button>
                <?php endif; ?>
            </td>
            <td class="text-center">
                <?php if ((int) $form->published === -2) : ?>
                <span class="tbody-icon" title="<?= Text::_('JTRASHED'); ?>">
                  <span class="icon-trash text-danger" aria-hidden="true"></span>
                  <span class="visually-hidden"><?= Text::_('JTRASHED'); ?></span>
                </span>
                <?php else : ?>
                <button type="button"
                   class="tbody-icon<?= (int) $form->published === 1 ? ' active' : ''; ?>"
                   data-item-id="cb<?= (int) $i; ?>"
                   data-item-task="forms.setPublished"
                   data-item-form-id="<?= (int) $form->id; ?>"
                   onclick="bfTogglePublished(<?= (int) $form->id; ?>, 'forms', this); return false;"
                   title="<?= (int) $form->published === 1 ? Text::_('JPUBLISHED') : Text::_('JUNPUBLISHED'); ?>"
                   aria-pressed="<?= (int) $form->published === 1 ? 'true' : 'false'; ?>"
                   aria-label="<?= (int) $form->published === 1 ? Text::_('JPUBLISHED') : Text::_('JUNPUBLISHED'); ?>">
                  <span class="<?= (int) $form->published === 1 ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                </button>
                <?php endif; ?>
            </td>
            <td class="order text-center text-nowrap">
              <?= $pagination->orderUpIcon(
                  $i,
                  $saveOrder,
                  'forms.orderup',
                  Text::_('JLIB_HTML_MOVE_UP'),
                  $saveOrder
              ); ?>
              <?= $pagination->orderDownIcon(
                  $i,
                  $itemCount,
                  $saveOrder,
                  'forms.orderdown',
                  Text::_('JLIB_HTML_MOVE_DOWN'),
                  $saveOrder
              ); ?>
            </td>
            <td class="d-none text-nowrap"><?= $date($form->created ?? null); ?></td>
            <td class="d-none"><?= $author($form->created_by ?? null); ?></td>
            <td class="text-nowrap"><?= $date($form->modified ?? null); ?></td>
            <td class="d-none"><?= $author($form->modified_by ?? null); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?= $pagination->getListFooter(); ?>

  <input type="hidden" name="task" value="">
  <input type="hidden" name="boxchecked" value="0">
  <?= Cast::string(HTMLHelper::_('form.token')); ?>
  </div>
</form>

<?php
// Web assets for this view are registered in Forms\HtmlView::display() —
// useScript() calls placed in the template body do not take effect here.
?>
