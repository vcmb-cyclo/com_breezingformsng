<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value;

\defined('_JEXEC') or die;

/** Normalized, immutable event persisted by the integration outbox. */
final class IntegrationEvent
{
    public const FORM_SUBMITTED = 'form.submitted';
    public const FORM_VALIDATED = 'form.validated';
    public const FORM_UPDATED = 'form.updated';
    public const FORM_DELETED = 'form.deleted';

    private const NAMES = [
        self::FORM_SUBMITTED,
        self::FORM_VALIDATED,
        self::FORM_UPDATED,
        self::FORM_DELETED,
    ];

    public readonly \DateTimeImmutable $occurredAt;

    /**
     * @param array{id: int, name: string}                 $form
     * @param array{id: int, fields: array<string, mixed>} $submission
     * @param array<string, mixed>                          $metadata
     * @param list<string>                                  $sensitiveFields
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        \DateTimeImmutable $occurredAt,
        public readonly string $schemaVersion,
        public readonly array $form,
        public readonly array $submission,
        public readonly array $metadata = [],
        public readonly array $sensitiveFields = []
    ) {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $this->id) !== 1) {
            throw new \InvalidArgumentException('Integration event IDs must be UUID v4 values.');
        }

        if (!in_array($this->name, self::NAMES, true)) {
            throw new \InvalidArgumentException('Unsupported integration event name.');
        }

        if (preg_match('/\A\d+\.\d+\z/', $this->schemaVersion) !== 1) {
            throw new \InvalidArgumentException('Schema versions must use the major.minor format.');
        }

        if (
            !is_int($this->form['id'] ?? null) || $this->form['id'] < 1
            || !is_string($this->form['name'] ?? null) || trim($this->form['name']) === ''
        ) {
            throw new \InvalidArgumentException('Integration events require a normalized form.');
        }

        if (
            !is_int($this->submission['id'] ?? null) || $this->submission['id'] < 1
            || !is_array($this->submission['fields'] ?? null)
        ) {
            throw new \InvalidArgumentException('Integration events require a normalized submission.');
        }

        foreach ($this->sensitiveFields as $field) {
            if (!is_string($field) || $field === '') {
                throw new \InvalidArgumentException('Sensitive field names cannot be empty.');
            }
        }

        $this->occurredAt = $occurredAt->setTimezone(new \DateTimeZone('UTC'));
    }
}
