<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Scripts;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Button\DropdownButton;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Model\PackageItemModel;
use Vcmb\Component\BreezingformsNG\Administrator\Model\ScriptsModel;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AuditUserNames;
use Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var list<\stdClass> */
    public array $items = [];
    /** @var array<string, string> Names of the creators and last editors, by stored value */
    public array $authorNames = [];
    public Pagination $pagination;
    public Registry $state;
    public ?Form $filterForm = null;
    /** @var array<string, mixed> */
    public array $activeFilters = [];
    public bool $canEdit = false;
    public bool $canOpen = false;
    public bool $canBatch = false;

    #[\Override]
    public function display($tpl = null)
    {
        // Any controller can display a view: the screen checks the right itself.
        AreaAccess::assert($this->getCurrentUser(), AreaAccess::CODE);

        $this->getDocument()->getWebAssetManager()->useStyle('com_breezingformsng.list-filters');
        $this->getDocument()->getWebAssetManager()->useScript('com_breezingformsng.library-sidebar');
        $model = $this->getModel();

        if (!$model instanceof ScriptsModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $this->items = $model->getItems() ?: [];
        $authors = [];

        foreach ($this->items as $item) {
            $authors[] = (string) ($item->created_by ?? '');
            $authors[] = (string) ($item->modified_by ?? '');
        }

        $this->authorNames = AuditUserNames::resolve(
            Factory::getContainer()->get(DatabaseInterface::class),
            $authors
        );
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        $this->addToolbar();

        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        /** @var HtmlDocument $document */
        $document = $this->getDocument();
        $toolbar = $document->getToolbar() ?? throw new \RuntimeException('The toolbar is not available.');
        $toolbar->linkButton('development_back')
            ->url(Uri::base() . 'index.php?option=com_breezingformsng&view=dashboard')
            ->text('JTOOLBAR_BACK')
            ->icon('fa-solid fa-arrow-left');
        $toolbar->linkButton('categories')
            ->url(Uri::base() . 'index.php?option=com_categories&view=categories&extension=com_breezingformsng.scripts')
            ->text('COM_BREEZINGFORMSNG_LIST_CATEGORIES')
            ->icon('fa-solid fa-folder');
        $user = $this->getCurrentUser();
        $this->canEdit = $user->authorise('core.edit.state', 'com_breezingformsng');
        $this->canOpen = $user->authorise('core.edit', 'com_breezingformsng');
        $trashed = $this->state->get('filter.published') === (string) PackageItemModel::TRASHED;
        $this->canBatch = $this->canOpen && !$trashed;
        $canCreate = $user->authorise('core.create', 'com_breezingformsng');
        $canDelete = $trashed && $user->authorise('core.delete', 'com_breezingformsng');

        if ($canCreate) {
            $toolbar->addNew('script.add');
        }

        if ($canCreate || $this->canEdit || $this->canBatch || $canDelete) {
            $dropdown = $toolbar->dropdownButton('library-actions');
            if (!$dropdown instanceof DropdownButton) {
                throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            $dropdown->toggleSplit(false);
            $dropdown->text('COM_BREEZINGFORMSNG_TOOLBAR_ACTIONS')
                ->icon('fa-solid fa-ellipsis')->buttonClass('btn btn-action')->listCheck(true);
            $actions = $dropdown->getChildToolbar();

            if ($canCreate) {
                $actions->standardButton('copy', 'JLIB_HTML_BATCH_COPY', 'scripts.copy')->icon('icon-copy')->listCheck(true);
            }

            if ($this->canEdit) {
                $actions->publish('scripts.publish')->listCheck(true);
                $actions->unpublish('scripts.unpublish')->listCheck(true);
                $actions->checkin('scripts.checkin')->listCheck(true);
                if (!$trashed) {
                    $actions->trash('scripts.trash')->listCheck(true);
                }
            }

            if ($canDelete) {
                $actions->delete('scripts.delete', 'JTOOLBAR_EMPTY_TRASH')->message('JGLOBAL_CONFIRM_DELETE')->listCheck(true);
            }

            if ($this->canBatch) {
                $actions->popupButton('batch', 'JTOOLBAR_BATCH')
                    ->popupType('inline')->textHeader(Text::_('JTOOLBAR_BATCH'))
                    ->url('#joomla-dialog-batch')->modalWidth('32rem')->modalHeight('fit-content')->listCheck(true);
                $document->getWebAssetManager()->useScript('com_breezingformsng.library-batch');
            }
        }

        // Not deferred: it must run before the table.columns module reads the state.
        $document->getWebAssetManager()->registerAndUseScript(
            'com_breezingformsng.forms-columns',
            'media/com_breezingformsng/js/admin/forms-columns.js',
            ['version' => 'auto']
        );
        $document->getWebAssetManager()->useScript('table.columns')->useScript('multiselect');

        if ($this->canEdit) {
            $document->getWebAssetManager()->registerAndUseScript(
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
    }
}
