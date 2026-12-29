<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Quickmode;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Editor\Editor;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AuditUserNames;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\BreadcrumbHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\FormsAdvancedOptionsHtml;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormOptionsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\FormsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\QuickmodeModel;

class HtmlView extends BaseHtmlView
{
    public string $formTitle  = '';
    public int $version = 0;
    public string $formName   = '';
    public string $formDesc   = '';
    public int    $formId     = 0;
    public int    $emailntf   = 1;
    public int    $published  = 1;
    public int    $debugMode  = 0;
    public ?string $auditCreated = null;
    public ?string $auditModified = null;
    public string $auditCreatedBy = '';
    public string $auditModifiedBy = '';
    public \DateTimeZone $timezone;
    public string $emailadr   = '';
    public string $templateCode = '';
    /** @var array<string, list<object>> */
    public array  $elementScripts = [];
    /** @var list<string> */
    public array  $themes         = [];
    /** @var list<string> */
    public array  $themesBootstrap  = [];
    /** @var list<array{key: string, labelKey?: string, label?: string, groupKey: string, labelArgument?: string}> */
    public array $userValueOptions = [];

    /**
     * Backing data for the form options tabs (fragment-3). Null when the form
     * has not been saved yet (formId === 0): there is no #__facileforms_forms
     * row to read or write until the first save creates one.
     */
    public ?\stdClass $advancedOptionsForm = null;
    public ?Editor $advancedOptionsEditor = null;
    /** @var array<string, int> */
    public array $advancedOptionsTabEntryCounts = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsInitScripts = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsSubmittedScripts = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsPieceBefore = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsPieceAfter = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsPieceBeginSubmit = [];
    /** @var list<\stdClass> */
    public array $advancedOptionsPieceEndSubmit = [];

