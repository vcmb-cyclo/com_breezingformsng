<?php
/**
 * BreezingForms NG - A Joomla Forms Application
 * 
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2008-2020 by Markus Bopp
 * @copyright Copyright (C) 2024-2026 by XDA+GIL - EVH
 * @license     Released under the terms of the GNU General Public License
 * */
namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\HTML\Helpers\Bootstrap;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;

require_once JPATH_SITE . '/administrator/components/com_breezingformsng/libraries/crosstec/functions/helpers.php';

final class QuickmodeHtml
{
    /** @return array<mixed> */
    public static function decodeJsonArray(string $json): array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $vars */
    private static function renderSection(string $name, array $vars): void
    {
        extract($vars, EXTR_SKIP);

        require JPATH_ADMINISTRATOR . '/components/com_breezingformsng/layouts/quickmode/' . $name . '.php';
    }

    /** @param array<string, object[]> $elementScripts */
    private static function buildConfigScript(
        string $iconBase,
        string $languageCode,
        int $formId,
        string $formName,
        string $formTitle,
        string $formDesc,
        string $formEmailadr,
        int $formEmailntf,
        array $elementScripts,
        string $dataObjectString,
        bool $debugMode = false,
        ?\stdClass $optionsForm = null
    ): string {
        $labelKeys = [
            'COM_BREEZINGFORMSNG_CHOOSE_ONE',
            'COM_BREEZINGFORMSNG_ELEMENTS_CREAACTION',
            'COM_BREEZINGFORMSNG_ELEMENTS_CREAINIT',
            'COM_BREEZINGFORMSNG_ELEMENTS_CREAVALID',
            'COM_BREEZINGFORMSNG_ELEMENTS_EXISTAPP',
            'COM_BREEZINGFORMSNG_ELEMENTS_OLDBELOW',
            'COM_BREEZINGFORMSNG_ERROR_ENTER_LABEL',
            'COM_BREEZINGFORMSNG_ERROR_ENTER_NAME',
            'COM_BREEZINGFORMSNG_ERROR_ENTER_NAME_CHARACTERS',
            'COM_BREEZINGFORMSNG_ERROR_ENTER_TITLE',
            'COM_BREEZINGFORMSNG_ERROR_NAME_EXISTS',
            'COM_BREEZINGFORMSNG_QM_SAVE_PROGRESS',
            'COM_BREEZINGFORMSNG_QM_SAVE_FAILED',
            'COM_BREEZINGFORMSNG_QM_SAVE_RETRY',
            'JCANCEL',
            'COM_BREEZINGFORMSNG_ELEMENT_CONSENT',
            'COM_BREEZINGFORMSNG_ELEMENT_ROBOT',
            'COM_BREEZINGFORMSNG_CONSENT_DEFAULT_LABEL',
            'COM_BREEZINGFORMSNG_ELEMENT_SEPARATOR',
            'COM_BREEZINGFORMSNG_CONSENT_DEFAULT_ERROR',
            'COM_BREEZINGFORMSNG_QM_STRIPE_AMOUNT_FIELD_MISSING',
            'COM_BREEZINGFORMSNG_NEW_SECTION_ERROR',
            'COM_BREEZINGFORMSNG_NO_CHILDREN_ERROR',
            'COM_BREEZINGFORMSNG_PAGE',
            'COM_BREEZINGFORMSNG_QM_NEW_ITEM_NOT_IN_ELEMENT',
            'COM_BREEZINGFORMSNG_QM_NEW_ITEM_NOT_IN_FORM',
            'COM_BREEZINGFORMSNG_QM_NEW_ITEM_PAGE_ONLY_IN_FORM',
            'COM_BREEZINGFORMSNG_SETTINGS_UPDATED',
        ];

        $labels = [];

        foreach ($labelKeys as $key) {
            $labels[$key] = Text::_($key);
        }

        $user = Factory::getApplication()->getIdentity();

        $config = [
            'iconBase' => $iconBase,
            'siteRoot' => Uri::root(),
            'siteRootPath' => Uri::root(true),
            'lang' => $languageCode,
            'formId' => $formId,
            'debugMode' => $debugMode,
            'canEditCode' => $user !== null && AreaAccess::isAllowed($user, AreaAccess::CODE),
            'formIndicators' => $optionsForm === null ? [] : FormsAdvancedOptionsHtml::indicatorValues($optionsForm),
            'formName' => $formName,
            'formTitle' => $formTitle,
            'formDesc' => str_replace(["\n", "\r"], '', $formDesc),
            'formEmailadr' => $formEmailadr,
            'formEmailntf' => \in_array((int) $formEmailntf, [1, 2], true),
            'elementScripts' => $elementScripts,
            'labels' => $labels,
            'csrfToken' => Session::getFormToken(),
        ];

        // dataObject is a raw JSON document produced by the legacy exporter; legacy
        // asset paths inside it are rewritten to the current media locations.
        $dataObjectJson = str_replace(
            [
                '..\\/administrator\\/components\\/com_facileforms',
                '..\\/administrator\\/components\\/com_breezingforms\\/libraries\\/jquery\\/themes\\/quickmode\\/i\\/',
                '..\\/administrator\\/components\\/com_breezingformsng\\/libraries\\/jquery\\/themes\\/quickmode\\/i\\/',
                '..\\/administrator\\/components\\/com_breezingforms',
                '..\\/administrator\\/components\\/com_breezingformsng',
            ],
            [
                Uri::root(true) . '\\/administrator\\/components\\/com_breezingformsng',
                Uri::root() . 'media\\/com_breezingformsng\\/images\\/quickmode\\/',
                Uri::root() . 'media\\/com_breezingformsng\\/images\\/quickmode\\/',
                Uri::root(true) . '\\/administrator\\/components\\/com_breezingformsng',
                Uri::root(true) . '\\/administrator\\/components\\/com_breezingformsng',
            ],
            $dataObjectString
        );

        if (trim($dataObjectJson) === '') {
            $dataObjectJson = 'null';
        }

        return 'window.BFQMConfig = ' . json_encode($config)
            . '; window.BFQMConfig.dataObject = ' . $dataObjectJson . ';';
    }

