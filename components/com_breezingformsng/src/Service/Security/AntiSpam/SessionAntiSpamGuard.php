<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam;

\defined('_JEXEC') or die;

use Joomla\Session\SessionInterface;

/** Session-backed checks for a public form submission, with no visitor IP stored. */
final class SessionAntiSpamGuard
{
    public const TICKET_LIFETIME = 86400;

    private const TICKET_LIMIT = 20;

    private const TICKETS_KEY = 'com_breezingformsng.anti_spam_tickets';

    private const SUBMISSIONS_KEY = 'com_breezingformsng.anti_spam_submissions';

    public function __construct(private readonly SessionInterface $session)
    {
    }

    public static function honeypotName(string $ticket): string
    {
        return 'company_website_' . substr(hash('sha256', $ticket), 0, 10);
    }

    /** Issue on the initial page, then keep the same ticket through multi-page navigation. */
    public function issue(int $formId, ?int $now = null, string $existingTicket = ''): string
    {
        $this->assertFormId($formId);
        $now ??= time();
        $tickets = $this->validTickets($formId, $now);

        if (isset($tickets[$existingTicket])) {
            return $existingTicket;
        }

        $ticket = bin2hex(random_bytes(16));
        $tickets[$ticket] = $now;
        $this->session->set($this->ticketKey($formId), array_slice($tickets, -self::TICKET_LIMIT, null, true));

        return $ticket;
    }

    /**
     * Return a stable machine code, or null when the request may continue.
     * The caller must not store or mail on refusal, regardless of the displayed message.
     */
    public function refusal(
        int $formId,
        string $ticket,
        string $honeypotValue,
        AntiSpamPolicy $policy,
        ?int $now = null
    ): ?string {
        $this->assertFormId($formId);
        $now ??= time();

        if ($policy->honeypot && $honeypotValue !== '') {
            return 'honeypot';
        }

        if ($policy->needsTicket()) {
            $issued = $this->validTickets($formId, $now)[$ticket] ?? null;

            if ($issued === null) {
                return 'missing_ticket';
            }

            if ($now - $issued < $policy->minFillSeconds) {
                return 'too_fast';
            }
        }

        if (
            $policy->hasRateLimit()
            && count($this->recentSubmissions($formId, $policy, $now)) >= $policy->maxSubmissions
        ) {
            return 'rate_limited';
        }

        return null;
    }

    /** Call only once a submission has succeeded, so validation retries are not counted. */
    public function recordSubmission(int $formId, AntiSpamPolicy $policy, ?int $now = null): void
    {
        $this->assertFormId($formId);

        if (!$policy->hasRateLimit()) {
            return;
        }

        $now ??= time();
        $times = $this->recentSubmissions($formId, $policy, $now);
        $times[] = $now;
        $this->session->set($this->submissionKey($formId), $times);
    }

    /** @return array<string, int> */
    private function validTickets(int $formId, int $now): array
    {
        $stored = $this->session->get($this->ticketKey($formId), []);
        $valid = [];

        foreach (is_array($stored) ? $stored : [] as $ticket => $issued) {
            if (
                is_string($ticket)
                && preg_match('/^[0-9a-f]{32}$/', $ticket) === 1
                && is_int($issued)
                && $issued <= $now
                && $now - $issued < self::TICKET_LIFETIME
            ) {
                $valid[$ticket] = $issued;
            }
        }

        return $valid;
    }

    /** @return list<int> */
    private function recentSubmissions(int $formId, AntiSpamPolicy $policy, int $now): array
    {
        $stored = $this->session->get($this->submissionKey($formId), []);
        $recent = [];

        foreach (is_array($stored) ? $stored : [] as $submitted) {
            if (is_int($submitted) && $submitted <= $now && $now - $submitted < $policy->rateWindowSeconds) {
                $recent[] = $submitted;
            }
        }

        return $recent;
    }

    private function ticketKey(int $formId): string
    {
        return self::TICKETS_KEY . '.' . $formId;
    }

    private function submissionKey(int $formId): string
    {
        return self::SUBMISSIONS_KEY . '.' . $formId;
    }

    private function assertFormId(int $formId): void
    {
        if ($formId <= 0) {
            throw new \InvalidArgumentException('Form ID must be positive.');
        }
    }
}
