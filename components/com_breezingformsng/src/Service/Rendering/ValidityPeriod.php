<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * When a form accepts submissions: an opening and a closing date, a number of
 * records. Read from the root properties of a QuickMode form; the pages shown
 * instead of the form carry the condition themselves, so that moving a page
 * keeps it.
 */
final class ValidityPeriod
{
    public const BEFORE = 'before';
    public const AFTER = 'after';
    public const FULL = 'full';

    private function __construct(
        public readonly ?\DateTimeImmutable $opening,
        public readonly ?\DateTimeImmutable $closing,
        public readonly int $maxRecords
    ) {
    }

    /**
     * A record limit counts the stored records: it never fills on a form that stores none.
     *
     * @param string $templateCode The form of the editor, as stored
     * @param int    $dblog        Whether the submissions are stored, 0 for no
     */
    public static function limitWithoutRecords(string $templateCode, int $dblog): bool
    {
        $tree = json_decode((string) base64_decode($templateCode), true);

        return $dblog === 0 && \is_array($tree) && \is_array($tree['properties'] ?? null)
            && Cast::int($tree['properties']['validityMaxRecords'] ?? 0) > 0;
    }

    /**
     * @param array<string, mixed> $properties Root properties of the form
     * @param \DateTimeZone        $zone       Time zone of the site
     */
    public static function fromProperties(array $properties, \DateTimeZone $zone): self
    {
        $max = $properties['validityMaxRecords'] ?? 0;
        $max = \is_int($max) || (\is_string($max) && ctype_digit($max)) ? (int) $max : 0;

        return new self(
            // Without a time, the form opens as the day starts and closes as it ends.
            self::moment($properties, 'validityOpen', '00:00', 0, $zone),
            self::moment($properties, 'validityClose', '23:59', 59, $zone),
            max(0, $max)
        );
    }

    public function isEmpty(): bool
    {
        return $this->opening === null && $this->closing === null && $this->maxRecords === 0;
    }

    /** Whether the period has a value for this condition. */
    public function sets(mixed $condition): bool
    {
        return match ($condition) {
            self::BEFORE => $this->opening !== null,
            self::AFTER => $this->closing !== null,
            self::FULL => $this->maxRecords > 0,
            default => false,
        };
    }

    /**
     * @param int $records Records of the form that count towards the limit
     *
     * @return self::BEFORE|self::AFTER|self::FULL|null What closes the form, null when it is open
     */
    public function closedBy(\DateTimeImmutable $now, int $records): ?string
    {
        return match (true) {
            $this->opening !== null && $now < $this->opening => self::BEFORE,
            $this->closing !== null && $now > $this->closing => self::AFTER,
            $this->maxRecords > 0 && $records >= $this->maxRecords => self::FULL,
            default => null,
        };
    }

    /**
     * @param list<array<string, mixed>> $pages Properties of the pages of the form
     *
     * @return int|null Number of the page shown instead of the form, null for the standard message
     */
    public static function pageFor(array $pages, string $condition): ?int
    {
        foreach ($pages as $page) {
            $conditions = $page['validityPages'] ?? null;

            if (\is_array($conditions) && \in_array($condition, $conditions, true)) {
                $number = Cast::int($page['pageNumber'] ?? 0);

                return $number > 0 ? $number : null;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $properties
     */
    private static function moment(
        array $properties,
        string $key,
        string $defaultTime,
        int $seconds,
        \DateTimeZone $zone
    ): ?\DateTimeImmutable {
        $date = $properties[$key . 'Date'] ?? '';
        $time = $properties[$key . 'Time'] ?? '';
        $time = \is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) === 1 ? $time : $defaultTime;

        if (!\is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $part) !== 1) {
            return null;
        }

        if (!checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return (new \DateTimeImmutable($date . ' ' . $time, $zone))->modify('+' . $seconds . ' seconds');
    }
}
