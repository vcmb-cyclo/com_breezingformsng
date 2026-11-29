<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

\defined('_JEXEC') or die;

use Joomla\Http\Http;
use Joomla\Http\HttpFactory;

/** Joomla HTTP adapter with TLS defaults and redirects disabled. */
final class JoomlaWebhookHttpClient implements WebhookHttpClient
{
    private readonly Http $http;

    public function __construct(?Http $http = null)
    {
        $this->http = $http ?? (new HttpFactory())->getHttp(['follow_location' => false]);
    }

    #[\Override]
    public function post(string $url, string $body, array $headers, int $timeout): int
    {
        return $this->http->post($url, $body, $headers, $timeout)->getStatusCode();
    }
}
