<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\MigrationStore;

final class MemoryMigrationStore implements MigrationStore
{
    /** @var array<string, array{version: string, description: string, status: string}> */
    public array $rows = [];
    public bool $locked = false;

    public function acquire(): void
    {
        if ($this->locked) {
            throw new \RuntimeException('Locked');
        }
        $this->locked = true;
    }
    public function release(): void
    {
        $this->locked = false;
    }
    public function history(): array
    {
        return $this->rows;
    }
    public function plan(array $migrations, array $notRequired = []): void
    {
        foreach ([...$migrations, ...$notRequired] as $index => $migration) {
            $this->rows[$migration->id()] ??= [
                'version' => $migration->version(),
                'description' => $migration->description(),
                'status' => $index < count($migrations) ? 'pending' : 'skipped',
            ];
        }
    }
    public function running(string $id): void
    {
        $this->rows[$id]['status'] = 'running';
    }
    public function complete(string $id): void
    {
        $this->rows[$id]['status'] = 'completed';
    }
    public function failed(string $id, string $errorClass): void
    {
        $this->rows[$id]['status'] = 'failed';
    }
}
