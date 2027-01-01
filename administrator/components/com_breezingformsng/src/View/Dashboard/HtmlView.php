<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpAvailability;
use Vcmb\Component\BreezingformsNG\Administrator\Model\DashboardModel;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\HelpButton;
use Vcmb\Component\BreezingformsNG\Administrator\Service\AreaAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Service\DatabaseAuditService;
use Vcmb\Component\BreezingformsNG\Administrator\Service\NgExtensions;
use Vcmb\Component\BreezingformsNG\Administrator\Service\InstallLogReader;
use Vcmb\Component\BreezingformsNG\Administrator\Service\RecordInventoryService;
use Vcmb\Component\BreezingformsNG\Administrator\Service\TrashInventoryService;
use Vcmb\Component\BreezingformsNG\Administrator\View\BreezingformsNG\HtmlView as BaseHtmlView;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

class HtmlView extends BaseHtmlView
{
    /** @var list<array<string, mixed>> */
    public array $plugins = [];
    public bool $canEditPluginState = false;
    /** The module of the package: its state is a right of the Joomla Installer. */
    public bool $canEditModuleState = false;
    /** Uninstalling is a right of the Joomla Installer. */

    /** The changelog popup is served by the Installer component: it needs the right to manage it. */
    public bool $canViewChangelog = false;
    /** MCP: enabled in the options, and its route plugin enabled. */
    public bool $mcpEnabled = false;
    public bool $mcpRouted = false;
    public bool $canConfigure = false;
    public int $trashedTotal = 0;
    /** @var array<mixed> */
    public array $logReport = [];
    /** @var array<mixed> */
    public array $auditReport = [];

    /** Error of the last repair, shown in the audit section: HTML, escaped by the controller. */
    public string $auditError = '';
    /** @var list<array{form: int, name: string, published: int, archived: int, trashed: int, total: int}> */
    public array $recordInventory = [];
    /** @var list<array{view: string, label: string, count: int, items: list<array{id: int, title: string, name: string}>}> */
    public array $trashedItems = [];
    /** @var list<array{extension: string, label: string, items: list<array{id: int, title: string}>}> */
    public array $trashedCategories = [];
    /** @var array<string, bool> Who may empty the trash of which type. */
    public array $canEmpty = [];
    public bool $canRepair = false;

    public bool $canDeleteOrphans = false;

    /** Who may open Scripts, Pieces and Integrator, shown in the Development section. */
    public bool $canUseCode = false;

    /** Whether the Development tiles offer their shortcut to a new entry. */
    public bool $canCreate = false;

    /** Who may use the maintenance, package and information tools of the dashboard. */
    /** @var list<int> */
    public array $spamTotals = [];
    public bool $canUseAdminTools = false;

