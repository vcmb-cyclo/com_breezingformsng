<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Scripts;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the throwaway Joomla scripts leave behind in Docker, checked with a stand-in docker command. */
final class ThrowawayJoomlaCleanupTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/bfng-cleanup-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        // Records every call and fails when the web container starts, so each script stops early.
        file_put_contents(
            $this->directory . '/docker',
            "#!/usr/bin/env bash\nprintf '%s\\n' \"\$*\" >> \"\${DOCKER_CALLS}\"\n"
            . "[[ \"\$1\" == run && \"\$*\" == *-web-* ]] && exit 1\nexit 0\n"
        );
        chmod($this->directory . '/docker', 0755);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function scripts(): iterable
    {
        yield 'end-to-end' => ['joomla-e2e.sh', 'bfng-e2e', 'KEEP_E2E_CONTAINERS'];
        yield 'install smoke' => ['joomla-install-smoke.sh', 'bfng-smoke', 'KEEP_SMOKE_CONTAINERS'];
        yield 'rename migration' => ['joomla-rename-migration.sh', 'bfng-rename', 'KEEP_RENAME_CONTAINERS'];
    }

    #[DataProvider('scripts')]
    public function testContainersAreRemovedWithTheirVolumesAndTheNetwork(
        string $script,
        string $prefix,
        string $keep
    ): void {
        [$calls] = $this->runScript($script, [$keep => '0']);

        self::assertContains("rm -f -v {$prefix}-web-test-PID {$prefix}-db-test-PID", $calls);
        self::assertContains("network rm {$prefix}-test-PID", $calls);
        self::assertSame([], preg_grep('/\b(prune|volume)\b/', $calls));
    }

    #[DataProvider('scripts')]
    public function testKeptContainersComeWithTheCommandThatRemovesThem(
        string $script,
        string $prefix,
        string $keep
    ): void {
        [$calls, $errors] = $this->runScript($script, [$keep => '1']);

        self::assertSame([], preg_grep('/^(network )?rm /', $calls));
        self::assertStringContainsString(
            "docker rm -f -v {$prefix}-web-test-PID {$prefix}-db-test-PID && docker network rm {$prefix}-test-PID",
            $errors
        );
    }

    #[DataProvider('scripts')]
    public function testLocalCreationWithoutFormalAuthorizationNeverCallsDocker(string $script, string $prefix, string $keep): void
    {
        [$calls, $errors] = $this->runScript($script, ['GITHUB_ACTIONS' => 'false', 'BFNG_LOCAL_INSTANCE_AUTHORIZATION' => '']);
        self::assertSame([], $calls);
        self::assertStringContainsString('Instance creation refused', $errors);
    }

    /**
     * @param array<string, string> $environment
     *
     * @return array{list<string>, string} docker calls and error output, the script's process id replaced by PID
     */
    private function runScript(string $script, array $environment): array
    {
        $process = proc_open(
            ['bash', \dirname(__DIR__, 2) . '/scripts/' . $script, 'old.zip', 'new.zip'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            \dirname(__DIR__, 2),
            $environment + [
                'PATH' => $this->directory . ':' . getenv('PATH'),
                'DOCKER_CALLS' => $this->directory . '/calls',
                'GITHUB_RUN_ID' => 'test',
                'GITHUB_ACTIONS' => 'true',
            ]
        );
        self::assertIsResource($process);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(1, proc_close($process), $errors);

        $mask = static fn (string $text): string => (string) preg_replace('/(-test)-\d+/', '$1-PID', $text);

        $callsFile = $this->directory . '/calls';
        return [array_map($mask, is_file($callsFile) ? (file($callsFile, FILE_IGNORE_NEW_LINES) ?: []) : []), $mask($errors)];
    }
}
