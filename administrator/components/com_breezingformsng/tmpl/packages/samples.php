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

defined("_JEXEC") or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Packages\HtmlView $this */

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** @psalm-suppress InvalidScope */
$view = $this;
$selectableSamples = 0;
foreach ($view->samples as $candidate) {
    $selectableSamples += ($candidate['installedId'] <= 0 && $view->canInstallSample && !$candidate['nameTaken']) ? 1 : 0;
}
?>

<section class="card" id="bf-tools-sample" aria-labelledby="bf-tools-sample-title">
    <div class="card-body">
        <h2 class="h5" id="bf-tools-sample-title"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_TITLE'); ?></h2>
        <?php if ($selectableSamples > 0) : ?>
            <div class="form-check d-flex justify-content-end gap-2 mb-0 px-3 pt-3">
                <input class="form-check-input" type="checkbox" id="bf-tools-sample-all" name="checkall-toggle" form="bf-tools-sample-form"
                    autocomplete="off" onclick="Joomla.checkAll(this, 'bf-sample-cb-')">
                <label class="form-check-label" for="bf-tools-sample-all">
                    <?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_SELECT_ALL'); ?>
                    <span class="text-body-secondary small"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_SELECT_ALL_HINT'); ?></span>
                </label>
            </div>
        <?php endif; ?>
        <form class="pt-2" id="bf-tools-sample-form" method="post"
            action="<?= Route::_('index.php?option=com_breezingformsng&task=packages.installSample'); ?>"
            data-confirm="<?= Cast::string($view->escape(Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_CONFIRM'))); ?>">
            <p class="text-body-secondary small mb-3"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_DESC'); ?></p>
            <?php foreach ($view->sampleGroups as $category => $slugs) : ?>
                <fieldset class="mb-3" data-sample-group="<?= Cast::string($view->escape($category)); ?>">
                    <legend class="bf-sample-group small text-uppercase text-body-secondary fw-semibold border-bottom pb-2 mb-0"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_GROUP_' . strtoupper($category)); ?></legend>
                    <?php foreach ($slugs as $slug) : ?>
                        <?php
                        $sample = $view->samples[$slug];
                        $key = 'COM_BREEZINGFORMSNG_TOOLS_SAMPLE_' . strtoupper($slug);
                        $label = Text::_($key . '_ITEM');
                        $installed = $sample['installedId'] > 0;
                        $selectable = !$installed && $view->canInstallSample && !$sample['nameTaken'];
                        // Joomla.checkAll only touches the ids with this prefix: an installed sample stays ticked.
                        $inputId = ($selectable ? 'bf-sample-cb-' : 'bf-sample-installed-') . $slug;
                        ?>
                        <div class="bf-sample-row position-relative d-flex align-items-start gap-3 px-2 py-3 border-bottom<?= Cast::string($selectable ? '' : ' is-fixed'); ?>" data-sample="<?= Cast::string($view->escape($slug)); ?>">
                            <input class="form-check-input position-relative z-2 mt-1 ms-0 flex-shrink-0" type="checkbox" name="samples[]"
                                id="<?= Cast::string($view->escape($inputId)); ?>" value="<?= Cast::string($view->escape($slug)); ?>"
                                data-label="<?= Cast::string($view->escape($label)); ?>"
                                <?= $installed ? 'checked' : ''; ?> <?= $selectable ? '' : 'disabled'; ?>>
                            <label class="bf-sample-text flex-grow-1<?= Cast::string($selectable ? ' stretched-link' : ''); ?>" for="<?= Cast::string($view->escape($inputId)); ?>">
                                <span class="bf-sample-name d-block fw-medium"><?= Cast::string($view->escape($label)); ?>
                                    <?php if ($installed) : ?>
                                        <span class="badge bg-success-subtle text-success-emphasis ms-1" data-tools-state="installed"><span class="icon-check" aria-hidden="true"></span> <?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_INSTALLED'); ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="bf-sample-desc d-block text-body-secondary"><?= Text::_($key . '_DESC'); ?></span>
                                <?php if ($sample['nameTaken']) : ?>
                                    <span class="d-block text-body-secondary small" data-tools-state="name-taken"><?= Text::sprintf('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_ALREADY', $view->escape($label)); ?></span>
                                <?php endif; ?>
                            </label>
                            <?php if ($sample['manageId'] > 0) : ?>
                                <a class="bf-sample-form position-relative z-2 flex-shrink-0 px-2" id="bf-tools-sample-form-<?= Cast::string($view->escape($slug)); ?>"
                                    href="<?= Route::_('index.php?option=com_breezingformsng&task=quickmode.display&form=' . $sample['manageId']); ?>"
                                    title="<?= Cast::string($view->escape(Text::_('COM_BREEZINGFORMSNG_FORMS_OPEN_EDITOR'))); ?>">
                                    <?= Cast::string($view->escape($sample['name'])); ?>
                                </a>
                            <?php else : ?>
                                <span class="bf-sample-form flex-shrink-0 px-2 text-body-secondary" id="bf-tools-sample-form-<?= Cast::string($view->escape($slug)); ?>">
                                    <?= Cast::string($view->escape($sample['name'])); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
            <?php if ($view->canInstallSample) : ?>
                <?= Cast::string(HTMLHelper::_('form.token')); ?>
                <input type="hidden" name="boxchecked" value="0">
                <div class="position-sticky bottom-0 bg-body border-top d-flex align-items-center flex-wrap gap-3 py-3">
                    <button type="submit" class="btn btn-primary" id="bf-tools-sample-install">
                        <span class="icon-upload" aria-hidden="true"></span>
                        <?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_INSTALL_SELECTION'); ?>
                        <span id="bf-tools-sample-count"></span>
                    </button>
                    <span class="text-body-secondary small" id="bf-tools-sample-summary" aria-live="polite"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_HELP_NONE'); ?></span>
                </div>
            <?php endif; ?>
        </form>
    </div>
</section>
