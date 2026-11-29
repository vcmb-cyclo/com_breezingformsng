<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value;

\defined('_JEXEC') or die;

/** The outcome of one connector attempt, without raw response or secret data. */
final class ConnectorResult
{
    private function __construct(
        public readonly bool $successful,
        public readonly ?int $httpStatusCode,
        public readonly ?ConnectorFailure $failure
    ) {
        if ($this->httpStatusCode !== null && ($this->httpStatusCode < 100 || $this->httpStatusCode > 599)) {
            throw new \InvalidArgumentException('HTTP status codes must be between 100 and 599.');
        }

        if ($this->successful === ($this->failure !== null)) {
            throw new \InvalidArgumentException('A connector result must have either success or failure.');
        }
    }

    public static function success(?int $httpStatusCode = null): self
    {
        return new self(true, $httpStatusCode, null);
    }

    public static function failure(ConnectorFailure $failure, ?int $httpStatusCode = null): self
    {
        return new self(false, $httpStatusCode, $failure);
    }
}
