<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the state-changing tasks of the administrator controllers (forms, records,
 * packages, integrator, records transfer and import, menus, pieces, scripts, dashboard
 * and its former About URL, QuickMode, record and component display) do for a
 * request with a bad token, a user without the right, and a user with it.
 *
 * Each case runs the real controller in its own process on stand-ins for the
 * Joomla runtime (tests/Administrator/fixtures/admin-controller-acl.php): the
 * models record what they are asked, so "refused" means that no model was reached.
 */
final class AdminControllerAccessTest extends TestCase
{
    /**
     * @param array<string, mixed> $post
     * @return array{stopped: ?string, events: list<array<string, mixed>>}
     */
    private function runTask(string $controller, string $task, string $token, string $rights, array $post = []): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/fixtures/admin-controller-acl.php', $controller, $task, $token, $rights, json_encode($post, JSON_THROW_ON_ERROR)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error . $output);

        // A controller that answers directly writes before the result, which follows the marker.
        $marker = strrpos($output, "\n@@RESULT@@");
        self::assertNotFalse($marker, 'No result from the fixture: ' . $error . $output);

        return json_decode(substr($output, $marker + strlen("\n@@RESULT@@")), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<string>
     */
    private static function models(array $events): array
    {
        return array_values(array_map(static fn (array $e): string => $e['model'], array_filter($events, static fn (array $e): bool => isset($e['model']))));
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<string>
     */
    private static function statuses(array $events): array
    {
        return array_values(array_map(static fn (array $e): string => $e['status'], array_filter($events, static fn (array $e): bool => isset($e['status']))));
    }

    /** @param list<array<string, mixed>> $events */
    private static function answer(array $events): array
    {
        foreach ($events as $event) {
            if (isset($event['answer'])) {
                return $event['answer'];
            }
        }

        return [];
    }

    // --- the token is demanded before anything else ---

    /** @return iterable<string, array{string, string, array<string, mixed>}> */
    public static function tokenGuardedTasks(): iterable
    {
        yield 'forms copy' => ['forms', 'copy', ['cid' => [3]]];
        yield 'forms delete' => ['forms', 'delete', ['cid' => [3]]];
        yield 'forms convertLegacy' => ['forms', 'convertLegacy', ['cid' => [3]]];
        yield 'forms setPublished' => ['forms', 'setPublished', ['id' => 5, 'state' => 1]];
        yield 'forms setDebug' => ['forms', 'setDebug', ['id' => 5, 'state' => 1]];
        yield 'records delete' => ['records', 'delete', ['cid' => [3]]];
        yield 'records exportCsv' => ['records', 'exportCsv', []];
        yield 'records setFlag' => ['records', 'setFlag', ['record_id' => 4, 'column' => 'viewed', 'flag' => 1]];
        yield 'records setState' => ['records', 'setState', ['record_id' => 4, 'state' => 2]];

        // The Dashboard tasks (audit repairs, uninstall of extensions, plugin state), also reached through the former About URL.
        foreach (self::DASHBOARD_REDIRECT_TASKS as $task) {
            yield 'dashboard ' . $task => ['dashboard', $task, ['id' => 5]];
        }
        foreach (self::DASHBOARD_JSON_TASKS as $task) {
            yield 'dashboard ' . $task => ['dashboard', $task, ['id' => 5, 'state' => 1]];
        }
        yield 'dashboard deleteOrphanElements (json)' => ['dashboard', 'deleteOrphanElements', ['format' => 'json']];
        yield 'about runAudit' => ['about', 'runAudit', []];
        yield 'about removeLegacyExtensions' => ['about', 'removeLegacyExtensions', ['legacy_extension' => 8]];
        yield 'about setPluginState' => ['about', 'setPluginState', ['id' => 5, 'state' => 1]];
        yield 'quickmode close' => ['quickmode', 'close', ['form' => 3]];
        yield 'quickmode doAjaxSave' => ['quickmode', 'doAjaxSave', ['form' => 3, 'chunksLength' => 1]];
        yield 'record navigate' => ['record', 'navigate', ['id' => 3, 'recordlimitstart' => 1]];
    }

    /** Tasks that refuse a bad token with a message and a redirect. */
    private const DASHBOARD_REDIRECT_TASKS = [
        'runAudit', 'deleteLegacyBreezingformsTable', 'repairDuplicateIndexes', 'repairColumnCollations',
        'repairTableCollations', 'deleteStaleInstallerTemp', 'removeLegacyExtensions', 'deleteDuplicateForm',
        'deleteMenuItem', 'emptyRecordsTrash', 'emptyItemsTrash', 'emptyCategoriesTrash',
        'deleteOrphanElements', 'trashOrphanRecords', 'reassignOrphanValues', 'reassignOrphanValuesToElement',
        'deleteOrphanValues', 'deleteOrphanSubrecords', 'deleteOrphanValuesWithRecords',
    ];

    /** Tasks the About screen calls from its script: they answer a bad token with a 403. */
    private const DASHBOARD_JSON_TASKS = ['setPluginState', 'auditSummary', 'previewOrphanReassignment'];

    /** @param array<string, mixed> $post */
    #[DataProvider('tokenGuardedTasks')]
    public function testAnInvalidTokenReachesNoModel(string $controller, string $task, array $post): void
    {
        // Even a user holding every right is refused without a valid token.
        $all = 'core.manage,core.create,core.edit,core.edit.state,core.delete';
        $result = $this->runTask($controller, $task, 'invalid', $all, $post);

        $tokens = array_values(array_filter($result['events'], static fn (array $e): bool => isset($e['token'])));
        self::assertNotSame([], $tokens, $task . ' did not check the token');
        self::assertFalse($tokens[0]['valid']);
        self::assertSame([], self::models($result['events']), $task . ' reached a model with an invalid token');
        self::assertNotContains('parent', array_merge(...array_map('array_keys', $result['events'])), $task . ' went on to the Joomla task');
    }

    public function testAnAjaxTaskAnswersAnInvalidTokenWith403(): void
    {
        $result = $this->runTask('records', 'setFlag', 'invalid', 'core.edit.state', ['record_id' => 4, 'column' => 'viewed']);

        self::assertSame(['403'], self::statuses($result['events']));
        self::assertSame('JINVALID_TOKEN', self::answer($result['events'])['message']);
    }

    /** @return iterable<string, array{string}> */
    public static function dashboardJsonTasks(): iterable
    {
        foreach (self::DASHBOARD_JSON_TASKS as $task) {
            yield $task => [$task];
        }
    }

    #[DataProvider('dashboardJsonTasks')]
    public function testADashboardScriptTaskAnswersAnInvalidTokenWith403(string $task): void
    {
        $result = $this->runTask('dashboard', $task, 'invalid', 'core.manage,breezingformsng.configuration,core.edit.state', ['id' => 5, 'state' => 1]);

        self::assertSame(['403'], self::statuses($result['events']));
        self::assertSame('JINVALID_TOKEN', self::answer($result['events'])['message']);
        self::assertSame([], self::models($result['events']));
    }

    // --- the right of the user ---

    /** @return iterable<string, array{string}> */
    public static function exportTasks(): iterable
    {
        foreach (['exportPdf', 'exportCsv', 'exportXlsx', 'exportXml'] as $task) {
            yield $task => [$task];
        }
    }

    #[DataProvider('exportTasks')]
    public function testExportingRecordsNeedsBackendAccess(string $task): void
    {
        $refused = $this->runTask('records', $task, 'valid', 'core.create,core.edit,core.edit.state,core.delete', []);

        self::assertSame(self::NOT_ALLOWED, $refused['stopped']);
        self::assertSame([], self::models($refused['events']), $task . ' reached a model without backend access');
    }

    public function testOnlyASuperUserCreatesTheTableOfARule(): void
    {
        $post = ['id' => 0, 'reference_table' => '*new*', 'new_table_name' => 'mine', 'form_id' => 3];
        $refused = $this->runTask('integrator', 'apply', 'valid', 'core.manage,breezingformsng.code', $post);

        self::assertSame(self::NOT_ALLOWED, $refused['stopped']);
        self::assertNotContains('Integrator::createRuleWithNewTable', self::models($refused['events']));
    }

    public function testPublishingFromTheListNeedsTheStateRight(): void
    {
        $refused = $this->runTask('forms', 'setPublished', 'valid', 'core.manage,core.edit,core.create', ['id' => 5, 'state' => 1]);

        self::assertSame(['403'], self::statuses($refused['events']));
        self::assertSame('ERROR', self::answer($refused['events'])['data']['Result']);
        self::assertSame([], self::models($refused['events']));

        $allowed = $this->runTask('forms', 'setPublished', 'valid', 'core.edit.state', ['id' => 5, 'state' => 1]);

        self::assertSame(['Form::publish'], self::models($allowed['events']));
        self::assertSame([], self::statuses($allowed['events']));
        self::assertSame('OK', self::answer($allowed['events'])['data']['Result']);
    }

    public function testAGuestCannotSwitchDebugMode(): void
    {
        $result = $this->runTask('forms', 'setDebug', 'valid', 'guest', ['id' => 5, 'state' => 1]);

        self::assertSame(['403'], self::statuses($result['events']));
        self::assertSame([], self::models($result['events']));
    }

    public function testDebugModeNeedsTheEditRightNotTheStateRight(): void
    {
        $refused = $this->runTask('forms', 'setDebug', 'valid', 'core.edit.state', ['id' => 5, 'state' => 1]);

        self::assertSame(['403'], self::statuses($refused['events']));
        self::assertSame([], self::models($refused['events']));

        $allowed = $this->runTask('forms', 'setDebug', 'valid', 'core.edit', ['id' => 5, 'state' => 1]);

        self::assertSame(['FormOptions::setDebugMode'], self::models($allowed['events']));
    }

    public function testCopyingAFormNeedsTheCreateRight(): void
    {
        foreach (['', 'core.edit,core.edit.state,core.delete', 'guest'] as $rights) {
            $refused = $this->runTask('forms', 'copy', 'valid', $rights, ['cid' => [3]]);

            self::assertNotNull($refused['stopped'], 'copy was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
        }

        $allowed = $this->runTask('forms', 'copy', 'valid', 'core.create', ['cid' => [3]]);

        self::assertNull($allowed['stopped']);
        self::assertSame(['Form::copy'], self::models($allowed['events']));
    }

    /** @return iterable<string, array{string}> */
    public static function incompleteConversionRights(): iterable
    {
        yield 'no right' => [''];
        yield 'create only' => ['core.create'];
        yield 'edit only' => ['core.edit'];
        yield 'guest' => ['guest'];
    }

    #[DataProvider('incompleteConversionRights')]
    public function testConvertingALegacyFormNeedsTheCreateAndTheEditRights(string $rights): void
    {
        $result = $this->runTask('forms', 'convertLegacy', 'valid', $rights, ['cid' => [3]]);

        self::assertSame('RuntimeException', $result['stopped']);
        self::assertSame([], self::models($result['events']));
    }

    public function testConvertingALegacyFormWorksWithBothRights(): void
    {
        $result = $this->runTask(
            'forms',
            'convertLegacy',
            'valid',
            'core.create,core.edit',
            ['cid' => [3], 'confirm_conversion' => 1]
        );

        self::assertNull($result['stopped']);
        self::assertSame(['LegacyConversion::convert'], self::models($result['events']));
    }

    public function testConversionOpensAReportBeforeCreatingACopy(): void
    {
        $result = $this->runTask('forms', 'convertLegacy', 'valid', 'core.create,core.edit', ['cid' => [3]]);

        self::assertNull($result['stopped']);
        self::assertSame([], self::models($result['events']));
        $redirects = array_values(
            array_filter($result['events'], static fn (array $event): bool => isset($event['redirect']))
        );
        self::assertCount(1, $redirects);
        self::assertStringContainsString('layout=conversion&id=3', $redirects[0]['redirect']);
    }

    public function testARecordFlagNeedsTheStateRight(): void
    {
        $post = ['record_id' => 4, 'column' => 'viewed', 'flag' => 1];

        $refused = $this->runTask('records', 'setFlag', 'valid', 'core.manage,core.edit,core.delete', $post);
        self::assertSame(['403'], self::statuses($refused['events']));
        self::assertSame([], self::models($refused['events']));

        $allowed = $this->runTask('records', 'setFlag', 'valid', 'core.edit.state', $post);
        self::assertSame(['Record::setFlagSingle'], self::models($allowed['events']));
        self::assertSame([], self::statuses($allowed['events']));
    }

    public function testARecordFlagIsRefusedForAGuest(): void
    {
        $result = $this->runTask('records', 'setFlag', 'valid', 'guest', ['record_id' => 4, 'column' => 'viewed', 'flag' => 1]);

        self::assertSame('RuntimeException', $result['stopped']);
        self::assertSame([], self::models($result['events']));
    }

    public function testARecordFlagOnlyWritesTheColumnsOfTheAllowList(): void
    {
        $result = $this->runTask('records', 'setFlag', 'valid', 'core.edit.state', ['record_id' => 4, 'column' => 'bfrecord_name; DROP TABLE x', 'flag' => 1]);

        self::assertSame(['400'], self::statuses($result['events']));
        self::assertSame([], self::models($result['events']));
    }

    // --- the other state-changing controllers ---

    private const EVERY_RIGHT = 'core.manage,core.create,core.edit,core.edit.state,core.delete,core.admin,breezingformsng.code,breezingformsng.configuration';

    private const NOT_ALLOWED = 'Joomla\\CMS\\Access\\Exception\\NotAllowed';

    /** @return iterable<string, array{string, string, array<string, mixed>}> */
    public static function otherTokenGuardedTasks(): iterable
    {
        foreach (['export', 'installSample', 'import', 'preview', 'update', 'remove'] as $task) {
            yield 'packages ' . $task => ['packages', $task, ['package' => 'demo', 'samples' => ['contact'], 'update_select' => ['forms' => ['3']], 'update_parts' => ['forms']]];
        }

        foreach (
            ['save', 'remove', 'trash', 'setPublished', 'publish', 'unpublish', 'addItem', 'removeItem', 'saveCode', 'saveFinalizeCode', 'apply', 'addCriteria',
                'removeCriteria', 'addCriteriaJoomla', 'removeCriteriaJoomla', 'addCriteriaFixed', 'removeCriteriaFixed', 'publishItem', 'unpublishItem'] as $task
        ) {
            yield 'integrator ' . $task => ['integrator', $task, ['id' => 5, 'state' => 1, 'cid' => [3], 'publish_id' => 3]];
        }

        foreach (['start', 'saveSelection', 'saveMapping', 'transfer', 'cancel'] as $task) {
            yield 'recordstransfer ' . $task => ['recordstransfer', $task, ['cid' => [3], 'target' => 2]];
        }

        foreach (['import', 'cancel'] as $task) {
            yield 'recordsimport ' . $task => ['recordsimport', $task, []];
        }

        yield 'menus copy' => ['menus', 'copy', ['cid' => [3]]];

        foreach (['pieces', 'scripts'] as $controller) {
            foreach (['delete', 'copy', 'setPublished', 'publish', 'unpublish', 'trash'] as $task) {
                yield $controller . ' ' . $task => [$controller, $task, ['cid' => [9], 'id' => 9, 'state' => 1]];
            }
        }

        yield 'piece runTest' => ['piece', 'runTest', ['id' => 5]];
        yield 'piece runTestsAjax' => ['piece', 'runTestsAjax', ['id' => 5]];
    }

    /** @param array<string, mixed> $post */
    #[DataProvider('otherTokenGuardedTasks')]
    public function testAnInvalidTokenReachesNoModelOnTheOtherControllers(string $controller, string $task, array $post): void
    {
        // Even a user holding every right is refused without a valid token.
        $result = $this->runTask($controller, $task, 'invalid', self::EVERY_RIGHT, $post);

        $tokens = array_values(array_filter($result['events'], static fn (array $e): bool => isset($e['token'])));
        self::assertNotSame([], $tokens, $controller . '::' . $task . ' did not check the token');
        self::assertFalse($tokens[0]['valid']);
        self::assertSame([], self::models($result['events']), $task . ' reached a model with an invalid token');
        self::assertNotContains('parent', array_merge(...array_map('array_keys', $result['events'])), $task . ' went on to the Joomla task');
    }

    /** @param list<array<string, mixed>> $events */
    private static function reached(array $events): bool
    {
        return self::models($events) !== [];
    }

    // packages: the Configure area right comes first, the code right only for the integrator rules

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function packageTasks(): iterable
    {
        yield 'export' => ['export', ['package' => 'demo']];
        yield 'installSample' => ['installSample', []];
        yield 'import' => ['import', []];
        yield 'preview' => ['preview', []];
        yield 'update' => ['update', ['package' => 'demo', 'update_select' => ['forms' => ['3']], 'update_parts' => ['forms']]];
        yield 'remove' => ['remove', ['package' => 'demo']];
    }

    /** @param array<string, mixed> $post */
    #[DataProvider('packageTasks')]
    public function testPackageTasksNeedTheConfigurationRight(string $task, array $post): void
    {
        foreach (['', 'core.manage,core.admin,core.create,core.edit,core.delete,breezingformsng.code', 'guest'] as $rights) {
            $refused = $this->runTask('packages', $task, 'valid', $rights, $post);

            self::assertNotNull($refused['stopped'], $task . ' was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
            self::assertSame([], array_filter($refused['events'], static fn (array $e): bool => isset($e['token'])), 'the token was checked for a user without the right');
        }

        $allowed = $this->runTask('packages', $task, 'valid', 'breezingformsng.configuration', $post);

        self::assertNotSame(self::NOT_ALLOWED, $allowed['stopped']);
        self::assertNotSame('RuntimeException', $allowed['stopped']);
        $tokens = array_values(array_filter($allowed['events'], static fn (array $e): bool => isset($e['token'])));
        self::assertTrue($tokens[0]['valid'] ?? false, $task . ' did not go on to the token check');
    }

    #[DataProvider('packageTasks')]
    public function testPackageTasksRefuseAnotherRightThanConfiguration(string $task, array $post): void
    {
        $refused = $this->runTask('packages', $task, 'valid', 'breezingformsng.code', $post);

        self::assertSame(self::NOT_ALLOWED, $refused['stopped']);
    }

    public function testCreatingAPackageWithTheRightSavesItsDetails(): void
    {
        $allowed = $this->runTask('packages', 'update', 'valid', 'breezingformsng.configuration', ['package' => 'demo', 'package_new' => 1, 'update_parts' => []]);

        self::assertContains('PackageTransfer::assertNewPackageId', self::models($allowed['events']));
        self::assertContains('PackageTransfer::savePackage', self::models($allowed['events']));
        // The details and the items are stored in one transaction, the id being checked before it.
        $models = array_values(array_filter(
            self::models($allowed['events']),
            static fn (string $model): bool => str_contains($model, '::')
        ));
        self::assertSame(
            ['PackageTransfer::assertNewPackageId', 'PackageTransfer::inTransaction', 'PackageTransfer::savePackage', 'PackageTransfer::updatePackage'],
            array_values(array_intersect($models, ['PackageTransfer::assertNewPackageId', 'PackageTransfer::inTransaction', 'PackageTransfer::savePackage', 'PackageTransfer::updatePackage']))
        );
    }

    public function testUpdatingAPackageWithTheRightReachesTheModel(): void
    {
        $allowed = $this->runTask('packages', 'update', 'valid', 'breezingformsng.configuration', ['package' => 'demo', 'update_select' => ['forms' => ['3']], 'update_parts' => ['forms']]);

        self::assertContains('PackageTransfer::updatePackage', self::models($allowed['events']));
        // A package removed in another tab is refused before anything is saved, and unchanged details are not saved.
        self::assertContains('PackageTransfer::assertPackageExists', self::models($allowed['events']));
        self::assertNotContains('PackageTransfer::savePackage', self::models($allowed['events']));
        self::assertNotContains('PackageTransfer::assertNewPackageId', self::models($allowed['events']));
    }

    public function testExportWithoutANewPackageIdKeepsTheSubmittedDraft(): void
    {
        $post = [
            // The explicit flag also supports a page opened before the select option gained its sentinel value.
            'selected_package' => '',
            'package_new' => 1,
            'package' => '',
            'metadata' => ['title' => 'My package'],
            'forms' => ['3'],
            'include_integrator' => 1,
        ];

        $result = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration,breezingformsng.code', $post);
        $states = array_values(array_filter($result['events'], static fn (array $event): bool => ($event['state'] ?? '') === 'com_breezingformsng.packages.export_draft'));
        $redirects = array_column(array_filter($result['events'], static fn (array $event): bool => isset($event['redirect'])), 'redirect');

        self::assertSame([], self::models($result['events']));
        self::assertCount(1, $states);
        self::assertTrue($states[0]['value']['new']);
        self::assertSame('My package', $states[0]['value']['metadata']['title']);
        self::assertSame([3], $states[0]['value']['select']['forms']);
        self::assertTrue($states[0]['value']['include_integrator']);
        self::assertContains('COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_NEW_PACKAGE_ID_REQUIRED', array_column($result['events'], 'message'));
        self::assertStringContainsString('layout=export&package_new=1', $redirects[0] ?? '');
    }

    public function testExportOfTheReservedNewPackageValueOpensTheNewPackageModeWithoutTheFlag(): void
    {
        $result = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration', [
            'selected_package' => '__new__',
            'package_new' => 0,
            'package' => '',
            'metadata' => ['title' => 'My package'],
        ]);
        $states = array_values(array_filter($result['events'], static fn (array $event): bool => ($event['state'] ?? '') === 'com_breezingformsng.packages.export_draft'));
        $redirects = array_column(array_filter($result['events'], static fn (array $event): bool => isset($event['redirect'])), 'redirect');

        self::assertSame([], self::models($result['events']));
        self::assertCount(1, $states);
        self::assertTrue($states[0]['value']['new']);
        self::assertSame('My package', $states[0]['value']['metadata']['title']);
        self::assertContains('COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_NEW_PACKAGE_ID_REQUIRED', array_column($result['events'], 'message'));
        self::assertNotContains('COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_PACKAGE_REQUIRED', array_column($result['events'], 'message'));
        self::assertStringContainsString('layout=export&package_new=1', $redirects[0] ?? '');
    }

    public function testExportWithoutChoosingAPackageDoesNotSelectNewPackage(): void
    {
        $result = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration', [
            'selected_package' => '',
            'package' => '',
        ]);
        $states = array_values(array_filter($result['events'], static fn (array $event): bool => ($event['state'] ?? '') === 'com_breezingformsng.packages.export_draft'));
        $redirects = array_column(array_filter($result['events'], static fn (array $event): bool => isset($event['redirect'])), 'redirect');

        self::assertCount(1, $states);
        self::assertFalse($states[0]['value']['new']);
        self::assertContains('COM_BREEZINGFORMSNG_PACKAGE_TRANSFER_PACKAGE_REQUIRED', array_column($result['events'], 'message'));
        self::assertStringNotContainsString('__new__', $redirects[0] ?? '');
    }

