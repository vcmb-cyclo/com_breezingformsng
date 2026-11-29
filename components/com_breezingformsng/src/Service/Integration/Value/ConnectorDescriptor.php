<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value;

\defined('_JEXEC') or die;

/** Immutable metadata exposed by an integration connector. */
final class ConnectorDescriptor
{
    /**
     * @param array<string, mixed> $configurationSchema JSON-schema-like configuration definition
     * @param list<string>          $capabilities        Supported declarative capabilities
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly array $configurationSchema,
        public readonly array $capabilities = []
    ) {
        if (preg_match('/\A[a-z][a-z0-9_.-]*\z/', $this->id) !== 1) {
            throw new \InvalidArgumentException('Connector IDs must be lowercase identifiers.');
        }

        if (trim($this->label) === '') {
            throw new \InvalidArgumentException('A connector label is required.');
        }

        foreach ($this->capabilities as $capability) {
            if ($capability === '') {
                throw new \InvalidArgumentException('Connector capabilities cannot be empty.');
            }
        }
    }
}
