<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook;

use Throwable;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Contract\ConnectorInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorDescriptor;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorFailure;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationExecutionContext;

\defined('_JEXEC') or die;

/** Sends normalized integration events to a verified HTTPS endpoint. */
final class WebhookConnector implements ConnectorInterface
{
    private readonly WebhookHttpClient $http;

    public function __construct(
        ?WebhookHttpClient $http = null,
        private readonly ?WebhookUrlPolicy $urlPolicy = null,
        private readonly ?WebhookPayloadFactory $payloadFactory = null,
        private readonly ?WebhookHeaders $headers = null
    ) {
        $this->http = $http ?? new JoomlaWebhookHttpClient();
    }

    #[\Override]
    public function descriptor(): ConnectorDescriptor
    {
        return new ConnectorDescriptor('webhook', 'Webhook', [
            'url' => ['type' => 'string', 'format' => 'uri'],
            'headers' => ['type' => 'object'],
            'fields' => ['type' => 'array'],
            'hmac_secret' => ['type' => 'string', 'secret' => true],
            'timeout' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30],
        ], ['http.post', 'hmac.sha256']);
    }

    #[\Override]
    public function execute(IntegrationExecutionContext $context): ConnectorResult
    {
        try {
            $configuration = $context->configuration;
            $url = $configuration['url'] ?? null;
            if (!is_string($url)) {
                throw new \InvalidArgumentException('Webhook URL is required.');
            }
            ($this->urlPolicy ?? new WebhookUrlPolicy())->assertAllowed($url);

            $fields = $configuration['fields'] ?? [];
            $headers = $configuration['headers'] ?? [];
            if (!is_array($fields) || !is_array($headers)) {
                throw new \InvalidArgumentException('Webhook configuration is invalid.');
            }
            $body = ($this->payloadFactory ?? new WebhookPayloadFactory())->create(
                $context->event,
                array_values($fields)
            );
            $secret = $configuration['hmac_secret'] ?? '';
            if (!is_string($secret)) {
                throw new \InvalidArgumentException('Webhook configuration is invalid.');
            }
            $requestHeaders = ($this->headers ?? new WebhookHeaders())->create($headers, $context->event->id, $body, $secret);
            $timeout = $this->timeout($configuration['timeout'] ?? 10);
            $status = $this->http->post($url, $body, $requestHeaders, $timeout);

            return $status >= 200 && $status < 300
                ? ConnectorResult::success($status)
                : ConnectorResult::failure(new ConnectorFailure('http.status', 'Webhook endpoint returned an unsuccessful HTTP status.', $status >= 500 || $status === 429), $status);
        } catch (\InvalidArgumentException $exception) {
            return ConnectorResult::failure(new ConnectorFailure('webhook.configuration', 'Webhook configuration or payload is invalid.', false));
        } catch (Throwable) {
            return ConnectorResult::failure(new ConnectorFailure('network.request', 'Webhook request could not be completed.', true));
        }
    }

    private function timeout(mixed $value): int
    {
        if (!is_int($value) || $value < 1 || $value > 30) {
            throw new \InvalidArgumentException('Webhook timeout is invalid.');
        }

        return $value;
    }
}
