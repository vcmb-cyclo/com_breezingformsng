<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var string $dataObjectString */
/** @var array<int, string> $themes */
/** @var array<int, string> $themesbootstrap */
use Joomla\CMS\Language\Text;
?>
                                    <div class="bfAdvanced" id="bfPageAdvanced" style="display:none">
                                    </div>
                                    <div class="bfAdvanced" id="bfFormAdvanced" style="display:none">
                                        <br />
                                        <!--
                                            The "Plus d'options" link that used to live here
                                            (navigating to forms.edit&advanced=1) was repatriated
                                            as the "Options" tab (fragment-3) in QuickmodeHtml -
                                            see docs/maintenance/quickmode-options-tab-plan.md.
                                        -->
                                        <fieldset>
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_FORM_THEMES'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_THEME_LIST_TIP')); ?>"
                                                    for="bfThemeChoice">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_LIST'); ?>
                                                </label>
                                                <?php /* One list for both engines: the group of the theme chooses the engine. */ ?>
                                                <select id="bfThemeChoice">
                                                    <optgroup label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ADVANCED_THEME_BOOTSTRAP_ENGINE'), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <option value="bootstrap:">Default</option>
                                                        <?php foreach ($themesbootstrap as $name) : ?>
                                                            <?php $name = htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'); ?>
                                                            <option value="bootstrap:<?php echo $name; ?>"><?php echo $name; ?></option>
                                                        <?php endforeach; ?>
                                                    </optgroup>
                                                    <optgroup label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_THEME_GROUP_CLASSIC'), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <?php foreach ($themes as $name) : ?>
                                                            <?php $name = htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8'); ?>
                                                            <option value="classic:<?php echo $name; ?>"><?php echo $name; ?></option>
                                                        <?php endforeach; ?>
                                                    </optgroup>
                                                </select>
                                            </div>
                                            <?php /* The fields the form is saved from, driven by the list above. */ ?>
                                            <div hidden>
                                                <input type="radio" name="bfThemeBootstrapThemeEngine" value=""
                                                    id="bfThemeBootstrapThemeBreezingForms" />
                                                <input type="radio" name="bfThemeBootstrapThemeEngine" value=""
                                                    id="bfThemeBootstrapThemeBootstrap" />
                                            </div>
                                            <div id="bfThemeBreezingFormsDiv" style="display:none;">
                                                <select id="bfTheme" hidden>
                                                    <?php
                                                    $tCount = count($themes);
                                                    for ($i = 0; $i < $tCount; $i++) {
                                                        echo '<option value="' . $themes[$i] . '">' . $themes[$i] . '</option>' . "\n";
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div id="bfThemeBootstrapDiv" style="display:none;">
                                                <legend>
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_SETTINGS'); ?>
                                                </legend>
                                                <br />
                                                <div class="bfPropertyWrap bfng-field" hidden>
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP')); ?>"
                                                        for="bfThemeBootstrap">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP'); ?>
                                                    </label>
                                                    <select id="bfThemeBootstrap">
                                                        <option value="">Default</option>
                                                        >
                                                        <?php
                                                        $tCount = count($themesbootstrap);
                                                        for ($i = 0; $i < $tCount; $i++) {
                                                            echo '<option value="' . $themesbootstrap[$i] . '">' . $themesbootstrap[$i] . '</option>' . "\n";
                                                        }
                                                        ?>
                                                    </select>
                                                </div>


                                                <?php /* Compact: the settings of one nature share a line. */ ?>
                                                <div class="bfng-theme-options" role="group" aria-labelledby="bfThemeGroupLayout">
                                                    <span class="bfng-theme-options__title" id="bfThemeGroupLayout">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_GROUP_LAYOUT'); ?>
                                                    </span>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_MODE_TIP')); ?>"
                                                            for="bfThemeBootstrapModeYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_MODE'); ?>
                                                        </label>

                                                        <input type="radio" name="bfThemeBootstrapMode" value=""
                                                            id="bfThemeBootstrapModeYes" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?>
                                                        <input checked="checked" type="radio" name="bfThemeBootstrapMode" value=""
                                                            id="bfThemeBootstrapModeNo" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_LABEL_TOP')); ?>"
                                                            for="bfThemeBootstrapLabelTopYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_LABELTOP'); ?>
                                                        </label>

                                                        <input type="radio" name="bfThemeBootstrapLabelTop" value=""
                                                            id="bfThemeBootstrapLabelTopYes" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?>
                                                        <input checked="checked" type="radio" name="bfThemeBootstrapLabelTop"
                                                            value="" id="bfThemeBootstrapLabelTopNo" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_PROGRESS')); ?>"
                                                            for="bfThemeBootstrapUseProgressYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_USE_PROGRESS'); ?>
                                                        </label>

                                                        <input type="radio" name="bfThemeBootstrapUseProgress" value=""
                                                            id="bfThemeBootstrapUseProgressYes" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?>
                                                        <input checked="checked" type="radio" name="bfThemeBootstrapUseProgress"
                                                            value="" id="bfThemeBootstrapUseProgressNo" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?>
                                                    </div>
                                                </div>
                                                <div class="bfng-theme-options" role="group" aria-labelledby="bfThemeGroupHighlight">
                                                    <span class="bfng-theme-options__title" id="bfThemeGroupHighlight">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_GROUP_HIGHLIGHT'); ?>
                                                    </span>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_HERO_UNIT')); ?>"
                                                            for="bfThemeBootstrapUseHeroUnitYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_USE_HERO_UNIT'); ?>
                                                        </label>

                                                        <input type="radio" name="bfThemeBootstrapUseHeroUnit" value=""
                                                            id="bfThemeBootstrapUseHeroUnitYes" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?>
                                                        <input checked="checked" type="radio" name="bfThemeBootstrapUseHeroUnit"
                                                            value="" id="bfThemeBootstrapUseHeroUnitNo" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_WELL')); ?>"
                                                            for="bfThemeBootstrapUseWellYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_USE_WELL'); ?>
                                                        </label>

                                                        <input type="radio" name="bfThemeBootstrapUseWell" value=""
                                                            id="bfThemeBootstrapUseWellYes" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?>
                                                        <input checked="checked" type="radio" name="bfThemeBootstrapUseWell"
                                                            value="" id="bfThemeBootstrapUseWellNo" />
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?>
                                                    </div>
                                                </div>

                                                <?php
                                                $dbObject = \Vcmb\Component\BreezingformsNG\Administrator\Helper\QuickmodeHtml::decodeJsonArray((string) $dataObjectString);
                                                if (isset($dbObject['properties']['themebootstrap'])) {
                                                    $themeboostrapfolder = $dbObject['properties']['themebootstrap'];
                                                    $folder = 'themes-bootstrap5';
                                                    $themesbootstrap_path = JPATH_SITE . '/media/breezingforms/' . $folder . '/' . $themeboostrapfolder . '/';
                                                    if (is_dir($themesbootstrap_path) && file_exists($themesbootstrap_path . 'vars.txt')) {
                                                        $varsfile = file_get_contents($themesbootstrap_path . 'vars.txt');
                                                        $varscontent = $varsfile !== false ? htmlentities($varsfile, ENT_QUOTES, 'UTF-8') : '';
                                                        if ($varscontent) {
                                                            echo '<br/>
                                                                <div class="bfPropertyWrap bfng-field">
                                                                <label class="bfPropertyLabel bfng-field__label" title="' . bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_PROGRESS')) . '" for="bfThemeBootstrapVars">' . Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_VARS') . '</label>
                                                                <textarea id="bfThemeBootstrapVars">' . $varscontent . '</textarea>
                                                                </div>
                                                                <input type="hidden" name="bfThemeBootstrapBefore" id="bfThemeBootstrapBefore" value=""/>';
                                                        }
                                                    }
                                                }
                                                ?>
                                            </div>
 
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

                                            <legend><?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_TITLE'); ?></legend>
                                            <p class="form-text"><?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_HINT'); ?></p>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="form-check-label" for="bfAntiSpamHoneypot">
                                                    <input class="form-check-input" type="checkbox" id="bfAntiSpamHoneypot">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_HONEYPOT'); ?>
                                                </label>
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-field--inline-control">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamMinFillSeconds">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MIN_SECONDS'); ?>
                                                </label>
                                                <input class="form-control w-auto" type="number" id="bfAntiSpamMinFillSeconds"
                                                    min="0" max="3600" step="1" value="0">
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-field--inline-control">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamMaxPerHour">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MAX_PER_HOUR'); ?>
                                                </label>
                                                <input class="form-control w-auto" type="number" id="bfAntiSpamMaxPerHour"
                                                    min="0" max="1000" step="1" value="0">
                                            </div>

                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_FORM_OTHER'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_HINT_JOOMLA')); ?>"
                                                    for="bfElementAdvancedJoomlaHint">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_JOOMLA_HINT'); ?>
                                                </label>
                                                <input type="checkbox" value="" id="bfElementAdvancedJoomlaHint" />
                                            </div>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ERROR_DISPLAY')); ?>"
                                                    for="bfElementAdvancedErrorDisplay">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_DISPLAY'); ?>
                                                </label>
                                                <select id="bfElementAdvancedErrorDisplay" class="form-select w-auto">
                                                    <option value="page"><?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_DISPLAY_PAGE'); ?></option>
                                                    <option value="fields"><?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_DISPLAY_FIELDS'); ?></option>
                                                    <option value="alert"><?php echo Text::_('COM_BREEZINGFORMSNG_ERROR_DISPLAY_ALERT'); ?></option>
                                                </select>
                                            </div>
                                            <div class="bfPropertyWrap bfng-field">
                                                <div id="bfFadingEffectToggle">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_FADE_IN')); ?>"
                                                        for="bfElementAdvancedFadeIn">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_FADE_IN'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementAdvancedFadeIn" />
                                                </div>
                                            </div>
                                            <div id="bfRollOverToggle">
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ROLLOVER')); ?>"
                                                        for="bfElementAdvancedRollover">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ROLLOVER'); ?>
                                                    </label>
                                                    <input type="checkbox" value="" id="bfElementAdvancedRollover" />
                                                </div>
                                                <div class="bfPropertyWrap bfng-field">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ROLLOVER_COLOR')); ?>"
                                                        for="bfElementAdvancedRolloverColor">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ROLLOVER_COLOR'); ?>
                                                    </label>
                                                    <input type="text" value="" id="bfElementAdvancedRolloverColor" />
                                                </div>

                                            </div>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_VISIBILITY_RULES')); ?>"
                                                    for="bfElementAdvancedToggleFields">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_FORM_TOGGLEFIELDS'); ?>
                                                </label>
                                                <textarea id="bfElementAdvancedToggleFields"></textarea>
                                            </div>
                                        </fieldset>
                                    </div>
