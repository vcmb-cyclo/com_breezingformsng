<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use JsonException;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationEvent;

/** Writes normalized events in the transaction that persists a submission. */
final class IntegrationOutboxWriter
{
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * The unique event key makes a retry of a request safe without hiding
     * database errors unrelated to the idempotency collision.
     *
     * @throws JsonException
     */
    public function enqueue(IntegrationEvent $event): void
    {
        $payload = json_encode($this->payload($event), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $occurredAt = $event->occurredAt->format('Y-m-d H:i:s');
        $now = gmdate('Y-m-d H:i:s');
        $eventId = $event->id;
        $eventName = $event->name;
        $schemaVersion = $event->schemaVersion;
        $formId = $event->form['id'];
        $submissionId = $event->submission['id'];
        $status = 'pending';
        $attempts = 0;

        $query = $this->database->createQuery()
            ->insert($this->database->quoteName('#__facileforms_integration_events'))
            ->columns($this->database->quoteName([
                'event_id',
                'event_name',
                'schema_version',
                'form_id',
                'submission_id',
                'payload_json',
                'status',
                'attempts',
                'next_attempt_at',
                'occurred_at',
                'created_at',
                'updated_at',
            ]))
            ->values(implode(', ', [
                ':eventId',
                ':eventName',
                ':schemaVersion',
                ':formId',
                ':submissionId',
                ':payload',
                ':status',
                ':attempts',
                ':nextAttemptAt',
                ':occurredAt',
                ':createdAt',
                ':updatedAt',
            ]))
            ->bind(':eventId', $eventId, ParameterType::STRING)
            ->bind(':eventName', $eventName, ParameterType::STRING)
            ->bind(':schemaVersion', $schemaVersion, ParameterType::STRING)
            ->bind(':formId', $formId, ParameterType::INTEGER)
            ->bind(':submissionId', $submissionId, ParameterType::INTEGER)
            ->bind(':payload', $payload, ParameterType::STRING)
            ->bind(':status', $status, ParameterType::STRING)
            ->bind(':attempts', $attempts, ParameterType::INTEGER)
            ->bind(':nextAttemptAt', $occurredAt, ParameterType::STRING)
            ->bind(':occurredAt', $occurredAt, ParameterType::STRING)
            ->bind(':createdAt', $now, ParameterType::STRING)
            ->bind(':updatedAt', $now, ParameterType::STRING);

        // The clause the query builder cannot express goes into the query object itself,
        // which keeps the bound values.
        $query->setQuery((string) $query . ' ON DUPLICATE KEY UPDATE id = id');
        $this->database->setQuery($query)->execute();
    }

    /** Do not duplicate submission data when the form has no active destination. */
    public function hasEnabledAction(int $formId, string $eventName): bool
    {
        $query = $this->database->createQuery()
            ->select('1')
            ->from($this->database->quoteName('#__facileforms_integration_actions'))
            ->where($this->database->quoteName('form_id') . ' = :formId')
            ->where($this->database->quoteName('event_name') . ' = :eventName')
            ->where($this->database->quoteName('published') . ' = 1')
            ->bind(':formId', $formId, ParameterType::INTEGER)
            ->bind(':eventName', $eventName, ParameterType::STRING);

        return $this->database->setQuery($query, 0, 1)->loadResult() !== null;
    }

    /** @return array<string, mixed> */
    private function payload(IntegrationEvent $event): array
    {
        return [
            'schema_version' => $event->schemaVersion,
            'event_id' => $event->id,
            'event' => $event->name,
            'timestamp' => $event->occurredAt->format(DATE_ATOM),
            'source' => 'BreezingForms NG',
            'form' => $event->form,
            'submission' => $event->submission,
            'metadata' => $event->metadata,
        ];
    }
}
