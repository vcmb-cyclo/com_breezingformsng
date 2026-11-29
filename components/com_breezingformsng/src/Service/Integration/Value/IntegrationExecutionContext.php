<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value;

\defined('_JEXEC') or die;

/** Input provided to one connector execution attempt. */
final class IntegrationExecutionContext
{
    /** @param array<string, mixed> $configuration */
    public function __construct(
        public readonly IntegrationEvent $event,
        public readonly int $actionId,
        public readonly array $configuration,
        public readonly int $attempt
    ) {
        if ($this->actionId < 1) {
            throw new \InvalidArgumentException('An integration action ID is required.');
        }

        if ($this->attempt < 1) {
            throw new \InvalidArgumentException('An integration execution attempt must be positive.');
        }
    }
}
