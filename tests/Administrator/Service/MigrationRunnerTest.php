<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\Migration;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\MigrationRunner;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\MigrationStore;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\SemanticVersion;
use Vcmb\Component\BreezingformsNG\Administrator\Service\Migration\SensitiveMigration;

final class MigrationRunnerTest extends TestCase
{
    private MemoryMigrationStore $store;

    protected function setUp(): void
    {
        $this->store = new MemoryMigrationStore();
    }

    public function testHistoricalReleaseCandidatesHaveNumericPackageOrdering(): void
    {
        $rc7 = SemanticVersion::packageVersion('6.1.1-RC7');
        $rc10 = SemanticVersion::packageVersion('6.1.1-RC10');
        self::assertSame('6.1.1-rc.7', $rc7);
        self::assertSame('6.1.1-rc.10', $rc10);
        self::assertLessThan(0, SemanticVersion::compare($rc7, $rc10));
        self::assertSame('1.0.0-rc.7+build', SemanticVersion::packageVersion('1.0.0-RC7+build'));
        $rc09 = SemanticVersion::packageVersion('6.1.0-RC09');
        $rc10 = SemanticVersion::packageVersion('6.1.0-RC10');
        self::assertSame('6.1.0-rc.9', $rc09);
        self::assertLessThan(0, SemanticVersion::compare($rc09, $rc10));
        self::assertSame('6.1.0-rc.1', SemanticVersion::packageVersion('6.1.0-RC01'));
        self::assertSame('6.1.1-alpha.3', SemanticVersion::packageVersion('6.1.1-alpha.3'));
    }

    #[DataProvider('installedVersions')]
    public function testAnUnreadableInstalledVersionCountsAsTheOldest(string $manifest, string $expected): void
    {
        self::assertSame($expected, SemanticVersion::installedVersion($manifest));
    }

    /** @return array<string, array{string, string}> */
    public static function installedVersions(): array
    {
        return [
            'release candidate' => ['6.1.1-RC7', '6.1.1-rc.7'],
            'stable' => ['6.1.0', '6.1.0'],
            'four parts' => ['1.9.0.949', '0.0.0'],
            'build label' => ['1.8.5 Build 800', '0.0.0'],
            'two parts' => ['5.0', '0.0.0'],
            'empty' => ['', '0.0.0'],
            'unknown' => ['0.0.0', '0.0.0'],
        ];
    }

    public function testAnUpgradeFromAnUnreadableVersionRunsEveryMigration(): void
    {
        $events = [];
        $this->runner([
            new ExampleMigration('old', '6.0.5', $events),
            new ExampleMigration('recent', '6.1.4', $events),
        ])->run(SemanticVersion::installedVersion('1.8.5 Build 800'), '6.1.4', false);

        self::assertSame(['old', 'recent'], $events);
    }

    public function testSemanticVersionsRespectPrereleaseAndLargeNumericParts(): void
    {
        self::assertLessThan(0, SemanticVersion::compare('1.0.0-alpha.2', '1.0.0-alpha.10'));
        self::assertLessThan(0, SemanticVersion::compare('1.0.0-rc.1', '1.0.0'));
        self::assertSame(0, SemanticVersion::compare('1.0.0+first', '1.0.0+second'));
        self::assertLessThan(0, SemanticVersion::compare('99999999999999999999.0.0', '100000000000000000000.0.0'));
    }

