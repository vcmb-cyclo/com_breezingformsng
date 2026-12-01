<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering;

\defined('_JEXEC') or die;

final class PreviewTicket
{
    public static function issue(int $formId, string $secret, string $nonce, int $now): string
    {
        $expires = $now + 3600;
        $payload = $formId . '.' . $expires;

        return $payload . '.' . hash_hmac('sha256', 'bfng-preview:' . $payload . ':' . $nonce, $secret);
    }

    public static function formId(string $ticket, string $secret, string $nonce, int $now): ?int
    {
        if (
            preg_match('/^[a-f0-9]{64}$/D', $nonce) !== 1
            || preg_match('/^([1-9][0-9]*)\.([0-9]+)\.([a-f0-9]{64})$/D', $ticket, $parts) !== 1
        ) {
            return null;
        }

        $expires = (int) $parts[2];
        $payload = $parts[1] . '.' . $parts[2];
        if (
            $expires < $now || $expires > $now + 3600
            || !hash_equals(hash_hmac('sha256', 'bfng-preview:' . $payload . ':' . $nonce, $secret), $parts[3])
        ) {
            return null;
        }

        return (int) $parts[1];
    }
}
