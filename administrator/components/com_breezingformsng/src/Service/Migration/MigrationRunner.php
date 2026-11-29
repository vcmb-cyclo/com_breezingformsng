<?php

/** @package BreezingFormsNG */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service\Migration;

/** @psalm-suppress ParadoxicalCondition The installer bootstrap already checks this runtime access guard. */
\defined('_JEXEC') or die;

/** Executes registered complementary migrations under a single durable plan. */
final class MigrationRunner
{
    /** @var \Closure(string): void */
    private \Closure $logger;

    /** @param list<Migration> $migrations @param callable(string): void $logger */
    public function __construct(
        private readonly MigrationStore $store,
        private readonly array $migrations,
        callable $logger
    ) {
        $this->logger = \Closure::fromCallable($logger);
    }

    /**
     * A failed or interrupted operation must be inspected and explicitly acknowledged before retry.
     *
     * @param list<string> $resumeIds Explicitly authorised migrations to retry after inspection
     */
    public function run(
        ?string $installedVersion,
        string $targetVersion,
        bool $freshInstall,
        array $resumeIds = []
    ): void {
        SemanticVersion::compare($targetVersion, $targetVersion);

        if (!$freshInstall) {
            if ($installedVersion === null || $installedVersion === '') {
                throw new \RuntimeException('Cannot determine the installed version for migration.');
            }

            if (SemanticVersion::compare($installedVersion, $targetVersion) > 0) {
                throw new \RuntimeException('Downgrades are not supported by the migration runner.');
            }
        }

        $registered = [];

        foreach ($this->migrations as $migration) {
            $id = $migration->id();
            SemanticVersion::compare($migration->version(), $migration->version());

            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,190}$/D', $id) !== 1 || isset($registered[$id])) {
                throw new \InvalidArgumentException('Invalid or duplicate migration ID: ' . $id);
            }

            if ($migration->description() === '' || strlen($migration->description()) > 255) {
                throw new \InvalidArgumentException('Invalid migration description: ' . $id);
            }

            $registered[$id] = $migration;
        }

        uasort($registered, static function (Migration $a, Migration $b): int {
            return SemanticVersion::compare($a->version(), $b->version()) ?: strcmp($a->id(), $b->id());
        });

        $this->store->acquire();

        try {
            $history = $this->store->history();
            $plan = [];

            foreach ($history as $id => $entry) {
                if (!isset($registered[$id]) && $entry['status'] !== 'completed') {
                    throw new \RuntimeException('Incomplete migration is absent from registry: ' . $id);
                }
            }

            foreach ($registered as $id => $migration) {
                $id = (string) $id;
                $entry = $history[$id] ?? null;

                if (
                    $entry !== null && ($entry['version'] !== $migration->version()
                    || $entry['description'] !== $migration->description())
                ) {
                    throw new \RuntimeException('Recorded migration metadata changed: ' . $id);
                }

                if (
                    $entry !== null
                    && !in_array($entry['status'], ['pending', 'running', 'failed', 'completed'], true)
                ) {
                    throw new \RuntimeException('Unknown migration status: ' . $id);
                }

                if ($entry !== null || SemanticVersion::compare($migration->version(), $targetVersion) > 0) {
                    continue;
                }

                if (
                    ($freshInstall && $migration->runOnFreshInstall())
                    || (!$freshInstall
                        && SemanticVersion::compare($migration->version(), (string) $installedVersion) > 0)
                ) {
                    $plan[] = $migration;
                }
            }

            // Save every step before execution. Joomla may already have recorded its target version
            // when a process dies, so subsequent attempts must recover the original pending plan.
            $this->store->plan($plan);
            $history = $this->store->history();

            foreach ($registered as $id => $migration) {
                $id = (string) $id;
                $status = $history[$id]['status'] ?? null;

                if ($status === null || $status === 'completed') {
                    continue;
                }

                if (SemanticVersion::compare($migration->version(), $targetVersion) > 0) {
                    throw new \RuntimeException('An incomplete migration targets a newer version: ' . $id);
                }

                if (($status === 'failed' || $status === 'running') && !in_array($id, $resumeIds, true)) {
                    throw new \RuntimeException('Migration requires inspection and explicit resumption: ' . $id);
                }

                if ($status === 'failed' || $status === 'running') {
                    ($this->logger)(
                        'Resuming migration ' . $id . ' after inspection (previous status: ' . $status . ').'
                    );
                }

                ($this->logger)('Starting migration ' . $id . ' (' . $migration->version() . ').');
                $this->store->running($id);
                $phase = 'preconditions';

                try {
                    $migration->preconditions();

                    if ($migration instanceof SensitiveMigration) {
                        $phase = 'backup';
                        $migration->prepareBackup();

                        if (!$migration->verifyBackup()) {
                            throw new \RuntimeException('Migration backup verification failed: ' . $id);
                        }
                    }

                    $phase = 'up';
                    $migration->up();
                    $phase = 'verify';

                    if (!$migration->verify()) {
                        throw new \RuntimeException('Migration verification failed: ' . $id);
                    }

                    $phase = 'history';
                    $this->store->complete($id);
                } catch (\Throwable $error) {
                    $this->store->failed($id, $phase . ':' . $error::class);
                    ($this->logger)('Migration ' . $id . ' failed during ' . $phase . ' (' . $error::class . ').');
                    throw new \RuntimeException(
                        'Migration failed: ' . $id . ' during ' . $phase . ' (' . $error::class . ').',
                        0,
                        $error
                    );
                }

                ($this->logger)('Completed migration ' . $id . '.');
            }
        } finally {
            $this->store->release();
        }
    }
}
