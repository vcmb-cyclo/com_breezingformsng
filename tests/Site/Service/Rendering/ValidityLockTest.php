<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\ValidityLock;

/**
 * The lock held while a submission takes one of the places of a limited form.
 * Apart from the other tests, which declare an empty database interface.
 */
#[RunTestsInSeparateProcesses]
final class ValidityLockTest extends TestCase
{
    /** @var list<string> */
    private array $queries = [];

    protected function setUp(): void
    {
        // Its own process: nothing else declares the interface, and the tests need no Joomla install.
        if (!interface_exists(DatabaseInterface::class)) {
            eval('namespace Joomla\\Database; interface DatabaseInterface {
                public function getPrefix();
                public function quote($text);
                public function createQuery();
                public function setQuery($query);
                public function loadResult();
            }');
        }
    }

    private function database(int $answer): DatabaseInterface
    {
        $database = $this->createStub(DatabaseInterface::class);
        $database->method('getPrefix')->willReturn('abc_');
        $database->method('quote')->willReturnCallback(static fn (string $value): string => "'" . $value . "'");
        $database->method('createQuery')->willReturnCallback(static fn (): object => new class () {
            public string $select = '';

            public function select(string $select): static
            {
                $this->select = $select;

                return $this;
            }
        });
        $database->method('setQuery')->willReturnCallback(function (object $query) use ($database): DatabaseInterface {
            $this->queries[] = $query->select;

            return $database;
        });
        $database->method('loadResult')->willReturn($answer);

        return $database;
    }

    public function testTheLockOfTheFormIsReleasedOnceWhenItGoesAway(): void
    {
        $lock = ValidityLock::acquire($this->database(1), 12, 5);
        self::assertInstanceOf(ValidityLock::class, $lock);
        $name = 'bfng:' . substr(hash('sha256', 'abc_'), 0, 16) . ':12';
        self::assertSame(["GET_LOCK('" . $name . "', 5)"], $this->queries);

        $lock->release();
        unset($lock);

        self::assertSame(["GET_LOCK('" . $name . "', 5)", "RELEASE_LOCK('" . $name . "')"], $this->queries);
    }

    public function testABusyFormGivesNoLockAndReleasesNothing(): void
    {
        self::assertNull(ValidityLock::acquire($this->database(0), 12, 1));
        self::assertCount(1, $this->queries);
    }
}
