<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

use JsonException;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationEvent;

\defined('_JEXEC') or die;

/** Builds the deliberately small, secret-free first-version webhook body. */
final class WebhookPayloadFactory
{
    public const MAX_BYTES = 262144;

    /** @param list<mixed> $fieldNames */
    public function create(IntegrationEvent $event, array $fieldNames): string
    {
        $sensitive = array_fill_keys($event->sensitiveFields, true);
        $fields = [];

        foreach ($fieldNames as $name) {
            if (!is_string($name) || $name === '' || isset($sensitive[$name])) {
                continue;
            }

            if (array_key_exists($name, $event->submission['fields'])) {
                $fields[$name] = $event->submission['fields'][$name];
            }
        }

        try {
            $body = json_encode([
                'schema_version' => $event->schemaVersion,
                'event_id' => $event->id,
                'event' => $event->name,
                'timestamp' => $event->occurredAt->format(DATE_ATOM),
                'source' => 'BreezingForms NG',
                'form' => $event->form,
                'submission' => ['id' => $event->submission['id'], 'fields' => $fields],
                'metadata' => $event->metadata,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new \InvalidArgumentException('Webhook payload cannot be encoded.', previous: $exception);
        }

        if (strlen($body) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Webhook payload exceeds the maximum size.');
        }

        return $body;
    }
}
