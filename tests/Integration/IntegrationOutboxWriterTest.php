<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Integration;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliQuery;
use Joomla\Database\QueryInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\IntegrationOutboxWriter;
use Vcmb\Component\BreezingformsNG\Site\Service\Integration\SubmissionIntegrationEventFactory;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IntegrationOutboxWriterTest extends TestCase
{
    protected function setUp(): void
    {
        $libraries = getenv('BFNG_JOOMLA_LIBRARIES');
        if (!$libraries || !is_file($libraries . '/vendor/autoload.php')) {
            self::markTestSkipped('Set BFNG_JOOMLA_LIBRARIES to a Joomla 6 libraries directory.');
        }
        require $libraries . '/vendor/autoload.php';
    }

    /**
     * The statement is completed for idempotency: it must reach the database with its
     * values, or every submission of a form with an enabled action fails.
     */
    public function testTheEventIsInsertedWithAllItsValuesBound(): void
    {
        $executed = null;
        $database = $this->createMock(DatabaseInterface::class);
        $database->method('createQuery')->willReturnCallback(static fn () => new MysqliQuery());
        $database->method('quoteName')->willReturnArgument(0);
        $database->expects(self::once())->method('setQuery')->willReturnCallback(
            static function ($query) use (&$executed, $database) {
                $executed = $query;

                return $database;
            }
        );
        $database->expects(self::once())->method('execute')->willReturn(true);

        $event = (new SubmissionIntegrationEventFactory())->create(
            12,
            'Contact',
            1542,
            '2026-11-29 10:30:00',
            [[1 => 'name', 3 => 'Textfield', 4 => 'Jean']],
        );
        (new IntegrationOutboxWriter($database))->enqueue($event);

        self::assertInstanceOf(QueryInterface::class, $executed);
        $sql = (string) $executed;
        self::assertStringContainsString('ON DUPLICATE KEY UPDATE id = id', $sql);
        preg_match_all('/:[a-zA-Z]+\b/', $sql, $placeholders);
        $bounded = $executed->getBounded();
        self::assertCount(12, $bounded);

        foreach ($placeholders[0] as $placeholder) {
            self::assertArrayHasKey($placeholder, $bounded);
        }

        self::assertSame(12, $bounded[':formId']->value);
        self::assertSame(1542, $bounded[':submissionId']->value);
        self::assertSame('pending', $bounded[':status']->value);
    }
}