    #[\Override]
    public function display($tpl = null): void
    {
        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $app->getInput()->set('hidemainmenu', 1);
        $input  = $app->getInput();
        $layout = $input->getCmd('layout', '');

        if ($layout === 'editor') {
            parent::display($tpl);
            return;
        }

        // Any controller can display a view: the screen checks the right itself,
        // the one of the quickmode.display task, before the form and its code are read.
        $action = $input->getInt('form', 0) > 0 ? 'core.edit' : 'core.create';

        if (!$this->getCurrentUser()->authorise($action, 'com_breezingformsng')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $model  = $this->getQuickmodeModel();
        $formId = $input->getInt('form', 0);

        $options = $formId > 0 ? $this->getFormModel()->getForm($formId) : null;

        // Direct view URLs must not initialise an empty editor for a legacy form either.
        if ($options !== null && trim((string) $options->template_code_processed) !== 'QuickMode') {
            throw new NotAllowed(Text::_('COM_BREEZINGFORMSNG_QUICKMODE_ONLY'), 403);
        }

        if ($options === null) {
            $this->formName  = 'QuickForm' . mt_rand(0, mt_getrandmax());
            $this->formTitle = $this->formName;
            $this->emailntf  = 1;
            $this->emailadr  = '';
            $this->formDesc  = '';
            $this->published = 1;
            $this->debugMode = 0;
        } else {
            $this->formName  = (string) $options->name;
            $this->formTitle = (string) $options->title;
            $this->emailntf  = (int) $options->emailntf;
            $this->emailadr  = (string) $options->emailadr;
            $this->formDesc  = (string) $options->description;
            $this->published = (int) $options->published;
            $this->debugMode = (int) $options->debug_mode;
            $this->version   = (int) $options->version;
            $this->auditCreated = $options->created !== null ? (string) $options->created : null;
            $this->auditModified = $options->modified !== null ? (string) $options->modified : null;
            $createdBy = (string) $options->created_by;
            $modifiedBy = (string) $options->modified_by;
            $names = AuditUserNames::resolve(Factory::getContainer()->get(DatabaseInterface::class), [$createdBy, $modifiedBy], true);
            $this->auditCreatedBy = $names[$createdBy] ?? $createdBy;
            $this->auditModifiedBy = $names[$modifiedBy] ?? $modifiedBy;
        }

        $this->formId          = $formId;
        $this->templateCode    = (string) base64_decode($options->template_code ?? '');
        $this->elementScripts  = $model->getElementScripts();
        $this->themes          = $model->getThemes();
        $this->themesBootstrap = $model->getThemesBootstrap();
        $this->userValueOptions = AreaAccess::isAllowed($this->getCurrentUser(), AreaAccess::CODE)
            ? $model->getUserValueOptions()
            : [];

        if ($formId > 0) {
            $listModel = $this->getFormsModel();
            $this->advancedOptionsForm = $options;

            if ($this->advancedOptionsForm !== null) {
                $this->advancedOptionsEditor           = Editor::getInstance('codemirror');
                $this->advancedOptionsTabEntryCounts    = FormsAdvancedOptionsHtml::countEntries($this->advancedOptionsForm);
                $this->advancedOptionsInitScripts       = $listModel->getScripts('Form Init');
                $this->advancedOptionsSubmittedScripts  = $listModel->getScripts('Form Submitted');
                $this->advancedOptionsPieceBefore       = $listModel->getPieces('Before Form');
                $this->advancedOptionsPieceAfter        = $listModel->getPieces('After Form');
                $this->advancedOptionsPieceBeginSubmit  = $listModel->getPieces('Begin Submit');
                $this->advancedOptionsPieceEndSubmit    = $listModel->getPieces('End Submit');

                if (FormsAdvancedOptionsHtml::missingPieces($this->advancedOptionsForm, [
                    1 => $this->advancedOptionsPieceBefore,
                    2 => $this->advancedOptionsPieceAfter,
                    3 => $this->advancedOptionsPieceBeginSubmit,
                    4 => $this->advancedOptionsPieceEndSubmit,
                ]) !== []) {
                    Factory::getApplication()->enqueueMessage(Text::_('COM_BREEZINGFORMSNG_FORMS_PIECE_MISSING_MESSAGE'), 'error');
                }
            }
        }

        // Toolbar
        $pageTitle = BreadcrumbHelper::render([
            ['label' => Text::_('COM_BREEZINGFORMSNG'), 'url' => 'index.php?option=com_breezingformsng'],
            ['label' => Text::_('COM_BREEZINGFORMSNG_MANAGEFORMS'), 'url' => 'index.php?option=com_breezingformsng&view=forms'],
            ['label' => ($this->formTitle !== '' ? $this->formTitle : Text::_('COM_BREEZINGFORMSNG_INSTALLER_UNKNOWN'))
                . ($this->version > 0 ? ' ' . Text::sprintf('COM_BREEZINGFORMSNG_FORM_VERSION_LABEL', $this->version) : '')],
        ]);

        $doc = $this->getDocument();
        $doc->setTitle(strip_tags($pageTitle));
        $doc->getWebAssetManager()->addInlineStyle(
            '.icon-logo_left{
                background-image:url(' . Uri::root(true) . '/media/com_breezingformsng/images/logo_left.png);
                background-size:contain;background-repeat:no-repeat;background-position:center;
                display:inline-block;width:48px;height:48px;vertical-align:middle;
            }'
        );
        $wa = $doc->getWebAssetManager();
        $wa->useStyle('com_breezingformsng.tokens');
        $wa->useStyle('com_breezingformsng.bfng-admin');
        $wa->useScript('com_breezingformsng.form-mail-template');
        $wa->useScript('com_breezingformsng.code-copy');
        $wa->usePreset('choicesjs')->useScript('com_breezingformsng.library-select');
        Text::script('COM_BREEZINGFORMSNG_LIBRARY_SEARCH');
        Text::script('COM_BREEZINGFORMSNG_QM_EMPTY_CUSTOM_VALIDATION');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_MARK_VALIDATION');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_MARK_SCRIPT');
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES');
        Text::script('COM_BREEZINGFORMSNG_QM_CONTAINS_UNSAVED_CHANGES');
        foreach (['VALIDATION_ACTIVE', 'SCRIPT_ACTIVE', 'CUSTOM_INACTIVE', 'STORAGE_ACTIVE', 'STORAGE_INACTIVE', 'LIBRARY_ACTIVE', 'CUSTOM_ACTIVE', 'LIBRARY_PIECE_ACTIVE', 'CUSTOM_PIECE_ACTIVE', 'INIT_SCRIPT', 'ACTION_SCRIPT', 'SUBMITTED_SCRIPT'] as $indicator) {
            Text::script('COM_BREEZINGFORMSNG_QM_INDICATOR_' . $indicator);
        }
        foreach (['SCRIPT_INIT', 'SCRIPT_SUBMITTED', 'PIECE_BEFORE', 'PIECE_AFTER', 'PIECE_BEGIN_SUBMIT', 'PIECE_END_SUBMIT'] as $slot) {
            Text::script('COM_BREEZINGFORMSNG_FORMS_' . $slot);
        }
        Text::script('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION_REQUIRED');
        Text::script('COM_BREEZINGFORMSNG_LIBRARY');
        Text::script('COM_BREEZINGFORMSNG_CUSTOM');
        Text::script('COM_BREEZINGFORMSNG_AVAILABILITY');
        Text::script('COM_BREEZINGFORMSNG_ELEMENT_VALIDATION');
        Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
        $wa->useStyle('com_breezingformsng.quickmode-style');
        $wa->useStyle('com_breezingformsng.jstree3-style');
        $wa->useStyle('com_breezingformsng.admin-style');
        $wa->useStyle('com_breezingformsng.custom-style');
        $wa->useScript('bootstrap.popover');
        $wa->registerAndUseStyle(
            'com_breezingformsng.field-help',
            'media/com_breezingformsng/css/bfng-help.css',
            ['version' => 'auto']
        );
        $wa->registerAndUseScript(
            'com_breezingformsng.field-help',
            'media/com_breezingformsng/js/bfng-help.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['core']
        );
        Text::script('COM_BREEZINGFORMSNG_FIELD_HELP');
        $wa->useScript('com_breezingformsng.jquery-alias');
        $wa->useScript('com_breezingformsng.jstree3');
        $wa->useScript('bootstrap.tab');
        HTMLHelper::_('bootstrap.collapse');
        $this->timezone = $this->getCurrentUser()->getTimezone();
        $wa->useScript('com_breezingformsng.base64');
        $wa->useScript('com_breezingformsng.center');
        $wa->useScript('com_breezingformsng.scroll');
        $wa->useScript('com_breezingformsng.quickmode-elements');
        $wa->useScript('com_breezingformsng.quickmode-app');
        $wa->useScript('com_breezingformsng.quickmode-yesno-switch');
        $wa->useScript('com_breezingformsng.custom-js');
        $wa->registerAndUseScript(
            'com_breezingformsng.quickmode-form-state',
            'media/com_breezingformsng/js/admin/admin-toggle-published.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['core']
        );
        $wa->useScript('com_breezingformsng.jquery-restore');
        $doc->addScriptOptions('com_breezingformsng.admin-toggle-published', [
            'csrfToken' => Session::getFormToken(),
            'published' => $this->published,
        ]);
        $doc->addScriptOptions('com_breezingformsng.quickmode-save', [
            'revision' => $options === null ? '' : FormOptionsModel::quickmodeRevision($options),
            'initialPackage' => $formId === 0 ? $input->getString('pkg', '') : '',
        ]);
        Text::script('COM_BREEZINGFORMSNG_QM_SAVE_CONFLICT');
        Text::script('JPUBLISHED');
        Text::script('JUNPUBLISHED');
        Text::script('COM_BREEZINGFORMSNG_SITE_PREVIEW_UNPUBLISHED');
        Text::script('COM_BREEZINGFORMSNG_TOOLBAR_QUICKMODE_PREVIEW_DESC');
        Text::script('COM_BREEZINGFORMSNG_DEBUG_MODE_ENABLED');
        Text::script('COM_BREEZINGFORMSNG_DEBUG_MODE_DISABLED');
        Text::script('COM_BREEZINGFORMSNG_AJAX_STATE_ERROR');
        Text::script('COM_BREEZINGFORMSNG_QM_SOFORT_REMOVED');
        Text::script('COM_BREEZINGFORMSNG_QM_SOFORT_ONLY_UNPUBLISHED');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_ADD_ELEMENT');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_COPY');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_RENAME');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_NOTHING');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_TITLE');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_HELP');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_ERROR_EMPTY');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_ERROR_TOO_LARGE');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_ERROR_NOT_FRAGMENT');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_ERROR_VERSION');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_ERROR_HERE');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_UNKNOWN');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_LIBRARY');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_PASTE_REPORT_CODE');
        Text::script('JCANCEL');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_DELETE');
        Text::script('COM_BREEZINGFORMSNG_QM_UNTITLED_ELEMENT');
        Text::script('COM_BREEZINGFORMSNG_QM_TREE_MOVED');
        Text::script('COM_BREEZINGFORMSNG_VALIDITY_LIMIT_NEEDS_RECORDS');
        ToolbarHelper::title($pageTitle, 'logo_left');

        parent::display($tpl);
    }

    private function getQuickmodeModel(): QuickmodeModel
    {
        $model = $this->getMVCFactory()->createModel('Quickmode', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof QuickmodeModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $model;
    }

    /**
     * Loads the backing row of the form options tabs.
     */
    private function getFormModel(): FormOptionsModel
    {
        $model = $this->getMVCFactory()->createModel('FormOptions', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof FormOptionsModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $model;
    }

    private function getFormsModel(): FormsModel
    {
        $model = $this->getMVCFactory()->createModel('Forms', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof FormsModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $model;
    }

    private function getMVCFactory(): \Joomla\CMS\MVC\Factory\MVCFactoryInterface
    {
        $component = Factory::getApplication()->bootComponent('com_breezingformsng');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        return $component->getMVCFactory();
    }
}
