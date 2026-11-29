<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

use Joomla\CMS\Installer\Installer;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Keeps the original install context before Joomla changes its manifest cache. */
final class InstallCheckpoint
{
    private readonly string $lockName;
    private bool $locked = false;
    private bool $active = false;

    public function __construct(private readonly DatabaseInterface $db)
    {
        $database = (string) $db->setQuery('SELECT DATABASE()')->loadResult();

        if ($database === '') {
            throw new \RuntimeException('An installation lock requires a selected database.');
        }

        $this->lockName = 'bfng:install:' . substr(hash('sha256', $database . "\0" . $db->getPrefix()), 0, 32);
    }

    public function acquire(): void
    {
        if ($this->locked) {
            return;
        }

        $query = $this->db->createQuery()->select('GET_LOCK(' . $this->db->quote($this->lockName) . ', 0)');

        if ((int) $this->db->setQuery($query)->loadResult() !== 1) {
            throw new \RuntimeException('Another installation is active or the database lock is unavailable.');
        }

        $this->locked = true;
    }

    /**
     * @return array{source: ?string, fresh: bool}
     */
    public function begin(?string $source, string $target, bool $fresh, string $canonicalSqlFile): array
    {
        SemanticVersion::compare($target, $target);
        $this->acquire();

        try {
            $sql = file_get_contents($canonicalSqlFile);

            if ($sql === false || trim($sql) === '') {
                throw new \RuntimeException('The canonical migration schema SQL is missing or empty.');
            }

            foreach (Installer::splitSql($sql) as $statement) {
                if (trim($statement) !== '') {
                    $this->db->setQuery($statement)->execute();
                }
            }

            $query = $this->db->createQuery()
                ->select($this->db->quoteName(['source_version', 'target_version', 'install_type', 'status']))
                ->from($this->db->quoteName('#__facileforms_migration_context'))
                ->where($this->db->quoteName('id') . ' = 1');
            $record = $this->db->setQuery($query)->loadAssoc();

            if (is_array($record)) {
                if (
                    !in_array($record['status'], ['active', 'completed'], true)
                    || !in_array($record['install_type'], ['install', 'update'], true)
                ) {
                    throw new \RuntimeException('Invalid stored installation checkpoint.');
                }

                if ($record['status'] === 'active') {
                    $interrupted = (string) $record['target_version'];

                    // A newer package may carry the correction of the failure: it takes the attempt over.
                    if (SemanticVersion::compare($target, $interrupted) < 0) {
                        throw new \RuntimeException(
                            'An interrupted installation must be resumed with the same or a newer version.'
                        );
                    }

                    $source = $record['source_version'] === null ? null : (string) $record['source_version'];
                    $fresh = $record['install_type'] === 'install';
                    $this->validateSource($source, $target, $fresh);

                    if ($target !== $interrupted) {
                        $query = $this->db->createQuery()
                            ->update($this->db->quoteName('#__facileforms_migration_context'))
                            ->set($this->db->quoteName('target_version') . ' = :target')
                            ->where($this->db->quoteName('id') . ' = 1')
                            ->bind(':target', $target, ParameterType::STRING);
                        $this->db->setQuery($query)->execute();
                    }

                    $this->active = true;

                    return ['source' => $source, 'fresh' => $fresh];
                }
            }

            $this->validateSource($source, $target, $fresh);
            $type = $fresh ? 'install' : 'update';
            $status = 'active';

            if ($record === null) {
                $query = $this->db->createQuery()
                    ->insert($this->db->quoteName('#__facileforms_migration_context'))
                    ->columns($this->db->quoteName([
                        'id', 'source_version', 'target_version', 'install_type', 'status',
                    ]))
                    ->values('1, :source, :target, :type, :status');
            } else {
                $query = $this->db->createQuery()
                    ->update($this->db->quoteName('#__facileforms_migration_context'))
                    ->set($this->db->quoteName('source_version') . ' = :source')
                    ->set($this->db->quoteName('target_version') . ' = :target')
                    ->set($this->db->quoteName('install_type') . ' = :type')
                    ->set($this->db->quoteName('status') . ' = :status')
                    ->where($this->db->quoteName('id') . ' = 1');
            }

            $query->bind(':source', $source, $source === null ? ParameterType::NULL : ParameterType::STRING)
                ->bind(':target', $target, ParameterType::STRING)
                ->bind(':type', $type, ParameterType::STRING)
                ->bind(':status', $status, ParameterType::STRING);
            $this->db->setQuery($query)->execute();
            $this->active = true;

            return ['source' => $source, 'fresh' => $fresh];
        } catch (\Throwable $error) {
            $this->release();
            throw $error;
        }
    }

    private function validateSource(?string $source, string $target, bool $fresh): void
    {
        if (!$fresh && ($source === null || $source === '')) {
            throw new \RuntimeException('Cannot determine the original installation version.');
        }

        if ($source !== null && $source !== '') {
            if (SemanticVersion::compare($source, $target) > 0) {
                throw new \RuntimeException('Downgrades are not supported by the migration checkpoint.');
            }
        }
    }

    public function complete(): void
    {
        if (!$this->locked || !$this->active) {
            throw new \LogicException('No installation checkpoint is active.');
        }

        $query = $this->db->createQuery()
            ->update($this->db->quoteName('#__facileforms_migration_context'))
            ->set($this->db->quoteName('status') . ' = ' . $this->db->quote('completed'))
            ->where($this->db->quoteName('id') . ' = 1');
        $this->db->setQuery($query)->execute();
        $this->active = false;
    }

    public function release(): void
    {
        if (!$this->locked) {
            return;
        }

        $this->locked = false;
        $query = $this->db->createQuery()->select('RELEASE_LOCK(' . $this->db->quote($this->lockName) . ')');
        $this->db->setQuery($query)->loadResult();
    }

    public function __destruct()
    {
        if ($this->locked) {
            try {
                $this->release();
            } catch (\Throwable) {
                // Connection shutdown also releases the database advisory lock.
            }
        }
    }
}
