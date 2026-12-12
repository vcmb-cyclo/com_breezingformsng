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
 * Validated, provider-neutral data for one payment attempt.
 *
 * Provider options remain opaque to the core. They are passed only after the
 * form and element have been resolved by the component.
 */
final readonly class PaymentContext
{
    /**
     * @param array<string, mixed> $options
     * @param array<string, scalar|null> $attributes
     */
    public function __construct(
        public int $formId,
        public int $recordId,
        public string $elementId,
        public string $amount,
        public string $currency,
        public array $options = [],
        public array $attributes = [],
    ) {
        if ($this->formId < 1 || $this->recordId < 1 || $this->elementId === '') {
            throw new \InvalidArgumentException(
                'A payment context requires valid form, record and element identifiers.'
            );
        }

        if ($this->amount === '' || !preg_match('/^\d+(?:\.\d{1,3})?$/', $this->amount)) {
            throw new \InvalidArgumentException('A payment context requires a normalized amount.');
        }

        if (!preg_match('/^[A-Z]{3}$/', $this->currency)) {
            throw new \InvalidArgumentException('A payment context requires an ISO 4217 currency.');
        }
    }
}
