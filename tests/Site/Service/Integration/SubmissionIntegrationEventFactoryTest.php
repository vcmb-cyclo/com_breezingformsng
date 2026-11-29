<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Integration;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\SubmissionIntegrationEventFactory;

final class SubmissionIntegrationEventFactoryTest extends TestCase
{
    public function testItNormalizesFieldsAndExcludesSensitiveValues(): void
    {
        $event = (new SubmissionIntegrationEventFactory())->create(
            12,
            'Contact',
            1542,
            '2026-11-29 10:30:00',
            [
                [1 => 'name', 3 => 'Textfield', 4 => 'Jean'],
                [1 => 'password', 3 => 'Textfield', 4 => 'do-not-send'],
                [1 => 'resume', 3 => 'File Upload', 4 => '/private/file.pdf'],
            ],
        );

        self::assertSame('form.submitted', $event->name);
        self::assertSame(['name' => 'Jean'], $event->submission['fields']);
        self::assertSame(['password', 'resume'], $event->sensitiveFields);
        self::assertSame('2026-11-29T10:30:00+00:00', $event->occurredAt->format(DATE_ATOM));
    }
}
