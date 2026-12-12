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
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Model\ScriptModel;

$item = $this->item;
$auditUserIds = $this->auditUserIds;
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$userLink = static function (string $stored, string $shown) use ($auditUserIds): string {
    $userId = $auditUserIds[$stored] ?? 0;
    $name = htmlspecialchars($shown, ENT_QUOTES, 'UTF-8');

    if ($userId < 1) {
        return $name;
    }

    $url = Route::_('index.php?option=com_users&task=user.edit&id=' . $userId);

    return '<a href="' . $url . '">' . $name . '</a>';
};
$audit = function (mixed $date, string $stored, string $shown) use ($userLink): string {
    $when = !empty($date) ? HTMLHelper::date($date, 'Y-m-d H:i', true) : '-';
    $who = $userLink($stored, $shown);

    return $who !== '' ? Text::sprintf('COM_BREEZINGFORMSNG_AUDIT_DATE_BY', $when, $who) : $when;
};
$typeLabel = isset(ScriptModel::TYPES[$item->type]) ? Text::_(ScriptModel::TYPES[$item->type]) : '???';
?>
<div class="alert alert-info">
  <span class="icon-eye" aria-hidden="true"></span>
  <?php echo Text::_('COM_BREEZINGFORMSNG_LIBRARY_VIEW_READONLY'); ?>
</div>
<h3><?php echo $escape($item->title); ?></h3>
<div class="card mb-3 bg-light">
  <div class="card-body">
    <div class="row">
      <div class="col-sm-6 col-md-3">
        <strong><?php echo Text::_('JGRID_HEADING_ID'); ?>:</strong> <?php echo (int) $item->id; ?>
      </div>
      <div class="col-sm-6 col-md-3">
        <strong><?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPTS_PACKAGE'); ?>:</strong>
        <?php echo $escape($item->package); ?>
      </div>
      <div class="col-sm-6 col-md-3">
        <strong><?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPTS_NAME'); ?>:</strong> <?php echo $escape($item->name); ?>
      </div>
      <div class="col-sm-6 col-md-3">
        <strong><?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPTS_TYPE'); ?>:</strong> <?php echo $escape($typeLabel); ?>
      </div>
    </div>
  </div>
</div>
<div class="card mb-3 bg-light">
  <div class="card-body">
    <div class="row">
      <div class="col-sm-12 col-md-6">
        <strong><?php echo Text::_('COM_BREEZINGFORMSNG_TEST_CREATED'); ?>:</strong>
        <?php echo $audit($item->created ?? null, (string) ($item->created_by ?? ''), $this->auditCreatedBy); ?>
      </div>
      <div class="col-sm-12 col-md-6">
        <strong><?php echo Text::_('COM_BREEZINGFORMSNG_TEST_MODIFIED'); ?>:</strong>
        <?php echo $audit($item->modified ?? null, (string) ($item->modified_by ?? ''), $this->auditModifiedBy); ?>
      </div>
    </div>
  </div>
</div>
<?php if (trim((string) $item->description) !== '') { ?>
  <div class="card mb-3">
    <div class="card-header"><?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPTS_DESCRIPTION'); ?></div>
    <div class="card-body">
      <div class="form-control bg-light" style="white-space: pre-wrap;"><?php echo $escape($item->description); ?></div>
    </div>
  </div>
<?php } ?>
<div class="card mb-3">
  <div class="card-header"><?php echo Text::_('COM_BREEZINGFORMSNG_TEST_SCRIPT_CODE'); ?></div>
  <div class="card-body bg-light">
    <pre class="mb-0"><?php echo $escape($item->code); ?></pre>
  </div>
</div>
<?php if (trim((string) $item->unit_tests) !== '') { ?>
  <div class="card mb-3">
    <div class="card-header"><?php echo Text::_('COM_BREEZINGFORMSNG_TEST_UNIT_TESTS'); ?></div>
    <div class="card-body bg-light">
      <pre class="mb-0"><?php echo $escape($item->unit_tests); ?></pre>
    </div>
  </div>
<?php } ?>
