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

/** @var list<array<string, mixed>> $phpLibraries */
/** @var list<array<string, mixed>> $javascriptLibraries */
/** @var string $notAvailable */
/** @var Closure(mixed): string $escape */
/** @var Closure(array<string, mixed>): string $libraryName */
/** @var Closure(array<string, mixed>): string $libraryUse */
/** @var Closure(string, string): string $sortHeader */
/** @var Closure(string): string $formatLibraryDate */

/*
 * The Libraries tile and the lists it unfolds. Required by the About template (default.php), whose library lists and cell
 * helpers it uses: the Dashboard shows it in its Information section, the About screen below its header.
 */
?>
<div class="bf-libraries" id="bf-libraries">
    <button type="button" class="bf-tile w-100 text-start collapsed" id="bf-libraries-toggle"
        data-bs-toggle="collapse" data-bs-target="#bf-libraries-collapse"
        aria-expanded="false" aria-controls="bf-libraries-collapse">
        <span class="bf-tile__icon fa-solid fa-book" aria-hidden="true"></span>
        <span class="bf-tile__title" id="bf-libraries-title"><?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_TOOLS_LIBRARIES_TITLE'), ENT_QUOTES, 'UTF-8'); ?></span>
        <span class="bf-tile__desc"><?php echo htmlspecialchars(Text::plural('COM_BREEZINGFORMSNG_N_PHP_LIBRARIES', count($phpLibraries)) . ' · ' . Text::plural('COM_BREEZINGFORMSNG_N_JS_LIBRARIES', count($javascriptLibraries)), ENT_QUOTES, 'UTF-8'); ?></span>
    </button>
    <div id="bf-libraries-collapse" class="collapse">

    <div class="card mt-3">
        <div class="card-body p-0">
            <div class="bf-about-libraries" id="bf-about-php-libraries">
                <h4 class="h6 mb-0 bf-about-libraries-title">
                    <a href="#" id="bf-about-php-libraries-toggle" class="bf-collapse-toggle collapsed d-block text-decoration-none text-reset"
                        data-bs-toggle="collapse" data-bs-target="#bf-about-php-libraries-collapse"
                        aria-expanded="false" aria-controls="bf-about-php-libraries-collapse">
                        <span class="icon-chevron-down bf-collapse-icon" aria-hidden="true"></span> <?php echo Text::plural('COM_BREEZINGFORMSNG_N_PHP_LIBRARIES', count($phpLibraries)); ?>
                    </a>
                </h4>
                <div id="bf-about-php-libraries-collapse" class="collapse">
                    <div class="bf-about-libraries-body">
                        <?php if (empty($phpLibraries)) : ?>
                            <div class="alert alert-info mb-0">
                                <?php echo Text::_('COM_BREEZINGFORMSNG_PHP_LIBRARIES_NOT_AVAILABLE'); ?>
                            </div>
                        <?php else : ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-striped align-middle mb-0" data-bf-sortable-table>
                                    <thead>
                                    <tr>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_PHP_LIBRARY', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_PHP_LIBRARY_VERSION', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_LIBRARY_RELEASED', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_LIBRARY_LICENSE', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_LIBRARY_USE', 'text'); ?>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($phpLibraries as $library) : ?>
                                        <tr>
                                            <td><?php echo $libraryName($library); ?></td>
                                            <td><?php echo htmlspecialchars((string) (($library['version'] ?? '') !== '' ? $library['version'] : $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr((string) ($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($formatLibraryDate((string) ($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo $escape(($library['license'] ?? '') !== '' ? $library['license'] : $notAvailable); ?></td>
                                            <?php echo $libraryUse($library); ?>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-body p-0">
            <div class="bf-about-libraries" id="bf-about-js-libraries">
                <h4 class="h6 mb-0 bf-about-libraries-title">
                    <a href="#" id="bf-about-js-libraries-toggle" class="bf-collapse-toggle collapsed d-block text-decoration-none text-reset"
                        data-bs-toggle="collapse" data-bs-target="#bf-about-js-libraries-collapse"
                        aria-expanded="false" aria-controls="bf-about-js-libraries-collapse">
                        <span class="icon-chevron-down bf-collapse-icon" aria-hidden="true"></span> <?php echo Text::plural('COM_BREEZINGFORMSNG_N_JS_LIBRARIES', count($javascriptLibraries)); ?>
                    </a>
                </h4>
                <div id="bf-about-js-libraries-collapse" class="collapse">
                    <div class="bf-about-libraries-body">
                        <?php if (empty($javascriptLibraries)) : ?>
                            <div class="alert alert-info mb-0">
                                <?php echo Text::_('COM_BREEZINGFORMSNG_JS_LIBRARIES_NOT_AVAILABLE'); ?>
                            </div>
                        <?php else : ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-striped align-middle mb-0" data-bf-sortable-table>
                                    <thead>
                                    <tr>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_JS_LIBRARY', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_JS_LIBRARY_VERSION', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_LIBRARY_RELEASED', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_JS_LIBRARY_ASSETS', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_JS_LIBRARY_SOURCE', 'text'); ?>
                                        <?php echo $sortHeader('COM_BREEZINGFORMSNG_LIBRARY_LICENSE', 'text'); ?>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($javascriptLibraries as $library) : ?>
                                        <tr>
                                            <td><?php echo $libraryName($library); ?></td>
                                            <td><?php echo htmlspecialchars((string) ($library['version'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr((string) ($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($formatLibraryDate((string) ($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-break"><?php echo htmlspecialchars((string) ($library['assets'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <?php if (!empty($library['external'])) : ?>
                                                    <span class="bf-about-source-badge bf-about-source-badge--external"><?php echo htmlspecialchars((string) ($library['source'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php else : ?>
                                                    <?php echo htmlspecialchars((string) ($library['source'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $escape(($library['license'] ?? '') !== '' ? $library['license'] : $notAvailable); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
            </div>
    </div>
</div>
