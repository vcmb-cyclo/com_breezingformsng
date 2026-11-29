<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value;

\defined('_JEXEC') or die;

/** A sanitized, classifiable connector failure suitable for execution logging. */
final class ConnectorFailure
{
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly bool $retryable
    ) {
        if (preg_match('/\A[a-z][a-z0-9_.-]*\z/', $this->code) !== 1) {
            throw new \InvalidArgumentException('Connector failure codes must be lowercase identifiers.');
        }

        if (trim($this->message) === '') {
            throw new \InvalidArgumentException('Connector failure messages cannot be empty.');
        }
    }
}
