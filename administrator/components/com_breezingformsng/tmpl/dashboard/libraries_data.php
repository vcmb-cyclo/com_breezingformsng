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

/** @psalm-suppress ParadoxicalCondition The including Joomla template already checked _JEXEC; keep this file guarded too. */
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/*
 * The bundled libraries and the helpers that show them, shared by the Libraries tile and its screen.
 */

if (!function_exists('bf_about_read_json_file')) {
    /**
     * @param string $path
     * @return array<mixed>
     */
    function bf_about_read_json_file($path)
    {
        if (!is_file($path)) {
            return array();
        }

        $jsonData = @file_get_contents($path);

        if (!is_string($jsonData) || $jsonData === '') {
            return array();
        }

        $decoded = json_decode($jsonData, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return array();
        }

        return $decoded;
    }
}

if (!function_exists('bf_about_add_php_library')) {
    /**
     * @param array<string, array<string, mixed>> $indexedLibraries
     * @param string $name
     * @param string $version
     * @param bool $isDev
     * @param string $released
     * @param array<string, mixed> $details Licence, description and project address
     * @return void
     */
    function bf_about_add_php_library(&$indexedLibraries, $name, $version, $isDev, $released = '', $details = array())
    {
        $name = trim($name);
        $version = trim($version);
        $released = trim($released);

        if ($name === '') {
            return;
        }

        if (!isset($indexedLibraries[$name])) {
            $indexedLibraries[$name] = array(
                'name' => $name,
                'version' => $version,
                'released' => $released,
                'is_dev' => $isDev,
            ) + $details;
            return;
        }

        if ($indexedLibraries[$name]['version'] === '' && $version !== '') {
            $indexedLibraries[$name]['version'] = $version;
            $indexedLibraries[$name]['released'] = $released;
        }

        $indexedLibraries[$name]['is_dev'] = (bool) $indexedLibraries[$name]['is_dev'] && $isDev;
    }
}

if (!function_exists('bf_about_library_url')) {
    /**
     * The page of a library: only a secure web address from its package, else its Packagist page.
     *
     * @param string $name
     * @param array<string, mixed> $package
     * @return string
     */
    function bf_about_library_url($name, $package)
    {
        $source = is_array($package) && is_array($package['source'] ?? null) ? ($package['source']['url'] ?? '') : '';

        /** @psalm-suppress MissingExtensionRequirement ext-filter is required by Joomla itself. */
        foreach (array($package['homepage'] ?? '', preg_replace('/\.git$/', '', is_string($source) ? $source : '')) as $url) {
            if (is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return 'https://packagist.org/packages/' . implode('/', array_map('rawurlencode', explode('/', $name)));
    }
}

if (!function_exists('bf_about_add_library_use')) {
    /**
     * Tells how each library is used: asked for by BreezingForms NG, or needed by other libraries.
     *
     * @param array<string, array<string, mixed>> $libraries Indexed by name
     * @param list<string> $direct Names the component asks for
     * @return array<string, array<string, mixed>>
     */
    function bf_about_add_library_use($libraries, $direct)
    {
        foreach ($libraries as $name => $library) {
            $neededBy = array();

            foreach ($libraries as $other => $candidate) {
                if (in_array($name, (array) ($candidate['requires'] ?? array()), true)) {
                    $neededBy[] = $other;
                }
            }

            sort($neededBy);
            $libraries[$name]['direct'] = in_array($name, $direct, true);
            $libraries[$name]['needed_by'] = $neededBy;
        }

        return $libraries;
    }
}

if (!function_exists('bf_about_collect_php_libraries_from_installed_json')) {
    /**
     * @param array<string, array<string, mixed>> $indexedLibraries
     * @param string $installedJsonPath
     * @return void
     */
    function bf_about_collect_php_libraries_from_installed_json(&$indexedLibraries, $installedJsonPath)
    {
        $installedData = bf_about_read_json_file($installedJsonPath);

        if (!$installedData) {
            return;
        }

        $packages = array();

        if (isset($installedData['packages']) && is_array($installedData['packages'])) {
            $packages = $installedData['packages'];
        } else {
            $packages = $installedData;
        }

        foreach ($packages as $package) {
            if (!is_array($package)) {
                continue;
            }

            $name = Cast::string($package['name'] ?? '');
            $version = Cast::string($package['pretty_version'] ?? $package['version'] ?? '');
            $isDev = (bool) ($package['dev_requirement'] ?? false);

            $released = Cast::string($package['time'] ?? '');

            bf_about_add_php_library(
                $indexedLibraries,
                $name,
                $version,
                $isDev,
                $released,
                array(
                    'license' => implode(', ', array_filter((array) ($package['license'] ?? array()), 'is_string')),
                    'description' => trim(Cast::string($package['description'] ?? '')),
                    'url' => bf_about_library_url($name, $package),
                    'requires' => array_keys((array) ($package['require'] ?? array())),
                )
            );
        }
    }
}

if (!function_exists('bf_about_collect_php_library_from_composer_json')) {
    /**
     * @param array<string, array<string, mixed>> $indexedLibraries
     * @param string $composerJsonPath
     * @return void
     */
    function bf_about_collect_php_library_from_composer_json(&$indexedLibraries, $composerJsonPath)
    {
        $composerData = bf_about_read_json_file($composerJsonPath);

        if (!$composerData) {
            return;
        }

        $name = Cast::string($composerData['name'] ?? '');
        $version = Cast::string($composerData['version'] ?? '');
        $isDev = false;

        bf_about_add_php_library($indexedLibraries, $name, $version, $isDev);
    }
}

if (!function_exists('bf_about_get_php_libraries')) {
    /**
     * @return list<array<string, mixed>>
     */
    function bf_about_get_php_libraries()
    {
        $indexedLibraries = array();

        $vendorInstalled = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/vendor/composer/installed.json';

        bf_about_collect_php_libraries_from_installed_json($indexedLibraries, $vendorInstalled);

        $component = bf_about_read_json_file(JPATH_ADMINISTRATOR . '/components/com_breezingformsng/composer.json');
        $direct = array_keys((array) ($component['require'] ?? array()));

        $libraries = array_values(bf_about_add_library_use($indexedLibraries, $direct));

        usort($libraries, function ($a, $b) {
            return strcasecmp(Cast::string($a['name']), Cast::string($b['name']));
        });

        return $libraries;
    }
}

if (!function_exists('bf_about_extract_version_from_file')) {
    /**
     * @param string $filePath
     * @return string
     */
    function bf_about_extract_version_from_file($filePath)
    {
        if (!is_file($filePath)) {
            return '';
        }

        $contents = @file_get_contents($filePath, false, null, 0, 8192);

        if (!is_string($contents) || $contents === '') {
            return '';
        }

        $patterns = array(
            '/jsTree[\s\-]+v?([0-9]+(?:\.[0-9]+)*)/i',
            '/JQuery\s+([0-9A-Za-z\.\-]+)/i',
            '/version\s*[:=]\s*[\'"]([0-9A-Za-z\.\-]+)/i',
        );

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $contents, $matches)) {
                return trim($matches[1]);
            }
        }

        return '';
    }
}

