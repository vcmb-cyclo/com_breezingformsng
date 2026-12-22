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

/** Scripts, Pieces and Integrator live in the dashboard "Development" section, not in the admin menu. */
final class DashboardDevelopmentSectionTest extends TestCase
{
    private const COMPONENT = __DIR__ . '/../../administrator/components/com_breezingformsng';

    public function testAdminSubmenuKeepsOnlyRecordsFormsCategoriesAndDashboard(): void
    {
        $manifest = simplexml_load_file(__DIR__ . '/../../breezingformsng.xml');
        self::assertInstanceOf(\SimpleXMLElement::class, $manifest);

        $links = [];

        foreach ($manifest->administration->submenu->menu as $menu) {
            $links[] = (string) $menu['link'];
        }

        self::assertSame([
            'index.php?option=com_breezingformsng&view=records',
            'index.php?option=com_breezingformsng&view=forms',
            'option=com_categories&view=categories&extension=com_breezingformsng',
            'index.php?option=com_breezingformsng&view=dashboard',
        ], $links);
    }

    public function testDevelopmentSectionFollowsThePackagesAndTheCodeRight(): void
    {
        $tools = (string) file_get_contents(self::COMPONENT . '/tmpl/dashboard/tools.php');
        $view = (string) file_get_contents(self::COMPONENT . '/src/View/Dashboard/HtmlView.php');

        $maintenance = strpos($tools, 'id="bf-tools-maintenance"');
        $development = strpos($tools, 'id="bf-tools-development"');
        $packages = strpos($tools, 'id="bf-tools-packages"');

        self::assertNotFalse($maintenance);
        self::assertNotFalse($development);
        self::assertNotFalse($packages);
        self::assertTrue($maintenance < $packages && $packages < $development);
        self::assertStringContainsString('if ($canUseCode)', $tools);
        // The section title stands alone: no introduction text under or beside it.
        self::assertStringNotContainsString('TOOLS_DEVELOPMENT_DESC', $tools);
        self::assertStringContainsString('$this->canUseCode = AreaAccess::isAllowed($user, AreaAccess::CODE);', $view);

        foreach (['scripts', 'pieces', 'integrator'] as $name) {
            self::assertStringContainsString("view=$name'", $tools);
        }
    }

    public function testEachDevelopmentTileHasAShortcutToANewEntryForThoseWhoMayCreate(): void
    {
        $tools = (string) file_get_contents(self::COMPONENT . '/tmpl/dashboard/tools.php');
        $view = (string) file_get_contents(self::COMPONENT . '/src/View/Dashboard/HtmlView.php');

        foreach (['script.add', 'piece.add', 'integrator.edit'] as $task) {
            self::assertStringContainsString("task=$task'", $tools);
        }

        self::assertStringContainsString('if (!$canCreate)', $tools);
        self::assertStringContainsString("authorise('core.create', 'com_breezingformsng')", $view);
    }

    public function testTheThreeScreensOfferAWayBackToTheDashboard(): void
    {
        foreach (['Scripts', 'Pieces', 'Integrator'] as $name) {
            $source = (string) file_get_contents(self::COMPONENT . "/src/View/$name/HtmlView.php");

            self::assertStringContainsString("linkButton('development_back')", $source, $name);
            self::assertStringContainsString('view=dashboard', $source, $name);
        }
    }

    public function testInstallerDoesNotRecreateTheMovedEntriesAndRemovesThoseOfEarlierVersions(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../script.php');

        foreach (['view=scripts', 'view=pieces', 'MENUS_NEW_SCRIPT', 'MENUS_NEW_PIECE', 'MENUS_NEW_INTEGRATION'] as $needle) {
            self::assertStringNotContainsString($needle, $script, $needle);
        }

        foreach (['breezingformsng-scripts', 'breezingformsng-pieces', 'breezingformsng-integrator'] as $alias) {
            self::assertSame(1, substr_count($script, "quote('$alias')"), $alias);
        }
    }

    public function testCodeUsersWithoutConfigurationStillReachTheDevelopmentSection(): void
    {
        $view = (string) file_get_contents(self::COMPONENT . '/src/View/Dashboard/HtmlView.php');
        $tools = (string) file_get_contents(self::COMPONENT . '/tmpl/dashboard/tools.php');

        self::assertStringContainsString('if (!$this->canUseAdminTools && !$this->canUseCode)', $view);
        self::assertStringContainsString('if ($this->canUseAdminTools) {', $view);

        foreach (['maintenance', 'packages', 'information'] as $section) {
            self::assertMatchesRegularExpression(
                '/if \(\$canUseAdminTools\) : \?>\s*<section class="card" id="bf-tools-' . $section . '"/',
                $tools,
                $section
            );
        }
    }

    public function testNewStringsExistInAllLocales(): void
    {
        $keys = [
            'COM_BREEZINGFORMSNG_TOOLS_DEVELOPMENT_TITLE',
            'COM_BREEZINGFORMSNG_TOOLS_TILE_SCRIPTS',
            'COM_BREEZINGFORMSNG_TOOLS_TILE_SCRIPTS_DESC',
            'COM_BREEZINGFORMSNG_TOOLS_TILE_PIECES',
            'COM_BREEZINGFORMSNG_TOOLS_TILE_PIECES_DESC',
            'COM_BREEZINGFORMSNG_TOOLS_TILE_INTEGRATOR_DESC',
            'COM_BREEZINGFORMSNG_MENUS_NEW_SCRIPT',
            'COM_BREEZINGFORMSNG_MENUS_NEW_PIECE',
            'COM_BREEZINGFORMSNG_MENUS_NEW_INTEGRATION',
        ];

        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $locale) {
            $ini = (string) file_get_contents(self::COMPONENT . "/language/$locale/com_breezingformsng.ini");

            foreach ($keys as $key) {
                self::assertMatchesRegularExpression('/^' . $key . '="[^"]+"$/m', $ini, "$locale $key");
            }
        }
    }
}
