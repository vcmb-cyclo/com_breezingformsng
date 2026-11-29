<?php

/** Runs inside a disposable Joomla/PHP container against a disposable MySQL database. */

declare(strict_types=1);

define('_JEXEC', 1);
require '/usr/src/joomla/libraries/vendor/autoload.php';
require '/workspace/administrator/components/com_breezingformsng/src/Service/Migration/bootstrap.php';

use Joomla\Database\DatabaseFactory;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\DatabaseMigrationStore;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\InstallCheckpoint;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\Migration;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\MigrationRunner;

$factory = new DatabaseFactory();
$options = ['host' => '127.0.0.1', 'user' => 'root', 'password' => 'migration-test',
    'database' => 'migration_test', 'prefix' => 'bfng_test_', 'utf8mb4' => true];
$first = $factory->getDriver('mysqli', $options);
$second = $factory->getDriver('mysqli', $options);
$sqlFile = '/workspace/administrator/components/com_breezingformsng/sql/updates/mysql/6.1.4.sql';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// Named MySQL locks are server-wide. Independent Joomla databases may use the same prefix.
$first->setQuery('CREATE DATABASE `migration_other_test`')->execute();
$otherOptions = $options;
$otherOptions['database'] = 'migration_other_test';
$otherDatabase = $factory->getDriver('mysqli', $otherOptions);
$firstCheckpoint = new InstallCheckpoint($first);
$otherCheckpoint = new InstallCheckpoint($otherDatabase);
$firstCheckpoint->acquire();
try {
    $otherCheckpoint->acquire();
    $otherCheckpoint->release();
} finally {
    $firstCheckpoint->release();
}
$firstStore = new DatabaseMigrationStore($first);
$independentStore = new DatabaseMigrationStore($otherDatabase);
$firstStore->acquire();
try {
    $independentStore->acquire();
    $independentStore->release();
} finally {
    $firstStore->release();
}

$invalidCheckpoint = new InstallCheckpoint($first);
try {
    $invalidCheckpoint->begin('2.0.0', '1.0.0', false, $sqlFile);
    throw new LogicException('A downgrade was accepted.');
} catch (RuntimeException $error) {
    $assert(str_contains(strtolower($error->getMessage()), 'downgrade'), 'Unexpected downgrade error.');
}

$checkpoint = new InstallCheckpoint($first);
$context = $checkpoint->begin('1.0.0', '2.0.0', false, $sqlFile);
$assert($context === ['source' => '1.0.0', 'fresh' => false], 'Initial checkpoint differs.');

