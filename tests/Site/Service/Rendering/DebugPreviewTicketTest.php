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
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\Debug\DebugPreviewTicket;

/** The ticket that lets the site preview of the editor show the debug bar. */
final class DebugPreviewTicketTest extends TestCase
{
    private const SECRET = 'site-secret';
    private const NOW = 1_800_000_000;

    public function testATicketNamesItsAdministratorForItsFormUntilItExpires(): void
    {
        $ticket = DebugPreviewTicket::issue(133, 42, self::SECRET, self::NOW);

        self::assertSame(42, DebugPreviewTicket::userId($ticket, 133, self::SECRET, self::NOW));
        self::assertSame(
            42,
            DebugPreviewTicket::userId($ticket, 133, self::SECRET, self::NOW + DebugPreviewTicket::LIFETIME)
        );
        self::assertNull(
            DebugPreviewTicket::userId($ticket, 133, self::SECRET, self::NOW + DebugPreviewTicket::LIFETIME + 1)
        );
    }

    public function testATicketIsRefusedForAnotherFormOrAnotherSecret(): void
    {
        $ticket = DebugPreviewTicket::issue(133, 42, self::SECRET, self::NOW);

        self::assertNull(DebugPreviewTicket::userId($ticket, 134, self::SECRET, self::NOW));
        self::assertNull(DebugPreviewTicket::userId($ticket, 133, 'other', self::NOW));
        self::assertNull(DebugPreviewTicket::userId($ticket, 133, '', self::NOW));
    }

    public function testChangingTheAdministratorOrTheExpiryBreaksTheSignature(): void
    {
        [, $expiry, $signature] = explode('.', DebugPreviewTicket::issue(133, 42, self::SECRET, self::NOW));

        self::assertNull(DebugPreviewTicket::userId('1.' . $expiry . '.' . $signature, 133, self::SECRET, self::NOW));
        self::assertNull(DebugPreviewTicket::userId('42.' . ($expiry + 99999) . '.' . $signature, 133, self::SECRET, self::NOW));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'no signature' => ['42.1800000000'];
        yield 'user zero' => ['0.1800000000.' . str_repeat('a', 64)];
        yield 'upper-case signature' => ['42.1800000000.' . str_repeat('A', 64)];
        yield 'extra part' => ['42.1800000000.' . str_repeat('a', 64) . '.x'];
        yield 'text' => ['admin'];
    }

    #[DataProvider('malformedProvider')]
    public function testAMalformedTicketIsRefused(string $ticket): void
    {
        self::assertNull(DebugPreviewTicket::userId($ticket, 133, self::SECRET, self::NOW));
    }
}
