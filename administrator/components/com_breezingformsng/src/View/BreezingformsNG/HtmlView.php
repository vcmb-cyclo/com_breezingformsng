<?php
/**
 * @package BreezingFormsNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license     GNU/GPL
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\BreadcrumbHelper;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\ToolbarHints;
use Vcmb\Component\BreezingformsNG\Administrator\Model\ListPositionInterface;

class HtmlView extends BaseHtmlView
{
    protected mixed $modules = null;

    #[\Override]
    public function display($tpl = null)
    {
        /** @var HtmlDocument $doc */
        $doc = $this->getDocument();
        $doc->setTitle($this->getPageTitle());
        $doc->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_breezingformsng');
        ToolbarHints::register($doc);
        $doc->getWebAssetManager()->addInlineStyle(
            '.icon-logo_left{
                background-image:url(' . Uri::root(true) . '/media/com_breezingformsng/images/logo_left.png);
                background-size:contain;
                background-repeat:no-repeat;
                background-position:center;
                display:inline-block;
                width:48px;
                height:48px;
                vertical-align:middle;
            }'
        );

        ToolbarHelper::title($this->getToolbarTitle(), 'logo_left');

        parent::display($tpl);
    }

    /**
     * Adds at the end of the toolbar a Joomla pagination over the list of the
     * edited item, one item per page, with the filters and ordering of the
     * list. Its links run the given task with the position (from 0) in
     * itemlimitstart, so the list keeps its own page.
     *
     * @param array<string, int|string> $params
     */
    protected function renderItemPagination(string $listModel, int $itemId, string $task, array $params = []): string
    {
        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $component = $app->bootComponent('com_breezingformsng');
        $list = $component instanceof MVCFactoryServiceInterface
            ? $component->getMVCFactory()->createModel($listModel, 'Administrator')
            : null;

        if (!$list instanceof ListPositionInterface) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
        }

        $position = $list->getPosition($itemId);

        // Joomla has no pages to build for a list of one item.
        if ($position === null || $position['total'] < 2) {
            return '';
        }

        $pagination = new Pagination($position['total'], $position['position'] - 1, 1, 'item', $app);
        $params = ['view' => null, 'layout' => null, 'option' => 'com_breezingformsng', 'task' => $task, 'id' => $itemId, ...$params, Session::getFormToken() => 1];

        foreach ($params as $key => $value) {
            $pagination->setAdditionalUrlParam($key, $value);
        }

        return LayoutHelper::render('pagination.item', [
            'pagination' => $pagination,
            'position' => Text::sprintf('COM_BREEZINGFORMSNG_RECORD_POSITION', $position['position'], $position['total']),
        ]);
    }

    private function getPageTitle(): string
    {
        return trim(strip_tags($this->getToolbarTitle()));
    }

    private function getToolbarTitle(): string
    {
        return BreadcrumbHelper::render($this->getBreadcrumbSegments());
    }

    /**
     * @return array<int, array{label: string, url?: ?string}>
     */
    private function getBreadcrumbSegments(): array
    {
        $segments = [
            ['label' => Text::_('COM_BREEZINGFORMSNG'), 'url' => 'index.php?option=com_breezingformsng'],
        ];

        $section = $this->getSectionSegment();

        if ($section === null) {
            return $segments;
        }

        // Scripts, Pieces and Integrator are reached from the dashboard.
        if ($this->isDevelopmentArea()) {
            $segments[] = [
                'label' => Text::_('COM_BREEZINGFORMSNG_CONFIG'),
                'url' => 'index.php?option=com_breezingformsng&view=dashboard',
            ];
        }

        $segments[] = $section;

        $detail = $this->getDetailLabel();

        if ($detail !== null) {
            $segments[] = ['label' => $detail, 'url' => null];
        }

        return $segments;
    }

    private function isDevelopmentArea(): bool
    {
        $input = Factory::getApplication()->getInput();
        $view = $input->getCmd('view', '');
        $act = $input->getCmd('act', '');

        return \in_array($view, ['scripts', 'script', 'pieces', 'piece', 'integrator'], true)
            || \in_array($act, ['managescripts', 'managepieces', 'integrate'], true);
    }

    /**
     * The current (deepest) breadcrumb segment, e.g. a record id or item name.
     * Overridden by subclasses that render an edit-style layout. Returning
     * null keeps the section segment above as the final (non-clickable) level.
     */
    protected function getDetailLabel(): ?string
    {
        return null;
    }

    /**
     * @return array{label: string, url?: ?string}|null
     */
    private function getSectionSegment(): ?array
    {
        $input = Factory::getApplication()->getInput();
        $view = $input->getCmd('view', '');
        $act = $input->getCmd('act', '');

        return match (true) {
            $view === 'scripts', $view === 'script', $act === 'managescripts' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_MANAGESCRIPTS'),
                'url' => 'index.php?option=com_breezingformsng&view=scripts',
            ],
            $view === 'pieces', $view === 'piece', $act === 'managepieces' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_MANAGEPIECES'),
                'url' => 'index.php?option=com_breezingformsng&view=pieces',
            ],
            $view === 'records', $view === 'record', $view === 'recordsimport', $view === 'recordstransfer', $act === 'managerecs', $act === 'recordmanagement' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_RECORDS_SECTION_TITLE'),
                'url' => 'index.php?option=com_breezingformsng&view=records',
            ],
            $view === 'forms', $act === 'manageforms', $act === 'quickmode' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_MANAGEFORMS'),
                'url' => 'index.php?option=com_breezingformsng&view=forms',
            ],
            $view === 'menus', $view === 'menu', $act === 'managemenus' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_MANAGEMENUS'),
                'url' => 'index.php?option=com_breezingformsng&view=menus',
            ],
            $view === 'integrator', $act === 'integrate' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_INTEGRATOR'),
                'url' => 'index.php?option=com_breezingformsng&view=integrator',
            ],
            $view === 'dashboard', $view === 'about', $act === 'configuration' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_CONFIG'),
                'url' => 'index.php?option=com_breezingformsng&view=dashboard',
            ],
            $view === 'packages' => [
                'label' => Text::_('COM_BREEZINGFORMSNG_PACKAGES_TITLE'),
                'url' => 'index.php?option=com_breezingformsng&view=dashboard',
            ],
            default => null,
        };
    }
}