    /**
     * @param array<string, mixed> $advancedOptions Backing data for the
     *     "Options" tab (fragment-3): form, editor, tabEntryCounts,
     *     initScripts, submittedScripts, pieceBefore, pieceAfter,
     *     pieceBeginSubmit, pieceEndSubmit. Empty when the form has not been
     *     saved yet (formId === 0) - the tab then shows a placeholder
     *     instead of the settings block.
     * @param array<string, object[]> $elementScripts
     * @param array<int, string> $themes
     * @param array<int, string> $themesbootstrap
     * @return mixed
     */
    public static function showApplication(
        int $formId,
        string $formName,
        string $formTitle,
        string $formDesc,
        int $formEmailntf,
        string $formEmailadr,
        int $published,
        int $debugMode,
        string $dataObjectString,
        array $elementScripts,
        array $themes,
        array $themesbootstrap,
        array $advancedOptions = []
    ) {
        $optionsForm = $advancedOptions['form'] ?? null;
        $optionsForm = $optionsForm instanceof \stdClass ? $optionsForm : null;
        $optionsEditor = $advancedOptions['editor'] ?? null;
        $optionsTabEntryCounts = $advancedOptions['tabEntryCounts'] ?? [];
        $optionsInitScripts = $advancedOptions['initScripts'] ?? [];
        $optionsSubmittedScripts = $advancedOptions['submittedScripts'] ?? [];
        $optionsPieceBefore = $advancedOptions['pieceBefore'] ?? [];
        $optionsPieceAfter = $advancedOptions['pieceAfter'] ?? [];
        $optionsPieceBeginSubmit = $advancedOptions['pieceBeginSubmit'] ?? [];
        $optionsPieceEndSubmit = $advancedOptions['pieceEndSubmit'] ?? [];
        $userValueOptions = $advancedOptions['userValueOptions'] ?? [];
        $copyCodeButton = static fn (string $editorId): string => FormsAdvancedOptionsHtml::copyCodeButton($editorId);
        $renderCodeMirror = static fn (string $name): string => self::renderCodeMirror($name);

        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $active_language_code = htmlentities(
            $app->getInput()->getString('active_language_code', ''),
            ENT_QUOTES,
            'UTF-8'
        );
        $document = $app->getDocument() ?? throw new \RuntimeException('The document is not available.');
        $wa = $document->getWebAssetManager();
        HTMLHelper::_('bootstrap.modal');
        $wa->useScript('keepalive');
        $iconBase = Uri::root() . 'media/com_breezingformsng/images/quickmode/';
        $decodedThemeObject = null;
        $decodedThemeObject = self::decodeJsonArray((string) $dataObjectString);
        $isAzureBootstrapTheme = isset($decodedThemeObject['properties'])
            && is_array($decodedThemeObject['properties'])
            && (($decodedThemeObject['properties']['themebootstrapThemeEngine'] ?? '') === 'bootstrap')
            && (($decodedThemeObject['properties']['themebootstrap'] ?? '') === 'Azure');
        $wa->useStyle('com_breezingformsng.quickmode-style');
        $wa->useStyle('com_breezingformsng.jstree3-style');
        $wa->useStyle('com_breezingformsng.admin-style');
        $wa->useStyle('com_breezingformsng.custom-style');
        $wa->useScript('com_breezingformsng.jquery-alias');
        $wa->useScript('com_breezingformsng.jstree3');
        $wa->useScript('bootstrap.tab');
        $wa->useScript('bootstrap.dropdown');
        $wa->useScript('com_breezingformsng.base64');
        $wa->useScript('com_breezingformsng.center');
        $wa->useScript('com_breezingformsng.scroll');
        $wa->useScript('com_breezingformsng.quickmode-elements');
        $wa->useScript('com_breezingformsng.quickmode-app');
        $wa->useScript('com_breezingformsng.quickmode-options-toggle');
        $wa->useScript('com_breezingformsng.jquery-restore');
        $wa->useScript('com_breezingformsng.quickmode-form-dirty');
        UnsavedChanges::useConfirmation($document);
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES');
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_COUNT');
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_ONE');

        $wa->addInlineScript(self::buildConfigScript(
            $iconBase,
            $active_language_code,
            (int) $formId,
            $formName,
            $formTitle,
            $formDesc,
            $formEmailadr,
            $formEmailntf,
            $elementScripts,
            $dataObjectString,
            $debugMode === 1,
            $optionsForm
        ));
        ?>

        <?php
        echo Bootstrap::renderModal(
            'bfPreviewModal',
            array(
                'url' => Uri::base() . 'index.php?tmpl=component&option=com_breezingformsng&task=quickmode.preview'
                    . '&form=' . $formId . '&' . Session::getFormToken() . '=1',
                'width' => '92vw',
                'height' => '80vh'
            )
        );

        echo Bootstrap::renderModal(
            'bfPreviewModal2',
            array(
                'url' => Uri::root() . "index.php?format=html&option=com_breezingformsng&ff_form=" . $formId . "&ff_page=1",
                'width' => '92vw',
                'height' => '80vh'
            )
        );
        ?>

        <div style="float:left; margin-right: 3px;">
            <?php
            /** @var \Joomla\CMS\Document\HtmlDocument $document */
            $saveGroup = $document->getToolbar()?->dropdownButton('save-group');
            $saveGroup?->configure(static function (Toolbar $childBar): void {
                $childBar->apply('save', 'JTOOLBAR_APPLY');
                $childBar->save('save_close');
            });
            ?>
            <?php
            if ($formId != 0) {
                if (FormVersioning::isEnabled()) {
                    ToolbarHelper::versions(FormVersioning::TYPE_ALIAS, $formId);
                }
                ToolbarHelper::custom('preview', 'publish.png', 'save_f2.png', Text::_('COM_BREEZINGFORMSNG_TOOLBAR_QUICKMODE_PREVIEW'), false);
                ToolbarHelper::custom('preview_site', 'publish.png', 'save_f2.png', Text::_('COM_BREEZINGFORMSNG_SITE_PREVIEW'), false);
            }
            ?>
            <?php ToolbarHelper::custom('close', 'cancel.png', 'cancel_f2.png', Text::_('COM_BREEZINGFORMSNG_TOOLBAR_QUICKMODE_CLOSE'), false); ?>
            <?php
            /** @var \Joomla\CMS\Document\HtmlDocument $document */
            HelpButton::add(
                $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.'),
                'editor'
            );
            ?>
            <form action="index.php" method="post" name="adminForm" id="adminForm">
                <input type="hidden" name="option" value="com_breezingformsng" />
                <input type="hidden" name="task" value="" />
                <input type="hidden" name="form" value="<?php echo $formId; ?>" />
                <input type="hidden" name="active_language_code" value="<?php echo $active_language_code; ?>" />
                <input type="hidden" name="sizeTplCode" value="0" />
            </form>
        </div>
        <?php
        $default = (string) ComponentHelper::getParams('com_languages')->get('site');
        $languages = array_keys(LanguageHelper::getInstalledLanguages(0));

        $showTranslations = $formId > 0
            && count($languages) > 1
            && $active_language_code != ''
            && $active_language_code != $default;
        $wa->addInlineScript(
            'jQuery(document).ready(function () { jQuery(".bfTrans").css("display", "'
            . ($showTranslations ? 'block' : 'none') . '"); });'
        );

        ?>
        <div style="display:none;visibility:hidden;" id="bfSaveQueue" class="bfng bfng-message bfng-message--info"></div>
        <div id="bfQuickModeWrapper" class="bfClearfix bfng bfng-split">

            <div id="bfQuickModeLeft" class="bfClearfix bfng-split__aside">

                <div class="bfng-tree-toolbar">
                    <form id="newStuffBar" onsubmit="return false;">
                        <button class="bfng-btn bfng-btn--primary" id="bfNewPageButton"
                            title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_NEW_PAGE_DESC'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <?php echo Text::_('COM_BREEZINGFORMSNG_NEW_PAGE'); ?>
                        </button>
                        <button class="bfng-btn bfng-btn--primary" id="bfNewSectionButton"
                            title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_NEW_SECTION_DESC'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <?php echo Text::_('COM_BREEZINGFORMSNG_NEW_SECTION'); ?>
                        </button>
                        <button class="bfng-btn bfng-btn--primary" id="bfNewElementButton"
                            title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_NEW_ELEMENT_DESC'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <?php echo Text::_('COM_BREEZINGFORMSNG_NEW_ELEMENT'); ?>
                        </button>
                        <button type="button" class="bfng-btn bfng-btn--icon" id="bfUndoButton" disabled
                            title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_UNDO'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span class="visually-hidden"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_UNDO'); ?></span>
                        </button>
                    </form>
                    <div class="dropdown bfng-tree-toolbar__settings">
                        <button type="button" class="bfng-btn bfng-btn--ghost bfng-btn--icon" data-bs-toggle="dropdown" aria-expanded="false"
                            title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TREE_SETTINGS'), ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="fa-solid fa-gear" aria-hidden="true"></i>
                            <span class="visually-hidden"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_TREE_SETTINGS'); ?></span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="triggerScrollable">
                                <label class="form-check-label" for="triggerScrollable"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_KEEP_PANEL_DOCKED'); ?></label>
                            </div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="scrollElementList">
                                <label class="form-check-label" for="scrollElementList"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_SCROLL_ELEMENT_LIST'); ?></label>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="treeShowNames">
                                <label class="form-check-label" for="treeShowNames"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_TREE_SHOW_NAMES'); ?></label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bfng-form-search mb-3"<?php echo $debugMode ? '' : ' hidden'; ?>>
                    <label for="bfFormSearch" class="form-label"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_SEARCH_FORM'); ?></label>
                    <input type="search" id="bfFormSearch" class="form-control" autocomplete="off"
                        placeholder="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_SEARCH_FORM_PLACEHOLDER'), ENT_QUOTES, 'UTF-8'); ?>">
                    <div id="bfFormSearchResults" class="list-group mt-2" aria-live="polite"></div>
                </div>
                <p id="bfTreeKeyboardHint" class="visually-hidden"><?php echo Text::_('COM_BREEZINGFORMSNG_QM_TREE_KEYBOARD_HINT'); ?></p>
                <div id="bfTreeLiveRegion" class="visually-hidden" role="status" aria-live="polite"></div>
                <div id="bfElementExplorer" class="bfng-tree"
                    aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_QM_TREE_LABEL'), ENT_QUOTES, 'UTF-8'); ?>"
                    aria-describedby="bfTreeKeyboardHint"></div>

