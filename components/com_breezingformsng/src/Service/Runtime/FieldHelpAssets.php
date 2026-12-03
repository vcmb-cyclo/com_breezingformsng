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

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Runtime;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/** Loads what makes the help of the fields reachable by keyboard and touch. */
final class FieldHelpAssets
{
    public static function register(CMSApplication $application): void
    {
        $base = Uri::root(true) . '/media/com_breezingformsng/';

        RuntimeAssetLoader::style($application, $base . 'css/bfng-help.css');
        RuntimeAssetLoader::script($application, $base . 'js/bfng-help.js', ['defer' => true]);
        $application->getDocument()?->getWebAssetManager()->useScript('core');
        Text::script('COM_BREEZINGFORMSNG_FIELD_HELP');
    }
}
