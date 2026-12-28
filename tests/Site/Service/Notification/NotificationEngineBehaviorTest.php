<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Notification;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Execute both real notification entry points with an in-memory mail transport. */
final class NotificationEngineBehaviorTest extends TestCase
{
    /** @return array{mails: list<array<mixed>>, logs: list<string>} */
    private function notify(string $scenario, bool $adminHtml = true, bool $visitorHtml = true): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/notification-engine.php', $scenario, $adminHtml ? '1' : '0', $visitorHtml ? '1' : '0'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error . $output);
        self::assertSame('', $error, 'The notification emitted a PHP warning.');

        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function htmlModes(): iterable
    {
        yield 'both HTML' => [true, true];
        yield 'both plain' => [false, false];
        yield 'admin HTML only' => [true, false];
        yield 'visitor HTML only' => [false, true];
    }

    #[DataProvider('htmlModes')]
    public function testBothMailsUseTheirOwnRecipientSubjectAndHtmlMode(bool $adminHtml, bool $visitorHtml): void
    {
        $result = $this->notify('normal', $adminHtml, $visitorHtml);
        self::assertCount(2, $result['mails']);
        self::assertSame([], $result['logs']);
        foreach ([$adminHtml, $visitorHtml] as $index => $html) {
            $mail = $result['mails'][$index];
            self::assertSame('site@example.org', $mail[0]);
            self::assertSame('Site', $mail[1]);
            self::assertSame($index === 0 ? 'admin@example.org' : 'visitor@example.org', $mail[2]);
            self::assertSame(($index === 0 ? 'Admin' : 'Visitor') . ' <b>visitor</b>', $mail[3]);
            self::assertSame(
                $html
                    ? '<p>&lt;b&gt;visitor&lt;/b&gt;</p>|&lt;b&gt;visitor-browser&lt;/b&gt;'
                    : '<p><b>visitor</b></p>|<b>visitor-browser</b>',
                $mail[4]
            );
            self::assertSame($html, $mail[6]);
        }
    }

    public function testAnAbortedProcessorSendsNeitherMail(): void
    {
        self::assertSame(['mails' => [], 'logs' => []], $this->notify('dying'));
    }

    public function testMissingAdminRecipientDoesNotPreventTheVisitorConfirmation(): void
    {
        $result = $this->notify('no-admin-recipient');
        self::assertCount(1, $result['mails']);
        self::assertSame('visitor@example.org', $result['mails'][0][2]);
        self::assertCount(1, $result['logs']);
    }

    public function testAnInvalidVisitorAddressDoesNotReceiveAConfirmation(): void
    {
        $result = $this->notify('invalid-visitor');
        self::assertCount(1, $result['mails']);
        self::assertSame('admin@example.org', $result['mails'][0][2]);
    }
}
