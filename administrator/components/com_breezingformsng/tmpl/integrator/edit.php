<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Integrator\HtmlView $this */
use Vcmb\Component\BreezingformsNG\Administrator\Controller\IntegratorController;
use Vcmb\Component\BreezingformsNG\Administrator\Service\TableOwner;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

$rule        = $this->rule;
$ruleId      = $rule ? (int) $rule->id : 0;
$isNew       = ($ruleId === 0);
$baseUrl     = 'index.php?option=com_breezingformsng&view=integrator';
$editUrl     = $baseUrl . '&layout=edit&id=' . $ruleId;

$operators = [
    '='     => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_EQUALS'),
    '<>'    => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_NOT_EQUAL'),
    '>'     => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_GREATER'),
    '<'     => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_LESS'),
    '>='    => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_GREATER_EQUAL'),
    '<='    => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_LESS_EQUAL'),
    '%...%' => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_CONTAINS'),
    '%...'  => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_STARTS_WITH'),
    '...%'  => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATOR_ENDS_WITH'),
];

$fakeName = static fn(string $n): bool => \in_array($n, ['bfFakeName', 'bfFakeName2', 'bfFakeName3', 'bfFakeName4'], true);
// The type stored for an element -> the icon of the editor's type menu (a type without one has no icon).
$elementIcons = [
    'Text' => 'bfElementTypeText',
    'Textarea' => 'bfElementTypeTextarea',
    'Number Input' => 'bfElementTypeNumberInput',
    'Calendar' => 'bfElementTypeCalendar',
    'Hidden Input' => 'bfElementTypeHidden',
    'File Upload' => 'bfElementTypeFile',
    'Checkbox' => 'bfElementTypeCheckbox',
    'Checkbox Group' => 'bfElementTypeCheckboxGroup',
    'Radio Group' => 'bfElementTypeRadioGroup',
    'Select List' => 'bfElementTypeSelect',
    'Captcha' => 'bfElementTypeCaptcha',
    'Signature' => 'bfElementTypeSignature',
    'PayPal' => 'bfElementTypePayPal',
    'Stripe' => 'bfElementTypeStripe',
    'Regular Button' => 'bfElementTypeSubmitButton',
    'Summarize' => 'bfElementTypeSummarize',
    'Separator' => 'bfElementTypeSeparator',
];
$iconClassOf = static fn(string $type): string => isset($elementIcons[$type])
    ? ' class="bfng-type-icon--' . $elementIcons[$type] . '"'
    : '';
// The same icon, faded, before an element named in a table row.
// The table of the rule, or the first existing one for a new rule.
// After a refused new table, the screen shows again what was typed.
$draft = $this->draft;
$selectedTable = $draft !== []
    ? IntegratorController::NEW_TABLE
    : ($rule->reference_table ?? (array_keys($this->tableOwners, TableOwner::FREE, true)[0] ?? ''));
$selectedForm = (int) ($rule->form_id ?? $draft['form_id'] ?? 0);
$draftType = ($draft['type'] ?? '') === 'update' ? 'update' : 'insert';
$typeLabelOf = static fn(string $type): string => isset($elementIcons[$type])
    ? ' class="bfng bfng-type-label bfng-type-icon--' . $elementIcons[$type] . '"'
    : '';
?>

<form action="<?= $baseUrl; ?>" method="post" id="integratorActionForm">
  <input type="hidden" name="task" value="">
  <input type="hidden" name="id" value="<?= $ruleId; ?>">
  <input type="hidden" name="itemId" value="0">
  <input type="hidden" name="criteriaId" value="0">
  <input type="hidden" name="publish_id" value="0">
  <?= Cast::string(HTMLHelper::_('form.token')); ?>
</form>

