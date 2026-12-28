<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * The code of the standard library (stdlib.english.xml) that the forms of a site run:
 * the pieces and scripts hardened after the audit of the ff_ and gn_ functions.
 */
final class StdlibPiecesHardeningTest extends TestCase
{
    private const PACKAGE = __DIR__ . '/../../administrator/components/com_breezingformsng/packages/stdlib.english.xml';

    /** The code of a piece or script, as the package import stores it. */
    private static function code(string $kind, string $name): string
    {
        $xml = simplexml_load_file(self::PACKAGE);
        self::assertNotFalse($xml);
        foreach ($xml->{$kind} as $item) {
            if ((string) $item->name === $name) {
                return stripcslashes((string) $item->code);
            }
        }

        self::fail($name . ' is not in the standard library.');
    }

    public function testNoScriptEvaluatesTheContentOfAField(): void
    {
        self::assertStringNotContainsString('eval(', self::code('script', 'ff_htmlvaluenotempty'));
    }

    public function testRecordPiecesUseTheNativeTables(): void
    {
        foreach (['gn_newRecord', 'gn_newSubRecord'] as $name) {
            $code = self::code('piece', $name);

            self::assertStringNotContainsString('facileFormsRecords', $code, $name);
            self::assertStringNotContainsString('facileFormsSubrecords', $code, $name);
            self::assertStringContainsString('Site\\Table\\', $code, $name);
        }
    }

    /** Stubs of the Joomla classes the pieces use, and the pieces asked for. */
    private static function load(array $pieces, object $db): void
    {
        eval('namespace Joomla\\Database; interface DatabaseInterface {} final class ParameterType { public const INTEGER = "integer"; public const STRING = "string"; }');
        eval('namespace Joomla\\CMS; final class Factory {
            public static object $container;
            public static object $application;
            public static function getContainer(): object { return self::$container; }
            public static function getApplication(): object { return self::$application; }
        }');
        eval('namespace Joomla\\CMS\\Log; final class Log {
            public const ERROR = 8;
            public static array $entries = [];
            public static function add(string $entry, int $priority, string $category): void { self::$entries[] = [$entry, $priority, $category]; }
        }');
        eval('namespace Joomla\\CMS\\Language; final class Text { public static function _(string $key): string { return $key; } }');
        \Joomla\CMS\Factory::$container = new class ($db) {
            public function __construct(private readonly object $database)
            {
            }

            public function get(string $id): object
            {
                return $this->database;
            }
        };
        foreach ($pieces as [$kind, $name]) {
            eval(self::code($kind, $name));
        }
    }

