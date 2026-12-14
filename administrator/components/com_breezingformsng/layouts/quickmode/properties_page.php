<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

/** @var string $active_language_code */
use Joomla\CMS\HTML\Helpers\Bootstrap;
use Joomla\CMS\Language\Text;
?>
                                    <div class="bfProperties" id="bfPageProperties" style="display:none">
                                        <fieldset>
                                            <legend>
                                                <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_PROPERTIES'); ?>
                                            </legend>
                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_PAGE_TITLE')); ?>"
                                                    for="bfPageTitle">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_TITLE'); ?>
                                                </label>
                                                <input type="text" value="" id="bfPageTitle" />
                                            </div>

                                            <div class="bfPropertyWrap bfTrans bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_PAGE_TITLE')); ?>"
                                                    for="bfPageTitleTrans">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_TITLE'); ?>
                                                    <br /><em>(<?php echo $active_language_code; ?>)</em>
                                                </label>
                                                <input type="text" value="" id="bfPageTitleTrans" />
                                            </div>

                                            <div class="bfPropertyWrap bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_PAGE_NAME')); ?>"
                                                    for="bfPageName">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_NAME'); ?>
                                                </label>
                                                <input type="text" value="" id="bfPageName" />
                                            </div>

                                            <div class="bfPropertyWrap bfng-field bfng-rich-preview-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAGE_INTRO')); ?>"
                                                    for="bfPageIntro">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_INTRO'); ?>
                                                </label>

                                                <?php
                                                echo Bootstrap::renderModal(
                                                    'bfPropertiesIntroModal',
                                                    array(
                                                        'url' => "index.php?option=com_breezingformsng&tmpl=component&task=quickmode.editor",
                                                        'modalCss' => 'modal-lg bfng-html-modal',
                                                        'width' => '100%',
                                                        'height' => '500px'
                                                    )
                                                );
                                                ?>

                                                <a data-bf-html-property="pageIntro" href="#bfPropertiesIntroModal" class="btn btn-sm btn-outline-primary bfng-page-edit" data-bs-toggle="modal">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_EDIT_INTRO'); ?>
                                                </a>
                                                <div id="bfPageIntroPreviewFrame" class="bfng-page-intro-preview-frame" hidden>
                                                    <iframe id="bfPageIntroPreview" class="bfng-page-intro-preview" sandbox=""
                                                        title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_PAGE_INTRO'), ENT_QUOTES, 'UTF-8'); ?>"></iframe>
                                                </div>

                                            </div>

                                            <div class="bfPropertyWrap bfTrans bfng-field">
                                                <label class="bfPropertyLabel bfng-field__label"
                                                    title="<?php echo bf_tooltipText(Text::_('COM_BREEZINGFORMSNG_QM_PAGE_INTRO')); ?>"
                                                    for="bfPageIntroTrans">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PAGE_INTRO'); ?>
                                                    <br /><em>(
                                                        <?php echo $active_language_code ?>)
                                                    </em>
                                                </label>


                                                <?php
                                                echo Bootstrap::renderModal(
                                                    'bfPropertiesIntroModal2',
                                                    array(
                                                        'url' => "index.php?option=com_breezingformsng&tmpl=component&task=quickmode.editor&active_language_code=" . $active_language_code,
                                                        'modalCss' => 'modal-lg bfng-html-modal',
                                                        'width' => '100%',
                                                        'height' => '500px'
                                                    )
                                                );
                                                ?>

                                                <a data-bf-html-property="pageIntro_translation<?php echo $active_language_code; ?>" href="#bfPropertiesIntroModal2" class="btn btn-sm btn-outline-primary bfng-page-edit" data-bs-toggle="modal">
                                                    <?php echo Text::_('COM_BREEZINGFORMSNG_EDIT_INTRO'); ?>
                                                </a>

                                            </div>
                                        </fieldset>
                                    </div>
                                    <!-- PAGE PROPERTIES END -->

                                    <!-- SECTION PROPERTIES BEGIN -->
