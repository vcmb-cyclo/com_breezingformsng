<?php

/** @package BreezingFormsNG */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Forms\HtmlView $this */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

$report = $this->conversionReport ?? throw new \RuntimeException('Conversion report unavailable');
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$reasonKey = static fn (string $reason): string => match ($reason) {
    'unsupported_type' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_TYPE',
    'unsupported_scripts' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_SCRIPTS',
    'invalid_element' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_INVALID_ELEMENT',
    'invalid_form' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_INVALID_FORM',
    'unsupported_templates' => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_TEMPLATES',
    default => 'COM_BREEZINGFORMSNG_FORMS_CONVERT_UNSUPPORTED_OPTIONS',
};
?>
<div id="j-main-container" class="j-main-container">
  <h1><?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_TITLE')); ?></h1>
  <h2><?= $escape($report['title']); ?></h2>

  <?php if ($report['convertible']) : ?>
        <div class="alert alert-success" role="status">
            <?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_READY')); ?>
        </div>
        <p><?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_ORIGINAL_SAFE')); ?></p>
        <p><?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_COPY_UNPUBLISHED')); ?></p>
        <form action="<?= Route::_('index.php?option=com_breezingformsng&task=forms.convertLegacy'); ?>" method="post">
            <input type="hidden" name="cid[]" value="<?= (int) $report['id']; ?>">
            <input type="hidden" name="confirm_conversion" value="1">
            <?= Cast::string(HTMLHelper::_('form.token')); ?>
            <button type="submit" class="btn btn-primary">
                <?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_CONFIRM')); ?>
            </button>
        </form>
  <?php else : ?>
        <div class="alert alert-warning" role="alert">
            <?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_BLOCKED')); ?>
        </div>
        <ul>
            <?php foreach ($report['blockers'] as $blocker) : ?>
                <li>
                    <?php if ($blocker['id'] > 0) : ?>
                        <?= $escape(Text::sprintf(
                            'COM_BREEZINGFORMSNG_FORMS_CONVERT_ELEMENT_DETAIL',
                            $blocker['name'],
                            $blocker['type'],
                            $blocker['id']
                        )); ?>:
                    <?php endif; ?>
                    <?= $escape(Text::_($reasonKey($blocker['reason']))); ?>
                </li>
            <?php endforeach; ?>
        </ul>
  <?php endif; ?>

  <p class="mt-3"><a class="btn btn-secondary" href="<?= Route::_('index.php?option=com_breezingformsng&view=forms'); ?>">
    <?= $escape(Text::_('COM_BREEZINGFORMSNG_FORMS_CONVERT_REPORT_BACK')); ?>
  </a></p>
</div>
