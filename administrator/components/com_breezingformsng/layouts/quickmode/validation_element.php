<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var string $active_language_code */
/** @var callable(string): string $copyCodeButton */
use Joomla\CMS\Language\Text;
?>
                                    <div class="bfValidation" id="bfElementValidationPanel" style="display:none">
                                        <fieldset id="bfValidationScript" style="display:none">
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION'); ?>
                                            </legend>
                                            <span id="bfElementValidationRequiredSet" style="display:none">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_REQUIRED')); ?>"
                                                        for="bfElementValidationRequired">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementValidationRequired" />
                                                </div>
                                            </span>

                                            <div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_TYPE')); ?>"
                                                        for="bfElementValidation">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_LABEL'); ?>
                                                    </label>
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_TYPE') ?>:
                                                    <span class="form-check form-check-inline">
                                                        <input
                                                        onclick="JQuery('#bfValidationScriptFlags').css('display', 'none');
                                                                            JQuery('#bfValidationScriptLibrary').css('display', 'none');JQuery('#bfValidationScriptCustom').css('display', 'none');"
                                                        type="radio" name="validationType" id="bfValidationTypeNone"
                                                        class="form-check-input bfValidationType" value="0" />
                                                        <label class="form-check-label" for="bfValidationTypeNone"><?php echo Text::_('COM_BREEZINGFORMSNG_NONE') ?></label>
                                                    </span>
                                                    <span class="form-check form-check-inline">
                                                        <input
                                                        onclick="JQuery('#bfValidationScriptFlags').css('display', '');
                                                                            JQuery('#bfValidationScriptLibrary').css('display', '');JQuery('#bfValidationScriptCustom').css('display', 'none');"
                                                        type="radio" name="validationType" id="bfValidationTypeLibrary"
                                                        class="form-check-input bfValidationType" value="1" />
                                                        <label class="form-check-label" for="bfValidationTypeLibrary"><?php echo Text::_('COM_BREEZINGFORMSNG_LIBRARY') ?></label>
                                                    </span>
                                                    <span class="form-check form-check-inline">
                                                        <input
                                                        onclick="JQuery('#bfValidationScriptFlags').css('display', '');JQuery('#bfValidationScriptLibrary').css('display', 'none');
                                                                            JQuery('#bfValidationScriptCustom').css('display', '');"
                                                        type="radio" name="validationType" id="bfValidationTypeCustom"
                                                        class="form-check-input bfValidationType" value="2" />
                                                        <label class="form-check-label" for="bfValidationTypeCustom"><?php echo Text::_('COM_BREEZINGFORMSNG_CUSTOM') ?></label>
                                                    </span>
                                                </div>

                                                <div id="bfValidationScriptFlags" style="display:none">
                                                    <hr />
                                                    <div class="bfPropertyWrap bfng-field">
                                                        <span
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_ERROR_MESSAGE')); ?>">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_MESSAGE') ?>
                                                            :
                                                        </span> <input type="text" style="width:100%" maxlength="255"
                                                            class="bfValidationMessage" id="bfValidationMessage"
                                                            name="bfValidationMessage" value="" class="inputbox" />
                                                    </div>

                                                    <div class="bfPropertyWrap bfTrans bfng-field">
                                                        <span
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_ERROR_MESSAGE')); ?>">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_MESSAGE') ?>
                                                            <em>(
                                                                <?php echo $active_language_code ?>)
                                                            </em>:
                                                        </span>
                                                        <input type="text" style="width:100%" maxlength="255"
                                                            class="bfValidationMessage" id="bfValidationMessageTrans"
                                                            name="bfValidationMessage" value="" class="inputbox" />
                                                    </div>
                                                </div>

                                                <div id="bfValidationScriptLibrary" style="display:none">
                                                    <hr />
                                                    <div class="bfPropertyWrap bfng-field">
                                                        <span
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_SCRIPTLIBRARY')); ?>">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPT') ?>
                                                            :
                                                        </span><br /> <select id="bfValidationScriptSelection"></select>
                                                        <div class="form-check mt-2"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_EXTENDED_MODE_DESC')); ?>">
                                                            <input class="form-check-input" type="checkbox" id="bfValidationScriptExtended">
                                                            <label class="form-check-label" for="bfValidationScriptExtended"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_EXTENDED_MODE'); ?></label>
                                                        </div>
                                                    </div>
                                                    <div id="bfValidationScriptSelectionDescription" class="bf-library-description"></div>
                                                </div>

                                                <div id="bfValidationScriptCustom" style="display:none">
                                                    <hr />
                                                    <div class="bfPropertyWrap bfng-field">
                                                        <div class="d-flex align-items-center">
                                                            <div class="btn btn-secondary"
                                                                title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VALIDATION_CODEFRAMEWORK')); ?>"
                                                                style="cursor: pointer;" onclick="createValidationCode()">
                                                                <?php echo Text::_('COM_BREEZINGFORMSNG_CREATE_CODE_FRAMEWORK') ?>
                                                            </div>
                                                            <?php echo $copyCodeButton('bfValidationCode'); ?>
                                                        </div>

                                                        <?php
                                                        echo \Vcmb\Component\BreezingformsNG\Administrator\Helper\QuickmodeHtml::renderCodeMirror('bfValidationCode');
                                                        ?>

                                                    </div>
                                                </div>
                                            </div>
                                        </fieldset>
                                    </div>
