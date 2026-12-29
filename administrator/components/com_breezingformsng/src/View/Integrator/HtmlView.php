<?php
/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Source history: admin/integrator.html.php (git mv — Phase 3).
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Integrator;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Controller\IntegratorController;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Pagination\Pagination;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\HelpButton;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\UnsavedChanges;
use Vcmb\Component\BreezingformsNG\Administrator\Model\IntegratorModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\IntegratorRulesModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AuditUserNames;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;
use Vcmb\Component\BreezingformsNG\Administrator\Service\IntegratorVersioning;

class HtmlView extends \Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG\HtmlView
{
    /** @var list<\stdClass> */
    public array $rules = [];
    /** @var array<string, string> Names of the creators and last editors, by stored value */
    public array $authorNames = [];
    public Pagination $pagination;
    public Registry $state;
    public ?Form $filterForm = null;
    /** @var array<string, mixed> */
    public array $activeFilters = [];
    public ?\stdClass $rule    = null;
    /** @var list<\stdClass> */
    public array $items        = [];
    /** @var string[] */
    public array $tableNames   = [];
    /** @var array<string, string> The TableOwner of each shown table */
    public array $tableOwners  = [];
    /** A new table can be asked for: new rule, Super User. */
    public bool $canCreateTable = false;
    public string $tablePrefix = '';
    /** @var array<string, mixed> What was typed for a rule whose new table was refused */
    public array $draft = [];
    /** The pages over the list of rules, empty for a single one. */
    public string $itemPagination = '';
    /** @var array<string, mixed> */
    public array $tableColumns = [];
    /** @var list<\stdClass> */
    public array $forms        = [];
    /** @var list<\stdClass> */
    public array $formElements = [];
    /** @var list<\stdClass> */
    public array $criteria         = [];
    /** @var list<\stdClass> */
    public array $criteriaJoomla   = [];
    /** @var list<\stdClass> */
    public array $criteriaFixed    = [];
    public string $formFilter  = 'all';
    public string $auditCreatedBy = '';
    public string $auditModifiedBy = '';
    public \DateTimeZone $timezone;
    #[\Override]
    public function display($tpl = null): void
    {
        AreaAccess::assert($this->getCurrentUser(), AreaAccess::CODE);
        $this->getDocument()->getWebAssetManager()->useStyle('com_breezingformsng.list-filters');

        $input  = Factory::getApplication()->getInput();
        $layout = $input->getCmd('layout', 'default');
        $model  = $this->getIntegratorModel();

        if ($layout === 'edit') {

            $input->set('hidemainmenu', 1);

        }


        if ($layout === 'edit') {
            $this->prepareEdit($model, $input);
        } elseif ($layout === 'help') {
            // The help layout is self-contained.
        } else {
            $this->prepareList();
            $this->tableOwners = $model->getTableOwners(array_values(array_map(
                static fn (\stdClass $rule): string => (string) $rule->reference_table,
                $this->rules
            )));
        }

        parent::display($tpl);
    }

