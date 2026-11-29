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

    /** @param list<Migration> $migrations Persist the complete plan atomically. */
    public function plan(array $migrations): void;

    public function running(string $id): void;

    public function complete(string $id): void;

    public function failed(string $id, string $errorClass): void;
}
