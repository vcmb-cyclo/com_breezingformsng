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

/** @psalm-suppress ParadoxicalCondition The including template has already made this check. */
defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var list<array<string, mixed>> $phpLibraries */
/** @var list<array<string, mixed>> $javascriptLibraries */

/*
 * The Libraries tile, which opens the Libraries screen. Required by the Dashboard template (default.php),
 * whose library lists it counts.
 */
?>
<a class="bf-tile" id="bf-tools-libraries" href="<?php echo Route::_('index.php?option=com_breezingformsng&task=dashboard.display&view=dashboard&layout=libraries'); ?>">
    <span class="bf-tile__icon fa-solid fa-book" aria-hidden="true"></span>
    <span class="bf-tile__title"><?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_LIBRARIES_TITLE'), ENT_QUOTES, 'UTF-8'); ?></span>
    <span class="bf-tile__desc"><?php echo htmlspecialchars(Text::plural('COM_BREEZINGFORMSNG_N_PHP_LIBRARIES', count($phpLibraries)) . ' · ' . Text::plural('COM_BREEZINGFORMSNG_N_JS_LIBRARIES', count($javascriptLibraries)), ENT_QUOTES, 'UTF-8'); ?></span>
</a>
