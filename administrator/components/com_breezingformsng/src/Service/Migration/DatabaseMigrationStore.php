<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Durable history and a connection-scoped MySQL/MariaDB advisory lock. */
final class DatabaseMigrationStore implements MigrationStore
{
    private readonly string $lockName;
    private bool $locked = false;

    public function __construct(private readonly DatabaseInterface $db)
    {
        $database = (string) $db->setQuery('SELECT DATABASE()')->loadResult();

        if ($database === '') {
            throw new \RuntimeException('A migration lock requires a selected database.');
        }

        $this->lockName = 'bfng:migrations:' . substr(hash('sha256', $database . "\0" . $db->getPrefix()), 0, 32);
    }

    #[\Override]
    public function acquire(): void
    {
        if ($this->locked) {
            throw new \LogicException('Migration lock already held.');
        }

        $query = $this->db->createQuery()->select('GET_LOCK(' . $this->db->quote($this->lockName) . ', 0)');

        if ((int) $this->db->setQuery($query)->loadResult() !== 1) {
            throw new \RuntimeException('Another migration process is active or the database lock is unavailable.');
        }

        $this->locked = true;
    }

    #[\Override]
    public function release(): void
    {
        if (!$this->locked) {
            return;
        }

        $this->locked = false;
        $query = $this->db->createQuery()->select('RELEASE_LOCK(' . $this->db->quote($this->lockName) . ')');
        $this->db->setQuery($query)->loadResult();
    }

    #[\Override]
    public function history(): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName(['migration_id', 'version', 'description', 'status']))
            ->from($this->db->quoteName('#__facileforms_migrations'));
        $rows = $this->db->setQuery($query)->loadAssocList() ?: [];
        $history = [];

        foreach ($rows as $row) {
            $history[(string) $row['migration_id']] = [
                'version' => (string) $row['version'],
                'description' => (string) $row['description'],
                'status' => (string) $row['status'],
            ];
        }

        return $history;
    }

    #[\Override]
    public function plan(array $migrations, array $notRequired = []): void
    {
        if ($migrations === [] && $notRequired === []) {
            return;
        }

        $this->db->transactionStart();

        try {
            foreach ([...$migrations, ...$notRequired] as $index => $migration) {
                $id = $migration->id();
                $version = $migration->version();
                $description = $migration->description();
                $status = $index < count($migrations) ? 'pending' : 'skipped';
                $query = $this->db->createQuery()
                    ->insert($this->db->quoteName('#__facileforms_migrations'))
                    ->columns($this->db->quoteName(['migration_id', 'version', 'description', 'status']))
                    ->values(':id, :version, :description, :status')
                    ->bind(':id', $id, ParameterType::STRING)
                    ->bind(':version', $version, ParameterType::STRING)
                    ->bind(':description', $description, ParameterType::STRING)
                    ->bind(':status', $status, ParameterType::STRING);
                $this->db->setQuery($query)->execute();
            }

            $this->db->transactionCommit();
        } catch (\Throwable $error) {
            $this->db->transactionRollback();
            throw $error;
        }
    }

    #[\Override]
    public function running(string $id): void
    {
        $this->change($id, 'running', '', 'UTC_TIMESTAMP()', 'NULL');
    }

    #[\Override]
    public function complete(string $id): void
    {
        $this->change($id, 'completed', '', null, 'UTC_TIMESTAMP()');
    }

    #[\Override]
    public function failed(string $id, string $errorClass): void
    {
        $this->change($id, 'failed', substr($errorClass, 0, 255), null, 'UTC_TIMESTAMP()');
    }

    private function change(string $id, string $status, string $errorClass, ?string $started, string $finished): void
    {
        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__facileforms_migrations'))
            ->set($this->db->quoteName('status') . ' = :status')
            ->set($this->db->quoteName('error_class') . ' = :errorClass')
            ->set($this->db->quoteName('finished_at') . ' = ' . $finished)
            ->where($this->db->quoteName('migration_id') . ' = :id')
            ->bind(':status', $status, ParameterType::STRING)
            ->bind(':errorClass', $errorClass, ParameterType::STRING)
            ->bind(':id', $id, ParameterType::STRING);

        if ($started !== null) {
            $query->set($this->db->quoteName('started_at') . ' = ' . $started);
        }

        $this->db->setQuery($query)->execute();
    }
}
