<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

interface MigrationStore
{
    public function acquire(): void;

    public function release(): void;

    /** @return array<string, array{version: string, description: string, status: string}> */
    public function history(): array;

    /**
     * Persist the complete plan atomically.
     *
     * @param list<Migration> $migrations  To be run
     * @param list<Migration> $notRequired Recorded as skipped, never to be run on this installation
     */
    public function plan(array $migrations, array $notRequired = []): void;

    public function running(string $id): void;

    public function complete(string $id): void;

    public function failed(string $id, string $errorClass): void;
}