if (!function_exists('bf_about_extract_release_date_from_file')) {
    /**
     * Release date (Y-m-d) written in the header comment of a bundled script, or '' when absent.
     *
     * @param string $filePath
     * @return string
     */
    function bf_about_extract_release_date_from_file($filePath)
    {
        if (!is_file($filePath)) {
            return '';
        }

        $contents = @file_get_contents($filePath, false, null, 0, 512);

        if (is_string($contents) && preg_match('/^\/\*!.*?\b(\d{4}-\d{2}-\d{2})\b/', $contents, $matches)) {
            return $matches[1];
        }

        return '';
    }
}

if (!function_exists('bf_about_format_library_date')) {
    /**
     * Format a library release date (ISO 8601) in the administrator language; '' when invalid.
     *
     * @param string $date
     * @return string
     */
    function bf_about_format_library_date($date)
    {
        $date = trim($date);

        if ($date === '') {
            return '';
        }

        try {
            /** @psalm-suppress MissingExtensionRequirement ext-intl is required by Joomla itself. */
            $formatted = (new \IntlDateFormatter(
                str_replace('-', '_', Factory::getApplication()->getLanguage()->getTag()),
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                'UTC',
                \IntlDateFormatter::GREGORIAN,
                'd MMM y'
            ))->format(new \DateTimeImmutable($date, new \DateTimeZone('UTC')));

            return is_string($formatted) ? $formatted : '';
        } catch (\Throwable) {
            return '';
        }
    }
}

