<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $this */
/** @var \Vcmb\Component\BreezingformsNG\Administrator\View\Dashboard\HtmlView $this */

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Service\DatabaseRepairService;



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

if (!function_exists('bf_about_get_version_information')) {
    /**
     * @return array{version: string, creationDate: string, author: string, copyright: string, license: string, buildType: string, buildTimestamp: string}
     */
    function bf_about_get_version_information()
    {
        $versionInformation = array(
            'version' => '',
            'creationDate' => '',
        'author' => '',
        'copyright' => '',
        'license' => '',
        'buildType' => '',
        'buildTimestamp' => '',
        );

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_breezingformsng'));

            $db->setQuery($query);
            $manifestCache = (string) $db->loadResult();

            if ($manifestCache !== '') {
                $manifestData = json_decode($manifestCache, true);

                if (json_last_error() === JSON_ERROR_NONE && is_array($manifestData)) {
                    $versionInformation['version'] = (string) ($manifestData['version'] ?? '');
                    $versionInformation['creationDate'] = (string) ($manifestData['creationDate'] ?? '');
                    $versionInformation['author'] = (string) ($manifestData['author'] ?? '');
                    $versionInformation['copyright'] = (string) ($manifestData['copyright'] ?? '');
                    $versionInformation['license'] = (string) ($manifestData['license'] ?? '');
                    $versionInformation['buildType'] = (string) ($manifestData['buildType'] ?? '');
                    $versionInformation['buildTimestamp'] = (string) ($manifestData['buildTimestamp'] ?? '');
                }
            }
        } catch (Throwable $e) {
            // Fallback to local manifest files.
        }

        if (!array_filter($versionInformation, static fn(string $value): bool => $value === '')) {
            return $versionInformation;
        }

        $manifestPaths = array(
            JPATH_ADMINISTRATOR . '/components/com_breezingformsng/breezingformsng.xml',
        );

        foreach ($manifestPaths as $manifestPath) {
            if (!is_file($manifestPath)) {
                continue;
            }

            $manifest = @simplexml_load_file($manifestPath);

            if (!$manifest instanceof SimpleXMLElement) {
                continue;
            }

            $versionInformation['version'] = (string) ($manifest->version ?? '');
            $versionInformation['creationDate'] = (string) ($manifest->creationDate ?? '');
            $versionInformation['author'] = (string) ($manifest->author ?? '');
            $versionInformation['copyright'] = (string) ($manifest->copyright ?? '');
            $versionInformation['license'] = (string) ($manifest->license ?? '');
            $versionInformation['buildType'] = (string) ($manifest->buildType ?? '');
            $versionInformation['buildTimestamp'] = (string) ($manifest->buildTimestamp ?? '');
            break;
        }

        return $versionInformation;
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
        $name = trim((string) $name);
        $version = trim((string) $version);
        $released = trim((string) $released);

        if ($name === '') {
            return;
        }

        if (!isset($indexedLibraries[$name])) {
            $indexedLibraries[$name] = array(
                'name' => $name,
                'version' => $version,
                'released' => $released,
                'is_dev' => (bool) $isDev,
            ) + $details;
            return;
        }

        if ($indexedLibraries[$name]['version'] === '' && $version !== '') {
            $indexedLibraries[$name]['version'] = $version;
            $indexedLibraries[$name]['released'] = $released;
        }

        $indexedLibraries[$name]['is_dev'] = (bool) $indexedLibraries[$name]['is_dev'] && (bool) $isDev;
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
        $source = $package['source']['url'] ?? '';

        foreach (array($package['homepage'] ?? '', preg_replace('/\.git$/', '', is_string($source) ? $source : '')) as $url) {
            if (is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return 'https://packagist.org/packages/' . implode('/', array_map('rawurlencode', explode('/', (string) $name)));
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
                    $neededBy[] = (string) $other;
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
        } elseif (is_array($installedData)) {
            $packages = $installedData;
        }

        foreach ($packages as $package) {
            if (!is_array($package)) {
                continue;
            }

            $name = (string) ($package['name'] ?? '');
            $version = (string) ($package['pretty_version'] ?? $package['version'] ?? '');
            $isDev = (bool) ($package['dev_requirement'] ?? false);

            $released = (string) ($package['time'] ?? '');

            bf_about_add_php_library(
                $indexedLibraries,
                $name,
                $version,
                $isDev,
                $released,
                array(
                    'license' => implode(', ', array_filter((array) ($package['license'] ?? array()), 'is_string')),
                    'description' => trim((string) ($package['description'] ?? '')),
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

        $name = (string) ($composerData['name'] ?? '');
        $version = (string) ($composerData['version'] ?? '');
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
            return strcasecmp((string) $a['name'], (string) $b['name']);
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
                return trim((string) $matches[1]);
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
        $date = trim((string) $date);

        if ($date === '') {
            return '';
        }

        try {
            return (new \IntlDateFormatter(
                str_replace('-', '_', Factory::getApplication()->getLanguage()->getTag()),
                \IntlDateFormatter::NONE,
                \IntlDateFormatter::NONE,
                'UTC',
                \IntlDateFormatter::GREGORIAN,
                'd MMM y'
            ))->format(new \DateTimeImmutable($date, new \DateTimeZone('UTC'))) ?: '';
        } catch (\Throwable) {
            return '';
        }
    }
}

if (!function_exists('bf_about_get_javascript_libraries')) {
    /**
     * @return list<array{name: string, version: string, released: string, assets: string, source: string}>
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
            $scriptPath = (string) $candidate['script_path'];

            if (!is_file($scriptPath)) {
                continue;
            }

            $version = bf_about_extract_version_from_file($scriptPath);
            $released = bf_about_extract_release_date_from_file($scriptPath);

            if ($released === '') {
                $released = (string) ($knownReleaseDates[(string) $candidate['name']][ltrim($version, 'v')] ?? '');
            }

            $assets = 'JS';
            $cssPath = (string) $candidate['css_path'];

            if ($cssPath !== '' && is_file($cssPath)) {
                $assets = 'JS + CSS';
            }

            $libraries[] = array(
                'name' => (string) $candidate['name'],
                'version' => $version !== '' ? $version : $notAvailable,
                'released' => $released,
                'assets' => $assets,
                'source' => $bundledSource,
            ) + $knownProjects[(string) $candidate['name']];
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
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $libraries;
    }
}

$versionInformation = bf_about_get_version_information();
$phpLibraries = bf_about_get_php_libraries();
$javascriptLibraries = bf_about_get_javascript_libraries();
$notAvailable = Text::_('COM_BREEZINGFORMSNG_NOT_AVAILABLE');
$escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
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

$versionValue = $versionInformation['version'] !== '' ? $versionInformation['version'] : $notAvailable;
$creationDateValue = $versionInformation['creationDate'] !== '' ? $versionInformation['creationDate'] : $notAvailable;
$copyrightValue = $versionInformation['copyright'] !== '' ? $versionInformation['copyright'] : $notAvailable;
$licenseValue = trim((string) ($versionInformation['license'] ?? ''));
$buildTypeValue = strtolower(trim((string) ($versionInformation['buildType'] ?? '')));
$isProductionBuild = $buildTypeValue === 'production';
$buildTypeLabel = Text::_($isProductionBuild
    ? 'COM_BREEZINGFORMSNG_PRODUCTION_BUILD_LABEL'
    : 'COM_BREEZINGFORMSNG_DEV_BUILD_LABEL');
$formatBuildTimestamp = static function (string $timestamp): string {
    if ($timestamp === '') {
        return '';
    }

    try {
        return (new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s T');
    } catch (\Throwable) {
        return '';
    }
};
$buildTimestampDisplay = $isProductionBuild
    ? $formatBuildTimestamp(trim((string) ($versionInformation['buildTimestamp'] ?? '')))
    : '';
$buildTypeDisplay = $buildTimestampDisplay !== '' ? $buildTypeLabel . ' · ' . $buildTimestampDisplay : $buildTypeLabel;
$genericLicenseValues = array('gpl', 'gnu/gpl', 'gnu/gpl v2 or later');

if ($licenseValue === '' || in_array(strtolower($licenseValue), $genericLicenseValues, true)) {
    $licenseValue = Text::_('COM_BREEZINGFORMSNG_LICENSE_FALLBACK');
}

$licenseUrl = 'https://www.gnu.org/licenses/gpl-2.0.html';
$licenseShortValue = preg_match('/gpl|general public license/i', $licenseValue) === 1
    ? Text::_('COM_BREEZINGFORMSNG_LICENSE_SHORT')
    : $licenseValue;

$creationDateDisplay = $creationDateValue;

if ($versionInformation['creationDate'] !== '') {
    try {
        $creationDateDisplay = (new \IntlDateFormatter(
            str_replace('-', '_', Factory::getApplication()->getLanguage()->getTag()),
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::GREGORIAN,
            'd MMMM y'
        ))->format(new \DateTimeImmutable($versionInformation['creationDate'], new \DateTimeZone('UTC'))) ?: $creationDateValue;
    } catch (\Throwable) {
        $creationDateDisplay = $creationDateValue;
    }
}

$authorDisplay = Text::_('COM_BREEZINGFORMSNG_AUTHORS_VALUE');
$copyrightLegend = $copyrightValue;

if (preg_match('/(\d{4})(?:\s*[-–]\s*(\d{4}))?/u', $copyrightValue, $copyrightYears) === 1) {
    $copyrightLegend = '© ' . $copyrightYears[1] . (isset($copyrightYears[2]) && $copyrightYears[2] !== $copyrightYears[1] ? '–' . $copyrightYears[2] : '');
}
$vcmbUrl = 'https://breezingforms-ng.vcmb.fr';
$githubUrl = 'https://github.com/vcmb-cyclo/com_breezingformsng';
$githubOwner = 'vcmb-cyclo';
$githubRepo = 'com_breezingformsng';
$aboutDescription = Text::_('COM_BREEZINGFORMSNG_ABOUT_DESC');

HTMLHelper::_('bootstrap.collapse');
?>

<form action="index.php?option=com_breezingformsng&task=dashboard.display&amp;view=dashboard" method="post" name="adminForm" id="adminForm">
    <div class="bf-about-restore" data-bf-about-restore hidden>
        <button type="button" class="btn btn-sm bf-about-show" data-bf-about-show
            aria-label="<?php echo htmlspecialchars(Text::_('JSHOW'), ENT_QUOTES, 'UTF-8'); ?>"
            title="<?php echo htmlspecialchars(Text::_('JSHOW') . ' – ' . Text::_('COM_BREEZINGFORMSNG_VERSION_INFORMATION'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="icon-info-circle" aria-hidden="true"></span>
        </button>
    </div>
    <div class="bf-about-top mt-1" data-bf-about-top>
        <button type="button" class="btn-close bf-about-close" data-bf-about-hide
            aria-label="<?php echo htmlspecialchars(Text::_('JHIDE'), ENT_QUOTES, 'UTF-8'); ?>"
            title="<?php echo htmlspecialchars(Text::_('JHIDE'), ENT_QUOTES, 'UTF-8'); ?>"></button>
        <div class="bf-about-intro">
            <div class="bf-about-intro-media">
                <img
                    src="<?php echo htmlspecialchars(Uri::root(true) . '/media/com_breezingformsng/images/bf_logo.png', ENT_QUOTES, 'UTF-8'); ?>"
                    alt="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT'), ENT_QUOTES, 'UTF-8'); ?>"
                    class="img-fluid"
                    style="max-width: 150px; height: auto;"
                    loading="lazy"
                />
                <button
                    type="button"
                    class="bf-about-easter-egg-hotspot"
                    data-bf-easter-egg-hotspot
                    aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT'), ENT_QUOTES, 'UTF-8'); ?>"
                ></button>
            </div>
            <div class="bf-about-intro-content">
                <p class="mb-0">
                    <?php echo $aboutDescription; ?>
                </p>
                <div class="bf-about-intro-links">
                    <a class="bf-about-intro-link bf-about-intro-link--vcmb" href="<?php echo htmlspecialchars($vcmbUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_BREEZINGFORMSNG_VCMB_LINK'); ?></a>
                    <a class="bf-about-intro-link bf-about-intro-link--github" data-bf-github-stars="<?php echo htmlspecialchars($githubOwner . '/' . $githubRepo, ENT_QUOTES, 'UTF-8'); ?>" href="<?php echo htmlspecialchars($githubUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_BREEZINGFORMSNG_GITHUB_LINK'); ?><span class="bf-about-github-stars" hidden title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_GITHUB_STARS'), ENT_QUOTES, 'UTF-8'); ?>"><span aria-hidden="true">★</span> <span data-bf-github-stars-count></span></span></a>
                </div>
            </div>
        </div>

    <div class="card bf-about-version-accordion">
        <div class="bf-about-version-header">
            <h3 class="h5 mb-0 bf-about-version-title">
                <button type="button" id="bf-about-version-toggle" class="bf-collapse-toggle collapsed btn p-0 border-0 bg-transparent text-reset text-start d-flex align-items-center gap-2"
                    data-bs-toggle="collapse" data-bs-target="#bf-about-version-collapse"
                    aria-expanded="false" aria-controls="bf-about-version-collapse"
                    title="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_VERSION_INFORMATION'), ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="icon-chevron-down bf-collapse-icon" aria-hidden="true"></span>
                    <span class="bf-about-platform-badge bf-about-platform-badge--version"><?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_VERSION_LABEL') . ' ' . $versionValue, ENT_QUOTES, 'UTF-8'); ?></span>
                </button>
            </h3>
            <span class="bf-about-platform-badges" aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_BADGES_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
                <span class="bf-about-platform-badge bf-about-platform-badge--joomla">
                    <span class="icon-joomla" aria-hidden="true"></span>
                    <?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_JOOMLA_6'); ?>
                </span>
                <span class="bf-about-platform-badge"><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_PHP_84'); ?></span>
            </span>
        </div>

        <div id="bf-about-version-collapse" class="collapse">
            <div class="bf-about-version-accordion-body">
                <div class="bf-about-version-card">
                    <div class="bf-about-version-grid">
                        <div class="bf-about-version-tile bf-about-version-tile--version">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_VERSION_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $versionValue, ENT_QUOTES, 'UTF-8'); ?></p>
                            <span class="bf-about-version-sub"><?php echo htmlspecialchars($buildTypeDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--date">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_CREATION_DATE_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $creationDateDisplay, ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--author">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_AUTHOR_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo str_replace('+', '+<wbr>', htmlspecialchars((string) $authorDisplay, ENT_QUOTES, 'UTF-8')); ?></p>
                            <span class="bf-about-version-sub"><?php echo htmlspecialchars($copyrightLegend, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--license">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_LICENSE_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $licenseShortValue, ENT_QUOTES, 'UTF-8'); ?></p>
                            <a class="bf-about-version-sub" href="<?php echo htmlspecialchars($licenseUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_BREEZINGFORMSNG_LICENSE_LINK'); ?></a>
                        </div>
                    </div>
                </div>

    <div class="card mt-3">
        <div class="card-body p-0">
            <div class="bf-about-libraries" id="bf-about-php-libraries">
                <h3 class="h6 mb-0 bf-about-libraries-title">
                    <a href="#" id="bf-about-php-libraries-toggle" class="bf-collapse-toggle collapsed d-block text-decoration-none text-reset"
                        data-bs-toggle="collapse" data-bs-target="#bf-about-php-libraries-collapse"
                        aria-expanded="false" aria-controls="bf-about-php-libraries-collapse">
                        <span class="icon-chevron-down bf-collapse-icon" aria-hidden="true"></span> <?php echo Text::plural('COM_BREEZINGFORMSNG_N_PHP_LIBRARIES', count($phpLibraries)); ?>
                    </a>
                </h3>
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
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr((string) ($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(bf_about_format_library_date((string) ($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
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
                <h3 class="h6 mb-0 bf-about-libraries-title">
                    <a href="#" id="bf-about-js-libraries-toggle" class="bf-collapse-toggle collapsed d-block text-decoration-none text-reset"
                        data-bs-toggle="collapse" data-bs-target="#bf-about-js-libraries-collapse"
                        aria-expanded="false" aria-controls="bf-about-js-libraries-collapse">
                        <span class="icon-chevron-down bf-collapse-icon" aria-hidden="true"></span> <?php echo Text::plural('COM_BREEZINGFORMSNG_N_JS_LIBRARIES', count($javascriptLibraries)); ?>
                    </a>
                </h3>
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
                                            <td data-bf-sort-value="<?php echo htmlspecialchars(substr((string) ($library['released'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(bf_about_format_library_date((string) ($library['released'] ?? '')) ?: $notAvailable, ENT_QUOTES, 'UTF-8'); ?></td>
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
    </div>
    </div>

    <input type="hidden" name="option" value="com_breezingformsng" />
    <input type="hidden" name="task" id="bf-about-task" value="dashboard.display" />
    <input type="hidden" name="view" value="dashboard" />
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<div class="bf-about-easter-egg" data-bf-easter-egg hidden aria-hidden="true">
    <div class="bf-about-easter-egg-dialog" role="dialog" aria-modal="true" aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT'), ENT_QUOTES, 'UTF-8'); ?>">
        <button type="button" class="bf-about-easter-egg-close" data-bf-easter-egg-close aria-label="<?php echo htmlspecialchars(Text::_('JCLOSE'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="fa-solid fa-xmark" aria-hidden="true"></span>
        </button>
        <img data-bf-easter-egg-image
            data-src="<?php echo htmlspecialchars(Uri::root(true) . '/media/com_breezingformsng/images/bfng-easter-egg-2026.webp', ENT_QUOTES, 'UTF-8'); ?>"
            alt="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT'), ENT_QUOTES, 'UTF-8'); ?>" />
    </div>
</div>
