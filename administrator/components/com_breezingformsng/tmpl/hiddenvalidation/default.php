<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Hiddenvalidation\HtmlView $this */
/** @psalm-suppress InvalidScope */
?>
<h1><?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_TITLE') ?></h1>
<p><?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_DESC') ?></p>
<?php if ($this->hasBackup) : ?>
<form method="post" action="index.php?option=com_breezingformsng&amp;task=hiddenvalidation.restore">
<button type="submit" class="btn btn-warning"><?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_RESTORE') ?></button>
    <?= HTMLHelper::_('form.token') ?>
</form>
<?php endif; ?>
<?php if ($this->items === []) : ?>
<p><?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_NONE') ?></p>
<?php else : ?>
<ul>
    <?php foreach ($this->items as $item) : ?>
<li>
        <?= $this->escape($item['form']['title']) ?> (#<?= (int) $item['form']['id'] ?>):
        <?= $this->escape(implode(', ', $item['names'])) ?>
</li>
    <?php endforeach; ?>
</ul>
<form method="post" action="index.php?option=com_breezingformsng&amp;task=hiddenvalidation.clean">
<label><input type="checkbox" name="confirm" value="1" required>
    <?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_CONFIRM') ?>
</label>
<button type="submit" class="btn btn-warning"><?= Text::_('COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_CLEAN') ?></button>
    <?= HTMLHelper::_('form.token') ?>
</form>
<?php endif; ?>
