<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration;

\defined('_JEXEC') or die;

use DateTimeImmutable;
use DateTimeZone;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationEvent;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Builds the stable, privacy-filtered event payload from the legacy submit rows. */
final class SubmissionIntegrationEventFactory
{
    /**
     * @param list<array<int, mixed>> $savedData
     */
    public function create(
        int $formId,
        string $formName,
        int $recordId,
        string $submittedAt,
        array $savedData,
        string $timezone = 'UTC',
    ): IntegrationEvent {
        $fields = [];
        $sensitiveFields = [];

        foreach ($savedData as $row) {
            $name = trim(Cast::string($row[1] ?? ''));
            $type = trim(Cast::string($row[3] ?? ''));
            if ($name === '') {
                continue;
            }

            if ($this->isSensitive($name, $type)) {
                $sensitiveFields[] = $name;
                continue;
            }

            $fields[$name] = $this->normalizeValue($row[4] ?? '');
        }

        $occurredAt = new DateTimeImmutable($submittedAt, new DateTimeZone($timezone));

        return new IntegrationEvent(
            $this->uuidV4(),
            'form.submitted',
            $occurredAt,
            '1.0',
            ['id' => $formId, 'name' => $formName],
            ['id' => $recordId, 'fields' => $fields],
            [],
            array_values(array_unique($sensitiveFields)),
        );
    }

    private function isSensitive(string $name, string $type): bool
    {
        if (strcasecmp($type, 'File Upload') === 0) {
            return true;
        }

        return preg_match('/(?:pass(?:word)?|secret|token|api[_-]?key|credit[_-]?card|cvv)/i', $name) === 1;
    }

    /** @return string|int|float|bool|array<array-key, mixed>|null */
    private function normalizeValue(mixed $value): string|int|float|bool|array|null
    {
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        if (is_array($value)) {
            return array_map($this->normalizeValue(...), $value);
        }

        return Cast::string($value);
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
