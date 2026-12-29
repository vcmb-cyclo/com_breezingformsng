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

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Menus;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Pagination\Pagination;
use Joomla\Registry\Registry;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\HelpButton;
use Vcmb\Component\BreezingformsNG\Administrator\Model\MenusModel;
use Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG\HtmlView as BaseHtmlView;

class HtmlView extends BaseHtmlView
{
    /** @var list<\stdClass> */
    public array $items = [];
    public Pagination $pagination;
    public Registry $state;
    public ?Form $filterForm = null;
    /** @var array<string, mixed> */
    public array $activeFilters = [];
    public bool $canEditState = false;
    public bool $canOpen = false;

    #[\Override]
    public function display($tpl = null)
    {
        $this->getDocument()->getWebAssetManager()->useStyle('com_breezingformsng.list-filters');
        $model = $this->getModel();

        if (!$model instanceof MenusModel) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $this->items = $model->getItems() ?: [];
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
        $user = $this->getCurrentUser();
        $this->canEditState = $user->authorise('core.edit.state', 'com_breezingformsng');
        $this->canOpen = $user->authorise('core.edit', 'com_breezingformsng');

        if ($user->authorise('core.create', 'com_breezingformsng')) {
            $toolbar->addNew('menu.add');
            $toolbar->standardButton('copy', 'JLIB_HTML_BATCH_COPY', 'menus.copy')->icon('icon-copy')->listCheck(true);
        }

        if ($this->canEditState) {
            $toolbar->publish('menus.publish')->listCheck(true);
            $toolbar->unpublish('menus.unpublish')->listCheck(true);
            $toolbar->checkin('menus.checkin')->listCheck(true);
        }

        if ($user->authorise('core.delete', 'com_breezingformsng')) {
            $toolbar->delete('menus.delete')->message('JGLOBAL_CONFIRM_DELETE')->listCheck(true);
        }

        HelpButton::add($toolbar, 'menus');

        // Not deferred: it must run before the table.columns module reads the state.
        $document->getWebAssetManager()->registerAndUseScript(
            'com_breezingformsng.forms-columns',
            'media/com_breezingformsng/js/admin/forms-columns.js',
            ['version' => 'auto']
        );
        $document->getWebAssetManager()->useScript('table.columns')->useScript('multiselect');
    }
}