<?php /* ── Base data card ── */ ?>
<div class="card mb-3">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_BASE_DATA'); ?></strong>
    <div class="bfng-edit-history bfng-edit-history--inline" role="toolbar" aria-label="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNDO'), ENT_QUOTES, 'UTF-8'); ?>">
      <button type="button" class="btn btn-outline-secondary btn-sm" id="bfEditUndoButton" disabled hidden title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNDO'), ENT_QUOTES, 'UTF-8'); ?>">
        <span class="fa-solid fa-rotate-left" aria-hidden="true"></span>
        <span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_UNDO'); ?></span>
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="bfEditRedoButton" disabled hidden title="<?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_REDO'), ENT_QUOTES, 'UTF-8'); ?>">
        <span class="fa-solid fa-rotate-right" aria-hidden="true"></span>
        <span class="visually-hidden"><?= Text::_('COM_BREEZINGFORMSNG_QM_REDO'); ?></span>
      </button>
      <span class="bfng-edit-history__badge badge bg-warning text-dark" id="bfEditDirtyBadge" hidden></span>
    </div>
    <?php if ($this->itemPagination !== '') : ?><div class="ms-auto"><?= $this->itemPagination; ?></div><?php endif; ?>
  </div>
  <div class="card-body">
    <form action="<?= $baseUrl; ?>" method="post" name="adminForm" id="adminForm">
      <div class="row g-3 align-items-start">
        <div class="col-md-3">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_RULENAME'); ?></label>
          <input type="text" name="rule_name" class="form-control"
                 value="<?= htmlspecialchars((string) ($rule->name ?? $draft['rule_name'] ?? '')); ?>"
                 <?= $rule ? 'disabled' : ''; ?>>
        </div>

        <?php if ($isNew): ?>
        <div class="col-md-2">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_SHOWING'); ?></label>
          <select name="formfilter" class="form-select" onchange="this.form.task.value='integrator.edit';this.form.submit();">
            <option value="all" <?= $this->formFilter === 'all' ? 'selected' : ''; ?>><?= Text::_('JALL'); ?></option>
            <option value="published" <?= $this->formFilter === 'published' ? 'selected' : ''; ?>><?= Text::_('JPUBLISHED'); ?></option>
            <option value="unpublished" <?= $this->formFilter === 'unpublished' ? 'selected' : ''; ?>><?= Text::_('JUNPUBLISHED'); ?></option>
          </select>
        </div>
        <?php endif; ?>

        <div class="col-md-3">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_SOURCE_FORM'); ?></label>
          <select name="form_id" class="form-select" <?= $rule ? 'disabled' : ''; ?>>
            <?php foreach ($this->forms as $form): ?>
              <option value="<?= (int) $form->id; ?>" <?= (int) $form->id === $selectedForm ? 'selected' : ''; ?>>
                <?= htmlspecialchars($form->name); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_TABLE'); ?></label>
          <select name="reference_table" class="form-select" <?= $rule ? 'disabled' : ''; ?>>
            <?php if ($this->canCreateTable) : ?>
              <option value="<?= IntegratorController::NEW_TABLE; ?>"
                <?= $selectedTable === IntegratorController::NEW_TABLE ? 'selected' : ''; ?>>
                <?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_OPTION')); ?>
              </option>
            <?php endif; ?>
            <?php /* Free tables first, then one group per tool. */ ?>
            <?php foreach (TableOwner::ALL as $owner) : ?>
                <?php $owned = array_keys($this->tableOwners, $owner, true); ?>
                <?php if ($owned === []) {
                    continue;
                } ?>
              <optgroup label="<?= htmlspecialchars(Text::_(
                  'COM_BREEZINGFORMSNG_INTEGRATOR_TABLE_OWNER_' . strtoupper($owner)
              )); ?>">
                <?php foreach ($owned as $tblName) : ?>
                  <option value="<?= htmlspecialchars($tblName); ?>"
                    <?= $tblName === $selectedTable ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($tblName); ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
          <?php if ($this->canCreateTable) : ?>
                <?php /* Shown by the script when the new table is chosen; always usable without it. */ ?>
            <div id="bf-integrator-new-table" class="mt-2">
              <label class="form-label" for="bf-integrator-new-table-name">
                <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_NAME'); ?>
              </label>
              <div class="input-group">
                <span class="input-group-text"><?= htmlspecialchars($this->tablePrefix); ?></span>
                <input type="text" name="new_table_name" id="bf-integrator-new-table-name" class="form-control"
                       value="<?= htmlspecialchars(Cast::string($draft['new_table_name'] ?? '')); ?>"
                       maxlength="40" pattern="[a-z][a-z0-9_]*" autocomplete="off" spellcheck="false"
                       aria-describedby="bf-integrator-new-table-hint">
              </div>
              <div class="form-text" id="bf-integrator-new-table-hint">
                <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_HINT'); ?>
              </div>
            </div>
          <?php endif; ?>
          <?php if ($rule) : ?>
            <div class="form-text">
                <?= LayoutHelper::render(
                    'integrator.table_owner',
                    ['owner' => $this->tableOwners[$rule->reference_table] ?? TableOwner::FREE, 'label' => true],
                    JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts'
                ); ?>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($isNew): ?>
        <div class="col-md-2">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ACTION'); ?></label>
          <div class="form-check">
            <input type="radio" name="type" value="insert" <?= $draftType === 'insert' ? 'checked' : ''; ?> class="form-check-input" id="bf-integrator-type-insert">
            <label class="form-check-label" for="bf-integrator-type-insert">
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_INSERT'); ?>
            </label>
          </div>
          <div class="form-check">
            <input type="radio" name="type" value="update" <?= $draftType === 'update' ? 'checked' : ''; ?> class="form-check-input" id="bf-integrator-type-update">
            <label class="form-check-label" for="bf-integrator-type-update">
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_UPDATE'); ?>
            </label>
          </div>
        </div>
        <?php else: ?>
        <div class="col-md-2">
          <label class="form-label"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ACTION'); ?></label>
          <div class="form-control-plaintext">
            <?= Text::_($rule->type === 'update'
                ? 'COM_BREEZINGFORMSNG_INTEGRATOR_UPDATE'
                : 'COM_BREEZINGFORMSNG_INTEGRATOR_INSERT'); ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="col-12">
          <label class="form-label" for="bf-integrator-comment">
            <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_COMMENT'); ?>
          </label>
          <textarea name="comment" id="bf-integrator-comment" class="form-control" rows="3" maxlength="5000"
                    aria-describedby="bf-integrator-comment-hint"
          ><?= htmlspecialchars((string) ($rule->comment ?? $draft['comment'] ?? '')); ?></textarea>
          <div class="form-text" id="bf-integrator-comment-hint">
            <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_COMMENT_HINT'); ?>
          </div>
        </div>
      </div>

      <?php /* Filled from the editor of an existing rule when the toolbar saves it. */ ?>
      <input type="hidden" name="finalizeCode" value="" disabled>
      <input type="hidden" name="task" value="integrator.apply">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

