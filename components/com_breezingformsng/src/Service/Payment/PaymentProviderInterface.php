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

/**
 * Minimal registration contract shared by payment-provider extensions.
 *
 * Processing capabilities are deliberately optional: PayPal IPN and Stripe
 * webhooks do not have the same callback model.
 */
interface PaymentProviderInterface
{
    public function id(): string;

    /** @return list<string> */
    public function elementTypes(): array;
}
