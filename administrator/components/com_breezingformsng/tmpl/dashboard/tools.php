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

defined("_JEXEC") or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $this */
/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $view */

/** @psalm-suppress InvalidScope */
$view = $this;
$mcpActive = $view->mcpEnabled && $view->mcpRouted;
/** @psalm-suppress InternalProperty The view is a class of this component, read by its own template. */
$canUseCode = $view->canUseCode;
/** @psalm-suppress InternalProperty The view is a class of this component, read by its own template. */
$canUseAdminTools = $view->canUseAdminTools;
/** @psalm-suppress InternalProperty The view is a class of this component, read by its own template. */
$canCreate = $view->canCreate;
$mcpLogo = Uri::root(true) . '/media/com_breezingformsng/images/mcp/';
$layoutUrl = static fn (string $layout): string => Route::_(
    'index.php?option=com_breezingformsng&view=packages&layout=' . $layout
);
$dashboardUrl = static fn (string $layout): string => Route::_(
    'index.php?option=com_breezingformsng&task=dashboard.display&view=dashboard&layout=' . $layout
);

// Maintenance includes a read-only summary alongside the actions.
$maintenanceTiles = [
    ['id' => 'bf-tools-audit', 'icon' => 'fa-wave-square', 'title' => 'COM_BREEZINGFORMSNG_ABOUT_AUDIT',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_AUDIT_DESC', 'form' => 'bf-tools-audit-form', 'async' => true],
    ['id' => 'bf-tools-antispam', 'icon' => 'fa-shield-halved', 'title' => 'COM_BREEZINGFORMSNG_ANTISPAM_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_SPAM_PERIODS', 'totals' => $view->spamTotals],
    ['id' => 'bf-tools-trash', 'icon' => 'fa-trash-can', 'title' => 'COM_BREEZINGFORMSNG_TOOLS_TRASH_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_TRASH_DESC', 'url' => $dashboardUrl('trash'), 'badge' => $view->trashedTotal],
    ['id' => 'bf-tools-log', 'icon' => 'fa-file-lines', 'title' => 'COM_BREEZINGFORMSNG_TOOLS_LOG_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_LOG_DESC', 'url' => $dashboardUrl('log')],
    ['id' => 'bf-tools-mcp', 'logo' => true, 'title' => 'COM_BREEZINGFORMSNG_TOOLS_MCP_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_MCP_DESC', 'url' => $dashboardUrl('mcp'), 'state' => $mcpActive],
];
$developmentTiles = [
    ['id' => 'bf-tools-scripts', 'icon' => 'fa-file-code', 'title' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_SCRIPTS',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_SCRIPTS_DESC', 'url' => Route::_('index.php?option=com_breezingformsng&view=scripts'),
        'add' => ['url' => Route::_('index.php?option=com_breezingformsng&task=script.add'), 'label' => 'COM_BREEZINGFORMSNG_MENUS_NEW_SCRIPT']],
    ['id' => 'bf-tools-pieces', 'icon' => 'fa-puzzle-piece', 'title' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_PIECES',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_PIECES_DESC', 'url' => Route::_('index.php?option=com_breezingformsng&view=pieces'),
        'add' => ['url' => Route::_('index.php?option=com_breezingformsng&task=piece.add'), 'label' => 'COM_BREEZINGFORMSNG_MENUS_NEW_PIECE']],
    ['id' => 'bf-tools-integrator', 'icon' => 'fa-plug', 'title' => 'COM_BREEZINGFORMSNG_INTEGRATOR',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_INTEGRATOR_DESC', 'url' => Route::_('index.php?option=com_breezingformsng&view=integrator'),
        'add' => ['url' => Route::_('index.php?option=com_breezingformsng&task=integrator.edit'), 'label' => 'COM_BREEZINGFORMSNG_MENUS_NEW_INTEGRATION']],
];
$informationTiles = [
    ['id' => 'bf-tools-statistics', 'icon' => 'fa-chart-column', 'title' => 'COM_BREEZINGFORMSNG_TOOLS_STATISTICS_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_STATISTICS_DESC', 'url' => $dashboardUrl('statistics')],
];
$packageTiles = [
    ['id' => 'bf-tools-export', 'layout' => 'export', 'label' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_EXPORT',
        'icon' => 'fa-file-export', 'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_EXPORT_DESC'],
    ['id' => 'bf-tools-install', 'layout' => 'import', 'label' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_INSTALL',
        'icon' => 'fa-arrow-up-from-bracket', 'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_INSTALL_DESC'],
    ['id' => 'bf-tools-manage', 'layout' => 'update', 'label' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_MANAGE',
        'icon' => 'fa-cubes', 'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_MANAGE_DESC'],
];

$utilityTiles = [
    ['id' => 'bf-tools-hidden-validation', 'icon' => 'fa-wrench', 'title' => 'COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_TITLE',
        'desc' => 'COM_BREEZINGFORMSNG_HIDDEN_VALIDATION_DESC', 'url' => Route::_('index.php?option=com_breezingformsng&task=hiddenvalidation.display')],
    ['id' => 'bf-tools-samples', 'layout' => 'samples', 'label' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_SAMPLES',
        'icon' => 'fa-lightbulb', 'desc' => 'COM_BREEZINGFORMSNG_TOOLS_TILE_SAMPLES_DESC'],
];

/** A read-only summary, a link or a submit button for actions requiring a POST. */
$renderTile = static function (array $tile) use ($layoutUrl, $mcpLogo): string {
    $classes = 'bf-tile' . (!empty($tile['danger']) ? ' bf-tile--danger' : '');
    $title = htmlspecialchars(Text::_($tile['title'] ?? $tile['label']), ENT_QUOTES, 'UTF-8');
    $description = Text::_($tile['desc']);
    $desc = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
    $badge = '';

    // Counted in the background, so that the page is not slowed down: the script fills it in.
    if (!empty($tile['async'])) {
        $badge = '<span class="bf-tile__badge badge bg-secondary" data-bf-audit-badge>'
            . '<span class="spinner-border spinner-border-sm" role="status">'
            . '<span class="visually-hidden">' . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_AUDIT_LOADING'), ENT_QUOTES, 'UTF-8')
            . '</span></span></span>';
    }

    if (!empty($tile['badge'])) {
        $badge = '<span class="bf-tile__badge badge bg-danger" data-trash-count="' . (int) $tile['badge'] . '">'
            . number_format((int) $tile['badge'], 0, '.', ' ') . '<span class="visually-hidden"> – '
            . htmlspecialchars(Text::plural('COM_BREEZINGFORMSNG_TOOLS_TRASH_TOTAL', (int) $tile['badge']), ENT_QUOTES, 'UTF-8')
            . '</span></span>';
    }

    // The state of a switchable feature: green when it works, grey when it does not.
    if (array_key_exists('state', $tile)) {
        $badge = $tile['state']
            ? '<span class="bf-tile__badge badge bg-success" data-mcp-state="enabled">'
                . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_ENABLED'), ENT_QUOTES, 'UTF-8') . '</span>'
            : '<span class="bf-tile__badge badge bg-secondary" data-mcp-state="disabled">'
                . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_DISABLED'), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    // The mark of the MCP logo, shown as the official files give it (light and dark variants), cropped by the CSS.
    $icon = !empty($tile['logo'])
        ? '<span class="bf-tile__icon bf-tile__icon--logo" aria-hidden="true">'
            . '<img class="bf-mcp-logo bf-mcp-logo--light" src="' . $mcpLogo . 'light.svg" alt="">'
            . '<img class="bf-mcp-logo bf-mcp-logo--dark" src="' . $mcpLogo . 'dark.svg" alt=""></span>'
        : '<span class="bf-tile__icon fa-solid ' . $tile['icon'] . '" aria-hidden="true"></span>';

    if (isset($tile['totals'])) {
        $desc = '';
        foreach (array_slice(explode('|', $description), 0, 3) as $index => $period) {
            $desc .= '<span>' . htmlspecialchars(trim($period), ENT_QUOTES, 'UTF-8')
                . ' <strong>' . (int) ($tile['totals'][$index] ?? 0) . '</strong></span>';
        }
        $desc .= '<small>' . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_SPAM_CAPTION'), ENT_QUOTES, 'UTF-8') . '</small>';
    }

    $inner = $badge . $icon
        . '<span class="bf-tile__title">' . $title . '</span>'
        . '<span class="bf-tile__desc">' . $desc . '</span>';

    if (isset($tile['totals'])) {
        return '<div id="' . $tile['id'] . '" class="' . $classes . '" title="'
            . htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_SPAM_PERIODS_DESC'), ENT_QUOTES, 'UTF-8') . '">' . $inner . '</div>';
    }

    if (isset($tile['form'])) {
        return '<button type="submit" form="' . $tile['form'] . '" id="' . $tile['id'] . '" class="' . $classes . '">' . $inner . '</button>';
    }

    $url = $tile['url'] ?? $layoutUrl($tile['layout']);

    return '<a id="' . $tile['id'] . '" class="' . $classes . '" href="' . $url . '">' . $inner . '</a>';
};
?>
<div class="row g-3">
    <div class="col-lg-6 d-flex flex-column gap-3">
        <?php if ($canUseAdminTools) : ?>
        <section class="card" id="bf-tools-maintenance" aria-labelledby="bf-tools-maintenance-title">
            <div class="card-body">
                <h2 class="h5" id="bf-tools-maintenance-title"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_MAINTENANCE_TITLE'); ?></h2>
                <form action="<?= Route::_('index.php?option=com_breezingformsng&task=dashboard.runAudit'); ?>" method="post" id="bf-tools-audit-form" class="d-none"
                    data-bf-summary-url="<?= Route::_('index.php?option=com_breezingformsng&task=dashboard.auditSummary&format=json', false); ?>">
                    <?= Cast::string(HTMLHelper::_('form.token')); ?>
                </form>
                <div class="bf-tiles">
                    <?php foreach ($maintenanceTiles as $tile) : ?>
                        <?= $renderTile($tile); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($canUseAdminTools) : ?>
        <section class="card" id="bf-tools-packages" aria-labelledby="bf-tools-packages-title">
            <div class="card-body">
                <div class="bf-section-head">
                    <h2 class="h5" id="bf-tools-packages-title"><?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_PACKAGES_TITLE'), ENT_QUOTES, 'UTF-8'); ?></h2>
                    <p class="text-muted"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_PACKAGES_DESC'); ?></p>
                </div>
                <div class="bf-tiles">
                    <?php foreach ($packageTiles as $tile) : ?>
                        <?= $renderTile($tile); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($canUseCode) : ?>
        <section class="card" id="bf-tools-development" aria-labelledby="bf-tools-development-title">
            <div class="card-body">
                <h2 class="h5" id="bf-tools-development-title"><?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_DEVELOPMENT_TITLE'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <div class="bf-tiles">
                    <?php foreach ($developmentTiles as $tile) : ?>
                        <?php if (!$canCreate) : ?>
                            <?= $renderTile($tile); ?>
                        <?php else : ?>
                            <?php $addLabel = htmlspecialchars(Text::_($tile['add']['label']), ENT_QUOTES, 'UTF-8'); ?>
                            <div class="bf-tile-wrap">
                                <?= $renderTile($tile); ?>
                                <a id="<?= $tile['id']; ?>-add" class="bf-tile-add" href="<?= $tile['add']['url']; ?>" title="<?= $addLabel; ?>" aria-label="<?= $addLabel; ?>">
                                    <span class="fa-solid fa-plus" aria-hidden="true"></span>
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($canUseAdminTools) : ?>
        <section class="card" id="bf-tools-information" aria-labelledby="bf-tools-information-title">
            <div class="card-body">
                <h2 class="h5" id="bf-tools-information-title"><?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_INFORMATION_TITLE'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <div class="bf-tiles">
                    <?php foreach ($informationTiles as $tile) : ?>
                        <?= $renderTile($tile); ?>
                    <?php endforeach; ?>
                    <?php
                    /** @psalm-suppress MissingFile Joomla resolves this administrator component path at runtime. */
                    require JPATH_COMPONENT_ADMINISTRATOR . '/tmpl/dashboard/default_libraries.php';
                    ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($canUseAdminTools) : ?>
        <section class="card" id="bf-tools-utilities" aria-labelledby="bf-tools-utilities-title">
            <div class="card-body">
                <h2 class="h5" id="bf-tools-utilities-title"><?= htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_UTILITIES_TITLE'), ENT_QUOTES, 'UTF-8'); ?></h2>
                <div class="bf-tiles">
                    <?= $renderTile($utilityTiles[0]); ?>
                    <?= $renderTile($utilityTiles[1]); ?>
                </div>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>