<?php if ($rule !== null): ?>

<?php /* ── Items card ── */ ?>
<div class="card mb-3">
  <div class="card-header"><strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DATA_INTEGRATION'); ?></strong></div>
  <div class="card-body p-0">
    <form action="<?= $baseUrl; ?>" method="post" name="addItemForm" id="addItemForm">
      <table class="table table-striped mb-0">
        <thead>
          <tr>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_FORM_ELEMENT_INCOMING'); ?></th>
            <th class="text-center w-5"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_COPY_TO'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DB_FIELD_OUTGOING'); ?></th>
            <th></th>
            <th class="text-center w-5"><?= Text::_('JPUBLISHED'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php /* New item row */ ?>
          <tr class="table-secondary">
            <td>
              <?php /* The icons of the editor's type menu: native options cannot show one. */ ?>
              <span class="bfng bfng-type-select bfng-type-select--form">
                <select name="element_id" id="bf-integrator-element" data-bfng-icon-menu
                        class="form-select form-select-sm">
                  <?php foreach ($this->formElements as $el): if ($fakeName($el->name)) continue; ?>
                  <option value="<?= (int) $el->id; ?>"<?= $iconClassOf($el->type); ?>><?= htmlspecialchars($el->name); ?> (<?= htmlspecialchars($el->type); ?>)</option>
                  <?php endforeach; ?>
                </select>
              </span>
            </td>
            <td class="text-center">=&gt;</td>
            <td>
              <select name="reference_column" class="form-select form-select-sm">
                <?php foreach ($this->tableColumns as $colName => $colType): ?>
                  <option value="<?= htmlspecialchars(Cast::string($colName)); ?>"><?= htmlspecialchars(Cast::string($colName)); ?> (<?= htmlspecialchars(Cast::string($colType)); ?>)</option>
                <?php endforeach; ?>
              </select>
            </td>
            <td colspan="2">
              <button type="submit" class="btn btn-sm btn-primary"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ADD'); ?></button>
            </td>
          </tr>

          <?php foreach ($this->items as $item): ?>
            <tr>
              <td>
                <span<?= $typeLabelOf($item->element_type); ?>>
                  <?= htmlspecialchars($item->element_name); ?> (<?= htmlspecialchars($item->element_type); ?>)
                </span>
              </td>
              <td class="text-center">=&gt;</td>
              <td>
                <?= htmlspecialchars($item->reference_column); ?>
                (<?= htmlspecialchars(Cast::string($this->tableColumns[$item->reference_column] ?? '')); ?>)
              </td>
              <td>
                <div id="codeBlock<?= (int) $item->id; ?>" class="mb-2" style="display:none">
                  <?php
                  $editor = Editor::getInstance('codemirror');
                  echo $editor->display('code' . $item->id, $item->code ?? '', '100%', '300', 40, 20, false, 'code' . $item->id, null, null, ['syntax' => 'php']);
                  ?>
                  <a class="btn btn-sm btn-secondary mt-1" href="#"
                     onclick="document.saveCodeForm.itemId.value=<?= (int) $item->id; ?>;document.saveCodeForm.code.value=Joomla.editors.instances['code<?= (int) $item->id; ?>'].getValue();document.saveCodeForm.submit();return false;">
                    <?= Text::_('JSAVE'); ?>
                  </a>
                </div>
                <a href="#" onclick="var b=document.getElementById('codeBlock<?= (int) $item->id; ?>');b.style.display=b.style.display==='none'?'':'none';return false;">
                  <?= Text::_('COM_BREEZINGFORMSNG_CODE'); ?>
                </a>
                &nbsp;|&nbsp;
                <button type="button" class="btn btn-link text-danger p-0 border-0 align-baseline"
                        onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.removeItem';f.itemId.value='<?= (int) $item->id; ?>';f.submit();">
                  <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_REMOVE'); ?>
                </button>
              </td>
              <td class="text-center">
                <?php if ($item->published): ?>
                  <button type="button" class="tbody-icon active border-0 bg-transparent"
                          onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.unpublishItem';f.publish_id.value='<?= (int) $item->id; ?>';f.submit();"><span class="icon-publish" aria-hidden="true"></span></button>
                <?php else: ?>
                  <button type="button" class="tbody-icon border-0 bg-transparent"
                          onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.publishItem';f.publish_id.value='<?= (int) $item->id; ?>';f.submit();"><span class="icon-unpublish" aria-hidden="true"></span></button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <input type="hidden" name="task" value="integrator.addItem">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

<form action="<?= $baseUrl; ?>" method="post" name="saveCodeForm" id="saveCodeForm">
  <input type="hidden" name="task" value="integrator.saveCode">
  <input type="hidden" name="code" value="">
  <input type="hidden" name="itemId" value="-1">
  <input type="hidden" name="id" value="<?= $ruleId; ?>">
  <?= Cast::string(HTMLHelper::_('form.token')); ?>
</form>

<?php if ($rule->type === 'update'): ?>

<?php /* ── Criteria — Form ── */ ?>
<div class="card mb-3">
  <div class="card-header"><strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_UPDATE_CRITERIA_FORM'); ?></strong></div>
  <div class="card-body p-0">
    <form action="<?= $baseUrl; ?>" method="post" name="addCriteriaForm">
      <table class="table table-striped mb-0">
        <thead>
          <tr>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DB_FIELD_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATION'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_FORM_ELEMENT_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND_OR'); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr class="table-secondary">
            <td>
              <select name="reference_column" class="form-select form-select-sm">
                <?php foreach ($this->tableColumns as $colName => $colType): ?>
                  <option value="<?= htmlspecialchars(Cast::string($colName)); ?>"><?= htmlspecialchars(Cast::string($colName)); ?> (<?= htmlspecialchars(Cast::string($colType)); ?>)</option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><?= Cast::string(HTMLHelper::_('select.genericlist', array_combine(array_keys($operators), array_values($operators)), 'operator', 'class="form-select form-select-sm"')); ?></td>
            <td>
              <select name="element_id" class="form-select form-select-sm">
                <?php foreach ($this->formElements as $el): if ($fakeName($el->name)) continue; ?>
                  <option value="<?= (int) $el->id; ?>"><?= htmlspecialchars($el->name); ?> (<?= htmlspecialchars($el->type); ?>)</option>
                <?php endforeach; ?>
              </select>
            </td>
            <td>
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND'); ?> <input type="radio" name="andor" value="AND" checked class="form-check-input">
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OR'); ?> <input type="radio" name="andor" value="OR" class="form-check-input">
            </td>
            <td><button type="submit" class="btn btn-sm btn-primary"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ADD'); ?></button></td>
          </tr>
          <?php foreach ($this->criteria as $crit): ?>
            <tr>
              <td><?= htmlspecialchars(Cast::string($crit->reference_column)); ?> (<?= htmlspecialchars(Cast::string($this->tableColumns[$crit->reference_column] ?? '')); ?>)</td>
              <td><?= htmlspecialchars($crit->operator); ?></td>
              <td>
                <span<?= $typeLabelOf($crit->element_type); ?>>
                    <?= htmlspecialchars($crit->element_name); ?> (<?= htmlspecialchars($crit->element_type); ?>)
                </span>
              </td>
              <td><?= htmlspecialchars($crit->andor); ?></td>
              <td>
                <button type="button" class="btn btn-link text-danger p-0 border-0 align-baseline"
                        onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.removeCriteria';f.criteriaId.value='<?= (int) $crit->id; ?>';f.submit();">
                  <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_REMOVE'); ?>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <input type="hidden" name="task" value="integrator.addCriteria">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

