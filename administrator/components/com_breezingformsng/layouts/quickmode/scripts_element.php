<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var callable(string): string $copyCodeButton */
use Joomla\CMS\Language\Text;
?>
                                    <div class="bfScripts" id="bfElementScriptsPanel">
                                        <fieldset id="bfInitScript" style="display:none">
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_ELEMENT_INITSCRIPT'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <span
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_INITSCRIPT')); ?>">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_TYPE') ?>
                                                    :
                                                </span>
                                                <input
                                                    onclick="JQuery('#bfInitScriptFlags').css('display', 'none');
                                                                                            JQuery('#bfInitScriptLibrary').css('display', 'none');
                                                                                            JQuery('#bfInitScriptCustom').css('display', 'none');"
                                                    type="radio" name="initType" id="bfInitTypeNone" class="bfInitType"
                                                    value="0" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_NONE') ?>
                                                <input
                                                    onclick="JQuery('#bfInitScriptFlags').css('display', '');JQuery('#bfInitScriptLibrary').css('display', '');
                                                                                            JQuery('#bfInitScriptCustom').css('display', 'none');"
                                                    type="radio" name="initType" id="bfInitTypeLibrary" class="bfInitType"
                                                    value="1" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_LIBRARY') ?>
                                                <input
                                                    onclick="JQuery('#bfInitScriptFlags').css('display', '');
                                                                                            JQuery('#bfInitScriptLibrary').css('display', 'none');JQuery('#bfInitScriptCustom').css('display', '');"
                                                    type="radio" name="initType" id="bfInitTypeCustom" class="bfInitType"
                                                    value="2" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_CUSTOM') ?>
                                            </div>
                                            <div id="bfInitScriptFlags" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <input type="checkbox" id="bfInitFormEntry" class="bfInitFormEntry"
                                                        name="bfInitFormEntry" value="1" /><label for="bfInitFormEntry"
                                                        class="bfInitFormEntryLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_FORMENTRY'); ?>
                                                    </label>
                                                    <input type="checkbox" id="bfInitPageEntry" class="bfInitPageEntry"
                                                        name="bfInitPageEntry" value="1" /><label for="bfInitPageEntry"
                                                        class="bfInitFormEntryLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_PAGEENTRY'); ?>
                                                    </label>
                                                </div>
                                            </div>

                                            <div id="bfInitScriptLibrary" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPT') ?>:<br /> <select
                                                        id="bfInitScriptSelection"></select>
                                                </div>
                                                <br />
                                                <div id="bfInitSelectionDescription" style="white-space: pre-line;"></div>
                                            </div>

                                            <div id="bfInitScriptCustom" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <div class="d-flex align-items-center">
                                                        <div class="btn btn-secondary"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_INITSCRIPT_CODEFRAMEWORK')); ?>"
                                                            style="cursor: pointer;" onclick="createInitCode()">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_CREATE_CODE_FRAMEWORK') ?>
                                                        </div>
                                                        <?php echo $copyCodeButton('bfInitCode'); ?>
                                                    </div>

                                                    <?php
                                                    echo \Vcmb\Component\BreezingformsNG\Administrator\Helper\QuickmodeHtml::renderCodeMirror('bfInitCode');
                                                    ?>
                                                </div>
                                            </div>
                                        </fieldset>

                                        <fieldset id="bfActionScript" style="display:none">
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_ELEMENT_ACTIONSCRIPT'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <span
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ACTIONSCRIPT')); ?>">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_TYPE') ?>
                                                    :
                                                </span>
                                                <input
                                                    onclick="JQuery('#bfActionScriptFlags').css('display', 'none');
                                                                                            JQuery('#bfActionScriptLibrary').css('display', 'none');
                                                                                            JQuery('#bfActionScriptCustom').css('display', 'none');"
                                                    type="radio" name="actionType" name="actionType" id="bfActionTypeNone"
                                                    class="bfActionType" value="0" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_NONE') ?>
                                                <input
                                                    onclick="JQuery('#bfActionScriptFlags').css('display', '');
                                                                                            JQuery('#bfActionScriptLibrary').css('display', '');
                                                                                            JQuery('#bfActionScriptCustom').css('display', 'none');"
                                                    type="radio" name="actionType" id="bfActionTypeLibrary" class="bfActionType"
                                                    value="1" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_LIBRARY') ?>
                                                <input
                                                    onclick="JQuery('#bfActionScriptFlags').css('display', '');
                                                                                            JQuery('#bfActionScriptLibrary').css('display', 'none');
                                                                                            JQuery('#bfActionScriptCustom').css('display', '');"
                                                    type="radio" name="actionType" id="bfActionTypeCustom" class="bfActionType"
                                                    value="2" />
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_CUSTOM') ?>
                                            </div>
                                            <div id="bfActionScriptFlags" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ACTIONS') ?>:
                                                    <input style="display:none" type="checkbox" class="bfAction"
                                                        id="bfActionClick" name="bfActionClick" value="1" /><label
                                                        style="display:none" class="bfActionLabel" id="bfActionClickLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_CLICK'); ?>
                                                    </label>
                                                    <input style="display:none" type="checkbox" class="bfAction"
                                                        id="bfActionBlur" name="bfActionBlur" value="1" /><label
                                                        style="display:none" class="bfActionLabel" id="bfActionBlurLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_BLUR'); ?>
                                                    </label>
                                                    <input style="display:none" type="checkbox" class="bfAction"
                                                        id="bfActionChange" name="bfActionChange" value="1" /><label
                                                        style="display:none" class="bfActionLabel" id="bfActionChangeLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_CHANGE'); ?>
                                                    </label>
                                                    <input style="display:none" type="checkbox" class="bfAction"
                                                        id="bfActionFocus" name="bfActionFocus" value="1" /><label
                                                        style="display:none" class="bfActionLabel" id="bfActionFocusLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_FOCUS'); ?>
                                                    </label>
                                                    <input style="display:none" type="checkbox" class="bfAction"
                                                        id="bfActionSelect" name="bfActionSelect" value="1" /><label
                                                        style="display:none" class="bfActionLabel" id="bfActionSelectLabel">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ELEMENTS_SELECTION'); ?>
                                                    </label>
                                                </div>
                                            </div>

                                            <div id="bfActionScriptLibrary" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_SCRIPT') ?>:<br /><select
                                                        id="bfActionsScriptSelection"></select>
                                                </div>
                                                <br />
                                                <div id="bfActionsScriptSelectionDescription" style="white-space: pre-line;"></div>
                                            </div>

                                            <div id="bfActionScriptCustom" style="display:none">
                                                <hr />
                                                <div class="bfPropertyWrap bfng-field">
                                                    <div class="d-flex align-items-center">
                                                        <div class="btn btn-secondary"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ACTIONSCRIPT_CODEFRAMEWORK')); ?>"
                                                            style="cursor: pointer;" onclick="createActionCode()">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_CREATE_CODE_FRAMEWORK') ?>
                                                        </div>
                                                        <?php echo $copyCodeButton('bfActionCode'); ?>
                                                    </div>
                                                    <?php
                                                    echo \Vcmb\Component\BreezingformsNG\Administrator\Helper\QuickmodeHtml::renderCodeMirror('bfActionCode');
                                                    ?>
                                                </div>
                                            </div>

                                        </fieldset>
                                    </div>
