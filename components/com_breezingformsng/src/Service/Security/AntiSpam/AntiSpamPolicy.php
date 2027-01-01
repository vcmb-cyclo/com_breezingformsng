<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security\AntiSpam;

\defined('_JEXEC') or die;

use InvalidArgumentException;

/** Per-form controls; zero disables a timing or rate limit. */
final readonly class AntiSpamPolicy
{
    /** @param array<string, mixed> $properties */
    public static function fromProperties(array $properties): self
    {
        $minimum = filter_var($properties['antiSpamMinFillSeconds'] ?? 0, FILTER_VALIDATE_INT);
        $maximum = filter_var($properties['antiSpamMaxPerHour'] ?? 0, FILTER_VALIDATE_INT);
        $reply = $properties['antiSpamReply'] ?? '';

        return new self(
            honeypot: ($properties['antiSpamHoneypot'] ?? false) === true,
            minFillSeconds: $minimum !== false && $minimum >= 0 && $minimum <= 3600 ? $minimum : 0,
            maxSubmissions: $maximum !== false && $maximum >= 0 && $maximum <= 1000 ? $maximum : 0,
            rateWindowSeconds: $maximum !== false && $maximum > 0 && $maximum <= 1000 ? 3600 : 0,
            honeypotReply: is_string($reply) ? mb_substr(trim($reply), 0, 200) : ''
        );
    }

    public function __construct(
        public bool $honeypot = false,
        public int $minFillSeconds = 0,
        public int $maxSubmissions = 0,
        public int $rateWindowSeconds = 0,
        public string $honeypotReply = ''
    ) {
        if ($minFillSeconds < 0 || $minFillSeconds > 3600) {
            throw new InvalidArgumentException('Minimum fill time must be between 0 and 3600 seconds.');
        }

        if ($maxSubmissions < 0 || $maxSubmissions > 1000) {
            throw new InvalidArgumentException('Submission limit must be between 0 and 1000.');
        }

        if ($rateWindowSeconds < 0 || $rateWindowSeconds > 86400) {
            throw new InvalidArgumentException('Rate window must be between 0 and 86400 seconds.');
        }

        if (($maxSubmissions === 0) !== ($rateWindowSeconds === 0)) {
            throw new InvalidArgumentException('Submission limit and rate window must both be enabled or disabled.');
        }
    }

    public function needsTicket(): bool
    {
        return $this->minFillSeconds > 0;
    }

    public function hasRateLimit(): bool
    {
        return $this->maxSubmissions > 0;
    }
}
