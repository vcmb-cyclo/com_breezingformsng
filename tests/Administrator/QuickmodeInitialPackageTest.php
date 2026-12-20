<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuickmodeInitialPackageTest extends TestCase
{
    /** @param list<string> $arguments */
    private function runFixture(string $fixture, array $arguments): string
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/' . $fixture . '.php', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        self::assertSame('', $error);

        return $output;
    }

    public static function packages(): iterable
    {
        yield 'default' => [''];
        yield 'explicit package' => ['club'];
        yield 'bound literal value' => ["club' OR 1=1"];
    }

    #[DataProvider('packages')]
    public function testControllerPassesInitialPackageToModel(string $package): void
    {
        $output = $this->runFixture('quickmode-save-new-form', ['core.create', $package]);
        self::assertStringContainsString('package=' . $package . ';', $output);
    }

    #[DataProvider('packages')]
    public function testInitialInsertBindsPackage(string $package): void
    {
        [$operation, $bindings] = json_decode(
            $this->runFixture('quickmode-initial-package', ['0', $package]),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame('insert', $operation);
        self::assertSame($package, $bindings[':package']);
    }

    public function testExistingFormUpdateIgnoresInitialPackage(): void
    {
        [$operation, $bindings] = json_decode(
            $this->runFixture('quickmode-initial-package', ['7', 'another-package']),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame('update', $operation);
        self::assertArrayNotHasKey(':package', $bindings);
    }
}
