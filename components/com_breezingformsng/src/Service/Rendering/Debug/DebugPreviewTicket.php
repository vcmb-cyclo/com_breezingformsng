<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\Debug;

/**
 * Lets the "Site Preview" of the editor show the debug bar. The preview is a page of the site, which has
 * its own session: an administrator is not signed in there. The editor therefore adds a ticket to the
 * address, signed with the secret of the site, for one form and one administrator, valid for a few hours.
 * The ticket only shows the bar: saving a change from it still needs a Super User signed in on the site.
 */
final class DebugPreviewTicket
{
    public const PARAM = 'bfng_debug_ticket';

    public const LIFETIME = 14400;

    public static function issue(int $formId, int $userId, string $secret, int $now): string
    {
        $expiry = $now + self::LIFETIME;

        return $userId . '.' . $expiry . '.' . self::signature($formId, $userId, $expiry, $secret);
    }

    /** @return int|null The id of the administrator who issued the ticket, null when it is not valid. */
    public static function userId(string $ticket, int $formId, string $secret, int $now): ?int
    {
        if ($secret === '' || preg_match('/^([1-9][0-9]{0,9})\.([0-9]{1,12})\.([0-9a-f]{64})$/D', $ticket, $parts) !== 1) {
            return null;
        }

        $userId = (int) $parts[1];
        $expiry = (int) $parts[2];

        return $expiry >= $now && hash_equals(self::signature($formId, $userId, $expiry, $secret), $parts[3])
            ? $userId
            : null;
    }

    private static function signature(int $formId, int $userId, int $expiry, string $secret): string
    {
        return hash_hmac('sha256', 'bfng-debug-preview|' . $formId . '|' . $userId . '|' . $expiry, $secret);
    }
}