<?php /* ── Criteria — Joomla ── */ ?>
<div class="card mb-3">
  <div class="card-header"><strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_UPDATE_CRITERIA_JOOMLA'); ?></strong></div>
  <div class="card-body p-0">
    <form action="<?= $baseUrl; ?>" method="post" name="addCriteriaJoomlaForm">
      <table class="table table-striped mb-0">
        <thead>
          <tr>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DB_FIELD_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATION'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_JOOMLA_OBJECT_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND_OR'); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr class="table-secondary">
            <td>
              <select name="reference_column" class="form-select form-select-sm">
                <?php foreach ($this->tableColumns as $colName => $colType): ?>
                  <option value="<?= htmlspecialchars(Cast::string($colName)); ?>"><?= htmlspecialchars(Cast::string($colName)); ?> (<?= htmlspecialchars(Cast::string($colType)); ?>)</option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><?= Cast::string(HTMLHelper::_('select.genericlist', array_combine(array_keys($operators), array_values($operators)), 'operator', 'class="form-select form-select-sm"')); ?></td>
            <td>
              <select name="joomla_object" class="form-select form-select-sm">
                <option value="Userid"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_USERID'); ?></option>
                <option value="Username"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_USERNAME'); ?></option>
                <option value="Language"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_LANGUAGE'); ?></option>
                <option value="Date"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DATE'); ?></option>
              </select>
            </td>
            <td>
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND'); ?> <input type="radio" name="andor" value="AND" checked class="form-check-input">
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OR'); ?> <input type="radio" name="andor" value="OR" class="form-check-input">
            </td>
            <td><button type="submit" class="btn btn-sm btn-primary"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ADD'); ?></button></td>
          </tr>
          <?php foreach ($this->criteriaJoomla as $crit): ?>
            <tr>
              <td><?= htmlspecialchars(Cast::string($crit->reference_column)); ?> (<?= htmlspecialchars(Cast::string($this->tableColumns[$crit->reference_column] ?? '')); ?>)</td>
              <td><?= htmlspecialchars($crit->operator); ?></td>
              <td><?= htmlspecialchars($crit->joomla_object); ?></td>
              <td><?= htmlspecialchars($crit->andor); ?></td>
              <td>
                <button type="button" class="btn btn-link text-danger p-0 border-0 align-baseline"
                        onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.removeCriteriaJoomla';f.criteriaId.value='<?= (int) $crit->id; ?>';f.submit();">
                  <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_REMOVE'); ?>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <input type="hidden" name="task" value="integrator.addCriteriaJoomla">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