    #[\Override]
    public function display($tpl = null)
    {
        if ($this->getLayout() === 'help') {
            parent::display($tpl);
            return;
        }

        /** @var CMSApplication $app */
        $app = Factory::getApplication();
        $user = $this->getCurrentUser();

        // Only the landing page is shared with the code tools; every other screen belongs to the configuration area.
        // Any layout but the landing page, so that a screen added later, or a partial template, is closed too.
        if ($this->getLayout() !== 'default') {
            AreaAccess::assert($user, AreaAccess::CONFIGURATION);
        }

        $this->canRepair = AreaAccess::canRepair($user);
        $this->canDeleteOrphans = AreaAccess::canDeleteOrphans($user);
        $this->canUseCode = AreaAccess::isAllowed($user, AreaAccess::CODE);
        $this->canCreate = $user->authorise('core.create', 'com_breezingformsng');
        $this->canEditPluginState = $user->authorise('core.edit.state', 'com_plugins');
        $this->canViewChangelog = $user->authorise('core.manage', 'com_installer');
        $this->canEditModuleState = $this->canViewChangelog
            && $user->authorise('core.edit.state', 'com_installer');
        /** @var HtmlDocument $document */
        $document = $app->getDocument();
        $wa = $document->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_breezingformsng');
        $wa->useStyle('com_breezingformsng.dashboard-style');
        $wa->useScript('com_breezingformsng.dashboard');

        if ($this->getLayout() === 'extensions' && $this->canViewChangelog) {
            // The changelog of an extension opens in a dialog, like in the Installer's Manage screen.
            $wa->useScript('joomla.dialog-autocreate');
            Factory::getApplication()->getLanguage()->load('com_installer', JPATH_ADMINISTRATOR);
        }
        $layout = $this->getLayout();

        if ($layout === 'default') {
            // The page belongs to the configuration area, as it did at its former address. A user who may
            // only open the code tools still reaches the dashboard, which then shows the Development section alone.
            $this->canUseAdminTools = AreaAccess::isAllowed($user, AreaAccess::CONFIGURATION);

            if (!$this->canUseAdminTools && !$this->canUseCode) {
                AreaAccess::assert($user, AreaAccess::CONFIGURATION);
            }

            $wa->useStyle('com_breezingformsng.mcp-status');

            if ($this->canUseAdminTools) {
                $this->mcpEnabled = McpAvailability::isEnabled();
                $this->mcpRouted = McpAvailability::isRouted();
                $database = Factory::getContainer()->get(DatabaseInterface::class);
                $this->trashedTotal = array_sum(array_column((new RecordInventoryService($database))->getInventory(), 'trashed'))
                    + array_sum(array_column((new TrashInventoryService($database))->getTrashedItems(), 'count'));
                $wa->useScript('com_breezingformsng.tools-audit');
                foreach (
                    ['TOOLS_AUDIT_ISSUES', 'TOOLS_AUDIT_ISSUES_1', 'TOOLS_AUDIT_CLEAN', 'TOOLS_AUDIT_UNAVAILABLE'] as $key
                ) {
                    Text::script('COM_BREEZINGFORMSNG_' . $key);
                }
            }
        }

        /** @var Toolbar $toolbar */
        $toolbar = $document->getToolbar('toolbar');

        if (in_array($layout, ['statistics', 'libraries', 'trash', 'log', 'mcp'], true)) {
            $toolbar->linkButton('about_back')
                ->url(Route::_('index.php?option=com_breezingformsng&view=dashboard', false))
                ->text('JTOOLBAR_BACK')
                ->icon('fa-solid fa-arrow-left');
        }

        if ($layout === 'extensions') {
            $toolbar->linkButton('about_extensions_back')
                ->url(Route::_('index.php?option=com_breezingformsng&view=dashboard', false))
                ->text('JTOOLBAR_BACK')
                ->icon('fa-solid fa-arrow-left');
            // The Extensions Manager of Joomla, on the BreezingForms extensions.
            if ($user->authorise('core.manage', 'com_installer')) {
                $toolbar->linkButton('about_manage_plugins')
                    ->url(Route::_(
                        'index.php?option=com_installer&view=manage&filter[search]='
                        . rawurlencode('breezingforms') . '&filter_search=' . rawurlencode('breezingforms'),
                        false
                    ))
                    ->text('COM_BREEZINGFORMSNG_ABOUT_EXTENSIONS_MANAGE_PLUGINS')
                    // The icon of the Extensions screens of Joomla.
                    ->icon('fa-solid fa-puzzle-piece');
            }
        }

        if ($layout === 'audit') {
            $toolbar->linkButton('about_audit_back')
                ->url(Route::_('index.php?option=com_breezingformsng&view=dashboard', false))
                ->text('JTOOLBAR_BACK')
                ->icon('fa-solid fa-arrow-left');
            $toolbar->standardButton('about_audit')
                ->task('dashboard.runAudit')
                ->text('COM_BREEZINGFORMSNG_TOOLS_AUDIT_RUN')
                ->icon('fa-solid fa-wave-square')
                ->listCheck(false);
        }

        if ($layout === 'default' && $this->canUseAdminTools) {
            $this->spamTotals = (new \Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\SpamCounters(
                Factory::getContainer()->get(DatabaseInterface::class)
            ))->rollingTotals();
            $toolbar->linkButton('dashboard_extensions')
                ->url(Route::_('index.php?option=com_breezingformsng&task=dashboard.display&view=dashboard&layout=extensions', false))
                ->text('COM_BREEZINGFORMSNG_ABOUT_EXTENSIONS')
                ->icon('fa-solid fa-puzzle-piece');
        }

        // Last: Joomla right-aligns Options and every button after it.
        if ($user->authorise('core.admin', 'com_breezingformsng') || $user->authorise('core.options', 'com_breezingformsng')) {
            ToolbarHelper::preferences('com_breezingformsng');
        }

        if ($layout === 'default') {
            HelpButton::add($toolbar, 'dashboard');
        } else {
            ToolbarHelper::help(
                'COM_BREEZINGFORMSNG_HELP_ABOUT_TITLE',
                false,
                Uri::base() . 'index.php?option=com_breezingformsng&task=dashboard.display&view=dashboard&layout=help&tmpl=component'
            );
        }

        if ($layout === 'extensions') {
            $this->plugins = $this->getInstalledPlugins();

            if ($this->canEditPluginState || $this->canEditModuleState) {
                $wa->registerAndUseScript(
                    'com_breezingformsng.admin-toggle-published',
                    'media/com_breezingformsng/js/admin/admin-toggle-published.js',
                    ['version' => 'auto'],
                    ['defer' => true],
                    ['core']
                );
                $document->addScriptOptions(
                    'com_breezingformsng.admin-toggle-published',
                    ['csrfToken' => Session::getFormToken()]
                );
                Text::script('JPUBLISHED');
                Text::script('JUNPUBLISHED');
                Text::script('COM_BREEZINGFORMSNG_AJAX_STATE_ERROR');
            }
        } elseif ($layout === 'statistics') {
            // Read-only: the table inventory of the audit, without its repair actions.
            $this->auditReport = (new DatabaseAuditService(
                Factory::getContainer()->get(DatabaseInterface::class),
                Cast::string($app->get('tmp_path', JPATH_ROOT . '/tmp'))
            ))->run();
            $this->recordInventory = (new RecordInventoryService(
                Factory::getContainer()->get(DatabaseInterface::class)
            ))->getInventory();
        } elseif ($layout === 'trash') {
            $database = Factory::getContainer()->get(DatabaseInterface::class);
            $this->recordInventory = (new RecordInventoryService($database))->getInventory();
            $this->trashedItems = (new TrashInventoryService($database))->getTrashedByType();
            $this->trashedCategories = (new TrashInventoryService($database))->getTrashedCategories();
            $canDelete = $user->authorise('core.delete', 'com_breezingformsng');
            $canCode = AreaAccess::isAllowed($user, AreaAccess::CODE);
            $this->canEmpty = [
                'forms' => $canDelete,
                'categories' => $canDelete,
                'scripts' => $canDelete && $canCode,
                'pieces' => $canDelete && $canCode,
                'integrator' => $canDelete && $canCode,
            ];
        } elseif ($layout === 'audit') {
            $auditReport = $app->getUserState('com_breezingformsng.dashboard.audit', []);
            $this->auditReport = is_array($auditReport) ? $auditReport : [];
            $app->setUserState('com_breezingformsng.dashboard.audit', []);
            $this->auditError = Cast::string($app->getUserState('com_breezingformsng.dashboard.audit_error', ''));
            $app->setUserState('com_breezingformsng.dashboard.audit_error', '');
        } elseif ($layout === 'mcp') {
            $this->mcpEnabled = McpAvailability::isEnabled();
            $this->mcpRouted = McpAvailability::isRouted();
            $this->canConfigure = $user->authorise('core.admin', 'com_breezingformsng');
            $wa->useStyle('com_breezingformsng.mcp-status');
        } elseif ($layout === 'log') {
            try {
                $this->logReport = (new InstallLogReader(Cast::string($app->get('offset', 'UTC'))))->read();
            } catch (\Throwable $exception) {
                $app->enqueueMessage(Text::sprintf('COM_BREEZINGFORMSNG_ABOUT_LOG_LOAD_FAILED', $exception->getMessage()), 'error');
            }
        }

        parent::display($tpl);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getInstalledPlugins(): array
    {
        try {
            $model = $this->getModel();

            if (!$model instanceof DashboardModel) {
                throw new \RuntimeException('Unable to create BreezingForms NG About model.');
            }

            $rows = $model->getBreezingFormsExtensionRows();
        } catch (\Throwable) {
            return [];
        }

        $plugins = [];
        $language = Factory::getApplication()->getLanguage();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $manifest = [];
            $manifestCache = Cast::string($row['manifest_cache'] ?? '');

            if ($manifestCache !== '') {
                $decodedManifest = json_decode($manifestCache, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($decodedManifest)) {
                    $manifest = $decodedManifest;
                }
            }

            $type = Cast::string($row['type'] ?? 'plugin');
            $group = Cast::string($row['folder'] ?? '');
            $element = Cast::string($row['element'] ?? '');
            $languageExtension = match ($type) {
                'plugin' => 'plg_' . $group . '_' . $element,
                'library' => 'lib_' . $element,
                'package' => 'pkg_' . $element,
                'file' => 'file_' . $element,
                default => $element,
            };
            // The name and the description of an extension live in its .sys.ini file; the other strings in its .ini.
            foreach ([$languageExtension . '.sys', $languageExtension] as $languageFile) {
                $language->load($languageFile, JPATH_ADMINISTRATOR) || $language->load($languageFile, JPATH_SITE);
            }

            $name = trim(Cast::string($manifest['name'] ?? $row['name'] ?? ''));
            $description = trim(Cast::string($manifest['description'] ?? ''));
            $description = trim(strip_tags(Text::_($description)));
            $description = preg_replace('/\s+/', ' ', $description) ?? $description;

            $plugins[] = [
                'id' => Cast::int($row['extension_id'] ?? 0),
                'type' => $type,
                // The changelog XML the extension declares in its manifest, when it has one.
                'changelogUrl' => $this->changelogUrl(Cast::string($manifest['changelogurl'] ?? '')),
                'name' => $name !== '' ? Text::_($name) : Text::_('COM_BREEZINGFORMSNG_NOT_AVAILABLE'),
                'group' => $group,
                'element' => $element,
                'version' => Cast::string($manifest['version'] ?? ''),
                'enabled' => Cast::int($row['enabled'] ?? 0) === 1,
                'canToggle' => match ($type) {
                    'plugin' => $this->canEditPluginState,
                    // Only the module of the package, not one of a former BreezingForms.
                    'module' => $this->canEditModuleState
                        && NgExtensions::owns($type, $element, '', Cast::int($row['client_id'] ?? 0)),
                    default => false,
                },
                'description' => $description !== '' ? $description : Text::_('COM_BREEZINGFORMSNG_NOT_AVAILABLE'),
                'category' => $this->getPluginCategory($group, $element),
            ];
        }

        return $plugins;
    }

