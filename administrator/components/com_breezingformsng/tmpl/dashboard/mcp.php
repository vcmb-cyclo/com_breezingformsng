<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * Tools / AI assistants (MCP): the state of the MCP endpoint and its address.
 */

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $this */

/** @psalm-suppress InvalidScope */
$view = $this;
$mcpActive = $view->mcpEnabled && $view->mcpRouted;
$mcpEndpoint = Uri::root() . 'api/index.php/v1/breezingformsng/mcp';
$logo = Uri::root(true) . '/media/com_breezingformsng/images/mcp/';
$logoAlt = htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_LOGO_ALT'), ENT_QUOTES, 'UTF-8');
?>

<section class="card mt-3" id="bf-mcp-status" aria-labelledby="bf-mcp-status-title">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h5 mb-0" id="bf-mcp-status-title"><?= Text::_('COM_BREEZINGFORMSNG_CONFIG_MCP_FIELDSET'); ?></h2>
        <span class="d-flex align-items-center gap-2">
            <?php if ($mcpActive) : ?>
                <span class="badge bg-success" data-mcp-state="enabled">
                    <span class="icon-check" aria-hidden="true"></span>
                    <?= Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_ENABLED'); ?>
                </span>
            <?php else : ?>
                <span class="badge bg-secondary" data-mcp-state="disabled">
                    <span class="icon-times" aria-hidden="true"></span>
                    <?= Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_DISABLED'); ?>
                </span>
            <?php endif; ?>
            <?php if ($view->canConfigure) : ?>
                <a class="text-body" href="<?= Route::_('index.php?option=com_config&view=component&component=com_breezingformsng'); ?>"
                    title="<?= htmlspecialchars(Text::_('JOPTIONS'), ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="icon-cogs" aria-hidden="true"></span>
                    <span class="visually-hidden"><?= Text::_('JOPTIONS'); ?></span>
                </a>
            <?php endif; ?>
        </span>
    </div>
    <div class="card-body">
        <img class="bf-mcp-logo bf-mcp-logo--light mb-2" src="<?= $logo; ?>light.svg" width="1338" height="195" alt="<?= $logoAlt; ?>">
        <img class="bf-mcp-logo bf-mcp-logo--dark mb-2" src="<?= $logo; ?>dark.svg" width="1338" height="195" alt="<?= $logoAlt; ?>">
        <p>
            <?php if ($mcpActive) : ?>
                <?= Text::_('COM_BREEZINGFORMSNG_TOOLS_MCP_ENABLED_DESC'); ?>
            <?php elseif ($view->mcpEnabled) : ?>
                <?= Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_PLUGIN_DISABLED'); ?>
            <?php else : ?>
                <?= Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_DISABLED_DESC'); ?>
            <?php endif; ?>
        </p>
        <?php if ($mcpActive) : ?>
            <p class="small fw-bold mb-1" id="bf-mcp-endpoint-label"><?= Text::_('COM_BREEZINGFORMSNG_TOOLS_MCP_ENDPOINT'); ?></p>
            <code class="d-block p-3 mb-3 bg-body-tertiary border rounded" aria-labelledby="bf-mcp-endpoint-label"><?= htmlspecialchars($mcpEndpoint, ENT_QUOTES, 'UTF-8'); ?></code>
        <?php endif; ?>
        <p class="small text-body-secondary mb-0"><?= Text::_('COM_BREEZINGFORMSNG_MCP_STATUS_NOT_ENDORSED'); ?></p>
    </div>
</section>