<?php /* ── Criteria — Fixed ── */ ?>
<div class="card mb-3">
  <div class="card-header"><strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_UPDATE_CRITERIA_FIXED'); ?></strong></div>
  <div class="card-body p-0">
    <form action="<?= $baseUrl; ?>" method="post" name="addCriteriaFixedForm">
      <table class="table table-striped mb-0">
        <thead>
          <tr>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_DB_FIELD_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OPERATION'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_FIXED_VALUE'); ?></th>
            <th><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND_OR'); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr class="table-secondary">
            <td>
              <select name="reference_column" class="form-select form-select-sm">
                <?php foreach ($this->tableColumns as $colName => $colType): ?>
                  <option value="<?= htmlspecialchars(Cast::string($colName)); ?>"><?= htmlspecialchars(Cast::string($colName)); ?> (<?= htmlspecialchars(Cast::string($colType)); ?>)</option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><?= Cast::string(HTMLHelper::_('select.genericlist', array_combine(array_keys($operators), array_values($operators)), 'operator', 'class="form-select form-select-sm"')); ?></td>
            <td><input type="text" name="fixed_value" class="form-control form-control-sm"></td>
            <td>
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_AND'); ?> <input type="radio" name="andor" value="AND" checked class="form-check-input">
              <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_OR'); ?> <input type="radio" name="andor" value="OR" class="form-check-input">
            </td>
            <td><button type="submit" class="btn btn-sm btn-primary"><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_ADD'); ?></button></td>
          </tr>
          <?php foreach ($this->criteriaFixed as $crit): ?>
            <tr>
              <td><?= htmlspecialchars(Cast::string($crit->reference_column)); ?> (<?= htmlspecialchars(Cast::string($this->tableColumns[$crit->reference_column] ?? '')); ?>)</td>
              <td><?= htmlspecialchars($crit->operator); ?></td>
              <td><?= htmlspecialchars($crit->fixed_value); ?></td>
              <td><?= htmlspecialchars($crit->andor); ?></td>
              <td>
                <button type="button" class="btn btn-link text-danger p-0 border-0 align-baseline"
                        onclick="var f=document.getElementById('integratorActionForm');f.task.value='integrator.removeCriteriaFixed';f.criteriaId.value='<?= (int) $crit->id; ?>';f.submit();">
                  <?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_REMOVE'); ?>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <input type="hidden" name="task" value="integrator.addCriteriaFixed">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

