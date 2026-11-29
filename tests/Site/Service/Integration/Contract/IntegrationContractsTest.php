<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Integration\Contract;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorDescriptor;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorFailure;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\ConnectorResult;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationEvent;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\Value\IntegrationExecutionContext;

final class IntegrationContractsTest extends TestCase
{
    public function testEventNormalizesTheTimestampToUtc(): void
    {
        $event = $this->event(new DateTimeImmutable('2026-11-29 10:30:00+02:00'));

        self::assertSame('2026-11-29T08:30:00+00:00', $event->occurredAt->format(DATE_ATOM));
        self::assertSame(12, $event->form['id']);
        self::assertSame('Jean', $event->submission['fields']['name']);
    }

    public function testEventRejectsUnrecognizedNamesAndNonNormalizedPayloads(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IntegrationEvent(
            '4576d1d4-859e-4a10-b14f-a09be9c75f23',
            'form.exported',
            new DateTimeImmutable('now', new DateTimeZone('UTC')),
            '1.0',
            ['id' => 12, 'name' => 'Contact'],
            ['id' => 1542, 'fields' => []]
        );
    }

    public function testExecutionContextRequiresPersistedActionAndPositiveAttempt(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new IntegrationExecutionContext($this->event(), 0, [], 1);
    }

    public function testConnectorResultClassifiesRetryableFailureWithoutResponseData(): void
    {
        $result = ConnectorResult::failure(new ConnectorFailure('network.timeout', 'Connection timed out.', true));

        self::assertFalse($result->successful);
        self::assertNull($result->httpStatusCode);
        self::assertTrue($result->failure->retryable);
    }

    public function testDescriptorRequiresStableLowercaseId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ConnectorDescriptor('Webhook', 'Webhook', []);
    }

    private function event(?DateTimeImmutable $occurredAt = null): IntegrationEvent
    {
        return new IntegrationEvent(
            '4576d1d4-859e-4a10-b14f-a09be9c75f23',
            IntegrationEvent::FORM_SUBMITTED,
            $occurredAt ?? new DateTimeImmutable('2026-11-29 08:30:00+00:00'),
            '1.0',
            ['id' => 12, 'name' => 'Contact'],
            ['id' => 1542, 'fields' => ['name' => 'Jean']],
            ['source' => 'form'],
            ['email']
        );
    }
}
