<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Payment;

/** Compatibility descriptor for the existing PayPal Standard implementation. */
final class PayPalPaymentProvider implements PaymentProviderInterface
{
    #[\Override]
    public function id(): string
    {
        return 'paypal';
    }

    /** @return list<string> */
    #[\Override]
    public function elementTypes(): array
    {
        return ['PayPal', 'bfPayPal'];
    }
}
