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

/** A provider-neutral outcome returned by a payment provider. */
final readonly class PaymentResult
{
    public const CREATED = 'created';
    public const CONFIRMED = 'confirmed';
    public const PENDING = 'pending';
    public const FAILED = 'failed';
    public const IGNORED = 'ignored';
    public const UNAVAILABLE = 'unavailable';

    /** @var list<string> */
    private const STATUSES = [
        self::CREATED,
        self::CONFIRMED,
        self::PENDING,
        self::FAILED,
        self::IGNORED,
        self::UNAVAILABLE,
    ];

    /**
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        public string $status,
        public ?string $transactionId = null,
        public ?string $messageKey = null,
        public array $metadata = [],
    ) {
        if (!in_array($this->status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Unknown payment result status.');
        }
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::CONFIRMED;
    }
}
