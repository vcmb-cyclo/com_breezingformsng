<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Integration\Outbox;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox\OutboxStatus;

final class OutboxStatusTest extends TestCase
{
    public function testExposesThePersistedOutboxStatuses(): void
    {
        self::assertSame(
            ['pending', 'processing', 'success', 'failed', 'discarded'],
            array_map(static fn (OutboxStatus $status): string => $status->value, OutboxStatus::cases()),
        );
    }

    public function testOnlyCompletedStatesAreTerminal(): void
    {
        self::assertFalse(OutboxStatus::Pending->isTerminal());
        self::assertFalse(OutboxStatus::Processing->isTerminal());
        self::assertTrue(OutboxStatus::Success->isTerminal());
        self::assertTrue(OutboxStatus::Failed->isTerminal());
        self::assertTrue(OutboxStatus::Discarded->isTerminal());
    }
}