    /** Only a web address is linked: the manifest of an extension is not trusted to hold anything else. */
    private function changelogUrl(string $url): string
    {
        $url = trim($url);

        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : '';
    }

    private function getPluginCategory(string $group, string $element): string
    {
        return match ($group) {
            'system' => Text::_('COM_BREEZINGFORMSNG_EXTENSION_CATEGORY_SYSTEM'),
            default => Text::_('COM_BREEZINGFORMSNG_EXTENSION_CATEGORY_OTHER'),
        };
    }

    #[\Override]
    protected function getDetailLabel(): ?string
    {
        return match ($this->getLayout()) {
            'extensions' => Text::_('COM_BREEZINGFORMSNG_ABOUT_EXTENSIONS'),
            'audit' => Text::_('COM_BREEZINGFORMSNG_ABOUT_AUDIT'),
            'statistics' => Text::_('COM_BREEZINGFORMSNG_TOOLS_STATISTICS_TITLE'),
            'libraries' => Text::_('COM_BREEZINGFORMSNG_TOOLS_LIBRARIES_TITLE'),
            'trash' => Text::_('COM_BREEZINGFORMSNG_TOOLS_TRASH_TITLE'),
            'log' => Text::_('COM_BREEZINGFORMSNG_TOOLS_LOG_TITLE'),
            'mcp' => Text::_('COM_BREEZINGFORMSNG_TOOLS_MCP_TITLE'),
            default => null,
        };
    }
}
