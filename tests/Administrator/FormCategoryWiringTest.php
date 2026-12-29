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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

/** Forms are filed in Joomla categories. */
final class FormCategoryWiringTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';
    private const COMPONENT = self::ROOT . '/administrator/components/com_breezingformsng';

    public function testSchemaIsCreatedAndUpgradedWithTheCategory(): void
    {
        $install = (string) file_get_contents(self::COMPONENT . '/sql/install.mysql.utf8.sql');
        $script = (string) file_get_contents(self::ROOT . '/script.php');

        self::assertStringContainsString('`catid` int unsigned NOT NULL', $install);
        self::assertStringContainsString("!isset(\$tables[\$filedTable]['catid'])", $script);
    }

    public function testComponentOffersCategoriesToJoomla(): void
    {
        $extension = (string) file_get_contents(self::COMPONENT . '/src/Extension/BreezingFormsNGComponent.php');
        $provider = (string) file_get_contents(self::COMPONENT . '/services/provider.php');
        $access = simplexml_load_file(self::COMPONENT . '/access.xml');

        self::assertStringContainsString('CategoryServiceInterface', $extension);
        self::assertStringContainsString('setCategoryFactory', $provider);
        self::assertInstanceOf(\SimpleXMLElement::class, $access);
        self::assertCount(1, $access->xpath('section[@name="category"]') ?: []);
    }

    public function testCategoryIdsStayOnTheirSite(): void
    {
        $transfer = (string) file_get_contents(self::COMPONENT . '/src/Model/PackageTransferModel.php');

        self::assertSame(2, substr_count($transfer, "\$this->portableRow(\$table, \$row)"));
        self::assertStringContainsString("['id', 'catid', 'access', 'bf_mode', 'acl_rules', 'created'", $transfer);
    }

    public function testTheDefaultCategoryIsAPublishedOne(): void
    {
        $category = (string) file_get_contents(self::COMPONENT . '/src/Service/Categories/FormCategory.php');

        // The site refuses a form filed in an unpublished category.
        self::assertStringContainsString("quoteName('published') . ' = 1)'", $category);
        self::assertStringContainsString('WHEN', $category);
        self::assertStringContainsString("'uncategorised'", $category);
    }

    public function testTheUpdateFilesOnlyTheItemsWithoutACategory(): void
    {
        $script = (string) file_get_contents(self::ROOT . '/script.php');

        self::assertStringContainsString('$this->migratePackagesToCategories();', $script);
        $filer = (string) file_get_contents(self::COMPONENT . '/src/Service/Categories/CategoryFiler.php');

        self::assertSame(2, substr_count($filer, "->where(\$db->quoteName('catid') . ' = 0')"));
    }

    public function testImportsAreFiledAndDeletingACategoryKeepsItsItems(): void
    {
        $transfer = (string) file_get_contents(self::COMPONENT . '/src/Model/PackageTransferModel.php');
        $filer = (string) file_get_contents(self::COMPONENT . '/src/Service/Categories/CategoryFiler.php');

        self::assertStringContainsString('(new CategoryFiler($db))->fileByPackage(', $transfer);
        self::assertStringContainsString('public function refileOrphans(', $filer);
        self::assertStringNotContainsString('->delete(', $filer);
    }

    public function testScriptsAndPiecesHaveTheirOwnCategories(): void
    {
        foreach (['scripts', 'pieces'] as $list) {
            $filters = (string) file_get_contents(self::COMPONENT . "/forms/filter_$list.xml");
            $view = (string) file_get_contents(self::COMPONENT . '/src/View/' . ucfirst($list) . '/HtmlView.php');

            self::assertStringContainsString('extension="com_breezingformsng.' . $list . '"', $filters);
            self::assertStringContainsString("extension=com_breezingformsng.$list'", $view);
        }
    }

    public function testTheTrashScreenNamesTheTrashedCategories(): void
    {
        $service = (string) file_get_contents(self::COMPONENT . '/src/Service/TrashInventoryService.php');
        $template = (string) file_get_contents(self::COMPONENT . '/tmpl/dashboard/trash.php');

        self::assertStringContainsString('public function getTrashedCategories(): array', $service);
        self::assertStringContainsString('$this->trashedCategories', $template);
        self::assertStringContainsString("option=com_categories&view=categories&extension=", $template);
    }

    public function testTheTrashScreenEmptiesTheCategoriesThroughJoomla(): void
    {
        $controller = (string) file_get_contents(self::COMPONENT . '/src/Controller/DashboardController.php');
        $template = (string) file_get_contents(self::COMPONENT . '/tmpl/dashboard/trash.php');
        $start = strpos($controller, 'public function emptyCategoriesTrash()');

        self::assertNotFalse($start);
        $action = substr($controller, $start, 3000);
        self::assertStringContainsString('$this->checkToken();', $action);
        self::assertStringContainsString("authorise('core.delete', 'com_breezingformsng')", $action);
        self::assertStringContainsString("createModel('Category', 'Administrator'", $action);
        self::assertStringContainsString("Joomla.submitform('dashboard.emptyCategoriesTrash')", $template);
    }

    public function testTheTrashBadgesCountTheCategoriesToo(): void
    {
        $service = (string) file_get_contents(self::COMPONENT . '/src/Service/TrashInventoryService.php');
        $start = strpos($service, 'public function getTrashedItems()');

        self::assertNotFalse($start);
        self::assertStringContainsString('$this->countTrashedCategories()', substr($service, $start, 1500));
    }

    public function testTheInstallerNamesTheCategoriesInTheAdministratorLanguage(): void
    {
        $installer = (string) file_get_contents(__DIR__ . '/../../script.php');

        self::assertStringContainsString("->get('administrator', 'en-GB')", $installer);
        self::assertStringContainsString("\$language->_('COM_BREEZINGFORMSNG_STANDARD_LIBRARY_CATEGORY')", $installer);
    }

    public function testTheCategoryCountsOpenTheFilteredFormsList(): void
    {
        $controller = (string) file_get_contents(self::COMPONENT . '/src/Controller/DisplayController.php');

        self::assertStringContainsString("isset(((array) \$input->get('filter', [], 'array'))['category_id'])", $controller);
    }

    public function testTheExportOffersAShortcutToTickAWholeCategory(): void
    {
        $model = (string) file_get_contents(self::COMPONENT . '/src/Model/PackageTransferModel.php');
        $layout = (string) file_get_contents(self::COMPONENT . '/layouts/packages/item-lists.php');
        $script = (string) file_get_contents(self::ROOT . '/media/com_breezingformsng/js/admin/package-update.js');

        self::assertStringContainsString('public function getExportCategories(): array', $model);
        self::assertStringContainsString('data-bf-category', $layout);
        self::assertStringContainsString('data-bf-catid="<?= Cast::int($row[\'catid\']); ?>"', $layout);
        self::assertStringContainsString("section.querySelector('[data-bf-category]')", $script);
        self::assertStringContainsString("getAttribute('data-bf-catid')", $script);
    }

    public function testAScriptOrPieceWithoutACategoryShowsTheDefaultOne(): void
    {
        $model = (string) file_get_contents(self::COMPONENT . '/src/Model/PackageItemModel.php');

        self::assertStringContainsString('public function getItem($pk = null)', $model);
        self::assertStringContainsString("'com_breezingformsng.' . \$this->getName() . 's'", $model);
    }
}
