<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Controller;

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

/**
 * Compatibility endpoint for bookmarks and extensions using the former About URL.
 *
 * New routes use DashboardController and the dashboard view.
 */
class AboutController extends DashboardController
{
    /**
     * @param bool                 $cachable
     * @param array<string, mixed> $urlparams
     */
    #[\Override]
    public function display($cachable = false, $urlparams = []): static
    {
        $layout = $this->input->getCmd('layout', '');
        $url = 'index.php?option=com_breezingformsng&task=dashboard.display&view=dashboard';

        if ($layout !== '') {
            $url .= '&layout=' . rawurlencode($layout);
        }

        if ($this->input->getCmd('tmpl', '') === 'component') {
            $url .= '&tmpl=component';
        }

        $this->setRedirect(Route::_($url, false));

        return $this;
    }
}