    public function testSensitiveMigrationDoesNotRunUntilItsBackupIsVerified(): void
    {
        $migration = new class implements SensitiveMigration {
            public bool $ran = false;
            public bool $prepared = false;
            public function id(): string
            {
                return 'sensitive';
            }
            public function version(): string
            {
                return '1.1.0';
            }
            public function description(): string
            {
                return 'Sensitive test migration';
            }
            public function runOnFreshInstall(): bool
            {
                return true;
            }
            public function preconditions(): void
            {
            }
            public function prepareBackup(): void
            {
                $this->prepared = true;
            }
            public function verifyBackup(): bool
            {
                return false;
            }
            public function up(): void
            {
                $this->ran = true;
            }
            public function verify(): bool
            {
                return true;
            }
        };

        try {
            $this->runner([$migration])->run('1.0.0', '1.1.0', false);
            self::fail('An unverified backup must prevent the migration.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('backup', $error->getMessage());
        }

        self::assertTrue($migration->prepared);
        self::assertFalse($migration->ran);
        self::assertSame('failed', $this->store->rows['sensitive']['status']);
    }

    public function testMinorAndMajorUpdatesRunAllMissingMigrationsInVersionOrder(): void
    {
        $events = [];
        $migrations = [
            new ExampleMigration('third', '3.0.0', $events),
            new ExampleMigration('first', '1.1.0', $events),
            new ExampleMigration('second', '1.2.0', $events),
            new ExampleMigration('future', '4.0.0', $events),
        ];
        $this->runner($migrations)->run('1.0.0', '3.0.0', false);

        self::assertSame(['first', 'second', 'third'], $events);
        self::assertSame('completed', $this->store->rows['first']['status']);
        self::assertSame('completed', $this->store->rows['second']['status']);
        self::assertSame('completed', $this->store->rows['third']['status']);
        self::assertArrayNotHasKey('future', $this->store->rows);
        self::assertFalse($this->store->locked);
    }

    public function testFreshInstallOnlyRunsMigrationsExplicitlyRequiredForFreshInstall(): void
    {
        $events = [];
        $migrations = [
            new ExampleMigration('upgrade', '1.0.0', $events),
            new ExampleMigration('fresh', '1.1.0', $events, fresh: true),
        ];
        $this->runner($migrations)->run(null, '1.1.0', true);
        self::assertSame(['fresh'], $events);
    }

    public function testReinstallDoesNotRepeatACompletedMigration(): void
    {
        $events = [];
        $migration = new ExampleMigration('already_done', '1.1.0', $events);
        $this->runner([$migration])->run('1.0.0', '1.1.0', false);
        $this->runner([$migration])->run('1.0.0', '1.1.0', false);
        self::assertSame(['already_done'], $events);
    }

    public function testNumericIdentifierRemainsUsableAsAString(): void
    {
        $events = [];
        $this->runner([new ExampleMigration('605', '6.0.5', $events)])->run('6.0.0', '6.0.5', false);
        self::assertSame(['605'], $events);
        self::assertSame('completed', $this->store->rows['605']['status']);
    }

    #[DataProvider('upgradeVersions')]
    public function testOnlyVersionsAfterTheInstalledVersionRun(string $source, array $expected): void
    {
        $events = [];
        $migrations = [];

        foreach (['6.0.5', '6.1.2', '6.1.3', '6.1.4'] as $version) {
            $migrations[] = new ExampleMigration('v' . $version, $version, $events);
        }

        $this->runner($migrations)->run($source, '6.1.4', false);
        self::assertSame($expected, $events);
    }

    public static function upgradeVersions(): array
    {
        return [
            ['6.0.0', ['v6.0.5', 'v6.1.2', 'v6.1.3', 'v6.1.4']],
            ['6.0.5', ['v6.1.2', 'v6.1.3', 'v6.1.4']],
            ['6.1.2', ['v6.1.3', 'v6.1.4']],
            ['6.1.3', ['v6.1.4']],
            ['6.1.4', []],
        ];
    }

    public function testUnknownInstalledVersionIsRejectedBeforeChanges(): void
    {
        $events = [];

        try {
            $this->runner([new ExampleMigration('next', '6.1.4', $events)])->run(null, '6.1.4', false);
            self::fail('An unknown installed version must be rejected.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('installed version', $error->getMessage());
        }

        self::assertSame([], $events);
        self::assertSame([], $this->store->rows);
    }

    public function testDowngradeIsRejectedBeforeChanges(): void
    {
        $events = [];

        try {
            $this->runner([new ExampleMigration('next', '6.1.4', $events)])->run('6.1.5', '6.1.4', false);
            self::fail('A downgrade must be rejected.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('Downgrades', $error->getMessage());
        }

        self::assertSame([], $events);
        self::assertSame([], $this->store->rows);
    }

    public function testFailureStopsSubsequentWorkAndRequiresExplicitResume(): void
    {
        $events = [];
        $first = new ExampleMigration('first', '1.1.0', $events);
        $second = new ExampleMigration('second', '1.2.0', $events);
        $third = new ExampleMigration('third', '2.0.0', $events);
        $second->throwDuringUp = true;
        $runner = $this->runner([$first, $second, $third]);

        try {
            $runner->run('1.0.0', '2.0.0', false);
            self::fail('A failed migration must stop the run.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame(['first', 'second'], $events);
        self::assertSame('completed', $this->store->rows['first']['status']);
        self::assertSame('failed', $this->store->rows['second']['status']);
        self::assertFalse($this->store->locked);

        $second->throwDuringUp = false;
        try {
            $runner->run('2.0.0', '2.0.0', false);
            self::fail('A failed migration requires explicit operator intervention.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame(['first', 'second'], $events);

        $runner->run('2.0.0', '2.0.0', false, ['second']);
        self::assertSame(['first', 'second', 'second', 'third'], $events);
        self::assertSame('completed', $this->store->rows['second']['status']);
        self::assertSame('completed', $this->store->rows['third']['status']);
    }

    public function testFailedPreconditionPreventsUpAndLaterMigrations(): void
    {
        $events = [];
        $first = new ExampleMigration('first', '1.1.0', $events);
        $first->throwPrecondition = true;
        $runner = $this->runner([$first, new ExampleMigration('next', '1.2.0', $events)]);
        try {
            $runner->run('1.0.0', '1.2.0', false);
            self::fail('An unmet precondition must stop the run.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame([], $events);
        self::assertNotSame('completed', $this->store->rows['first']['status']);
        self::assertFalse($this->store->locked);
    }

    public function testFailedVerificationIsNeverRecordedAsCompleted(): void
    {
        $events = [];
        $migration = new ExampleMigration('first', '1.1.0', $events);
        $migration->verified = false;
        try {
            $this->runner([$migration])->run('1.0.0', '1.1.0', false);
            self::fail('Verification failure must stop the run.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame('failed', $this->store->rows['first']['status']);
    }

    public function testConcurrentRunIsRefusedBeforeExecutingAnyMigration(): void
    {
        $events = [];
        $this->store->locked = true;
        $this->expectException(\RuntimeException::class);
        try {
            $this->runner([new ExampleMigration('first', '1.1.0', $events)])->run('1.0.0', '1.1.0', false);
        } finally {
            self::assertSame([], $events);
            self::assertTrue($this->store->locked);
        }
    }

    public function testReleaseCandidateDoesNotRunMigrationForItsStableRelease(): void
    {
        $events = [];
        $this->runner([
            new ExampleMigration('release', '1.2.0', $events),
            new ExampleMigration('candidate', '1.2.0-RC1', $events),
        ])->run('1.1.0', '1.2.0-RC1', false);
        self::assertSame(['candidate'], $events);
    }

    public function testInterruptedMigrationIsNotRepeatedWithoutExplicitResume(): void
    {
        $events = [];
        $migration = new ExampleMigration('interrupted', '1.1.0', $events);
        $this->store->plan([$migration]);
        $this->store->running('interrupted');
        $runner = $this->runner([$migration]);
        try {
            $runner->run('1.1.0', '1.1.0', false);
            self::fail('Interrupted migrations need inspection before retry.');
        } catch (\RuntimeException $error) {
            self::assertNotSame('', $error->getMessage());
        }
        self::assertSame([], $events);
        self::assertFalse($this->store->locked);
        $runner->run('1.1.0', '1.1.0', false, ['interrupted']);
        self::assertSame(['interrupted'], $events);
        self::assertSame('completed', $this->store->rows['interrupted']['status']);
    }

    public function testExplicitResumeIsRecordedInTheLog(): void
    {
        $events = [];
        $messages = [];
        $migration = new ExampleMigration('interrupted', '1.1.0', $events);
        $this->store->plan([$migration]);
        $this->store->running('interrupted');
        $runner = new MigrationRunner(
            $this->store,
            [$migration],
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            }
        );

        $runner->run('1.0.0', '1.1.0', false, ['interrupted']);

        self::assertStringContainsString('Resuming migration interrupted', $messages[0]);
        self::assertSame('completed', $this->store->rows['interrupted']['status']);
    }

    public function testIncompleteMigrationCannotBeSilentlyRemovedFromRegistry(): void
    {
        $events = [];
        $this->store->plan([new ExampleMigration('missing', '1.1.0', $events)]);
        $this->expectException(\RuntimeException::class);
        try {
            $this->runner([])->run('1.0.0', '1.1.0', false);
        } finally {
            self::assertFalse($this->store->locked);
        }
    }

    public function testDuplicateIdsAreRejectedBeforeAnyMigrationRuns(): void
    {
        $events = [];
        $this->expectException(\InvalidArgumentException::class);
        try {
            $this->runner([
                new ExampleMigration('duplicate', '1.1.0', $events),
                new ExampleMigration('duplicate', '1.2.0', $events),
            ])->run('1.0.0', '1.2.0', false);
        } finally {
            self::assertSame([], $events);
            self::assertSame([], $this->store->rows);
        }
    }

    /** @param list<Migration> $migrations */
    private function runner(array $migrations): MigrationRunner
    {
        return new MigrationRunner($this->store, $migrations, static function (string $message): void {
        });
    }
}
