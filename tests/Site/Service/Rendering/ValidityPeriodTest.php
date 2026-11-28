<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityPeriod;

final class ValidityPeriodTest extends TestCase
{
    private const FULL_PERIOD = [
        'validityOpenDate' => '2027-01-03',
        'validityCloseDate' => '2027-12-09',
        'validityMaxRecords' => '200',
    ];

    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Paris');
    }

    /** @return iterable<string, array{string, int, ?string}> */
    public static function moments(): iterable
    {
        yield 'the day before' => ['2027-01-02 23:59:59', 0, ValidityPeriod::BEFORE];
        yield 'as the opening day starts' => ['2027-01-03 00:00:00', 0, null];
        yield 'as the closing day ends' => ['2027-12-09 23:59:59', 0, null];
        yield 'the day after' => ['2027-12-10 00:00:00', 0, ValidityPeriod::AFTER];
        yield 'last free place' => ['2027-06-01 12:00:00', 199, null];
        yield 'limit reached' => ['2027-06-01 12:00:00', 200, ValidityPeriod::FULL];
        yield 'closed wins over full' => ['2028-01-01 00:00:00', 500, ValidityPeriod::AFTER];
    }

    #[DataProvider('moments')]
    public function testTellsWhatClosesTheForm(string $now, int $records, ?string $expected): void
    {
        $period = ValidityPeriod::fromProperties(self::FULL_PERIOD, $this->zone());

        self::assertSame($expected, $period->closedBy(new \DateTimeImmutable($now, $this->zone()), $records));
    }

    public function testTheDatesAreThoseOfTheSite(): void
    {
        $period = ValidityPeriod::fromProperties(
            ['validityOpenDate' => '2027-01-03', 'validityOpenTime' => '08:30'],
            $this->zone()
        );
        $utc = new \DateTimeZone('UTC');

        // 08:30 in Paris is 07:30 UTC in winter.
        self::assertSame('before', $period->closedBy(new \DateTimeImmutable('2027-01-03 07:29:59', $utc), 0));
        self::assertNull($period->closedBy(new \DateTimeImmutable('2027-01-03 07:30:00', $utc), 0));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function emptySettings(): iterable
    {
        yield 'nothing' => [[]];
        yield 'blank' => [['validityOpenDate' => '', 'validityMaxRecords' => '']];
        yield 'time alone' => [['validityOpenTime' => '10:00']];
        yield 'no such day' => [['validityCloseDate' => '2027-02-30']];
        yield 'not a date' => [['validityOpenDate' => 'tomorrow', 'validityCloseDate' => ['x']]];
        yield 'negative limit' => [['validityMaxRecords' => '-3']];
    }

    /** @param array<string, mixed> $properties */
    #[DataProvider('emptySettings')]
    public function testAFormWithoutAValidConditionStaysOpen(array $properties): void
    {
        $period = ValidityPeriod::fromProperties($properties, $this->zone());

        self::assertTrue($period->isEmpty());
        self::assertNull($period->closedBy(new \DateTimeImmutable('2027-01-01'), 1000000));
    }

    public function testThePageOfAConditionIsTheOneCarryingIt(): void
    {
        $pages = [
            ['pageNumber' => 1],
            ['pageNumber' => 2, 'validityPages' => ['before', 'after']],
            ['pageNumber' => 3, 'validityPages' => ['full']],
        ];

        self::assertSame(2, ValidityPeriod::pageFor($pages, ValidityPeriod::AFTER));
        self::assertSame(3, ValidityPeriod::pageFor($pages, ValidityPeriod::FULL));
        self::assertNull(ValidityPeriod::pageFor([['pageNumber' => 1]], ValidityPeriod::BEFORE));
    }

    public function testALimitIsRefusedOnAFormThatStoresNoRecord(): void
    {
        $limited = base64_encode((string) json_encode(['properties' => ['validityMaxRecords' => '10']]));
        $open = base64_encode((string) json_encode(['properties' => ['validityMaxRecords' => '']]));

        self::assertTrue(ValidityPeriod::limitWithoutRecords($limited, 0));
        self::assertFalse(ValidityPeriod::limitWithoutRecords($limited, 1));
        self::assertFalse(ValidityPeriod::limitWithoutRecords($limited, 2));
        self::assertFalse(ValidityPeriod::limitWithoutRecords($open, 0));
        self::assertFalse(ValidityPeriod::limitWithoutRecords('', 0));
    }
}