            </div> <!-- ##### bfQuickModeLeft end ##### -->


            <div id="bfQuickModeRight" class="bfClearfix bfng-split__main">

                <?php if ($formId > 0) : ?>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <?php if (count($languages) > 1) : ?>
                    <nav class="d-flex flex-wrap align-items-center gap-1 bfng-seg"
                        aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_LANGUAGE'), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php
                    $languageUrl = 'index.php?option=com_breezingformsng&amp;format=html&amp;task=quickmode.display&amp;formName=translationtest&amp;form=' . (int) $formId . '&amp;active_language_code=';
                    $defaultActive = $active_language_code == $default || $active_language_code == '';
                    ?>
                    <a href="<?php echo $languageUrl; ?>"
                        class="bfLanguageButton bfng-seg__opt<?php echo $defaultActive ? ' bfLanguageButtonActive' : '' ?>"<?php echo $defaultActive ? ' aria-current="true"' : ''; ?>>
                        <?php echo htmlspecialchars((string) $default, ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                    <?php
                    foreach ($languages as $languageCode) {
                        if ($languageCode !== $default) {
                            $languageActive = $active_language_code === $languageCode;
                            ?>
                            <a href="<?php echo $languageUrl . rawurlencode($languageCode); ?>"
                                class="bfLanguageButton bfng-seg__opt<?php echo $languageActive ? ' bfLanguageButtonActive' : '' ?>"<?php echo $languageActive ? ' aria-current="true"' : ''; ?>>
                                <?php echo htmlspecialchars($languageCode, ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                            <?php
                        }
                    }
                    ?>
                    </nav>
                    <?php endif; ?>
                    <?php self::renderSection('form_state_actions', get_defined_vars()); ?>
                    <span id="bfUnsavedBadge" class="bfng-badge bfng-badge--unpublished" hidden>
                        <?php echo Text::_('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES'); ?>
                    </span>
                </div>
                <?php endif; ?>

                <form name="bfForm" onsubmit="return false">

                    <div id="menutab">
                        <ul class="nav nav-tabs bfng-tabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button type="button" class="nav-link active tab-items" id="fragment-1-tab"
                                    data-bs-toggle="tab" data-bs-target="#fragment-1" role="tab"
                                    aria-controls="fragment-1" aria-selected="true"
                                    onclick="JQuery('.bfFadingMessage').css('display', 'none')">
                                    <?php echo Text::_('COM_BREEZINGFORMSNG_PROPERTIES') ?>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button type="button" class="nav-link" id="fragment-4-tab"
                                    data-bs-toggle="tab" data-bs-target="#fragment-4" role="tab"
                                    aria-controls="fragment-4" aria-selected="false"
                                    onclick="JQuery('.bfFadingMessage').css('display', 'none')">
                                    <span id="bfValidationTabLabel"><?php echo Text::_('COM_BREEZINGFORMSNG_AVAILABILITY') ?></span>
                                    <span id="bfValidationBadge" class="bfng-tab-count" hidden>V</span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button type="button" class="nav-link tab-element" id="fragment-2-tab"
                                    data-bs-toggle="tab" data-bs-target="#fragment-2" role="tab"
                                    aria-controls="fragment-2" aria-selected="false"
                                    onclick="JQuery('.bfFadingMessage').css('display', 'none')">
                                    <?php echo Text::_('COM_BREEZINGFORMSNG_ADVANCED') ?>
                                    <span id="bfStorageBadge" class="bfng-tab-count" hidden>L</span>
                                </button>
                            </li>
                            <li class="nav-item d-none" role="presentation">
                                <button type="button" class="nav-link" id="fragment-5-tab"
                                    data-bs-toggle="tab" data-bs-target="#fragment-5" role="tab"
                                    aria-controls="fragment-5" aria-selected="false"
                                    onclick="JQuery('.bfFadingMessage').css('display', 'none')">
                                    <?php echo Text::_('COM_BREEZINGFORMSNG_FORMS_TAB_SCRIPTS') ?>
                                    <span id="bfScriptBadge" class="bfng-tab-count" hidden>S</span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button type="button" class="nav-link" id="fragment-3-tab"
                                    data-bs-toggle="tab" data-bs-target="#fragment-3" role="tab"
                                    aria-controls="fragment-3" aria-selected="false"
                                    onclick="JQuery('.bfFadingMessage').css('display', 'none')">
                                    <?php echo Text::_('COM_BREEZINGFORMSNG_OPTIONS') ?>
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content">

                            <div id="fragment-1" class="tab-pane fade show active" role="tabpanel" aria-labelledby="fragment-1-tab">
                                <div>
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <?php self::renderSection('properties_form', get_defined_vars()); ?>
                                    <?php self::renderSection('properties_page', get_defined_vars()); ?>
                                    <?php self::renderSection('properties_section', get_defined_vars()); ?>
                                    <?php self::renderSection('properties_element', get_defined_vars()); ?>
                                    <!-- ELEMENT PROPERTIES END -->
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <br />
                                    <br />

                                </div>
                            </div>

                            <div id="fragment-4" class="tab-pane fade" role="tabpanel" aria-labelledby="fragment-4-tab">
                                <div>
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <?php self::renderSection('validation_form', get_defined_vars()); ?>
                                    <?php self::renderSection('validation_element', get_defined_vars()); ?>
                                    <br />
                                    <br />
                                </div>
                            </div>

                            <div id="fragment-2" class="tab-pane fade" role="tabpanel" aria-labelledby="fragment-2-tab">
                                <div>
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <?php self::renderSection('advanced_form', get_defined_vars()); ?>
                                    <?php self::renderSection('advanced_element', get_defined_vars()); ?>
                                    <br />
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <br />
                                    <br />

                                </div>
                            </div>

                            <div id="fragment-5" class="tab-pane fade" role="tabpanel" aria-labelledby="fragment-5-tab">
                                <div>
                                    <div class="bfFadingMessage bfng-message bfng-message--info" style="display:none"></div>
                                    <?php self::renderSection('scripts_element', get_defined_vars()); ?>
                                    <br />
                                    <br />
                                </div>
                            </div>

                            <div id="fragment-3" class="tab-pane fade" role="tabpanel" aria-labelledby="fragment-3-tab">
                                <div>
                                    <?php if ($optionsForm === null): ?>
                                        <div class="row mb-3">
                                            <label class="col-sm-3 col-form-label" for="jf_version_note"><?php echo Text::_('JGLOBAL_FIELD_VERSION_NOTE_LABEL'); ?></label>
                                            <div class="col-sm-9"><input type="text" class="form-control" id="jf_version_note" maxlength="255" value="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_FORM_VERSION_NOTE_CREATION'), ENT_QUOTES, 'UTF-8'); ?>"></div>
                                        </div>
                                        <div class="alert alert-info">
                                            <?php echo Text::_('COM_BREEZINGFORMSNG_QM_OPTIONS_SAVE_FIRST'); ?>
                                        </div>
                                    <?php else: ?>
                                        <!--
                                            No <form> here on purpose: fragment-3 sits inside
                                            bfForm (a <tab-pane> must stay a direct child of
                                            .tab-content for Bootstrap's ".tab-content > .tab-pane"
                                            CSS to hide/show it - see quickmode-options-tab-plan.md),
                                            and nesting a second <form> inside bfForm is invalid
                                            HTML. The standard toolbar "Enregistrer" button posts
                                            their values as part of saving everything in one
                                            click - see quickmode-app.js's submitOptionsTab().
                                        -->
                                        <div id="bfOptionsFieldsWrap">
                                            <?php
                                            FormsAdvancedOptionsHtml::render([
                                                'f' => $optionsForm,
                                                'pkg' => (string) ($optionsForm->package ?? ''),
                                                'editor' => $optionsEditor,
                                                'tabId' => 'bfOptionsFormTabs',
                                                'tabEntryCounts' => $optionsTabEntryCounts,
                                                'initScripts' => $optionsInitScripts,
                                                'submittedScripts' => $optionsSubmittedScripts,
                                                'pieceBefore' => $optionsPieceBefore,
                                                'pieceAfter' => $optionsPieceAfter,
                                                'pieceBeginSubmit' => $optionsPieceBeginSubmit,
                                                'pieceEndSubmit' => $optionsPieceEndSubmit,
                                            ]);
                                            ?>
                                            <input type="hidden" name="id" value="<?php echo (int) $formId; ?>">
                                            <input type="hidden" name="task" value="forms.saveOptions">
                                            <?php echo Cast::string(HTMLHelper::_('form.token')); ?>
                                        </div>
                                    <?php endif; ?>
                                    <br />
                                </div>
                            </div>

                        </div>
                    </div>

                </form>

            </div> <!-- ##### bfQuickModeRight end ##### -->

        </div> <!-- ##### bfQuickModeWrapper end ##### -->

        <?php
    }

    /** @param string $editor */
    public static function getContent($editor): string
    {

        return 'Joomla.editors.instances[' . json_encode($editor) . '].getValue()';
    }

    /**
     * @param string $editor
     * @param mixed $content
     */
    public static function setContent($editor, $content): string
    {

        return 'Joomla.editors.instances[' . json_encode($editor) . '].setValue(' . json_encode($content) . ')';
    }

    public static function renderCodeMirror(string $name): string
    {

        $params = array('syntax' => 'javascript');
        $editor = Editor::getInstance('codemirror');

        // Element id is mandatory for CodeMirror v6.
        return $editor->display($name, '', '100%', '300', 40, 20, false, $name, null, null, $params);
    }

}
