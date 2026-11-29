<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

/** A complementary, immutable migration. Schema changes belong in Joomla SQL updates. */
interface Migration
{
    public function id(): string;

    public function version(): string;

    public function description(): string;

    /** Whether the operation is required when installing the target version afresh. */
    public function runOnFreshInstall(): bool;

    /**
     * Throw when the migration cannot be safely executed. A sensitive operation
     * must confirm that its appropriate backup exists and is usable here.
     */
    public function preconditions(): void;

    public function up(): void;

    /** Confirm the complete postcondition before recording success. */
    public function verify(): bool;
}
