<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Uri\Uri;

/** The Help button of a screen: a short help in a dialog, shown by the "help" view. */
final class HelpButton
{
    /**
     * @param string $section Section of the help view; its texts are COM_BREEZINGFORMSNG_HELP_<SECTION>_*
     */
    public static function add(Toolbar $toolbar, string $section): void
    {
        $toolbar
            ->popupButton('help', 'JHELP')
            ->popupType('iframe')
            ->url(Uri::base() . 'index.php?option=com_breezingformsng&view=help&section=' . $section . '&tmpl=component')
            ->icon('icon-question-sign')
            ->iframeWidth(900)
            ->iframeHeight(700)
            ->attributes(['title' => Text::_('COM_BREEZINGFORMSNG_HELP_' . strtoupper($section) . '_TITLE')]);
    }
}