    private function prepareList(): void
    {
        $component = Factory::getApplication()->bootComponent('com_breezingformsng');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $list = $component->getMVCFactory()->createModel('IntegratorRules', 'Administrator');

        if (!$list instanceof IntegratorRulesModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $this->rules = $list->getItems() ?: [];
        $authors = [];

        foreach ($this->rules as $item) {
            $authors[] = (string) ($item->created_by ?? '');
            $authors[] = (string) ($item->modified_by ?? '');
        }

        $this->authorNames = AuditUserNames::resolve(
            Factory::getContainer()->get(DatabaseInterface::class),
            $authors
        );
        $this->pagination = $list->getPagination();
        $this->state = $list->getState();
        $this->filterForm = $list->getFilterForm();
        $this->activeFilters = $list->getActiveFilters();

        $document = $this->getDocument();

        if (!$document instanceof HtmlDocument) {
            throw new \RuntimeException('The HTML document is not available.');
        }

        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $toolbar->linkButton('development_back')
            ->url(Uri::base() . 'index.php?option=com_breezingformsng&view=dashboard')
            ->text('JTOOLBAR_BACK')
            ->icon('fa-solid fa-arrow-left');
        $user = $this->getCurrentUser();
        $canEditState = $user->authorise('core.edit.state', 'com_breezingformsng');
        $canDelete = $user->authorise('core.delete', 'com_breezingformsng');
        ToolbarHelper::addNew('integrator.edit');
        if ($canEditState) {
            $toolbar->publish('integrator.publish')->listCheck(true);
            $toolbar->unpublish('integrator.unpublish')->listCheck(true);
        }

        if ((string) $this->state->get('filter.published') === (string) IntegratorModel::TRASHED) {
            // Emptying the trash deletes the checked rules for good; admin-form.js
            // asks JGLOBAL_CONFIRM_DELETE before the task is sent.
            if ($canDelete) {
                $toolbar->delete('integrator.remove', 'JTOOLBAR_EMPTY_TRASH')->listCheck(true);
            }
        } elseif ($canEditState) {
            $toolbar->trash('integrator.trash')->listCheck(true);
        }

        if ($user->authorise('core.admin', 'com_breezingformsng') || $user->authorise('core.options', 'com_breezingformsng')) {
            ToolbarHelper::preferences('com_breezingformsng');
        }
        ToolbarHelper::help(
            'COM_BREEZINGFORMSNG_HELP_INTEGRATOR_TITLE',
            false,
            Uri::base() . 'index.php?option=com_breezingformsng&view=integrator&layout=help&tmpl=component'
        );

        $document = $this->getDocument();
        $wa       = $document->getWebAssetManager();
        // Not deferred: it must run before the table.columns module reads the state.
        $wa->registerAndUseScript(
            'com_breezingformsng.forms-columns',
            'media/com_breezingformsng/js/admin/forms-columns.js',
            ['version' => 'auto']
        );
        $wa->useScript('table.columns')->useScript('multiselect');
        $wa->registerAndUseScript(
            'com_breezingformsng.admin-form',
            'media/com_breezingformsng/js/admin/admin-form.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['core']
        );
        $document->addScriptOptions('com_breezingformsng.admin-form', ['confirmDeleteTask' => 'integrator.remove']);
        Text::script('JGLOBAL_CONFIRM_DELETE');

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
    }

    private function prepareEdit(IntegratorModel $model, \Joomla\Input\Input $input): void
    {
        $id         = $input->getInt('id', 0);
        $this->rule = $id > 0 ? $model->getRule($id) : null;

        $this->formFilter  = $input->getCmd('formfilter', 'all');
        $this->forms       = $model->getForms($this->formFilter);
        $this->tableNames  = $model->getTableNames();
        $this->tableOwners = $model->getTableOwners(array_values($this->tableNames));
        $this->canCreateTable = $this->rule === null && $this->getCurrentUser()->authorise('core.admin');
        $this->tablePrefix = Factory::getContainer()->get(DatabaseInterface::class)->getPrefix();

        if ($this->rule !== null) {
            $model->versions()->keepOrigin($id);
            $createdBy  = (string) ($this->rule->created_by ?? '');
            $modifiedBy = (string) ($this->rule->modified_by ?? '');
            $names      = AuditUserNames::resolve(Factory::getContainer()->get(DatabaseInterface::class), [$createdBy, $modifiedBy]);
            $this->auditCreatedBy  = $names[$createdBy] ?? $createdBy;
            $this->auditModifiedBy = $names[$modifiedBy] ?? $modifiedBy;
            $this->timezone        = $this->getCurrentUser()->getTimezone();
            HTMLHelper::_('bootstrap.collapse');
            $this->getDocument()->getWebAssetManager()
                ->useStyle('com_breezingformsng.admin-style')
                ->useStyle('com_breezingformsng.bfng-admin')
                ->useScript('com_breezingformsng.quickmode-type-menu');
            $this->items          = $model->getItems($id);
            $this->tableColumns   = $model->getTableColumns($this->rule->reference_table);
            $this->formElements   = $model->getFormElements((int) $this->rule->form_id);
            $this->criteria       = $model->getCriteria($id);
            $this->criteriaJoomla = $model->getCriteriaJoomla($id);
            $this->criteriaFixed  = $model->getCriteriaFixed($id);
        }

        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $wa = $document->getWebAssetManager();
        $wa->registerAndUseScript(
            'com_breezingformsng.admin-form',
            'media/com_breezingformsng/js/admin/admin-form.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['core']
        );
        $wa->registerAndUseScript(
            'com_breezingformsng.admin-form-dirty',
            'media/com_breezingformsng/js/admin/admin-form-dirty.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['com_breezingformsng.admin-form', 'com_breezingformsng.admin-confirm-discard']
        );
        UnsavedChanges::useConfirmation($document);
        Text::script('COM_BREEZINGFORMSNG_TEST_NO_CHANGES');
        $wa->useScript('com_breezingformsng.admin-edit-history');
        $document->addScriptOptions('com_breezingformsng.admin-edit-history', ['saveTask' => 'integrator.apply']);
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_ONE');
        Text::script('COM_BREEZINGFORMSNG_QM_UNSAVED_CHANGES_COUNT');
        $wa->useStyle('com_breezingformsng.admin-style');
        $document->addScriptOptions('com_breezingformsng.admin-form', [
            'cancelTask' => 'integrator.display',
            'saveTask' => 'integrator.apply',
        ]);
        $saveGroup = $toolbar->dropdownButton('save-group');
        $saveGroup->configure(static function (Toolbar $childBar): void {
            $childBar->apply('integrator.apply');
            $childBar->save('integrator.save');
        });

        if ($this->rule !== null && FormVersioning::isEnabled()) {
            $toolbar->versions(IntegratorVersioning::TYPE_ALIAS, $id);
        }

        $toolbar->cancel('integrator.display', $this->rule !== null ? 'JTOOLBAR_CLOSE' : 'JTOOLBAR_CANCEL');
        HelpButton::add($toolbar, 'rule');

        if ($this->canCreateTable) {
            $this->registerEditScript($document);
            $app = Factory::getApplication();

            if ($app instanceof CMSApplication) {
                $draft = $app->getUserState(IntegratorController::DRAFT_STATE);
                $this->draft = \is_array($draft) ? $draft : [];
                $app->setUserState(IntegratorController::DRAFT_STATE, null);
            }
        }

        if ($this->rule !== null) {
            $this->itemPagination = $this->renderItemPagination('IntegratorRules', $id, 'integrator.navigate');
            $this->registerEditScript($document);
        }
    }

    private function registerEditScript(HtmlDocument $document): void
    {
        $document->getWebAssetManager()->registerAndUseScript(
            'com_breezingformsng.integrator-edit',
            'media/com_breezingformsng/js/admin/integrator-edit.js',
            ['version' => 'auto'],
            ['defer' => true],
            ['core']
        );
    }

    #[\Override]
    protected function getDetailLabel(): ?string
    {
        if ($this->rule === null) {
            return null;
        }

        $name = trim((string) $this->rule->name);

        return $name !== '' ? $name : Text::_('COM_BREEZINGFORMSNG_INSTALLER_UNKNOWN');
    }

    private function getIntegratorModel(): IntegratorModel
    {
        $component = Factory::getApplication()->bootComponent('com_breezingformsng');

        if (!$component instanceof MVCFactoryServiceInterface) {
            throw new \RuntimeException('IntegratorModel not found');
        }

        $model = $component->getMVCFactory()
            ->createModel('Integrator', 'Administrator');

        if (!$model instanceof IntegratorModel) {
            throw new \RuntimeException('IntegratorModel not found');
        }

        return $model;
    }
}
