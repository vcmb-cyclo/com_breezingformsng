<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** Explicitly registered migrations; SQL schema upgrades remain Joomla's responsibility. */
final class MigrationRegistry
{
    /** @return list<Migration> */
    public static function all(DatabaseInterface $db): array
    {
        return [];
    }
}