try {
    (new InstallCheckpoint($second))->begin('1.0.0', '2.0.0', false, $sqlFile);
    throw new LogicException('A second connection acquired the held install lock.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'Another installation'), 'Unexpected concurrent-install error.');
}

// Simulate process interruption after Joomla records the target but before any migration is planned.
$checkpoint->release();
$resumed = new InstallCheckpoint($second);
$context = $resumed->begin('2.0.0', '2.0.0', false, $sqlFile);
$assert($context === ['source' => '1.0.0', 'fresh' => false], 'Original source version was lost.');
$resumed->release();

try {
    (new InstallCheckpoint($first))->begin('2.0.0', '1.5.0', false, $sqlFile);
    throw new LogicException('An older target was accepted for an incomplete install.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'same or a newer'), 'Unexpected interrupted-target error.');
}

// A newer package takes the interrupted attempt over and keeps its original source.
$newer = new InstallCheckpoint($first);
$context = $newer->begin('2.0.0', '3.0.0', false, $sqlFile);
$assert($context === ['source' => '1.0.0', 'fresh' => false], 'A newer target lost the source version.');
$newer->release();

try {
    (new InstallCheckpoint($first))->begin('3.0.0', '2.0.0', false, $sqlFile);
    throw new LogicException('The newer target was not recorded.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'same or a newer'), 'Unexpected superseded-target error.');
}

$resumed = new InstallCheckpoint($first);
$context = $resumed->begin('3.0.0', '3.0.0', false, $sqlFile);
$assert($context === ['source' => '1.0.0', 'fresh' => false], 'The resumed newer target differs.');
$resumed->complete();
$resumed->release();

$migration = new class implements Migration {
    public int $attempts = 0;
    public function id(): string
    {
        return 'test.real.database';
    }
    public function version(): string
    {
        return '1.1.0';
    }
    public function description(): string
    {
        return 'Real database migration test';
    }
    public function runOnFreshInstall(): bool
    {
        return true;
    }
    public function preconditions(): void
    {
    }
    public function up(): void
    {
        $this->attempts++;
        if ($this->attempts === 1) {
            throw new RuntimeException('Simulated partial operation');
        }
    }
    public function verify(): bool
    {
        return $this->attempts === 2;
    }
};

$store = new DatabaseMigrationStore($first);
$otherStore = new DatabaseMigrationStore($second);
$store->acquire();
try {
    $otherStore->acquire();
    throw new LogicException('A second connection acquired the held migration lock.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'Another migration'), 'Unexpected concurrent-migration error.');
}
$store->release();
$runner = new MigrationRunner($store, [$migration], static function (string $message): void {
});
try {
    $runner->run('1.0.0', '2.0.0', false);
    throw new LogicException('The failed migration was not reported.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'Migration failed'), 'Unexpected migration error.');
}
$assert($store->history()['test.real.database']['status'] === 'failed', 'Failure was not persisted.');
$runner->run('2.0.0', '2.0.0', false);
$assert($store->history()['test.real.database']['status'] === 'completed', 'Success was not persisted.');
$runner->run('2.0.0', '2.0.0', false);
$assert($migration->attempts === 2, 'Completed migration was executed again.');

// Exercise version selection and persisted results with real Joomla database drivers.
// These synthetic migrations test the engine, not historical component upgrades.
foreach (
    [
    ['fresh', null, true, ['fresh']],
    // Without history, an update runs them all, whatever the version it starts from.
    ['600', '6.0.0', false, ['605', '610', 'fresh', 'rc6', '611']],
    ['611', '6.1.1', false, ['605', '610', 'fresh', 'rc6', '611']],
    ] as [$suffix, $source, $fresh, $expected]
) {
    $caseOptions = $options;
    $caseOptions['prefix'] = 'bfng_' . $suffix . '_';
    $db = $factory->getDriver('mysqli', $caseOptions);
    $caseCheckpoint = new InstallCheckpoint($db);
    $caseCheckpoint->begin($source, '6.1.1', $fresh, $sqlFile);
    $db->setQuery(
        'CREATE TABLE IF NOT EXISTS `#__migration_smoke_effects` (`id` varchar(16) NOT NULL PRIMARY KEY)'
    )->execute();
    $migrations = [];
    foreach (
        [['611', '6.1.1', false], ['610', '6.1.0', false], ['fresh', '6.0.0', true],
        ['605', '6.0.5', false], ['rc6', '6.1.1-rc.6', false]] as [$id, $version, $runOnFresh]
    ) {
        $migrations[] = new class ($db, $id, $version, $runOnFresh) implements Migration {
            public function __construct(
                private readonly \Joomla\Database\DatabaseInterface $db,
                private readonly string $name,
                private readonly string $target,
                private readonly bool $fresh
            ) {
            }
            public function id(): string
            {
                return $this->name;
            }
            public function version(): string
            {
                return $this->target;
            }
            public function description(): string
            {
                return 'Integration migration ' . $this->name;
            }
            public function runOnFreshInstall(): bool
            {
                return $this->fresh;
            }
            public function preconditions(): void
            {
            }
            public function up(): void
            {
                $this->db->setQuery('INSERT INTO `#__migration_smoke_effects` (`id`) VALUES ('
                    . $this->db->quote($this->name) . ')')->execute();
            }
            public function verify(): bool
            {
                return (int) $this->db->setQuery('SELECT COUNT(*) FROM `#__migration_smoke_effects` WHERE `id` = '
                    . $this->db->quote($this->name))->loadResult() === 1;
            }
        };
    }
    $caseStore = new DatabaseMigrationStore($db);
    $caseRunner = new MigrationRunner($caseStore, $migrations, static function (string $message): void {
    });
    $caseRunner->run($source, '6.1.1', $fresh);
    $caseRunner->run($source, '6.1.1', $fresh);
    $actual = $db->setQuery('SELECT `id` FROM `#__migration_smoke_effects` ORDER BY `id`')->loadColumn();
    sort($expected);
    $assert($actual === $expected, 'Wrong selection or repeated effect in case ' . $suffix);

    if ($fresh) {
        // What the fresh installation did not need is recorded, and no later update runs it.
        $assert($caseStore->history()['605']['status'] === 'skipped', 'Skipped migration not recorded.');
        $caseRunner->run('6.1.1', '6.1.1', false);
        $assert(
            $db->setQuery('SELECT COUNT(*) FROM `#__migration_smoke_effects`')->loadResult() == 1,
            'A skipped migration was run by an update.'
        );
    }

    $caseCheckpoint->complete();
    $caseCheckpoint->release();
}

// Unknown source versions must not start an upgrade, even on a real database.
try {
    (new MigrationRunner($store, [], static function (string $message): void {
    }))->run(null, '6.1.1', false);
    throw new LogicException('An unknown installed version was accepted.');
} catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'installed version'), 'Unexpected unknown-version error.');
}

echo "Real Joomla database migration and checkpoint checks passed.\n";
