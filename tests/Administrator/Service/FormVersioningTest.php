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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormVersioning;

final class FormVersioningTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testElementsDeletedSinceTheVersionAreCreatedAgain(): void
    {
        $structure = [
            'properties' => ['type' => 'root'],
            'children' => [
                [
                    'properties' => ['type' => 'page'],
                    'children' => [
                        ['properties' => ['type' => 'element', 'dbId' => 11]],
                        ['properties' => ['type' => 'element', 'dbId' => 12]],
                        ['properties' => ['type' => 'section'], 'children' => [
                            ['properties' => ['type' => 'element', 'dbId' => 13]],
                        ]],
                        ['properties' => ['type' => 'element', 'dbId' => 0]],
                    ],
                ],
            ],
        ];

        $restored = FormVersioning::resetMissingElementIds($structure, [11, 13]);
        $page = $restored['children'][0]['children'];

        self::assertSame(11, $page[0]['properties']['dbId']);
        self::assertSame(0, $page[1]['properties']['dbId']);
        self::assertSame(13, $page[2]['children'][0]['properties']['dbId']);
        self::assertSame(0, $page[3]['properties']['dbId']);
        self::assertSame('section', $page[2]['properties']['type']);
    }

    public function testTheRestoreTaskMatchesTheTypeAlias(): void
    {
        // The Versions dialog sends Restore to <second part of the alias>.loadhistory.
        self::assertSame('com_breezingformsng.form', FormVersioning::TYPE_ALIAS);
        self::assertStringContainsString(
            'public function loadhistory(): void',
            $this->read('administrator/components/com_breezingformsng/src/Controller/FormController.php')
        );
        self::assertStringContainsString(
            "'com_breezingformsng.form' => [",
            $this->read('script.php')
        );
    }

    public function testEachSaveRecordsOneVersion(): void
    {
        $quickmode = $this->read('administrator/components/com_breezingformsng/src/Controller/QuickmodeController.php');
        $forms = $this->read('administrator/components/com_breezingformsng/src/Controller/FormsController.php');
        $app = $this->read('media/com_breezingformsng/js/admin/quickmode-save.js');

        // The QuickMode structure save records only when no Options post follows it.
        self::assertStringContainsString("recordVersion: JQuery('#bfOptionsFieldsWrap').length === 0 ? 1 : 0", $app);
        self::assertStringContainsString("if (\$input->getInt('recordVersion', 1) === 1) {", $quickmode);
        self::assertStringContainsString('$versioning->record($formId, mb_substr($note, 0, 255));', $quickmode);
        self::assertStringContainsString('->record($id, mb_substr($versionNote, 0, 255));', $forms);
    }

    public function testARestoreKeepsWhatIsNotTheFormContent(): void
    {
        $service = $this->read('administrator/components/com_breezingformsng/src/Service/FormVersioning.php');

        foreach (['id', 'package', 'ordering', 'published', 'version', 'checked_out', 'template_code'] as $column) {
            self::assertMatchesRegularExpression("/KEPT_COLUMNS = \\[[^\\]]*'" . $column . "'/s", $service, $column);
        }
    }

    public function testTheHistoryIsTheJoomla6ModelHistory(): void
    {
        $service = $this->read('administrator/components/com_breezingformsng/src/Service/FormVersioning.php');
        $model = $this->read('administrator/components/com_breezingformsng/src/Model/FormModel.php');
        $table = $this->read('components/com_breezingformsng/src/Table/FormTable.php');

        // As ArticleModel: VersionableModelTrait, not the legacy table plugin
        // nor the deprecated Versioning class.
        self::assertStringContainsString('class FormModel extends AdminModel implements VersionableModelInterface', $model);
        self::assertStringContainsString('use VersionableModelTrait {', $model);
        self::assertStringNotContainsString('VersionableTableInterface', $table);
        self::assertStringNotContainsString('Versioning::', $service);
        // Saved without its note, which goes on the new row only: given a note,
        // Joomla rewrites the note and date of a row with the same content.
        self::assertStringContainsString('->saveHistory([], self::TYPE_ALIAS)', $service);
        self::assertStringContainsString("if (\$note !== '' && \$newVersion > \$lastVersion) {", $service);
    }

    public function testRecordingIsAllOrNothingAndChecksTheHistory(): void
    {
        $service = $this->read('administrator/components/com_breezingformsng/src/Service/FormVersioning.php');
        $record = substr($service, (int) strpos($service, 'public function record('));
        $record = substr($record, 0, (int) strpos($record, 'public function load('));

        self::assertStringContainsString('$db->transactionStart(true);', $record);
        self::assertStringContainsString("if (!\$this->forms->saveHistory([], self::TYPE_ALIAS)) {", $record);
        self::assertStringContainsString('$db->transactionCommit(true);', $record);
        self::assertStringContainsString('$db->transactionRollback(true);', $record);
        self::assertLessThan(strpos($record, 'transactionCommit(true)'), strpos($record, 'saveHistory('));
    }

    public function testARestoreIsAllOrNothing(): void
    {
        $controller = $this->read('administrator/components/com_breezingformsng/src/Controller/FormController.php');

        // Options, structure and the new version in one transaction; the
        // ContentBuilder NG sync only after the commit.
        self::assertMatchesRegularExpression(
            '/transactionStart\(\);\s+try \{\s+\$versioning->restoreOptions.*?\$quickmode->save\(.*?'
            . '\$versioning->record\(.*?transactionCommit\(\);\s+\} catch \(\\\\Throwable \$e\) \{\s+'
            . '\$db->transactionRollback\(\);\s+throw \$e;/s',
            $controller
        );
        self::assertGreaterThan(
            strpos($controller, 'transactionCommit();'),
            strpos($controller, 'ContentBuilderFormSync(')
        );
    }

    public function testRestoreNoteIdentifiesTheSavedHistoryDate(): void
    {
        $controller = $this->read('administrator/components/com_breezingformsng/src/Controller/FormController.php');

        self::assertStringContainsString("'COM_BREEZINGFORMSNG_FORM_VERSION_NOTE_RESTORED_DATE', \$version['saveDate']", $controller);
        self::assertStringNotContainsString("\$version['columns']['version'] ?? 0", $controller);
    }

    public function testVersionsFollowJoomlaArticles(): void
    {
        $service = $this->read('administrator/components/com_breezingformsng/src/Service/FormVersioning.php');
        $model = $this->read('administrator/components/com_breezingformsng/src/Model/FormModel.php');

        // As ArticleModel::prepareTable(): the number goes up at each save.
        self::assertStringContainsString("->set(\$db->quoteName('version') . ' = ' . \$db->quoteName('version') . ' + 1')", $service);
        // As articles, the hash leaves version out, so the same content adds no row;
        // template_areas, rebuilt by QuickMode at each save, too.
        self::assertStringContainsString(
            "'modified_by', 'modified', 'checked_out', 'checked_out_time', 'version', 'ordering', 'template_areas',",
            $model
        );
    }

    public function testDeletingAFormDeletesItsHistoryEvenWithVersionsDisabled(): void
    {
        $model = $this->read('administrator/components/com_breezingformsng/src/Model/FormModel.php');
        $delete = substr($model, (int) strpos($model, 'public function delete(&$pks)'));
        $delete = substr($delete, 0, (int) strpos($delete, 'transactionCommit();'));

        // AdminModel::delete() calls deleteHistory() for a VersionableModelInterface,
        // whatever the Enable Versions option; FormModel::delete() runs it in its transaction.
        self::assertStringContainsString('implements VersionableModelInterface', $model);
        self::assertStringContainsString('parent::delete($ids)', $delete);
    }

    private function read(string $path): string
    {
        $source = file_get_contents(self::ROOT . '/' . $path);

        self::assertIsString($source);

        return $source;
    }
}
