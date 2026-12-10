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

final class DashboardRoutingTest extends TestCase
{
    public function testDashboardIsCanonicalAndTheLegacyPackagesUrlRedirectsOnlyWithoutALayout(): void
    {
        $controller = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/Controller/DisplayController.php'
        );
        $manifest = (string) file_get_contents(__DIR__ . '/../../breezingformsng.xml');

        self::assertStringContainsString('$task === \'\' && $view === \'dashboard\'', $controller);
        self::assertStringContainsString('$task === \'\' && $view === \'packages\' && $input->getCmd(\'layout\', \'\') === \'\'', $controller);
        self::assertStringContainsString('view=dashboard', $controller);
        self::assertStringContainsString('view=dashboard">COM_BREEZINGFORMSNG_CONFIGURATION', $manifest);
        self::assertStringContainsString('$task === \'\' && $view === \'packages\'', $controller);
    }

    public function testPackageSubscreensKeepTheirPackagesRouteAndConfigurationAuthorization(): void
    {
        $packagesView = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/View/Packages/HtmlView.php'
        );
        $access = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/Service/AreaAccess.php'
        );
        $tools = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/tools.php'
        );

        foreach (['import', 'export', 'update', 'samples'] as $layout) {
            self::assertStringContainsString("'layout' => '$layout'", $tools);
        }
        self::assertStringContainsString('AreaAccess::assert($this->getCurrentUser(), AreaAccess::CONFIGURATION)', $packagesView);
        self::assertStringContainsString("public const CONFIGURATION = 'breezingformsng.configuration'", $access);
        $acl = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/access.xml'
        );
        self::assertStringContainsString('name="breezingformsng.configuration"', $acl);
    }

    public function testHelpStringsExistInAllLocalesAndPackageHelpHasNoOldSections(): void
    {
        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $locale) {
            $language = (string) file_get_contents(
                __DIR__ . '/../../administrator/components/com_breezingformsng/language/'
                    . $locale . '/com_breezingformsng.ini'
            );

            self::assertMatchesRegularExpression('/^COM_BREEZINGFORMSNG_HELP_ABOUT_POINT_3=".+"$/m', $language);
            self::assertMatchesRegularExpression('/^COM_BREEZINGFORMSNG_PACKAGES_TITLE=".+"$/m', $language);
            self::assertStringNotContainsString('COM_BREEZINGFORMSNG_HELP_PACKAGES_POINT_4=', $language);
            self::assertStringNotContainsString('COM_BREEZINGFORMSNG_HELP_PACKAGES_POINT_5=', $language);
        }
    }
}
