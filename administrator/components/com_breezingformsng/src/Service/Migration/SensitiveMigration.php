<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

\defined('_JEXEC') or die;

/** A migration whose operation requires a verified backup before it starts. */
interface SensitiveMigration extends Migration
{
    /** Create a suitable backup or locate a previously prepared one. */
    public function prepareBackup(): void;

    /** Confirm that the backup is restorable and covers the resources being changed. */
    public function verifyBackup(): bool;
}