if (!function_exists('bf_about_get_javascript_libraries')) {
    /**
     * @return list<array<string, mixed>>
     */
    function bf_about_get_javascript_libraries()
    {
        $notAvailable = Text::_('COM_BREEZINGFORMSNG_NOT_AVAILABLE');
        $bundledSource = Text::_('COM_BREEZINGFORMSNG_JS_LIBRARY_SOURCE_BUNDLED');
        $externalSource = Text::_('COM_BREEZINGFORMSNG_JS_LIBRARY_SOURCE_EXTERNAL');
        $basePath = JPATH_ADMINISTRATOR . '/components/com_breezingformsng/libraries/jquery/';
        $libraries = array();

        // The jQuery build shipped by Joomla carries no date: map the detected version to its release date.
        $knownReleaseDates = array(
            'jQuery' => array('3.7.1' => '2023-08-28'),
        );

        // Licence and project page: the bundled files do not all carry them.
        $knownProjects = array(
            'jQuery' => array('license' => 'MIT', 'url' => 'https://jquery.com/'),
            'jsTree' => array('license' => 'MIT', 'url' => 'https://www.jstree.com/'),
        );

        $candidates = array(
            array(
                'name' => 'jQuery',
                'script_path' => JPATH_ROOT . '/media/vendor/jquery/js/jquery.min.js',
                'css_path' => '',
            ),
            array(
                'name' => 'jsTree',
                'script_path' => $basePath . 'jstree3/jstree.min.js',
                'css_path' => $basePath . 'jstree3/themes/default/style.min.css',
            ),
        );

        foreach ($candidates as $candidate) {
            $scriptPath = $candidate['script_path'];

            if (!is_file($scriptPath)) {
                continue;
            }

            $version = bf_about_extract_version_from_file($scriptPath);
            $released = bf_about_extract_release_date_from_file($scriptPath);

            if ($released === '') {
                $released = $knownReleaseDates[$candidate['name']][ltrim($version, 'v')] ?? '';
            }

            $assets = 'JS';
            $cssPath = $candidate['css_path'];

            if ($cssPath !== '' && is_file($cssPath)) {
                $assets = 'JS + CSS';
            }

            $libraries[] = array(
                'name' => $candidate['name'],
                'version' => $version !== '' ? $version : $notAvailable,
                'released' => $released,
                'assets' => $assets,
                'source' => $bundledSource,
            ) + $knownProjects[$candidate['name']];
        }

        $libraries[] = array(
            'name' => 'Google reCAPTCHA',
            'version' => 'v2',
            'released' => '',
            'assets' => 'JS',
            'source' => $externalSource,
            'external' => true,
            // A service of Google: it has terms of use, no software licence.
            'license' => '',
            'url' => 'https://developers.google.com/recaptcha',
        );

        usort($libraries, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });

        return $libraries;
    }
}

$formatLibraryDate = bf_about_format_library_date(...);
$phpLibraries = bf_about_get_php_libraries();
$javascriptLibraries = bf_about_get_javascript_libraries();
$notAvailable = Text::_('COM_BREEZINGFORMSNG_NOT_AVAILABLE');
$escape = static fn (mixed $value): string => htmlspecialchars(Cast::string($value), ENT_QUOTES, 'UTF-8');
// The name opens the project page; its description shows as a tooltip.
$libraryName = static function (array $library) use ($escape): string {
    $name = $escape($library['name'] ?? '');

    if (($library['url'] ?? '') === '') {
        return $name;
    }

    return '<a href="' . $escape($library['url']) . '" target="_blank" rel="noopener noreferrer"'
        . (($library['description'] ?? '') !== '' ? ' title="' . $escape($library['description']) . '"' : '')
        . '>' . $name . '</a>';
};
// The use as an icon: its text is the tooltip, also read by screen readers.
$libraryUse = static function (array $library) use ($escape): string {
    [$order, $icon, $text] = match (true) {
        !empty($library['is_dev']) => [3, 'fa-screwdriver-wrench', Text::_('COM_BREEZINGFORMSNG_LIBRARY_USE_DEV')],
        !empty($library['direct']) || empty($library['needed_by'])
            => [1, 'fa-circle-check', Text::_('COM_BREEZINGFORMSNG_LIBRARY_USE_DIRECT')],
        default => [2, 'fa-link', Text::sprintf(
            'COM_BREEZINGFORMSNG_LIBRARY_USE_NEEDED',
            implode(', ', $library['needed_by'])
        )],
    };

    return '<td data-bf-sort-value="' . $order . '"><span class="d-inline-block position-relative" title="' . $escape($text) . '">'
        . '<span class="fa-solid ' . $icon . ' fa-fw" aria-hidden="true"></span>'
        . '<span class="visually-hidden">' . $escape($text) . '</span></span></td>';
};
$sortHeader = static fn (string $labelKey, string $type): string => '<th scope="col" aria-sort="none"><button type="button" '
    . 'class="btn btn-link p-0 text-reset text-decoration-none fw-bold" data-bf-table-sort="' . $type . '">'
    . htmlspecialchars(Text::_($labelKey), ENT_QUOTES, 'UTF-8') . '</button></th>';
