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

use PHPUnit\Framework\Attributes\DataProvider;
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
            public const WARNING = 16;
            public static array $entries = [];
            public static function add(string $entry, int $priority, string $category): void { self::$entries[] = [$entry, $priority, $category]; }
        }');
        eval('namespace Joomla\\CMS\\Language; final class Text { public static function _(string $key): string { return $key; } }');
        eval('namespace Joomla\\CMS\\Uri; final class Uri {
            public function __construct(private readonly string $host) {}
            public static function root(): string { return "https://site.example/"; }
            public static function getInstance(string $url): self { return new self((string) parse_url($url, PHP_URL_HOST)); }
            public function getHost(): string { return $this->host; }
        }');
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
            /** @var list<string> */
            public array $wheres = [];
            public int $affected = 0;
            public bool $fail = false;
            public int $executed = 0;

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
                        if ($method === 'where') {
                            $this->db->wheres[] = (string) $arguments[0];
                        }

                        return $this;
                    }
                };
            }

            public function quoteName(string $name, ?string $alias = null): string
            {
                return $name;
            }

            public function escape(string $text, bool $extra = false): string
            {
                return addslashes($text);
            }

            public function setQuery(mixed $query, int $offset = 0, int $limit = 0): self
            {
                return $this;
            }

            public function loadResult(): mixed
            {
                if ($this->fail) {
                    throw new \RuntimeException('database error');
                }

                return array_shift($this->results);
            }

            public function execute(): bool
            {
                $this->executed++;

                return true;
            }

            public function getAffectedRows(): int
            {
                return $this->affected;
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

    public function testRedirectWritesTheAddressAsEscapedJavaScriptAndHtml(): void
    {
        $code = self::code('piece', 'ff_redirect');

        // ff_redirect ends the request (exit): its code is checked, not run.
        self::assertStringNotContainsString('.location.href=\'".$url."\'', $code);
        self::assertStringContainsString('json_encode($url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT', $code);
        self::assertStringContainsString('htmlspecialchars($action, ENT_QUOTES, \'UTF-8\')', $code);
        self::assertStringContainsString('$parts[\'query\'] ?? \'\'', $code);
        self::assertStringContainsString('ff_redirect refused an address outside the site', $code);
    }

    /** @return array<string, array{string, string}> */
    public static function dieAddresses(): array
    {
        return [
            'relative page' => ['/fr/merci', '"/fr/merci"'],
            'page of the site' => ['https://site.example/index.php?a=1&b=2', '"https://site.example/index.php?a=1\\u0026b=2"'],
            'quote in the address' => ["/fr/it's", '"/fr/it\\u0027s"'],
            'another site' => ['https://evil.example/', '"https://site.example/"'],
            'protocol-relative' => ['//evil.example/', '"https://site.example/"'],
            'javascript' => ['JavaScript:alert(1)', '"https://site.example/"'],
            'control character' => ["java\tscript:alert(1)", '"https://site.example/"'],
        ];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[DataProvider('dieAddresses')]
    public function testDieLinksOnlyToThisSite(string $address, string $javascript): void
    {
        self::load([['piece', 'ff_die']], self::database());
        eval('function nl() { return "\n"; }');
        $GLOBALS['ff_processor'] = new class {
            public bool $dying = false;
            public bool $inline = true;
            public bool $inframe = false;
            public object $formrow;
            public function __construct()
            {
                $this->formrow = (object) ['name' => 'demo', 'class1' => '"><x'];
            }
            public function suicide(): void
            {
            }
        };

        // ff_die ends the buffer it finds and opens a new one: two levels keep what it writes.
        ob_start();
        ob_start();
        \ff_die('Stopped', 'url', $address, '', '<Go>');
        ob_end_clean();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('onClick="document.location.href=' . htmlspecialchars($javascript, ENT_QUOTES, 'UTF-8') . ';"', $html);
        self::assertStringContainsString('value="&lt;Go&gt;"', $html);
        self::assertStringContainsString('<div class="&quot;&gt;&lt;x">', $html);
        $refused = $javascript === '"https://site.example/"';
        self::assertCount($refused ? 1 : 0, \Joomla\CMS\Log\Log::$entries);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCountsLeaveOutTrashedRecordsAndAFailedCountIsAnError(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_countRecords'], ['piece', 'gn_getNbInscrit']], $db);

        $db->results = ['3'];
        self::assertSame(3, \gn_countRecords('inscription'));
        self::assertContains("state <> -2", $db->wheres);

        $db->wheres = [];
        $db->results = ['2'];
        self::assertSame(2, \gn_getNbInscrit(12, 'PARCOURS', '100 km'));
        self::assertContains("r.state <> -2", $db->wheres);

        $db->fail = true;
        try {
            \gn_countRecords('inscription');
            self::fail('A failed count must not read as zero.');
        } catch (\RuntimeException) {
            self::assertCount(1, \Joomla\CMS\Log\Log::$entries);
            self::assertStringNotContainsString('database error', \Joomla\CMS\Log\Log::$entries[0][0]);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUpdateFieldCanEmptyItAndCountsAnUnchangedValue(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_updateDBField']], $db);

        $db->affected = 1;
        self::assertSame(1, \gn_updateDBField('EMAIL', 7, ''));

        // MySQL reports 0 rows for a value that does not change: the matching rows are counted.
        $db->affected = 0;
        $db->results = ['1'];
        self::assertSame(1, \gn_updateDBField('EMAIL', 7, 'same@example.org'));

        $db->results = ['0'];
        self::assertSame(0, \gn_updateDBField('MISSING', 7, 'x'));

        $this->expectException(\InvalidArgumentException::class);
        \gn_updateDBField('EMAIL', 7, null);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFieldReadersTakeTheValueGivenForNoValue(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_getDBField'], ['piece', 'gn_getDBStripeId']], $db);

        $db->results = [null, null, 'abc', null, null];
        self::assertSame('UNKNOWN', \gn_getDBField('EMAIL', 7));
        self::assertSame('', \gn_getDBField('EMAIL', 7, ''));
        self::assertSame('abc', \gn_getDBField('EMAIL', 7, ''));
        self::assertSame('FAILED', \gn_getDBStripeId(7));
        self::assertSame('', \gn_getDBStripeId(7, ''));

        $db->fail = true;
        self::assertSame('', \gn_getDBStripeId(7, ''));
        self::assertCount(1, \Joomla\CMS\Log\Log::$entries);
    }

    public function testValidateSubmitScriptOnlyRefusesIdenticalNames(): void
    {
        $code = self::code('script', 'gn_validate_submit');

        // A first name that starts with the name (Marc / Marcel) is accepted, and the visitor is not sent away.
        self::assertStringNotContainsString('.search(', $code);
        self::assertStringNotContainsString('indexOf(nom)', $code);
        self::assertStringNotContainsString('gn_annuler_cyclo', $code);
        self::assertStringContainsString("nom !== '' && nom === prenom", $code);
        // A form without the Nom or Prenom field is sent as usual.
        self::assertStringContainsString("elNom ? String(elNom.value || '')", $code);
        self::assertStringContainsString('var error = ff_validation(0);', $code);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testValidateSubmitPieceIsNoLongerJavaScript(): void
    {
        $code = self::code('piece', 'gn_validate_submit');

        self::assertStringNotContainsString('function', $code);
        // A piece is run as PHP: it must load without error.
        eval($code);
        self::assertFalse(function_exists('gn_validate_submit'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testVcmbRegistrationCountLeavesOutTrashAndAFailureIsAnError(): void
    {
        $db = self::database();
        self::load([['piece', 'gn_get_vcmb_nb_inscrits']], $db);

        self::assertSame(0, \gn_get_vcmb_nb_inscrits(0));
        $db->results = ['31'];
        self::assertSame(31, \gn_get_vcmb_nb_inscrits(4));
        self::assertContains('state <> -2', $db->wheres);

        $db->fail = true;
        try {
            \gn_get_vcmb_nb_inscrits(4);
            self::fail('A failed count must not read as zero.');
        } catch (\RuntimeException) {
            self::assertCount(1, \Joomla\CMS\Log\Log::$entries);
            self::assertStringNotContainsString('database error', \Joomla\CMS\Log\Log::$entries[0][0]);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testBirthdateWithATwoDigitYearFollowsTheCurrentYear(): void
    {
        self::load([['piece', 'gn_get_vcmb_date_naissance']], self::database());
        $year = (int) gmdate('y');

        self::assertSame(sprintf('01/02/20%02d', $year), \gn_get_vcmb_date_naissance(sprintf('1/2/%02d', $year)));
        if ($year < 99) {
            self::assertSame(sprintf('01/02/19%02d', $year + 1), \gn_get_vcmb_date_naissance(sprintf('1/2/%02d', $year + 1)));
        }
        self::assertSame('12/02/1993', \gn_get_vcmb_date_naissance('12-2-93'));
        self::assertSame('25/03/2026', \gn_get_vcmb_date_naissance('2026-03-25'));
        self::assertSame('', \gn_get_vcmb_date_naissance('31/02/2003'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSubmittedListsAreEscapedForSql(): void
    {
        define('_FF_DATA_NAME', 1);
        define('_FF_DATA_VALUE', 4);
        self::load([['piece', 'ff_Constants'], ['piece', 'ff_getSubmit']], self::database());
        $GLOBALS['ff_processor'] = (object) ['submitdata' => [
            [1 => 'town', 4 => '12'],
            [1 => 'town', 4 => "O'Brien"],
            [1 => 'town', 4 => "2) OR 1=1 --"],
            [1 => 'other', 4 => 'x'],
        ]];

        self::assertSame("12,'O\\'Brien','2) OR 1=1 --'", \ff_getSubmit('town', FF_LIST));
        self::assertSame("'12','O\\'Brien','2) OR 1=1 --'", \ff_getSubmit('town', FF_SLIST));
        self::assertSame('"12","O\\\'Brien","2) OR 1=1 --"', \ff_getSubmit('town', FF_DLIST));
        // A value that only starts like a number is quoted.
        $GLOBALS['ff_processor']->submitdata = [[1 => 'n', 4 => '1e9'], [1 => 'n', 4 => '0x1A']];
        self::assertSame("'1e9','0x1A'", \ff_getSubmit('n', FF_LIST));
        self::assertSame(['12', "O'Brien", '2) OR 1=1 --'], \ff_getSubmit('town', FF_ARRAY));
        self::assertSame('x', \ff_getSubmit('other'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSetSelectedTakesTheValueLiterally(): void
    {
        self::load([['piece', 'ff_setSelectedX']], self::database());
        $GLOBALS['ff_processor'] = (object) ['rowcount' => 1, 'rows' => [
            (object) ['name' => 'city', 'data2' => "0;Paris (75);Paris (75)\n0;Lyon;Lyon\n0;A.B;A.B"],
        ]];

        \ff_setSelected('city', 'Paris (75)');
        \ff_setSelected('city', 'A/B');
        \ff_setSelected('city', 'A.');

        self::assertSame("1;Paris (75);Paris (75)\n0;Lyon;Lyon\n0;A.B;A.B", $GLOBALS['ff_processor']->rows[0]->data2);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLegacySecurityCodeUsesTheCaptchaOfTheComponent(): void
    {
        define('_FF_DATA_NAME', 1);
        define('_FF_DATA_VALUE', 4);
        self::load([['piece', 'ff_Constants'], ['piece', 'ff_getSubmit'], ['piece', 'ff_securityImage']], self::database());
        if (!interface_exists(\Joomla\Session\SessionInterface::class)) {
            eval('namespace Joomla\\Session; interface SessionInterface {'
                . ' public function get($name, $default = null);'
                . ' public function set($name, $value = null);'
                . ' public function remove($name); }');
        }
        $data = [];
        $session = new class ($data) implements \Joomla\Session\SessionInterface {
            public function __construct(private array &$data)
            {
            }

            public function get($name, $default = null)
            {
                return $this->data[$name] ?? $default;
            }

            public function set($name, $value = null)
            {
                $previous = $this->data[$name] ?? null;
                $this->data[$name] = $value;

                return $previous;
            }

            public function remove($name)
            {
                $previous = $this->data[$name] ?? null;
                unset($this->data[$name]);

                return $previous;
            }
        };
        \Joomla\CMS\Factory::$application = new class ($session) {
            public function __construct(private readonly object $session)
            {
            }

            public function getSession(): object
            {
                return $this->session;
            }

            public function isClient(string $client): bool
            {
                return false;
            }
        };

        // The image is the one the component draws and keeps the code of.
        $image = \ff_securityImage();
        self::assertStringContainsString('option=com_breezingformsng&amp;bfCaptcha=1&amp;bfMathRandom=', $image);
        self::assertStringNotContainsString('ff_secimage.php', $image);

        // The code is checked on the server, and only once.
        (new \Vcmb\Component\BreezingformsNG\Site\Service\Security\CaptchaCodeStore($session))->store('ab3cd');
        $GLOBALS['ff_processor'] = (object) ['submitdata' => [[1 => 'seccode', 4 => 'AB3CD ']]];
        self::assertFalse(\ff_securitycode_valid('other'));
        self::assertTrue(\ff_securitycode_valid('seccode'));
        self::assertFalse(\ff_securitycode_valid('seccode'));

        (new \Vcmb\Component\BreezingformsNG\Site\Service\Security\CaptchaCodeStore($session))->store('ab3cd');
        $GLOBALS['ff_processor']->submitdata = [[1 => 'seccode', 4 => 'xxxxx']];
        self::assertFalse(\ff_securitycode_valid('seccode'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLegacySecurityCodeScriptsAskTheSite(): void
    {
        self::load([], self::database());
        \Joomla\CMS\Factory::$application = new class {
            public function isClient(string $client): bool
            {
                return false;
            }
        };
        $ok = self::code('script', 'ff_securitycode_ok');

        // The old block did not run on PHP 8 and checked the code in the browser only.
        self::assertStringNotContainsString('$seccode{', $ok);
        self::assertStringNotContainsString('(double)', $ok);
        self::assertStringNotContainsString('var enc', $ok);
        self::assertStringContainsString("capResult=>true", $ok);
        self::assertMatchesRegularExpression('/^\s*var url = "[^"]*checkCaptcha=true[^"]*value=";\n$/', eval(self::phpBlock($ok)));
        // The codes of the image are letters and digits, not five digits.
        self::assertStringContainsString('/^[a-z0-9]{5}$/i', self::code('script', 'ff_securitycode_entered'));
    }

    public function testAjaxSubmitShowsItsErrorsAndAFailedSending(): void
    {
        $code = self::code('script', 'ff_validate_submit_ajax');

        self::assertStringContainsString('var error = ff_validation(0);', $code);
        self::assertStringContainsString('error: function()', $code);
        self::assertStringContainsString("alert('The form could not be sent. Please try again.');", $code);
        self::assertStringNotContainsString('.size()', $code);
    }

    private static function phpBlock(string $code): string
    {
        $start = strpos($code, '<?php');
        $end = strpos($code, '?>', (int) $start);
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($code, $start + 5, $end - $start - 5);
    }
}
