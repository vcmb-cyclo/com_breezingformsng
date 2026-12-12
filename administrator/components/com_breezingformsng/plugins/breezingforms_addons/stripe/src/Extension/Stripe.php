<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Plugin\BreezingformsAddons\Stripe\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Vcmb\Component\BreezingformsNG\Site\Event\PaymentProvidersEvent;
use Vcmb\Plugin\BreezingformsAddons\Stripe\Service\StripePaymentProvider;

/** Registers Stripe with the component payment registry. */
final class Stripe extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [PaymentProvidersEvent::NAME => 'onPaymentProviders'];
    }

    public function onPaymentProviders(PaymentProvidersEvent $event): void
    {
        $registry = $event->getArgument('registry');

        if (!$registry instanceof \Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry) {
            return;
        }

        if ($registry->get('stripe') === null) {
            $registry->register(new StripePaymentProvider());
        }
    }
}