<?php endif; /* update criteria */ ?>

<?php /* ── Finalize code card ── */ ?>
<div class="card mb-3">
  <div class="card-header"><strong><?= Text::_('COM_BREEZINGFORMSNG_INTEGRATOR_FINALIZE_CODE'); ?></strong></div>
  <div class="card-body">
    <form action="<?= $baseUrl; ?>" method="post" name="saveFinalizeCodeForm">
      <?php
      $editor = Editor::getInstance('codemirror');
      echo $editor->display('finalizeCode', $rule->finalize_code ?? '', '100%', '350', 40, 20, false, 'finalizeCode', null, null, ['syntax' => 'php']);
      ?>
      <button type="submit" class="btn btn-primary mt-2"><?= Text::_('JSAVE'); ?></button>
      <input type="hidden" name="task" value="integrator.saveFinalizeCode">
      <input type="hidden" name="id" value="<?= $ruleId; ?>">
      <?= Cast::string(HTMLHelper::_('form.token')); ?>
    </form>
  </div>
</div>

    <?php
    echo LayoutHelper::render('audit.accordion', [
        'id' => 'bf-integrator-audit',
        'created' => $rule->created ?? null,
        'createdBy' => $this->auditCreatedBy,
        'modified' => $rule->modified ?? null,
        'modifiedBy' => $this->auditModifiedBy,
        'timezone' => $this->timezone,
        'viewRight' => 'COM_BREEZINGFORMSNG_ACTION_CODE',
        'editRight' => 'COM_BREEZINGFORMSNG_ACTION_CODE',
    ], JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts');
    ?>

<?php endif; /* rule !== null */ ?>
