<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Forms\HtmlView $this */
use Joomla\CMS\Factory;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\FormsAdvancedOptionsHtml;

$f   = $this->form ?? throw new \RuntimeException('The form is not loaded.');
$pkg = $this->pkg ?: (string) ($f->package ?? '');

$tabId = 'bfFormTabs';

$editor = Editor::getInstance('codemirror');
$tabEntryCounts = FormsAdvancedOptionsHtml::countEntries($f);
?>
<form action="index.php?option=com_breezingformsng" method="post" name="adminForm" id="adminForm"
      class="bf-forms-edit">
  <div class="bfng-edit-history" aria-label="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES'), ENT_QUOTES, 'UTF-8'); ?>">
    <span id="bfEditDirtyBadge" class="badge text-bg-warning bfng-edit-history__badge" role="status" hidden></span>
    <button type="button" id="bfEditUndoButton" class="btn btn-outline-secondary" disabled hidden
      title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNDO'), ENT_QUOTES, 'UTF-8'); ?>">
      <span class="fa-solid fa-rotate-left" aria-hidden="true"></span>
      <span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_UNDO'); ?></span>
    </button>
    <button type="button" id="bfEditRedoButton" class="btn btn-outline-secondary" disabled hidden
      title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_REDO'), ENT_QUOTES, 'UTF-8'); ?>">
      <span class="fa-solid fa-rotate-right" aria-hidden="true"></span>
      <span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_REDO'); ?></span>
    </button>
  </div>

<?php
FormsAdvancedOptionsHtml::render([
    'f' => $f,
    'pkg' => $pkg,
    'editor' => $editor,
    'tabId' => $tabId,
    'tabEntryCounts' => $tabEntryCounts,
    'initScripts' => $this->initScripts,
    'submittedScripts' => $this->submittedScripts,
    'pieceBefore' => $this->pieceBefore,
    'pieceAfter' => $this->pieceAfter,
    'pieceBeginSubmit' => $this->pieceBeginSubmit,
    'pieceEndSubmit' => $this->pieceEndSubmit,
]);
?>

  <input type="hidden" name="id" value="<?= (int) ($f->id ?? 0); ?>">
  <input type="hidden" name="task" value="">
  <?= HTMLHelper::_('form.token'); ?>
</form>

<?php
/** @var \Joomla\CMS\Application\CMSApplication $app */
$app = Factory::getApplication();
$bfDocument = $app->getDocument() ?? throw new \RuntimeException('The document is not available.');
$bfDocument->getWebAssetManager()->useScript('com_breezingformsng.admin-form');
$bfDocument->getWebAssetManager()->useScript('com_breezingformsng.admin-edit-history');
$bfDocument->getWebAssetManager()->useScript('com_breezingformsng.form-mail-template');
$bfDocument->getWebAssetManager()->useScript('com_breezingformsng.code-copy');
$bfDocument->addScriptOptions('com_breezingformsng.admin-form', ['cancelTask' => 'forms.cancel']);
?>
