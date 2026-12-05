<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
?>
                                    <div class="bfValidation" id="bfFormValidation" style="display:none">
                                        <fieldset>
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_TITLE'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field bfng-validity-row">
                                                <div class="bfng-validity-condition">
                                                    <label class="form-label mb-1" for="bfValidityOpenDate"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_OPEN_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_OPEN_DATE'); ?>
                                                    </label>
                                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                                        <input type="date" id="bfValidityOpenDate" class="form-control w-auto">
                                                        <input type="time" id="bfValidityOpenTime" class="form-control w-auto"
                                                            aria-label="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_TIME'); ?>">
                                                    </div>
                                                </div>
                                                <div class="bfng-validity-response">
                                                    <label class="form-label mb-1" for="bfValidityBeforePage"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_ACTION_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_BEFORE'); ?>
                                                    </label>
                                                    <select id="bfValidityBeforePage" class="form-select"
                                                        data-bfng-validity-page="before">
                                                        <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_MESSAGE'); ?></option>
                                                    </select>
                                                    <textarea id="bfValidityBeforeMessage" class="form-control mt-2" rows="2" maxlength="100"
                                                        placeholder="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"
                                                        aria-label="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"></textarea>
                                                </div>
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-validity-row">
                                                <div class="bfng-validity-condition">
                                                    <label class="form-label mb-1" for="bfValidityCloseDate"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_CLOSE_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CLOSE_DATE'); ?>
                                                    </label>
                                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                                        <input type="date" id="bfValidityCloseDate" class="form-control w-auto">
                                                        <input type="time" id="bfValidityCloseTime" class="form-control w-auto"
                                                            aria-label="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_TIME'); ?>">
                                                    </div>
                                                </div>
                                                <div class="bfng-validity-response">
                                                    <label class="form-label mb-1" for="bfValidityAfterPage"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_ACTION_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_AFTER'); ?>
                                                    </label>
                                                    <select id="bfValidityAfterPage" class="form-select"
                                                        data-bfng-validity-page="after">
                                                        <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_MESSAGE'); ?></option>
                                                    </select>
                                                    <textarea id="bfValidityAfterMessage" class="form-control mt-2" rows="2" maxlength="100"
                                                        placeholder="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"
                                                        aria-label="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"></textarea>
                                                </div>
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-validity-row">
                                                <div class="bfng-validity-condition">
                                                    <label class="form-label mb-1" for="bfValidityMaxRecords"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_LIMIT_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_FULL'); ?>
                                                    </label>
                                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                                        <input type="number" id="bfValidityMaxRecords" class="form-control w-auto"
                                                            min="1" step="1" inputmode="numeric">
                                                        <span><?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_RECORDS'); ?></span>
                                                    </div>
                                                </div>
                                                <div class="bfng-validity-response">
                                                    <label class="form-label mb-1" for="bfValidityFullPage"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_VALIDITY_ACTION_TIP')); ?>">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_FULL_ACTION'); ?>
                                                    </label>
                                                    <select id="bfValidityFullPage" class="form-select"
                                                        data-bfng-validity-page="full">
                                                        <option value=""><?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_MESSAGE'); ?></option>
                                                    </select>
                                                    <textarea id="bfValidityFullMessage" class="form-control mt-2" rows="2" maxlength="100"
                                                        placeholder="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"
                                                        aria-label="<?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_CUSTOM_MESSAGE'); ?>"></textarea>
                                                </div>
                                            </div>
                                            <p class="form-text"><?php echo Text::_('COM_BREEZINGFORMSNG_VALIDITY_HINT'); ?></p>
                                        </fieldset>
                                    </div>
