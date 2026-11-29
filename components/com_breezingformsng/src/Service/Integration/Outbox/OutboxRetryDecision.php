<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox;

\defined('_JEXEC') or die;

/** The state and optional delay to persist after a failed connector attempt. */
final class OutboxRetryDecision
{
    private function __construct(
        public readonly OutboxStatus $status,
        public readonly ?int $delaySeconds,
    ) {
    }

    public static function retry(int $delaySeconds): self
    {
        if ($delaySeconds < 1) {
            throw new \InvalidArgumentException('Retry delays must be positive.');
        }

        return new self(OutboxStatus::Pending, $delaySeconds);
    }

    public static function fail(): self
    {
        return new self(OutboxStatus::Failed, null);
    }

    public function shouldRetry(): bool
    {
        return $this->status === OutboxStatus::Pending;
    }
}
