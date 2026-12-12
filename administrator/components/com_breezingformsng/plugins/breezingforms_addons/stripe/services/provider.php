<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Vcmb\Plugin\BreezingformsAddons\Stripe\Extension\Stripe;

return new class implements ServiceProviderInterface
{
    #[\Override]
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            static function (): PluginInterface {
                $plugin = new Stripe((array) PluginHelper::getPlugin('breezingforms_addons', 'stripe'));
                $plugin->setApplication(Factory::getApplication());

                return $plugin;
            }
        );
    }
};