    /** @return object A database that records its queries and answers from queues. */
    private static function database(): object
    {
        return new class {
            /** @var list<string> */
            public array $selects = [];
            /** @var list<mixed> */
            public array $results = [];
            public ?object $object = null;
            public string $current = '';

            public function createQuery(): object
            {
                $db = $this;

                return new class ($db) {
                    public function __construct(private readonly object $db)
                    {
                    }

                    public function select(mixed $columns): self
                    {
                        $this->db->current = is_array($columns) ? implode(',', $columns) : (string) $columns;
                        $this->db->selects[] = $this->db->current;

                        return $this;
                    }

                    public function __call(string $method, array $arguments): self
                    {
                        return $this;
                    }
                };
            }

            public function quoteName(string $name, ?string $alias = null): string
            {
                return $name;
            }

            public function setQuery(mixed $query, int $offset = 0, int $limit = 0): self
            {
                return $this;
            }

            public function loadResult(): mixed
            {
                return array_shift($this->results);
            }

            public function loadObject(): ?object
            {
                return $this->object;
            }
        };
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDatabaseToSelectRefusesNamesAndQueriesThatAreNotSafe(): void
    {
        $db = self::database();
        self::load([['piece', 'ff_databaseToSelect']], $db);
        \Joomla\CMS\Factory::$application = new class {
            public array $messages = [];
            public function enqueueMessage(string $message, string $type = 'message'): void
            {
                $this->messages[] = [$message, $type];
            }
        };
        $GLOBALS['ff_processor'] = (object) ['rows' => [(object) ['name' => 'choice', 'data2' => '']]];

        $refused = [
            ['choice', 'users; DROP TABLE x', 'name', 'id', ''],
            ['choice', '#__users', 'name, password', 'id', ''],
            ['choice', '#__users', 'name', 'id AS x', ''],
            ['choice', '', 'name', 'id', ''],
            ['choice', 'x', 'name', 'id', 'DELETE FROM x'],
            ['choice', 'x', 'name', 'id', 'SELECT 1; DROP TABLE x'],
        ];
        foreach ($refused as $arguments) {
            \ff_databaseToSelect(...$arguments);
        }

        self::assertCount(count($refused), \Joomla\CMS\Log\Log::$entries);
        self::assertSame(array_fill(0, count($refused), ['JERROR_AN_ERROR_HAS_OCCURRED', 'error']), \Joomla\CMS\Factory::$application->messages);
        self::assertSame('', $GLOBALS['ff_processor']->rows[0]->data2);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testGetParamCleansEveryEntryOfAnArrayWhateverItsKey(): void
    {
        self::load([], self::database());
        \define('FF_NOTRIM', 1);
        \define('FF_ALLOWHTML', 2);
        \define('FF_ALLOWRAW', 4);
        eval('namespace Joomla\\CMS\\Input; final class RequestStub { public static array $values = [];
            public function get(string $name, mixed $default = null, string $filter = "cmd"): mixed { return self::$values[$name] ?? $default; } }');
        \Joomla\CMS\Factory::$application = new class {
            public object $request;
            public function getInput(): object
            {
                $this->request = new \Joomla\CMS\Input\RequestStub();

                return (object) ['request' => $this->request];
            }
        };
        eval(self::code('piece', 'ff_getParam'));

        \Joomla\CMS\Input\RequestStub::$values = [
            'plain' => '  <b>it\'s</b>  ',
            'list' => ['a' => ' <i>x</i> ', 'b' => ['c' => ' y\' ']],
        ];

        self::assertSame('missing', \ff_getParam('absent', 'missing'));
        self::assertSame('it\\\'s', \ff_getParam('plain'));
        self::assertSame("  <b>it's</b>  ", \ff_getParam('plain', null, FF_NOTRIM | FF_ALLOWHTML | FF_ALLOWRAW));
        self::assertSame(['a' => 'x', 'b' => ['c' => 'y\\\'']], \ff_getParam('list'));

        $GLOBALS['ff_request'] = ['ff_param_x' => ' <u>v</u> '];
        self::assertSame('v', \ff_getParam('ff_param_x'));
        self::assertSame('kept', \ff_getParam('ff_param_none', 'kept'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNextDossardWithoutRecordOnlyReads(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_getNextNumDossard']], $db);

        $db->results = ['104'];
        self::assertSame(105, \gn_getNextNumDossard(12, 'DOSSARD', 100));

        $db->results = [null];
        self::assertSame(100, \gn_getNextNumDossard(12, 'DOSSARD', 100));

        $db->results = ['40'];
        self::assertSame(100, \gn_getNextNumDossard(12, 'DOSSARD', 100));
        self::assertNotContains('GET_LOCK(:lockname, 10)', $db->selects);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNextDossardGivenARecordIsStoredUnderALockAndReleased(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_getNextNumDossard']], $db);
        $GLOBALS['stored'] = [];
        eval('function gn_newSubRecord($record, $name, $value) { $GLOBALS["stored"][] = [$record->id, $record->form, $name, $value]; return true; }
            function gn_updateDBField($name, $recid, $value) { $GLOBALS["stored"][] = ["update", $recid, $name, $value]; return 1; }');

        // The lock is obtained (1), the record has no dossard yet, the highest one is 104.
        $db->results = [1, '104', 1];
        $db->object = null;
        self::assertSame(105, \gn_getNextNumDossard(12, 'DOSSARD', 100, 77));
        self::assertSame([[77, 12, 'DOSSARD', '105']], $GLOBALS['stored']);
        self::assertContains('GET_LOCK(:lockname, 10)', $db->selects);
        self::assertSame('RELEASE_LOCK(:lockname)', end($db->selects));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNextDossardKeepsTheOneARecordAlreadyHasAndReleasesTheLock(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_getNextNumDossard']], $db);
        $GLOBALS['stored'] = [];
        eval('function gn_newSubRecord($record, $name, $value) { $GLOBALS["stored"][] = "new"; return true; }
            function gn_updateDBField($name, $recid, $value) { $GLOBALS["stored"][] = "update"; return 1; }');

        $db->results = [1, 1];
        $db->object = (object) ['id' => 5, 'value' => '103'];
        self::assertSame(103, \gn_getNextNumDossard(12, 'DOSSARD', 100, 77));
        self::assertSame([], $GLOBALS['stored']);
        self::assertSame('RELEASE_LOCK(:lockname)', end($db->selects));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNextDossardFailsWhenTheLockIsNotObtained(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_getNextNumDossard']], $db);
        $db->results = [0];

        $this->expectException(\RuntimeException::class);
        \gn_getNextNumDossard(12, 'DOSSARD', 100, 77);
    }
}
