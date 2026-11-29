<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\Migration;

final class ExampleMigration implements Migration
{
    public bool $throwPrecondition = false;
    public bool $throwDuringUp = false;
    public bool $verified = true;

    /** @param list<string> $events */
    public function __construct(
        private string $migrationId,
        private string $migrationVersion,
        private array &$events,
        private bool $fresh = false,
    ) {
    }

    public function id(): string
    {
        return $this->migrationId;
    }
    public function version(): string
    {
        return $this->migrationVersion;
    }
    public function description(): string
    {
        return 'Test migration';
    }
    public function runOnFreshInstall(): bool
    {
        return $this->fresh;
    }
    public function preconditions(): void
    {
        if ($this->throwPrecondition) {
            throw new \RuntimeException('Precondition failed');
        }
    }
    public function up(): void
    {
        $this->events[] = $this->migrationId;
        if ($this->throwDuringUp) {
            throw new \RuntimeException('Migration failed');
        }
    }
    public function verify(): bool
    {
        return $this->verified;
    }
}
