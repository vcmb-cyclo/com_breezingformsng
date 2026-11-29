<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

\defined('_JEXEC') or die;

/** Validates explicitly configured request headers before they reach the HTTP client. */
final class WebhookHeaders
{
    /**
     * @param array<mixed> $configured
     * @return array<string, string>
     */
    public function create(array $configured, string $eventId, string $body, string $hmacSecret): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'X-BFNG-Event-Id' => $eventId,
        ];

        foreach ($configured as $name => $value) {
            if (
                !is_string($name)
                || !is_string($value)
                || preg_match('/\A[!#$%&\'*+.^_`|~0-9A-Za-z-]+\z/', $name) !== 1
                || preg_match('/[\r\n]/', $value) === 1
                || strcasecmp($name, 'Content-Type') === 0
                || strcasecmp($name, 'X-BFNG-Event-Id') === 0
                || strcasecmp($name, 'X-BFNG-Signature') === 0
            ) {
                throw new \InvalidArgumentException('Webhook headers are invalid.');
            }
            $headers[$name] = $value;
        }

        if ($hmacSecret !== '') {
            $headers['X-BFNG-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $hmacSecret);
        }

        return $headers;
    }
}
