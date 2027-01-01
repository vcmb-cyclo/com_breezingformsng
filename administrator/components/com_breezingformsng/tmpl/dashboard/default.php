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
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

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
                    $versionInformation['version'] = Cast::string($manifestData['version'] ?? '');
                    $versionInformation['creationDate'] = Cast::string($manifestData['creationDate'] ?? '');
                    $versionInformation['author'] = Cast::string($manifestData['author'] ?? '');
                    $versionInformation['copyright'] = Cast::string($manifestData['copyright'] ?? '');
                    $versionInformation['license'] = Cast::string($manifestData['license'] ?? '');
                    $versionInformation['buildType'] = Cast::string($manifestData['buildType'] ?? '');
                    $versionInformation['buildTimestamp'] = Cast::string($manifestData['buildTimestamp'] ?? '');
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

$versionInformation = bf_about_get_version_information();
/** @psalm-suppress MissingFile Joomla resolves this administrator component path at runtime. */
require __DIR__ . '/libraries_data.php';

/** @var string $notAvailable */
/** @var Closure(mixed): string $escape */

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
        $zone = new \DateTimeZone(Cast::string(Factory::getApplication()->get('offset')));

        return (new \DateTimeImmutable($timestamp, new \DateTimeZone('UTC')))
            ->setTimezone($zone)
            ->format('Y-m-d H:i:s T');
    } catch (\Throwable) {
        return '';
    }
};
$buildTimestampUtc = $isProductionBuild ? trim($versionInformation['buildTimestamp']) : '';
$buildTimestampDisplay = $formatBuildTimestamp($buildTimestampUtc);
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
                    <svg class="bf-about-wordmark" viewBox="0 10 340 80" role="img" focusable="false"
                        aria-label="<?php echo htmlspecialchars(trim(strip_tags($aboutDescription)), ENT_QUOTES, 'UTF-8'); ?>">
                        <text class="bf-about-wordmark-text" x="12" y="48" textLength="312" lengthAdjust="spacingAndGlyphs">Breezing<tspan class="bf-about-wordmark-accent">Forms</tspan>-NG</text>
                        <g class="bf-about-wordmark-wave">
                            <path d="M14 76C55 62 120 59 173 66C122 66 65 68 14 76Z"/>
                            <path d="M76 80C108 71 144 70 174 74C142 74 108 76 76 80Z"/>
                            <path d="M326 62C297 76 255 77 219 68C255 70 292 68 326 62Z"/>
                            <path d="M296 78C272 84 244 82 218 76C245 77 270 77 296 78Z"/>
                        </g>
                        <path class="bf-about-wordmark-heart" d="M196 82C190 77 183 72 183 66C183 59 192 57 196 63C200 57 209 59 209 66C209 72 202 77 196 82Z"/>
                    </svg>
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
                    <span class="bf-about-platform-badge bf-about-platform-badge--version">
                        <span><?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_VERSION_LABEL') . ' ' . $versionValue, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php if ($versionInformation['creationDate'] !== '') : ?>
                            <span class="bf-about-version-date"><?php echo htmlspecialchars($creationDateDisplay, ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php endif; ?>
                    </span>
                </button>
            </h3>
            <span class="bf-about-platform-badges" aria-label="<?php echo htmlspecialchars(Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_BADGES_LABEL'), ENT_QUOTES, 'UTF-8'); ?>">
                <span class="bf-about-platform-badge bf-about-platform-badge--joomla">
                    <span class="icon-joomla" aria-hidden="true"></span>
                    <span class="visually-hidden">Joomla </span><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_JOOMLA_6'); ?>
                </span>
                <span class="bf-about-platform-badge"><?php echo Text::_('COM_BREEZINGFORMSNG_ABOUT_PLATFORM_PHP_84'); ?></span>
            </span>
        </div>

    </div>
        <div id="bf-about-version-collapse" class="collapse">
            <div class="bf-about-version-accordion-body">
                <div class="bf-about-version-card">
                    <div class="bf-about-version-grid">
                        <div class="bf-about-version-tile bf-about-version-tile--version">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_VERSION_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $versionValue, ENT_QUOTES, 'UTF-8'); ?></p>
                            <span class="bf-about-version-sub">
                                <?= htmlspecialchars($buildTypeLabel, ENT_QUOTES, 'UTF-8'); ?>
                                <?php if ($buildTimestampDisplay !== '') : ?>
                                    · <time datetime="<?= htmlspecialchars($buildTimestampUtc, ENT_QUOTES, 'UTF-8'); ?>"
                                        title="<?= htmlspecialchars($buildTimestampUtc, ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($buildTimestampDisplay, ENT_QUOTES, 'UTF-8'); ?></time>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--date">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_CREATION_DATE_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $creationDateDisplay, ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--author">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_AUTHOR_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo str_replace('+', '+<wbr>', htmlspecialchars($authorDisplay, ENT_QUOTES, 'UTF-8')); ?></p>
                            <span class="bf-about-version-sub"><?php echo htmlspecialchars($copyrightLegend, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <div class="bf-about-version-tile bf-about-version-tile--license">
                            <span class="bf-about-version-icon"><?php echo Text::_('COM_BREEZINGFORMSNG_LICENSE_LABEL'); ?></span>
                            <p class="bf-about-version-value"><?php echo htmlspecialchars((string) $licenseShortValue, ENT_QUOTES, 'UTF-8'); ?></p>
                            <a class="bf-about-version-sub" href="<?php echo htmlspecialchars($licenseUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo Text::_('COM_BREEZINGFORMSNG_LICENSE_LINK'); ?></a>
                        </div>
                    </div>
                </div>
        </div>
    </div>
    </div>


    <input type="hidden" name="option" value="com_breezingformsng" />
    <input type="hidden" name="task" id="bf-about-task" value="dashboard.display" />
    <input type="hidden" name="view" value="dashboard" />
    <?php echo Cast::string(HTMLHelper::_('form.token')); ?>
</form>

<?php
/** @psalm-suppress MissingFile Joomla resolves this administrator component path at runtime. */
require __DIR__ . '/tools.php';
?>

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
