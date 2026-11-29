<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox;

\defined('_JEXEC') or die;

/**
 * Pure, deterministic retry policy for outbox connector attempts.
 *
 * Attempt counts include the failed attempt being classified. A retry returns
 * an event to pending because the persisted outbox has no separate retry state.
 */
final class OutboxRetryPolicy
{
    public function __construct(
        private readonly int $maximumAttempts = 8,
        private readonly int $initialDelaySeconds = 60,
        private readonly int $maximumDelaySeconds = 3600,
    ) {
        if ($this->maximumAttempts < 1) {
            throw new \InvalidArgumentException('The maximum attempt count must be positive.');
        }

        if ($this->initialDelaySeconds < 1) {
            throw new \InvalidArgumentException('The initial retry delay must be positive.');
        }

        if ($this->maximumDelaySeconds < $this->initialDelaySeconds) {
            throw new \InvalidArgumentException('The maximum retry delay cannot be less than the initial delay.');
        }
    }

    /**
     * Transport failures and temporary HTTP responses can be retried.
     *
     * @param int<100, 599>|null $httpStatusCode
     */
    public function isRetryable(?int $httpStatusCode, bool $transportFailure): bool
    {
        $this->assertHttpStatusCode($httpStatusCode);

        if ($transportFailure) {
            return true;
        }

        return $httpStatusCode === 408
            || $httpStatusCode === 429
            || ($httpStatusCode !== null && $httpStatusCode >= 500);
    }

    /**
     * @param int<100, 599>|null $httpStatusCode
     */
    public function afterFailure(int $attempts, ?int $httpStatusCode, bool $transportFailure): OutboxRetryDecision
    {
        if ($attempts < 1) {
            throw new \InvalidArgumentException('Attempt counts must include the failed attempt and be positive.');
        }

        if (!$this->isRetryable($httpStatusCode, $transportFailure) || $attempts >= $this->maximumAttempts) {
            return OutboxRetryDecision::fail();
        }

        return OutboxRetryDecision::retry($this->delayForAttempt($attempts));
    }

    /** Returns the delay after the specified failed attempt. */
    public function delayForAttempt(int $attempts): int
    {
        if ($attempts < 1) {
            throw new \InvalidArgumentException('Attempt counts must be positive.');
        }

        $delay = $this->initialDelaySeconds;

        for ($attempt = 1; $attempt < $attempts && $delay < $this->maximumDelaySeconds; $attempt++) {
            $delay = min($this->maximumDelaySeconds, $delay * 2);
        }

        return $delay;
    }

    /** @param int<100, 599>|null $httpStatusCode */
    private function assertHttpStatusCode(?int $httpStatusCode): void
    {
        if ($httpStatusCode !== null && ($httpStatusCode < 100 || $httpStatusCode > 599)) {
            throw new \InvalidArgumentException('HTTP status codes must be between 100 and 599.');
        }
    }
}
