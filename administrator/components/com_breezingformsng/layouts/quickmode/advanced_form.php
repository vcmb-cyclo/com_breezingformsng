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
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;
?>
                                    <div class="bfAdvanced" id="bfPageAdvanced" style="display:none">
                                    </div>
                                    <div class="bfAdvanced" id="bfFormAdvanced" style="display:none">
                                        <!--
                                            The "Plus d'options" link that used to live here
                                            (to the former options screen) was replaced
                                            by the option tabs (fragment-3) in QuickmodeHtml -
                                            see docs/maintenance/quickmode-options-tab-plan.md.
                                        -->
                                        <fieldset>
                                            <section class="bfng-adv-card" aria-labelledby="bfAdvCardThemes">
                                            <h3 class="bfng-adv-card__title" id="bfAdvCardThemes">
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_FORM_THEMES'); ?>
                                            </h3>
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
                                            </section>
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
                                            <div id="bfThemeBootstrapDiv" class="bfng-adv-card" style="display:none;">
                                                <h3 class="bfng-adv-card__title">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_SETTINGS'); ?>
                                                </h3>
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

                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="bfThemeBootstrapMode" value=""
                                                            id="bfThemeBootstrapModeYes" />
                                                            <label class="form-check-label" for="bfThemeBootstrapModeYes"><?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?></label>
                                                        </span>
                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" checked="checked" type="radio" name="bfThemeBootstrapMode" value=""
                                                            id="bfThemeBootstrapModeNo" />
                                                            <label class="form-check-label" for="bfThemeBootstrapModeNo"><?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?></label>
                                                        </span>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_LABEL_TOP')); ?>"
                                                            for="bfThemeBootstrapLabelTopYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_LABELTOP'); ?>
                                                        </label>

                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="bfThemeBootstrapLabelTop" value=""
                                                            id="bfThemeBootstrapLabelTopYes" />
                                                            <label class="form-check-label" for="bfThemeBootstrapLabelTopYes"><?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?></label>
                                                        </span>
                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" checked="checked" type="radio" name="bfThemeBootstrapLabelTop"
                                                            value="" id="bfThemeBootstrapLabelTopNo" />
                                                            <label class="form-check-label" for="bfThemeBootstrapLabelTopNo"><?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?></label>
                                                        </span>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_PROGRESS')); ?>"
                                                            for="bfThemeBootstrapUseProgressYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_USE_PROGRESS'); ?>
                                                        </label>

                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="bfThemeBootstrapUseProgress" value=""
                                                            id="bfThemeBootstrapUseProgressYes" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseProgressYes"><?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?></label>
                                                        </span>
                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" checked="checked" type="radio" name="bfThemeBootstrapUseProgress"
                                                            value="" id="bfThemeBootstrapUseProgressNo" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseProgressNo"><?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?></label>
                                                        </span>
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

                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="bfThemeBootstrapUseHeroUnit" value=""
                                                            id="bfThemeBootstrapUseHeroUnitYes" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseHeroUnitYes"><?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?></label>
                                                        </span>
                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" checked="checked" type="radio" name="bfThemeBootstrapUseHeroUnit"
                                                            value="" id="bfThemeBootstrapUseHeroUnitNo" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseHeroUnitNo"><?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?></label>
                                                        </span>
                                                    </div>
                                                    <div class="bfPropertyWrap bfng-theme-option">
                                                        <label class="bfPropertyLabel bfng-theme-option__label"
                                                            title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_THEME_BOOTSTRAP_WELL')); ?>"
                                                            for="bfThemeBootstrapUseWellYes">
                                                            <?php echo Text::_('COM_BREEZINGFORMSNG_THEME_BOOTSTRAP_USE_WELL'); ?>
                                                        </label>

                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" type="radio" name="bfThemeBootstrapUseWell" value=""
                                                            id="bfThemeBootstrapUseWellYes" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseWellYes"><?php echo Text::_('COM_BREEZINGFORMSNG_YES'); ?></label>
                                                        </span>
                                                        <span class="form-check form-check-inline">
                                                            <input class="form-check-input" checked="checked" type="radio" name="bfThemeBootstrapUseWell"
                                                            value="" id="bfThemeBootstrapUseWellNo" />
                                                            <label class="form-check-label" for="bfThemeBootstrapUseWellNo"><?php echo Text::_('COM_BREEZINGFORMSNG_NO'); ?></label>
                                                        </span>
                                                    </div>
                                                </div>

                                                <?php
                                                $dbObject = \Vcmb\Component\BreezingformsNG\Administrator\Helper\QuickmodeHtml::decodeJsonArray((string) $dataObjectString);
                                                if (is_array($dbObject['properties'] ?? null) && isset($dbObject['properties']['themebootstrap'])) {
                                                    $themeboostrapfolder = $dbObject['properties']['themebootstrap'];
                                                    $folder = 'themes-bootstrap5';
                                                    $themesbootstrap_path = JPATH_SITE . '/media/com_breezingformsng/' . Cast::string($folder) . '/' . Cast::string($themeboostrapfolder) . '/';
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
 
                                            <section class="bfng-adv-card" aria-labelledby="bfAdvCardAntispam">
                                            <h3 class="bfng-adv-card__title" id="bfAdvCardAntispam"><?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_TITLE'); ?></h3>
                                            <div class="bfPropertyWrap bfng-field bfng-field--switch form-switch"
                                                title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_HINT')); ?>">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamHoneypot">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_HONEYPOT'); ?>
                                                </label>
                                                <input class="form-check-input" type="checkbox" role="switch" id="bfAntiSpamHoneypot"
                                                    aria-description="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_HINT')); ?>">
                                            </div>
                                            <div class="bfPropertyWrap bfng-field"
                                                title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_REPLY_DESC')); ?>">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamReply">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_REPLY'); ?>
                                                </label>
                                                <input class="form-control w-100" type="text" id="bfAntiSpamReply" maxlength="200"
                                                    aria-description="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_REPLY_DESC')); ?>"
                                                    placeholder="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_REPLY_HINT')); ?>">
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-field--inline-control"
                                                title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MIN_SECONDS_DESC')); ?>">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamMinFillSeconds">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MIN_SECONDS'); ?>
                                                </label>
                                                <input class="form-control w-auto" type="number" id="bfAntiSpamMinFillSeconds"
                                                    aria-description="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MIN_SECONDS_DESC')); ?>"
                                                    min="0" max="3600" step="1" value="0">
                                            </div>
                                            <div class="bfPropertyWrap bfng-field bfng-field--inline-control"
                                                title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MAX_PER_HOUR_DESC')); ?>">
                                                <label class="bfPropertyLabel bfng-field__label" for="bfAntiSpamMaxPerHour">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MAX_PER_HOUR'); ?>
                                                </label>
                                                <input class="form-control w-auto" type="number" id="bfAntiSpamMaxPerHour"
                                                    aria-description="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_ANTISPAM_MAX_PER_HOUR_DESC')); ?>"
                                                    min="0" max="1000" step="1" value="0">
                                            </div>
                                            </section>

                                            <section class="bfng-adv-card" aria-labelledby="bfAdvCardOther">
                                            <h3 class="bfng-adv-card__title" id="bfAdvCardOther">
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED_FORM_OTHER'); ?>
                                            </h3>
                                            <div class="bfPropertyWrap bfng-field bfng-field--switch form-switch">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_HINT_JOOMLA')); ?>"
                                                    for="bfElementAdvancedJoomlaHint">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_JOOMLA_HINT'); ?>
                                                </label>
                                                <input class="form-check-input" type="checkbox" role="switch" value="" id="bfElementAdvancedJoomlaHint" />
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
                                            <div id="bfFadingEffectToggle" class="bfPropertyWrap bfng-field bfng-field--switch form-switch">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_FADE_IN')); ?>"
                                                    for="bfElementAdvancedFadeIn">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_FADE_IN'); ?>
                                                </label>
                                                <input class="form-check-input" type="checkbox" role="switch" value="" id="bfElementAdvancedFadeIn" />
                                            </div>
                                            <div id="bfRollOverToggle">
                                                <div class="bfPropertyWrap bfng-field bfng-field--switch form-switch">
                                                    <label class="bfPropertyLabel bfng-field__label"
                                                        title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_ROLLOVER')); ?>"
                                                        for="bfElementAdvancedRollover">
                                                        <?php echo Text::_('COM_BREEZINGFORMSNG_ROLLOVER'); ?>
                                                    </label>
                                                    <input class="form-check-input" type="checkbox" role="switch" value="" id="bfElementAdvancedRollover" />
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
                                            </section>
                                        </fieldset>
                                    </div>
