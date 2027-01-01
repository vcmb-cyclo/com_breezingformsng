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

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Script;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Toolbar;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\HelpButton;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\UnsavedChanges;
use Vcmb\Component\BreezingformsNG\Administrator\Model\ScriptModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ScriptSignatureParser;
use Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    private const EDIT_LABELS = [
        'COM_BREEZINGFORMSNG_SCRIPTS_ENTERIDENT',
        'COM_BREEZINGFORMSNG_SCRIPTS_ENTERNAME',
        'COM_BREEZINGFORMSNG_SCRIPTS_ENTTITLE',
        'COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_COUNT',
        'COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_ONE',
        'COM_BREEZINGFORMSNG_TEST_ENTER_FUNCTION_NAME',
        'COM_BREEZINGFORMSNG_TEST_NO_CHANGES',
        'COM_BREEZINGFORMSNG_TEST_NO_UNIT_TEST_DEFINED',
        'COM_BREEZINGFORMSNG_TEST_OUTPUT',
        'COM_BREEZINGFORMSNG_TEST_PASSED_SHORT',
        'COM_BREEZINGFORMSNG_TEST_SAVE_FIRST_SCRIPT',
        'COM_BREEZINGFORMSNG_TEST_SAVE_SCRIPT_BEFORE_CONTINUE',
        'COM_BREEZINGFORMSNG_TEST_SAVE_SCRIPT_BEFORE_NAVIGATION',
        'COM_BREEZINGFORMSNG_TEST_SAVE_SCRIPT_BEFORE_TESTS',
        'COM_BREEZINGFORMSNG_TEST_SAVE_SCRIPT_BEFORE_UNIT_TESTS',
        'COM_BREEZINGFORMSNG_TEST_UNIT_TESTS_NONE',
    ];

    private const TEST_LABELS = [
        'COM_BREEZINGFORMSNG_TEST_ENTER_FUNCTION_NAME_TO_TEST',
        'COM_BREEZINGFORMSNG_TEST_INVALID_FUNCTION_NAME',
        'COM_BREEZINGFORMSNG_TEST_NO_UNIT_TEST_DEFINED',
        'COM_BREEZINGFORMSNG_TEST_OUTPUT',
        'COM_BREEZINGFORMSNG_TEST_PASSED_SHORT',
        'COM_BREEZINGFORMSNG_TEST_UNIT_FAILURES_ON_OPEN',
        'COM_BREEZINGFORMSNG_TEST_UNIT_FAILURES_1',
        'COM_BREEZINGFORMSNG_TEST_UNIT_FAILURES_MORE',
        'COM_BREEZINGFORMSNG_TEST_UNIT_TESTS_NONE',
    ];

    public Form $form;
    public \stdClass $item;
    public bool $canEdit = false;
    // A saved item is published from its icon, by Ajax, as a form in QuickMode.
    public bool $canEditState = false;
    /** The pages over the list of items, empty for a single one. */
    /** Number of forms that use the script. */
    public int $formCount = 0;
    public string $itemPagination = '';
    public string $auditCreatedBy = '';
    public string $auditModifiedBy = '';
    /** @var array<string, int> */
    public array $auditUserIds = [];
    public \DateTimeZone $timezone;

    // test layout
    public string $functionName = '';
    /** @var string[] */
    public array $paramNames = [];
    /** @var string[] */
    public array $paramDefaults = [];
    public string $testMode = '';

    #[\Override]
    public function display($tpl = null)
    {
        // Any controller can display a view: the screen checks the right itself.
        AreaAccess::assert($this->getCurrentUser(), AreaAccess::CODE);

        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $model = $this->getModel();

        if (!$model instanceof ScriptModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $item = $model->getItem();

        if ($item === false) {
            throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 404);
        }

        $this->item = $item;
        $this->canEdit = AreaAccess::isAllowed($this->getCurrentUser(), AreaAccess::CODE);
        $app->getInput()->set('hidemainmenu', false);

        if ((int) $item->id > 0) {
            $createdBy = (string) ($item->created_by ?? '');
            $modifiedBy = (string) ($item->modified_by ?? '');
            $names = $model->resolveAuditNames([$createdBy, $modifiedBy]);
            $this->auditUserIds = $model->resolveAuditUserIds([$createdBy, $modifiedBy]);
            $this->auditCreatedBy = $names[$createdBy] ?? $createdBy;
            $this->auditModifiedBy = $names[$modifiedBy] ?? $modifiedBy;
            $this->timezone = $this->getCurrentUser()->getTimezone();
            HTMLHelper::_('bootstrap.collapse');
            $this->getDocument()->getWebAssetManager()->useStyle('com_breezingformsng.admin-style');
        }

        if ($this->getLayout() === 'view') {
            if ((int) $item->id < 1) {
                throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 404);
            }

            $this->prepareView();
        } elseif ($this->getLayout() === 'test') {
            if ((int) $item->id < 1) {
                throw new \Exception(Text::_('JLIB_APPLICATION_ERROR_NOT_EXIST'), 404);
            }

            $this->prepareTest($app);
        } else {
            $form = $model->getForm();

            if (!$form instanceof Form) {
                throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            $this->form = $form;
            $this->prepareEdit();
        }

        parent::display($tpl);
    }

    private function prepareEdit(): void
    {
        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $item = $this->item;
        $saved = (int) $item->id > 0;
        $this->canEditState = $saved && $this->canEdit
            && $this->getCurrentUser()->authorise('core.edit.state', 'com_breezingformsng');

        if ($this->canEditState) {
            $this->form->removeField('published');
        }

        if ($this->canEdit) {
            $saveGroup = $toolbar->dropdownButton('save-group');
            $saveGroup->configure(static function (Toolbar $childBar): void {
                $childBar->apply('script.apply');
                $childBar->save('script.save');
            });
        }

        if ($saved) {
            $toolbar->standardButton('test', 'COM_BREEZINGFORMSNG_TEST', 'script.test')->icon('icon-eye');
        }

        if ($saved && $this->canEdit && FormVersioning::isEnabled()) {
            $toolbar->versions('com_breezingformsng.script', (int) $item->id);
        }

        $toolbar->cancel('script.cancel', $saved ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');
        HelpButton::add($toolbar, 'script');

        if ($saved) {
            $model = $this->getModel();
            $this->formCount = $model instanceof ScriptModel ? $model->countForms((int) $item->id) : 0;
            $this->itemPagination = $this->renderItemPagination('Scripts', (int) $item->id, 'script.navigate');
        }

        $wa = $document->getWebAssetManager();
        $wa->useStyle('com_breezingformsng.admin-style');
        $wa->useScript('keepalive');
        $wa->useScript('com_breezingformsng.library-sidebar');
        if ($this->canEditState) {
            $wa->registerAndUseScript(
                'com_breezingformsng.admin-toggle-published',
                'media/com_breezingformsng/js/admin/admin-toggle-published.js',
                ['version' => 'auto'],
                ['defer' => true],
                ['core']
            );
            $document->addScriptOptions('com_breezingformsng.admin-toggle-published', ['csrfToken' => Session::getFormToken()]);
            Text::script('JPUBLISHED');
            Text::script('JUNPUBLISHED');
            Text::script('COM_BREEZINGFORMSNG_AJAX_STATE_ERROR');
        }

        $wa->registerAndUseScript(
            'com_breezingformsng.scripts-edit',
            'media/com_breezingformsng/js/admin/scripts-edit.js',
            ['version' => 'auto'],
            [],
            ['core', 'com_breezingformsng.admin-confirm-discard']
        );
        UnsavedChanges::useConfirmation($document);
        $wa->useScript('com_breezingformsng.admin-edit-tabs');
        $document->addScriptOptions('com_breezingformsng.admin-edit-tabs', ['view' => 'script', 'isNew' => !$saved]);
        $wa->useScript('com_breezingformsng.admin-edit-history');
        $document->addScriptOptions('com_breezingformsng.admin-edit-history', ['saveTask' => 'script.apply']);
        $document->addScriptOptions('com_breezingformsng.scripts-edit', [
            'initialState' => ($this->canEditState ? [] : ['published' => (string) (int) ($item->published ?? 1)]) + [
                'title' => (string) $item->title,
                'type' => (string) ($item->type ?: 'Untyped'),
                'catid' => (string) (int) ($item->catid ?? 0),
                'name' => (string) $item->name,
                'description' => (string) $item->description,
                'code' => (string) $item->code,
                'unit_tests' => (string) $item->unit_tests,
            ],
            'persistedUnitTests' => (string) $item->unit_tests,
            'hasSavedRecord' => $saved,
        ]);

        foreach (self::EDIT_LABELS as $key) {
            Text::script($key);
        }
    }

    /**
     * Reading of the code: nothing is checked out, nothing is run, and nothing can be changed.
     */
    private function prepareView(): void
    {
        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $toolbar->linkButton('edit', 'JACTION_EDIT')
            ->url(Route::_('index.php?option=com_breezingformsng&task=script.edit&id=' . (int) $this->item->id))
            ->icon('icon-edit');

        HelpButton::add($toolbar, 'script');
    }

    private function prepareTest(CMSApplication $app): void
    {
        $item = $this->item;
        [$this->functionName, $this->paramNames, $this->paramDefaults] = (new ScriptSignatureParser())->parse(
            (string) $item->code,
            (string) $item->name
        );
        $this->testMode = $app->getInput()->getCmd('test_mode', '');

        // A script runs on opening when every parameter has a default value.
        $autoRun = true;

        foreach (array_keys($this->paramNames) as $index) {
            if (trim((string) ($this->paramDefaults[$index] ?? '')) === '') {
                $autoRun = false;
                break;
            }
        }

        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $toolbar->linkButton('edit', 'COM_BREEZINGFORMSNG_TEST_BACK')
            ->url(Route::_('index.php?option=com_breezingformsng&task=script.edit&id=' . (int) $item->id))
            ->icon('icon-undo');
        $this->itemPagination = $this->renderItemPagination(
            'Scripts',
            (int) $item->id,
            'script.navigate',
            ['test_context' => 1, ...($this->testMode !== '' ? ['test_mode' => $this->testMode] : [])]
        );

        HelpButton::add($toolbar, 'script');

        $document->getWebAssetManager()->registerAndUseScript(
            'com_breezingformsng.scripts-test',
            'media/com_breezingformsng/js/admin/scripts-test.js',
            ['version' => 'auto'],
            [],
            ['core']
        );
        $document->addScriptOptions('com_breezingformsng.scripts-test', [
            'code' => (string) $item->code,
            'functionName' => $this->functionName,
            'unitTests' => (string) $item->unit_tests,
            'testMode' => $this->testMode,
            'autoRun' => $autoRun,
            'hasUnitTests' => trim((string) $item->unit_tests) !== '',
        ]);

        foreach (self::TEST_LABELS as $key) {
            Text::script($key);
        }
    }

    #[\Override]
    protected function getDetailLabel(): ?string
    {
        $name = trim((string) $this->item->name);

        return $name !== '' ? $name : Text::_('COM_BREEZINGFORMSNG_SCRIPTS_ADDSCRIPT');
    }
}
