<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Integration\Outbox;

\defined('_JEXEC') or die;

/** States persisted for an integration event by the outbox transport. */
enum OutboxStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Success = 'success';
    case Failed = 'failed';
    case Discarded = 'discarded';

    public function isTerminal(): bool
    {
        return $this === self::Success || $this === self::Failed || $this === self::Discarded;
    }
}
