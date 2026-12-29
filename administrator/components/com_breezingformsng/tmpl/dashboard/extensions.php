<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $this */
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

$plugins = $this->plugins;
$sortHeader = static fn (string $labelKey, string $type, string $class = ''): string => '<th scope="col"'
    . ($class !== '' ? ' class="' . $class . '"' : '') . ' aria-sort="none"><button type="button" '
    . 'class="btn btn-link p-0 text-reset text-decoration-none fw-bold" data-bf-table-sort="' . $type . '">'
    . htmlspecialchars(Text::_($labelKey), ENT_QUOTES, 'UTF-8') . '</button></th>';
?>
<div class="card">
    <div class="card-header">
        <div>
            <h2 class="h5 mb-1"><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_EXTENSIONS_TITLE'); ?></h2>
            <p class="text-muted mb-0"><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_EXTENSIONS_DESC'); ?></p>
        </div>
    </div>
    <div class="card-body">
        <?php if ($plugins === []) : ?>
            <div class="alert alert-info mb-0">
                <?php echo Text::_('COM_BREEZINGFORMSNG_PLUGINS_NOT_AVAILABLE'); ?>
            </div>
        <?php else : ?>
            <div class="table-responsive">
                <table id="bf-extensions-table" class="table table-sm table-striped align-middle mb-0" data-bf-sortable-table>
                    <thead>
                    <tr>
                        <?php echo $sortHeader('JGRID_HEADING_ID', 'number', 'w-1 text-center'); ?>
                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_ABOUT_EXTENSION_NAME', 'text', 'bf-extension-name'); ?>
                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_ABOUT_EXTENSION_TYPE', 'text'); ?>
                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_ABOUT_EXTENSION_CATEGORY', 'text'); ?>
                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_PLUGIN_STATUS', 'number', 'text-center'); ?>
                        <?php echo $sortHeader('JGLOBAL_DESCRIPTION', 'text', 'bf-extension-description-column'); ?>
                        <?php echo $sortHeader('JVERSION', 'text'); ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($plugins as $plugin) : ?>
                        <?php
                        $pluginId = Cast::int($plugin['id'] ?? 0);
                        $isPlugin = ($plugin['type'] ?? 'plugin') === 'plugin';
                        $pluginEditUrl = $isPlugin && $pluginId > 0
                            ? Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $pluginId, false)
                            : '';
                        ?>
                        <tr>
                            <td class="text-center" data-bf-sort-value="<?php echo $pluginId; ?>"><?php echo $pluginId; ?></td>
                            <th scope="row">
                                <?php if ($pluginEditUrl !== '') : ?>
                                    <a href="<?php echo htmlspecialchars($pluginEditUrl, ENT_QUOTES, 'UTF-8'); ?>">
                                        <strong><?php echo htmlspecialchars(Cast::string($plugin['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </a>
                                <?php else : ?>
                                    <strong><?php echo htmlspecialchars(Cast::string($plugin['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong>
                                <?php endif; ?>
                                <span class="text-muted small d-block">
                                    <?php echo $isPlugin ? htmlspecialchars(Cast::string($plugin['group'] ?? ''), ENT_QUOTES, 'UTF-8') . ' /' : ''; ?>
                                    <?php echo htmlspecialchars(Cast::string($plugin['element'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </th>
                            <td><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_EXTENSION_TYPE_' . strtoupper(Cast::string($plugin['type'] ?? 'plugin'))); ?></td>
                            <td><?php echo htmlspecialchars(Cast::string($plugin['category'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php $isEnabled = !empty($plugin['enabled']); ?>
                            <td class="text-center" data-bf-sort-value="<?php echo $isEnabled ? 1 : 0; ?>">
                                <?php if (!empty($plugin['canToggle']) && $pluginId > 0) : ?>
                                    <button type="button"
                                        class="tbody-icon js-bf-form-state<?php echo $isEnabled ? ' active' : ''; ?>"
                                        data-item-task="dashboard.setPluginState"
                                        data-item-form-id="<?php echo $pluginId; ?>"
                                        data-state-type="published"
                                        title="<?php echo Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>"
                                        aria-pressed="<?php echo $isEnabled ? 'true' : 'false'; ?>"
                                        aria-label="<?php echo Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>">
                                        <span class="<?php echo $isEnabled ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                    </button>
                                <?php else : ?>
                                    <span class="tbody-icon<?php echo $isEnabled ? ' active' : ''; ?>"
                                        title="<?php echo Text::_($isEnabled ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>">
                                        <span class="<?php echo $isEnabled ? 'icon-publish' : 'icon-unpublish'; ?>" aria-hidden="true"></span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $pluginDescription = htmlspecialchars(Cast::string($plugin['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                <div class="bf-extension-description" title="<?php echo $pluginDescription; ?>"><?php echo $pluginDescription; ?></div>
                            </td>
                            <td>
                                <?php $pluginVersion = Cast::string($plugin['version'] ?? ''); ?>
                                <?php if ($pluginVersion !== '' && $this->canViewChangelog && ($plugin['changelogUrl'] ?? '') !== '' && $pluginId > 0) : ?>
                                    <?php
                                    // Same dialog as the Installer's Manage screen: the version opens its changelog, in colour.
                                    $changelogDialog = [
                                        'popupType' => 'ajax',
                                        'textHeader' => Text::sprintf('COM_INSTALLER_CHANGELOG_TITLE', Cast::string($plugin['name'] ?? ''), $pluginVersion),
                                        'src' => Route::_('index.php?option=com_installer&task=manage.loadChangelogRaw&eid=' . $pluginId . '&source=manage&format=raw', false),
                                        'width' => '800px',
                                        'height' => 'fit-content',
                                    ];
                                    ?>
                                    <button type="button" class="btn btn-info btn-sm"
                                        data-joomla-dialog="<?php echo htmlspecialchars(json_encode($changelogDialog, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($pluginVersion, ENT_QUOTES, 'UTF-8'); ?>
                                    </button>
                                <?php else : ?>
                                    <?php echo htmlspecialchars($pluginVersion, ENT_QUOTES, 'UTF-8'); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
