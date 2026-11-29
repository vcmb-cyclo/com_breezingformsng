<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Integration\Webhook;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationExecutionContext;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationEvent;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook\WebhookConnector;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook\WebhookHeaders;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook\WebhookHttpClient;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook\WebhookPayloadFactory;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Webhook\WebhookUrlPolicy;

final class WebhookSecurityTest extends TestCase
{
    public function testUrlPolicyOnlyPermitsAResolvedPublicHttpsHostOnPort443(): void
    {
        $policy = new WebhookUrlPolicy(
            static fn (string $host): array => $host === 'hooks.example.test' ? ['93.184.216.34'] : []
        );
        $policy->assertAllowed('https://hooks.example.test/path');

        foreach (
            [
                'http://hooks.example.test/',
                'https://hooks.example.test:8443/',
                'https://user:pass@hooks.example.test/',
                'https://hooks.example.test/#fragment',
            ] as $url
        ) {
            try {
                $policy->assertAllowed($url);
                self::fail('Expected invalid URL to be refused.');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testUrlPolicyRefusesAHostWithAnyPrivateResolution(): void
    {
        $policy = new WebhookUrlPolicy(static fn (): array => ['93.184.216.34', '127.0.0.1']);
        $this->expectException(\InvalidArgumentException::class);
        $policy->assertAllowed('https://hooks.example.test/');
    }

    public function testUrlPolicyRefusesIpv6Loopback(): void
    {
        $policy = new WebhookUrlPolicy(static fn (): array => ['::1']);
        $this->expectException(\InvalidArgumentException::class);
        $policy->assertAllowed('https://hooks.example.test/');
    }

    public function testHeadersRejectInjectionAndSignTheExactBody(): void
    {
        $headers = new WebhookHeaders();
        self::assertSame(
            'sha256=' . hash_hmac('sha256', '{"a":1}', 'secret'),
            $headers->create(['X-Customer' => 'one'], 'event-id', '{"a":1}', 'secret')['X-BFNG-Signature']
        );

        $this->expectException(\InvalidArgumentException::class);
        $headers->create(["X-Bad\r\nInjected" => 'one'], 'event-id', '{}', '');
    }

    public function testPayloadOnlyContainsExplicitNonSensitiveFields(): void
    {
        $event = new IntegrationEvent(
            '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
            IntegrationEvent::FORM_SUBMITTED,
            new DateTimeImmutable('2026-11-29T10:30:00+00:00'),
            '1.0',
            ['id' => 12, 'name' => 'Contact'],
            ['id' => 1542, 'fields' => ['name' => 'Jean', 'email' => 'jean@example.test', 'hidden' => 'no']],
            [],
            ['email']
        );

        $payload = json_decode((new WebhookPayloadFactory())->create($event, ['name', 'email', 'missing']), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['name' => 'Jean'], $payload['submission']['fields']);
    }

    public function testConnectorUsesInjectedHttpClientWithoutNetworkAccess(): void
    {
        $http = new class () implements WebhookHttpClient {
            public string $body = '';

            public function post(string $url, string $body, array $headers, int $timeout): int
            {
                $this->body = $body;

                return 202;
            }
        };
        $event = new IntegrationEvent('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', IntegrationEvent::FORM_SUBMITTED, new DateTimeImmutable(), '1.0', ['id' => 1, 'name' => 'Contact'], ['id' => 2, 'fields' => ['name' => 'Jean']]);
        $connector = new WebhookConnector($http, new WebhookUrlPolicy(static fn (): array => ['93.184.216.34']));

        $result = $connector->execute(new IntegrationExecutionContext($event, 1, ['url' => 'https://hooks.example.test/', 'fields' => ['name']], 1));

        self::assertTrue($result->successful);
        self::assertStringContainsString('Jean', $http->body);
    }
}
