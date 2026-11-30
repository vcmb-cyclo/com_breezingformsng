<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\PreviewTicket;

final class PreviewTicketTest extends TestCase
{
    public function testTicketRequiresTheBrowserNonceAndExpires(): void
    {
        $nonce = str_repeat('a', 64);
        $ticket = PreviewTicket::issue(42, 'test-secret', $nonce, 1000);

        self::assertSame(42, PreviewTicket::formId($ticket, 'test-secret', $nonce, 1001));
        self::assertNull(PreviewTicket::formId($ticket, 'test-secret', '', 1001));
        self::assertNull(PreviewTicket::formId($ticket, 'test-secret', str_repeat('b', 64), 1001));
        self::assertNull(PreviewTicket::formId($ticket . 'x', 'test-secret', $nonce, 1001));
        self::assertNull(PreviewTicket::formId($ticket, 'test-secret', $nonce, 4601));
    }
}
