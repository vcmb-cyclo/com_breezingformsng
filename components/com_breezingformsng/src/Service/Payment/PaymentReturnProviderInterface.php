<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Payment;

/** Capability for providers that validate a browser return. */
interface PaymentReturnProviderInterface extends PaymentProviderInterface
{
    public function confirmReturn(PaymentReturnContext $context): PaymentResult;
}
