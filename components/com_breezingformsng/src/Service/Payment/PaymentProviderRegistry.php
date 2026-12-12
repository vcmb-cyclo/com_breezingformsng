<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Payment;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Plugin\PluginHelper;
use Vcmb\Component\BreezingformsNG\Site\Event\PaymentProvidersEvent;

/** Resolves enabled providers without loading provider SDKs eagerly. */
final class PaymentProviderRegistry
{
    /** @var array<string, PaymentProviderInterface> */
    private array $providers = [];

    private bool $discovered = false;

    public function __construct()
    {
        // PayPal remains implemented by the legacy component path for now,
        // but participates in the same provider lookup contract.
        $this->register(new PayPalPaymentProvider());
    }

    public function register(PaymentProviderInterface $provider): void
    {
        $id = $provider->id();

        if ($id === '' || isset($this->providers[$id])) {
            throw new \InvalidArgumentException('Payment provider IDs must be unique and non-empty.');
        }

        $this->providers[$id] = $provider;
    }

    public function get(string $id): ?PaymentProviderInterface
    {
        return $this->providers[$id] ?? null;
    }

    public function forElementType(string $elementType): ?PaymentProviderInterface
    {
        foreach ($this->providers as $provider) {
            if (in_array($elementType, $provider->elementTypes(), true)) {
                return $provider;
            }
        }

        return null;
    }

    /** @return list<PaymentProviderInterface> */
    public function all(): array
    {
        return array_values($this->providers);
    }

    /** Load enabled provider plugins once for this request. */
    public function discover(CMSApplication $application): void
    {
        if ($this->discovered) {
            return;
        }

        // The standalone unit suite has no Joomla plugin subsystem. Treat
        // that environment as an empty registry; Joomla requests continue
        // through the normal plugin discovery path below.
        if (!class_exists(PluginHelper::class)) {
            $this->discovered = true;

            return;
        }

        PluginHelper::importPlugin('breezingforms_addons');
        $application->getDispatcher()->dispatch(
            PaymentProvidersEvent::NAME,
            new PaymentProvidersEvent($this)
        );
        $this->discovered = true;
    }
}