    public function testAnExplicitlyEmptyExportSelectionNeverFallsBackToTheWholePackage(): void
    {
        $result = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration', [
            'package' => 'demo',
            'export_selection' => 1,
        ]);
        $models = self::models($result['events']);

        self::assertContains('PackageTransfer::exportSelection', $models);
        self::assertNotContains('PackageTransfer::export', $models);
    }

    public function testExportingTheIntegratorNeedsTheCodeRight(): void
    {
        $post = ['package' => 'demo', 'include_integrator' => 1];

        $refused = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration', $post);
        self::assertSame([], self::models($refused['events']), 'integrator rules were exported without the code right');
        self::assertContains('error', array_column($refused['events'], 'type'));

        $allowed = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration,breezingformsng.code', $post);
        self::assertContains('PackageTransfer::export', self::models($allowed['events']));
    }

    public function testExportingTemplatesNeedsTheAdminRight(): void
    {
        $post = ['package' => 'demo', 'include_templates' => 1];

        $refused = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration,breezingformsng.code', $post);
        self::assertSame([], self::models($refused['events']), 'templates (PHP) were exported without core.admin');

        $allowed = $this->runTask('packages', 'export', 'valid', 'breezingformsng.configuration,core.admin', $post);
        self::assertContains('PackageTransfer::export', self::models($allowed['events']));
    }

    public function testInstallingASampleNeedsTheAdminRight(): void
    {
        $refused = $this->runTask('packages', 'installSample', 'valid', 'breezingformsng.configuration', ['samples' => ['contact']]);

        self::assertSame([], self::models($refused['events']));
        self::assertContains('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_NEEDS_ADMIN', array_column($refused['events'], 'message'));
    }

    public function testThePackagePreviewAnswersAnInvalidTokenWithAnError(): void
    {
        $result = $this->runTask('packages', 'preview', 'invalid', 'breezingformsng.configuration', []);

        self::assertSame('JINVALID_TOKEN', self::answer($result['events'])['message']);
        self::assertTrue(self::answer($result['events'])['error']);
        self::assertSame([], self::models($result['events']));
    }

    // integrator: every task needs the code right; some also need a right of the component

    /** @return iterable<string, array{string}> */
    public static function integratorTasks(): iterable
    {
        foreach (
            ['save', 'remove', 'trash', 'setPublished', 'publish', 'unpublish', 'addItem', 'removeItem', 'saveCode', 'saveFinalizeCode', 'apply', 'addCriteria',
                'removeCriteria', 'addCriteriaJoomla', 'removeCriteriaJoomla', 'addCriteriaFixed', 'removeCriteriaFixed', 'publishItem', 'unpublishItem'] as $task
        ) {
            yield $task => [$task];
        }
    }

    #[DataProvider('integratorTasks')]
    public function testIntegratorTasksNeedTheCodeRight(string $task): void
    {
        $post = ['id' => 5, 'state' => 1, 'cid' => [3], 'publish_id' => 3];
        $others = 'core.manage,core.create,core.edit,core.edit.state,core.delete,core.admin,breezingformsng.configuration';

        foreach ([$others, 'guest'] as $rights) {
            $refused = $this->runTask('integrator', $task, 'valid', $rights, $post);

            self::assertNotNull($refused['stopped'], $task . ' was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
            self::assertSame([], array_filter($refused['events'], static fn (array $e): bool => isset($e['token'])));
        }

        $allowed = $this->runTask('integrator', $task, 'valid', self::EVERY_RIGHT, $post);

        self::assertTrue(self::reached($allowed['events']), $task . ' did not reach the model with the right');
        self::assertContains($allowed['stopped'], [null, 'Fixture\\Closed']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function integratorTasksWithAComponentRight(): iterable
    {
        yield 'remove' => ['remove', 'core.delete'];
        yield 'trash' => ['trash', 'core.edit.state'];
        yield 'setPublished' => ['setPublished', 'core.edit.state'];
        yield 'publish' => ['publish', 'core.edit.state'];
        yield 'unpublish' => ['unpublish', 'core.edit.state'];
    }

    #[DataProvider('integratorTasksWithAComponentRight')]
    public function testIntegratorStateTasksNeedTheirComponentRightAsWell(string $task, string $right): void
    {
        $post = ['id' => 5, 'state' => 1, 'cid' => [3], 'publish_id' => 3];

        $refused = $this->runTask('integrator', $task, 'valid', 'breezingformsng.code,core.manage,core.create,core.edit', $post);
        self::assertSame(self::NOT_ALLOWED, $refused['stopped']);
        self::assertSame([], array_values(array_filter(self::models($refused['events']), static fn (string $m): bool => $m !== 'Integrator')), 'the model was used without ' . $right);

        $allowed = $this->runTask('integrator', $task, 'valid', 'breezingformsng.code,' . $right, $post);
        self::assertNotSame(self::NOT_ALLOWED, $allowed['stopped']);
        self::assertTrue(self::reached($allowed['events']));
    }

    // records transfer and records import: the manage and create rights, from execute()

    /** @return iterable<string, array{string, string, string}> */
    public static function recordsMovingTasks(): iterable
    {
        foreach (['start', 'saveSelection', 'saveMapping', 'transfer', 'cancel'] as $task) {
            yield 'recordstransfer ' . $task => ['recordstransfer', $task, 'Recordstransfer'];
        }

        yield 'recordsimport import' => ['recordsimport', 'import', 'Recordsimport'];
        yield 'recordsimport cancel' => ['recordsimport', 'cancel', ''];
    }

    #[DataProvider('recordsMovingTasks')]
    public function testRecordsTransferAndImportNeedTheManageAndCreateRights(string $controller, string $task, string $model): void
    {
        $post = ['cid' => [3], 'target' => 2];

        foreach (['', 'core.manage', 'core.create', 'core.edit,core.edit.state,core.delete,breezingformsng.code', 'guest'] as $rights) {
            $refused = $this->runTask($controller, $task, 'valid', $rights, $post);

            self::assertSame('RuntimeException', $refused['stopped'], $task . ' was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
            self::assertSame([], array_filter($refused['events'], static fn (array $e): bool => isset($e['token'])));
        }

        $allowed = $this->runTask($controller, $task, 'valid', 'core.manage,core.create', $post);

        self::assertNull($allowed['stopped']);
        $tokens = array_values(array_filter($allowed['events'], static fn (array $e): bool => isset($e['token'])));
        self::assertTrue($tokens[0]['valid'] ?? false, 'the token was not checked');

        if ($model !== '') {
            self::assertContains($model, self::models($allowed['events']));
        }
    }

    // menus

    public function testCopyingAMenuNeedsTheCreateRight(): void
    {
        foreach (['', 'core.manage,core.edit,core.edit.state,core.delete', 'guest'] as $rights) {
            $refused = $this->runTask('menus', 'copy', 'valid', $rights, ['cid' => [3]]);

            self::assertNotNull($refused['stopped'], 'copy was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
        }

        $allowed = $this->runTask('menus', 'copy', 'valid', 'core.create', ['cid' => [3]]);

        self::assertNull($allowed['stopped']);
        self::assertSame(['Menu::copy'], self::models($allowed['events']));
    }

    // pieces and scripts: list tasks

    /** @return iterable<string, array{string}> */
    public static function codeLists(): iterable
    {
        yield 'pieces' => ['pieces'];
        yield 'scripts' => ['scripts'];
    }

    #[DataProvider('codeLists')]
    public function testCodeListTasksNeedTheManageAndTheCodeRights(string $controller): void
    {
        foreach (['delete', 'copy', 'batch', 'setPublished', 'publish', 'unpublish', 'trash'] as $task) {
            foreach (['core.manage,core.create,core.edit,core.edit.state,core.delete,breezingformsng.configuration', 'breezingformsng.code', 'guest'] as $rights) {
                $refused = $this->runTask($controller, $task, 'valid', $rights, ['cid' => [9], 'id' => 9, 'state' => 1]);

                self::assertNotNull($refused['stopped'], $controller . ' ' . $task . ' was allowed with rights: ' . $rights);
                self::assertSame([], self::models($refused['events']));
                self::assertSame([], array_filter($refused['events'], static fn (array $e): bool => isset($e['token'])));
            }
        }

        $post = ['cid' => [3, 5], 'batch_type' => 'Untyped'];
        $rights = 'core.manage,breezingformsng.code';
        foreach ([['valid', $rights], ['invalid', $rights . ',core.edit']] as [$token, $permissions]) {
            $denied = $this->runTask($controller, 'batch', $token, $permissions, $post);
            self::assertNotNull($denied['stopped']);
            self::assertSame([], self::models($denied['events']));
        }

        // A copy is a new item: the code right is not enough, the right to create is needed too.
        $refusedCopy = $this->runTask($controller, 'copy', 'valid', 'core.manage,breezingformsng.code', ['cid' => [3]]);
        self::assertNotNull($refusedCopy['stopped']);
        self::assertSame([], self::models($refusedCopy['events']));

        $copied = $this->runTask($controller, 'copy', 'valid', 'core.manage,breezingformsng.code,core.create', ['cid' => [3]]);
        self::assertNull($copied['stopped']);
        self::assertCount(1, self::models($copied['events']));
        self::assertStringEndsWith('::copy', self::models($copied['events'])[0]);
    }

    #[DataProvider('codeLists')]
    public function testPublishingFromACodeListNeedsTheStateRight(string $controller): void
    {
        $post = ['id' => 5, 'state' => 1];

        $refused = $this->runTask($controller, 'setPublished', 'valid', 'core.manage,breezingformsng.code,core.edit,core.create', $post);
        self::assertSame([], self::models($refused['events']));
        self::assertSame('ERROR', self::answer($refused['events'])['data']['Result']);

        $allowed = $this->runTask($controller, 'setPublished', 'valid', 'core.manage,breezingformsng.code,core.edit.state', $post);
        self::assertCount(1, self::models($allowed['events']));
        self::assertStringEndsWith('::publish', self::models($allowed['events'])[0]);
    }

    #[DataProvider('codeLists')]
    public function testOnlyTrashedCodeItemsAreDeletedForGood(string $controller): void
    {
        $rights = 'core.manage,breezingformsng.code';

        $kept = $this->runTask($controller, 'delete', 'valid', $rights, ['cid' => [3]]);
        self::assertNotContains('parent', array_merge(...array_map('array_keys', $kept['events'])));
        self::assertContains('error', array_column($kept['events'], 'type'));

        $trashed = $this->runTask($controller, 'delete', 'valid', $rights, ['cid' => [9]]);
        self::assertContains('parent', array_merge(...array_map('array_keys', $trashed['events'])));
    }

    // a single piece or script: every task needs the code right

    /** @return iterable<string, array{string, string}> */
    public static function codeItemTasks(): iterable
    {
        yield 'piece edit' => ['piece', 'edit'];
        yield 'piece cancel' => ['piece', 'cancel'];
        yield 'piece navigate' => ['piece', 'navigate'];
        yield 'piece test' => ['piece', 'test'];
        yield 'piece save' => ['piece', 'save'];
        yield 'piece apply' => ['piece', 'apply'];
        yield 'piece runTest' => ['piece', 'runTest'];
        yield 'piece runTestsAjax' => ['piece', 'runTestsAjax'];
        yield 'script edit' => ['script', 'edit'];
        yield 'script test' => ['script', 'test'];
        yield 'script save' => ['script', 'save'];
        yield 'script apply' => ['script', 'apply'];
    }

    #[DataProvider('codeItemTasks')]
    public function testASinglePieceOrScriptTaskNeedsTheCodeRight(string $controller, string $task): void
    {
        $manageOnly = $this->runTask($controller, $task, 'valid', 'core.manage', ['id' => 5]);

        self::assertSame(self::NOT_ALLOWED, $manageOnly['stopped'], $task . ' needs the code right');
        self::assertSame([], array_filter($manageOnly['events'], static fn (array $e): bool => isset($e['token'])));

        $noManage = $this->runTask($controller, $task, 'valid', 'breezingformsng.code', ['id' => 5]);
        self::assertSame('RuntimeException', $noManage['stopped'], $task . ' needs core.manage');

        $guest = $this->runTask($controller, $task, 'valid', 'guest', ['id' => 5]);
        self::assertSame('RuntimeException', $guest['stopped']);
    }

    // --- the Dashboard (and its former About URL), QuickMode and the component display ---

    /** @return iterable<string, array{string}> */
    public static function dashboardEntrances(): iterable
    {
        yield 'dashboard' => ['dashboard'];
        yield 'about' => ['about'];
    }

    #[DataProvider('dashboardEntrances')]
    public function testSwitchingAPluginNeedsManageTheConfigurationAreaAndThePluginRight(string $controller): void
    {
        $post = ['id' => 5, 'state' => 1];
        $refusals = [
            'nothing' => '',
            'manage only' => 'core.manage',
            'configuration without manage' => 'breezingformsng.configuration,core.edit.state',
            'no right on plugins' => 'core.manage,breezingformsng.configuration',
        ];

        foreach ($refusals as $label => $rights) {
            $refused = $this->runTask($controller, 'setPluginState', 'valid', $rights, $post);

            // The controller answers inside a try: the fixture's close() is caught there and answered again with a 500.
            self::assertSame('403', self::statuses($refused['events'])[0] ?? null, $label . ' was not refused');
            self::assertNotContains('Plugin::publish', self::models($refused['events']), $label . ' reached the plugin');
        }

        $allowed = $this->runTask($controller, 'setPluginState', 'valid', 'core.manage,breezingformsng.configuration,core.edit.state', $post);

        self::assertNotContains('403', self::statuses($allowed['events']));
        self::assertSame(['Plugin::publish'], self::models($allowed['events']));
        self::assertFalse(self::answer($allowed['events'])['error'], 'The first answer is the success one.');
    }

    #[DataProvider('dashboardEntrances')]
    public function testPluginStatePermissionIsScopedToPlugins(string $controller): void
    {
        $base = 'core.manage:com_breezingformsng,breezingformsng.configuration:com_breezingformsng';
        $post = ['id' => 5, 'state' => 1];
        $denied = $this->runTask($controller, 'setPluginState', 'valid', $base . ',core.edit.state:com_breezingformsng', $post);
        self::assertSame('403', self::statuses($denied['events'])[0] ?? null);
        self::assertSame([], self::models($denied['events']));

        $allowed = $this->runTask($controller, 'setPluginState', 'valid', $base . ',core.edit.state:com_plugins', $post);
        self::assertSame(['Plugin::publish'], self::models($allowed['events']));
        self::assertFalse(self::answer($allowed['events'])['error']);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function dashboardResourcePermissions(): iterable
    {
        yield 'uninstall' => ['removeLegacyExtensions', 'core.delete:com_installer', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_EXTENSION_LEGACY_NO_SELECTION'];
        yield 'menu trash' => ['deleteMenuItem', 'core.edit.state:com_menus', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_MENU_NO_SELECTION'];
    }

    #[DataProvider('dashboardResourcePermissions')]
    public function testDashboardMutationsRequireTheRightOnTheTargetResource(string $task, string $right, string $selectionError): void
    {
        $base = 'core.manage:com_breezingformsng,breezingformsng.configuration:com_breezingformsng,core.admin:com_breezingformsng';
        $wrongResource = explode(':', $right)[0] . ':com_breezingformsng';
        $denied = $this->runTask('dashboard', $task, 'valid', $base . ',' . $wrongResource);
        $deniedArguments = array_column($denied['events'], 'arguments');
        self::assertNotSame([], $deniedArguments);
        self::assertNotContains([$selectionError], $deniedArguments);
        self::assertSame([], self::models($denied['events']));
        self::assertContains(['authorise' => $right], $denied['events']);
        $expectedDenial = $task === 'removeLegacyExtensions' ? 'JERROR_CORE_DELETE_NOT_PERMITTED' : 'JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED';
        self::assertContains([$expectedDenial], $deniedArguments);

        // With the exact right, execution reaches input validation, before any destructive operation.
        $allowed = $this->runTask('dashboard', $task, 'valid', $base . ',' . $right);
        $arguments = array_column($allowed['events'], 'arguments');
        self::assertContains([$selectionError], $arguments);
        self::assertSame([], self::models($allowed['events']));
    }

    /** @return iterable<string, array{string}> */
    public static function dashboardTasks(): iterable
    {
        foreach (array_merge(self::DASHBOARD_REDIRECT_TASKS, self::DASHBOARD_JSON_TASKS) as $task) {
            yield $task => [$task];
        }
    }

    #[DataProvider('dashboardTasks')]
    public function testDashboardTasksRefuseMissingComponentOrConfigurationAccess(string $task): void
    {
        foreach (['core.manage:com_breezingformsng', 'breezingformsng.configuration:com_breezingformsng', 'guest'] as $rights) {
            $result = $this->runTask('dashboard', $task, 'valid', $rights, ['id' => 5, 'state' => 1]);
            self::assertSame([], self::models($result['events']), $task . ' reached a model with ' . $rights);
            // A refusal is an error message, a JSON error, or, for the collation repairs, an error kept next to the audit report.
            $errors = array_filter($result['events'], static fn (array $event): bool => ($event['type'] ?? '') === 'error'
                || ($event['answer']['error'] ?? false) === true
                || ($event['state'] ?? '') === 'com_breezingformsng.dashboard.audit_error');
            self::assertNotSame([], $errors, $task . ' did not report refusal for ' . $rights);
        }
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function previewRefusals(): iterable
    {
        yield 'missing permission' => ['valid', '', 'JERROR_ALERTNOAUTHOR'];
        yield 'create is not edit' => ['valid', 'core.create:com_breezingformsng', 'JERROR_ALERTNOAUTHOR'];
        yield 'guest' => ['valid', 'guest', 'JERROR_ALERTNOAUTHOR'];
        yield 'invalid token' => ['invalid', 'core.edit:com_breezingformsng', 'JINVALID_TOKEN'];
    }

    #[DataProvider('previewRefusals')]
    public function testQuickmodePreviewRefusesBeforeLoadingAForm(string $token, string $rights, string $message): void
    {
        $result = $this->runTask('quickmode', 'preview', $token, $rights, ['form' => 3]);
        self::assertSame('RuntimeException', $result['stopped']);
        self::assertContains(['exception' => 'RuntimeException', 'code' => 403, 'message' => $message], $result['events']);
        self::assertSame([], self::models($result['events']));
    }

    public function testTheComponentDashboardOpensWithManagePermission(): void
    {
        $result = $this->runTask('display', 'display', 'valid', 'core.manage:com_breezingformsng', ['view' => 'dashboard']);
        self::assertNull($result['stopped']);
        self::assertContains(['parent' => 'display'], $result['events']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function repairSelections(): iterable
    {
        yield 'indexes' => ['repairDuplicateIndexes', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_DUPLICATE_INDEX_NO_SELECTION'];
        yield 'columns' => ['repairColumnCollations', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_COLUMN_COLLATION_NO_SELECTION'];
        yield 'tables' => ['repairTableCollations', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_TABLE_COLLATION_NO_SELECTION'];
        yield 'installer temporary files' => ['deleteStaleInstallerTemp', 'COM_BREEZINGFORMSNG_ABOUT_AUDIT_STALE_INSTALLER_TEMP_NO_SELECTION'];
    }

    #[DataProvider('repairSelections')]
    public function testRepairPermissionIsNotImpliedByComponentManage(string $task, string $selectionError): void
    {
        $base = 'core.manage:com_breezingformsng,breezingformsng.configuration:com_breezingformsng';
        $denied = $this->runTask('dashboard', $task, 'valid', $base);
        self::assertContains(['JERROR_ALERTNOAUTHOR'], array_column($denied['events'], 'arguments'));
        self::assertSame([], self::models($denied['events']));

        foreach (['core.manage:global', 'core.admin:com_breezingformsng'] as $repairRight) {
            $allowed = $this->runTask('dashboard', $task, 'valid', $base . ',' . $repairRight);
            self::assertContains([$selectionError], array_column($allowed['events'], 'arguments'));
            self::assertSame([], self::models($allowed['events']));
        }
    }

    public function testTheFormerAboutUrlOnlyRedirectsToTheDashboard(): void
    {
        $result = $this->runTask('about', 'display', 'invalid', '', ['layout' => 'audit']);

        self::assertNull($result['stopped']);
        self::assertSame([], self::models($result['events']));
        $redirects = array_values(array_filter($result['events'], static fn (array $e): bool => isset($e['redirect'])));
        self::assertCount(1, $redirects);
        self::assertStringContainsString('task=dashboard.display', $redirects[0]['redirect']);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function quickmodeRefusals(): iterable
    {
        yield 'no right' => ['', ['form' => 0]];
        yield 'edit without create' => ['core.edit', ['form' => 0]];
        yield 'create without edit' => ['core.create', ['form' => 3]];
        yield 'guest' => ['guest', ['form' => 0]];
    }

    /** @param array<string, mixed> $post */
    #[DataProvider('quickmodeRefusals')]
    public function testOpeningTheEditorNeedsCreateForANewFormAndEditForAnExistingOne(string $rights, array $post): void
    {
        $refused = $this->runTask('quickmode', 'display', 'valid', $rights, $post);

        self::assertNotContains(['parent' => 'display'], $refused['events']);
        self::assertSame([], self::models($refused['events']));
        $redirects = array_values(array_filter($refused['events'], static fn (array $e): bool => isset($e['redirect'])));
        self::assertCount(1, $redirects);
        self::assertStringContainsString('view=forms', $redirects[0]['redirect']);
    }

    public function testTheEditorOpensForAUserWhoMayCreateANewForm(): void
    {
        $allowed = $this->runTask('quickmode', 'display', 'valid', 'core.create', ['form' => 0]);

        self::assertNull($allowed['stopped']);
        self::assertContains(['parent' => 'display'], $allowed['events']);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function quickmodeSaveRefusals(): iterable
    {
        yield 'no right' => ['', ['form' => 0, 'chunksLength' => 1]];
        yield 'edit without create' => ['core.edit', ['form' => 0, 'chunksLength' => 1]];
        yield 'create without edit' => ['core.create', ['form' => 3, 'chunksLength' => 1]];
        yield 'guest' => ['guest', ['form' => 0, 'chunksLength' => 1]];
    }

    /** @param array<string, mixed> $post */
    #[DataProvider('quickmodeSaveRefusals')]
    public function testSavingFromTheEditorNeedsCreateForANewFormAndEditForAnExistingOne(string $rights, array $post): void
    {
        $refused = $this->runTask('quickmode', 'doAjaxSave', 'valid', $rights, $post);

        self::assertSame('Fixture\\Closed', $refused['stopped']);
        self::assertSame(['403'], self::statuses($refused['events']));
        self::assertSame([], self::models($refused['events']));
    }

    public function testTheComponentScreenNeedsTheManageRight(): void
    {
        foreach (['', 'core.create,core.edit,core.edit.state,core.delete'] as $rights) {
            $refused = $this->runTask('display', 'display', 'valid', $rights, []);

            self::assertSame('Exception', $refused['stopped'], 'display was allowed with rights: ' . $rights);
            self::assertSame([], self::models($refused['events']));
        }

        $guest = $this->runTask('display', 'display', 'valid', 'guest', []);
        self::assertSame('RuntimeException', $guest['stopped']);
    }
}
