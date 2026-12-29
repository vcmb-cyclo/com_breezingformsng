<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Helper;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

if (!\defined('_JEXEC')) {
    \define('_JEXEC', 1);
}

final class CastTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string}>
     */
    public static function strings(): array
    {
        return [
            'string' => ['abc', 'abc'],
            'int' => [12, '12'],
            'float' => [1.5, '1.5'],
            'true' => [true, '1'],
            'false' => [false, ''],
            'null' => [null, ''],
            'array' => [['a'], ''],
            'object' => [new \stdClass(), ''],
            'stringable' => [new class () implements \Stringable {
                public function __toString(): string
                {
                    return 'x';
                }
            }, 'x'],
        ];
    }

    #[DataProvider('strings')]
    public function testStringReadsLikeACastAndNeverWarns(mixed $value, string $expected): void
    {
        self::assertSame($expected, Cast::string($value));
    }

    /**
     * @return array<string, array{mixed, float}>
     */
    public static function floats(): array
    {
        return [
            'float' => [1.5, 1.5],
            'int' => [3, 3.0],
            'numeric string' => ['2.25', 2.25],
            'text' => ['abc', 0.0],
            'null' => [null, 0.0],
            'array' => [[1], 0.0],
        ];
    }

    #[DataProvider('floats')]
    public function testFloatReadsLikeACastAndNeverWarns(mixed $value, float $expected): void
    {
        self::assertSame($expected, Cast::float($value));
    }

    /**
     * @return array<string, array{mixed, int}>
     */
    public static function ints(): array
    {
        return [
            'int' => [7, 7],
            'numeric string' => ['42', 42],
            'leading digits' => ['12abc', 12],
            'text' => ['abc', 0],
            'float' => [3.9, 3],
            'true' => [true, 1],
            'null' => [null, 0],
            'array' => [[1], 0],
            'object' => [new \stdClass(), 0],
        ];
    }

    #[DataProvider('ints')]
    public function testIntReadsLikeACastAndNeverWarns(mixed $value, int $expected): void
    {
        self::assertSame($expected, Cast::int($value));
    }
}
