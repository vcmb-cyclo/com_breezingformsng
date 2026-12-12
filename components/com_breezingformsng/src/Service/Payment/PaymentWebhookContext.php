<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Payment;

/** Validated request data for a provider webhook. */
final readonly class PaymentWebhookContext
{
    /** @param array<string, mixed> $options */
    public function __construct(
        public int $formId,
        public string $payload,
        public string $signature,
        public array $options = [],
    ) {
        if ($this->formId < 1 || $this->payload === '' || $this->signature === '') {
            throw new \InvalidArgumentException('A payment webhook requires a form, payload and signature.');
        }
    }
}
