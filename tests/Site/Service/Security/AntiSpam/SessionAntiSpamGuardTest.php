<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Security\AntiSpam;

use InvalidArgumentException;
use Joomla\Session\SessionInterface;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\AntiSpamPolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam\SessionAntiSpamGuard;

if (!interface_exists(SessionInterface::class)) {
    eval(
        'namespace Joomla\\Session;'
        . 'interface SessionInterface {'
        . ' public function get($name, $default = null);'
        . ' public function set($name, $value = null);'
        . ' public function remove($name);'
        . '}'
    );
}

final class SessionAntiSpamGuardTest extends TestCase
{
    public function testPolicyReadsOnlyBoundedQuickmodeProperties(): void
    {
        $policy = AntiSpamPolicy::fromProperties([
            'antiSpamHoneypot' => true,
            'antiSpamReply' => '  ' . str_repeat('é', 201),
            'antiSpamMinFillSeconds' => 8,
            'antiSpamMaxPerHour' => 4,
        ]);

        self::assertTrue($policy->honeypot);
        self::assertSame(str_repeat('é', 200), $policy->honeypotReply);
        self::assertSame(8, $policy->minFillSeconds);
        self::assertSame(4, $policy->maxSubmissions);
        self::assertSame(3600, $policy->rateWindowSeconds);
    }

    public function testInvalidStoredPropertiesLeaveOptionalChecksDisabled(): void
    {
        $policy = AntiSpamPolicy::fromProperties([
            'antiSpamHoneypot' => 'unexpected',
            'antiSpamReply' => ['invalid'],
            'antiSpamMinFillSeconds' => -4,
            'antiSpamMaxPerHour' => 2001,
        ]);

        self::assertFalse($policy->honeypot);
        self::assertSame('', $policy->honeypotReply);
        self::assertSame(0, $policy->minFillSeconds);
        self::assertSame(0, $policy->maxSubmissions);
        self::assertSame(0, $policy->rateWindowSeconds);
    }

    public function testDisabledControlsAcceptAnOrdinarySubmissionWithoutATicket(): void
    {
        $guard = $this->guard();

        self::assertNull($guard->refusal(12, '', 'ignored', new AntiSpamPolicy(), 100));
        $guard->recordSubmission(12, new AntiSpamPolicy(), 100);
        self::assertNull($guard->refusal(12, '', 'ignored', new AntiSpamPolicy(), 101));
    }

    public function testHoneypotRejectsFilledValueWhenEnabled(): void
    {
        $guard = $this->guard();
        $policy = new AntiSpamPolicy(honeypot: true);

        self::assertSame('honeypot', $guard->refusal(12, '', 'automated entry', $policy, 100));
        self::assertNull($guard->refusal(12, '', '', $policy, 100));
    }

    public function testHoneypotOnlyPolicyDoesNotRequireATicket(): void
    {
        $guard = $this->guard();
        $policy = AntiSpamPolicy::fromProperties(['antiSpamHoneypot' => true]);

        self::assertFalse($policy->needsTicket());
        self::assertNull($guard->refusal(12, '', '', $policy, 100));
        self::assertSame('honeypot', $guard->refusal(12, '', 'automated entry', $policy, 100));
    }

    public function testMinimumFillTimeUsesAServerIssuedPerFormTicket(): void
    {
        $guard = $this->guard();
        $policy = new AntiSpamPolicy(minFillSeconds: 5);
        $ticket = $guard->issue(12, 100);

        self::assertSame('missing_ticket', $guard->refusal(12, '', '', $policy, 105));
        self::assertSame('missing_ticket', $guard->refusal(13, $ticket, '', $policy, 105));
        self::assertSame('too_fast', $guard->refusal(12, $ticket, '', $policy, 104));
        self::assertNull($guard->refusal(12, $ticket, '', $policy, 105));
        self::assertSame(
            'missing_ticket',
            $guard->refusal(12, $ticket, '', $policy, 100 + SessionAntiSpamGuard::TICKET_LIFETIME)
        );
    }

    public function testSeparateTicketsRemainValidAcrossTabsAndPageTransitions(): void
    {
        $guard = $this->guard();
        $policy = new AntiSpamPolicy(minFillSeconds: 3);
        $first = $guard->issue(12, 100);
        $second = $guard->issue(12, 101);

        self::assertNotSame($first, $second);
        self::assertNull($guard->refusal(12, $first, '', $policy, 104));
        self::assertNull($guard->refusal(12, $second, '', $policy, 104));
        self::assertNull($guard->refusal(12, $first, '', $policy, 105));
        self::assertSame($first, $guard->issue(12, 106, $first));
    }

    public function testRateLimitCountsOnlyRecordedSuccessesAndResetsAfterWindow(): void
    {
        $guard = $this->guard();
        $policy = new AntiSpamPolicy(maxSubmissions: 2, rateWindowSeconds: 60);

        self::assertNull($guard->refusal(12, '', '', $policy, 100));
        self::assertNull($guard->refusal(12, '', '', $policy, 100));
        $guard->recordSubmission(12, $policy, 100);
        $guard->recordSubmission(12, $policy, 110);
        self::assertSame('rate_limited', $guard->refusal(12, '', '', $policy, 111));
        self::assertNull($guard->refusal(13, '', '', $policy, 111));
        self::assertNull($guard->refusal(12, '', '', $policy, 160));
    }

    public function testRateLimitOnlyPolicyDoesNotRequireATicket(): void
    {
        $guard = $this->guard();
        $policy = AntiSpamPolicy::fromProperties(['antiSpamMaxPerHour' => 1]);

        self::assertFalse($policy->needsTicket());
        self::assertNull($guard->refusal(12, '', '', $policy, 100));
        $guard->recordSubmission(12, $policy, 100);
        self::assertSame('rate_limited', $guard->refusal(12, '', '', $policy, 101));
    }

    public function testInvalidPolicyCannotDisableOneHalfOfRateLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AntiSpamPolicy(maxSubmissions: 2);
    }

    private function guard(): SessionAntiSpamGuard
    {
        $session = new class implements SessionInterface {
            /** @var array<string, mixed> */
            private array $data = [];

            public function get($name, $default = null)
            {
                return $this->data[$name] ?? $default;
            }

            public function set($name, $value = null)
            {
                $previous = $this->data[$name] ?? null;
                $this->data[$name] = $value;

                return $previous;
            }

            public function remove($name)
            {
                $previous = $this->data[$name] ?? null;
                unset($this->data[$name]);

                return $previous;
            }
        };

        return new SessionAntiSpamGuard($session);
    }
}
