<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Integration\Outbox;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox\OutboxRetryPolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox\OutboxStatus;

final class OutboxRetryPolicyTest extends TestCase
{
    /** @return array<string, array{?int, bool, bool}> */
    public static function retryabilityProvider(): array
    {
        return [
            'transport failure without response' => [null, true, true],
            'request timeout' => [408, false, true],
            'rate limited' => [429, false, true],
            'server error' => [500, false, true],
            'gateway timeout' => [504, false, true],
            'bad request' => [400, false, false],
            'not found' => [404, false, false],
            'unprocessable request' => [422, false, false],
            'unexpected response absent transport failure' => [null, false, false],
        ];
    }

    #[DataProvider('retryabilityProvider')]
    public function testClassifiesRetryableFailures(?int $httpStatusCode, bool $transportFailure, bool $expected): void
    {
        $policy = new OutboxRetryPolicy();

        self::assertSame($expected, $policy->isRetryable($httpStatusCode, $transportFailure));
    }

    public function testSchedulesBoundedExponentialRetriesUntilTheLimit(): void
    {
        $policy = new OutboxRetryPolicy(maximumAttempts: 4, initialDelaySeconds: 5, maximumDelaySeconds: 12);

        self::assertSame(5, $policy->afterFailure(1, 503, false)->delaySeconds);
        self::assertSame(10, $policy->afterFailure(2, 503, false)->delaySeconds);
        self::assertSame(12, $policy->afterFailure(3, 503, false)->delaySeconds);

        $decision = $policy->afterFailure(4, 503, false);
        self::assertSame(OutboxStatus::Failed, $decision->status);
        self::assertNull($decision->delaySeconds);
    }

    public function testPermanentFailuresDoNotConsumeTheRetryBudget(): void
    {
        $decision = (new OutboxRetryPolicy())->afterFailure(1, 401, false);

        self::assertFalse($decision->shouldRetry());
        self::assertSame(OutboxStatus::Failed, $decision->status);
    }

    public function testRejectsInvalidPolicyAndInput(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OutboxRetryPolicy(maximumAttempts: 0);
    }

    public function testRejectsInvalidHttpStatusCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new OutboxRetryPolicy())->isRetryable(99, false);
    }
}
