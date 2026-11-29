<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

\defined('_JEXEC') or die;

/** Minimal, testable transport boundary for outgoing webhooks. */
interface WebhookHttpClient
{
    /** @param array<string, string> $headers */
    public function post(string $url, string $body, array $headers, int $timeout): int;
}
