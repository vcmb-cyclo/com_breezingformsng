<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Payment;

/** Validated browser-return data for a provider. */
final readonly class PaymentReturnContext
{
    /** @param array<string, mixed> $options */
    public function __construct(
        public int $formId,
        public int $recordId,
        public string $sessionId,
        public string $token,
        public array $options = [],
    ) {
        if (
            $this->formId < 1
            || $this->recordId < 1
            || ($this->sessionId === '' && $this->token === '')
        ) {
            throw new \InvalidArgumentException(
                'A payment return requires valid form, record and provider identifiers.'
            );
        }
    }
}
