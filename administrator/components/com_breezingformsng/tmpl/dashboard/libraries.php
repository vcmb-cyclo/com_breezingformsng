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

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/*
 * Information / Libraries: the PHP and JavaScript libraries shipped with the component.
 */

/** @psalm-suppress MissingFile Joomla resolves this administrator component path at runtime. */
require __DIR__ . '/libraries_data.php';

/** @var list<array<string, mixed>> $phpLibraries */
/** @var list<array<string, mixed>> $javascriptLibraries */
/** @var string $notAvailable */
/** @var Closure(mixed): string $escape */
/** @var Closure(array<string, mixed>): string $libraryName */
/** @var Closure(array<string, mixed>): string $libraryUse */
/** @var Closure(string, string): string $sortHeader */
/** @var Closure(string): string $formatLibraryDate */
?>

    <div class="card mt-3">
        <div class="card-body p-0">
            <div class="bf-about-libraries" id="bf-about-php-libraries">
                <h2 class="h5 bf-about-libraries-title"><?php echo Text::plural('COM_BREEZINGFORMSNG_N_PHP_LIBRARIES', count($phpLibraries)); ?></h2>
                <div>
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
                                            <td><?php echo htmlspecialchars(Cast::string(($library['version'] ?? '') !== '' ? $library['version'] : $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr(Cast::string($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($formatLibraryDate(Cast::string($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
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
                <h2 class="h5 bf-about-libraries-title"><?php echo Text::plural('COM_BREEZINGFORMSNG_N_JS_LIBRARIES', count($javascriptLibraries)); ?></h2>
                <div>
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
                                            <td><?php echo htmlspecialchars(Cast::string($library['version'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr(Cast::string($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($formatLibraryDate(Cast::string($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-break"><?php echo htmlspecialchars(Cast::string($library['assets'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <?php if (!empty($library['external'])) : ?>
                                                    <span class="bf-about-source-badge bf-about-source-badge--external"><?php echo htmlspecialchars(Cast::string($library['source'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?></span>
                                                <?php else : ?>
                                                    <?php echo htmlspecialchars(Cast::string($library['source'] ?? $notAvailable), ENT_QUOTES, 'UTF-8'); ?>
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
