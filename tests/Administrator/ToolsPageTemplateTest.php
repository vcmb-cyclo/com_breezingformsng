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

/**
 * The Dashboard shows its package, maintenance and information actions in Atum-style cards.
 */
final class ToolsPageTemplateTest extends TestCase
{
    private function template(): string
    {
        return (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/tools.php'
        );
    }

    /** The sample data have their own screen, opened by the Examples box. */
    private function samplesTemplate(): string
    {
        return (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/packages/samples.php'
        );
    }

    public function testFiveCardsAndFourteenQuickAccessTiles(): void
    {
        $template = $this->template();

        self::assertSame(5, substr_count($template, '<section class="card"'));
        self::assertSame(14, substr_count($template, "['id' => 'bf-tools-"));
        // The sample data are not on this page: a box opens their own screen.
        self::assertStringNotContainsString('bf-tools-sample', str_replace('bf-tools-samples', '', $template));
        self::assertStringContainsString("'layout' => 'samples'", $template);
        self::assertStringContainsString('<section class="card" id="bf-tools-sample"', $this->samplesTemplate());
        foreach (['bf-tools-maintenance', 'bf-tools-development', 'bf-tools-packages', 'bf-tools-information', 'bf-tools-utilities'] as $id) {
            self::assertStringContainsString('aria-labelledby="' . $id . '-title"', $template);
        }
        foreach (
            [
            'bf-tools-audit', 'bf-tools-statistics', 'bf-tools-trash', 'bf-tools-log', 'bf-tools-mcp',
            'bf-tools-install', 'bf-tools-export', 'bf-tools-manage', 'bf-tools-samples',
            'bf-tools-scripts', 'bf-tools-pieces', 'bf-tools-integrator',
            ] as $tile
        ) {
            self::assertStringContainsString("'id' => '" . $tile . "'", $template);
        }
    }

    public function testMaintenanceStartsWithAuditAndAntiSpam(): void
    {
        $template = $this->template();
        $maintenance = explode("\n];", explode('$maintenanceTiles = [', $template)[1])[0];

        self::assertLessThan(strpos($template, 'id="bf-tools-packages"'), strpos($template, 'id="bf-tools-maintenance"'));
        preg_match_all("/\\['id' => '(bf-tools-[a-z-]+)'/", $maintenance, $matches);
        self::assertSame(['bf-tools-audit', 'bf-tools-antispam', 'bf-tools-trash', 'bf-tools-log', 'bf-tools-mcp'], $matches[1]);
        self::assertStringNotContainsString('bf-tools-mcp', explode('$utilityTiles = [', $template)[1]);
    }

    public function testInformationFollowsThePackagesWithTheLibrariesAndTheStatistics(): void
    {
        $template = $this->template();
        $information = substr($template, (int) strpos($template, 'id="bf-tools-information"'));

        self::assertGreaterThan(strpos($template, 'id="bf-tools-packages"'), strpos($template, 'id="bf-tools-information"'));
        self::assertStringContainsString('/tmpl/dashboard/default_libraries.php', $information);
        self::assertStringContainsString('foreach ($informationTiles as $tile)', $information);
        self::assertMatchesRegularExpression("/\\\$informationTiles = \\[\\s*\\['id' => 'bf-tools-statistics'/", $template);
        $dashboard = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/default.php'
        );
        // Shown once, in the Information section: the header of the page does not include them.
        self::assertStringContainsString("require __DIR__ . '/tools.php';", $dashboard);
        self::assertStringNotContainsString('default_libraries.php', $dashboard);
    }

    public function testPackageActionsAndOptionsLinkAreKept(): void
    {
        $template = $this->template();

        foreach (['import', 'export', 'update'] as $layout) {
            self::assertStringContainsString("'layout' => '$layout'", $template);
        }
        $mcpPage = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/mcp.php'
        );
        self::assertStringContainsString('option=com_config&view=component&component=com_breezingformsng', $mcpPage);
        self::assertStringContainsString('$view->canConfigure', $mcpPage);
    }

    public function testTrashTileShowsHowManyRecordsItHolds(): void
    {
        $template = $this->template();

        self::assertStringContainsString("'badge' => \$view->trashedTotal", $template);
        self::assertStringContainsString('data-trash-count', $template);
        self::assertStringContainsString("Text::plural('COM_BREEZINGFORMSNG_TOOLS_TRASH_TOTAL'", $template);
        self::assertStringContainsString("dashboardUrl('trash')", $template);
    }

    public function testToolbarHoldsOnlyTheOptionsButton(): void
    {
        $view = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/View/Packages/HtmlView.php'
        );
        $default = substr($view, (int) strpos($view, "            default:"));

        self::assertStringNotContainsString("linkButton('installer'", $default);
        self::assertStringContainsString("preferences('com_breezingformsng')", $default);
    }

    public function testAuditIsStartedByATokenProtectedPost(): void
    {
        $template = $this->template();

        self::assertStringContainsString('method="post"', $template);
        self::assertStringContainsString('task=dashboard.runAudit', $template);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $template);
    }

    public function testTrashOpensItsOwnScreenAndLeavesTheAudit(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $audit = (string) file_get_contents($base . '/tmpl/dashboard/audit.php');
        $trash = (string) file_get_contents($base . '/tmpl/dashboard/trash.php');

        self::assertStringContainsString("dashboardUrl('trash')", $this->template());
        self::assertStringNotContainsString('dashboard.emptyRecordsTrash', $audit);
        self::assertStringContainsString('dashboard.emptyRecordsTrash', $trash);
        self::assertStringContainsString("HTMLHelper::_('form.token')", $trash);
    }

    public function testAuditBadgeIsCountedInTheBackgroundWithATokenProtectedPost(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $js = (string) file_get_contents($base . '/../../../media/com_breezingformsng/js/admin/tools-audit.js');
        $controller = (string) file_get_contents($base . '/src/Controller/DashboardController.php');

        self::assertStringContainsString('data-bf-audit-badge', $this->template());
        self::assertStringContainsString('spinner-border', $this->template());
        self::assertStringContainsString('task=dashboard.auditSummary', $this->template());
        self::assertStringContainsString("method: 'POST'", $js);
        self::assertStringContainsString('new FormData(form)', $js);
        self::assertMatchesRegularExpression(
            "/function auditSummary\\(\\): void\\s*\\{\\s*if \\(!\\\$this->checkToken\\('post', false\\)\\)/",
            $controller
        );
        $start = strpos($controller, 'public function auditSummary(): void');
        $end = strpos($controller, 'public function repairDuplicateIndexes(): void', $start ?: 0);
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $action = substr($controller, $start, $end - $start);
        self::assertStringContainsString('$this->getAuthorizedApplication();', $action);
        self::assertStringContainsString('JINVALID_TOKEN', $action);
        self::assertStringContainsString("'issues' => Cast::int", $action);
        self::assertStringContainsString("'errors' => Cast::int", $action);
        self::assertStringNotContainsString("'report' =>", $action);
    }

    public function testConfigurationExportAndImportAreGone(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $about = (string) file_get_contents($base . '/src/View/Dashboard/HtmlView.php');
        $controller = (string) file_get_contents($base . '/src/Controller/DashboardController.php');

        // Packages cover the transfers: the raw configuration export and the import that never worked are removed.
        self::assertStringNotContainsString('Configuration', $about . $this->template());
        self::assertStringNotContainsString('function exportConfiguration', $controller);
        self::assertStringNotContainsString('function importConfiguration', $controller);
        self::assertStringNotContainsString('about-actions-group', $about);
    }

    public function testEveryToolsLayoutIsCoveredByTheControllerManagePermission(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $controller = (string) file_get_contents($base . '/src/Controller/DashboardController.php');
        $view = (string) file_get_contents($base . '/src/View/Dashboard/HtmlView.php');

        self::assertMatchesRegularExpression(
            "/public function display\\([^)]*\\)(?::\\s*static)?\\s*\\{(?:(?!public function).)*authorise\\('core.manage', 'com_breezingformsng'\\)/s",
            $controller
        );
        foreach (['audit', 'statistics', 'trash', 'log'] as $layout) {
            self::assertStringContainsString("'" . $layout . "'", $view);
        }
        self::assertMatchesRegularExpression(
            "/public function auditSummary\\(\\): void\\s*\\{(?:(?!public function).)*getAuthorizedApplication\\(\\)/s",
            $controller
        );
    }

    public function testInstallLogMovedFromAboutToItsOwnToolsScreen(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $about = (string) file_get_contents($base . '/tmpl/dashboard/default.php');
        $view = (string) file_get_contents($base . '/src/View/Dashboard/HtmlView.php');
        $controller = (string) file_get_contents($base . '/src/Controller/DashboardController.php');

        self::assertStringContainsString("dashboardUrl('log')", $this->template());
        self::assertStringContainsString('bf-about-log', (string) file_get_contents($base . '/tmpl/dashboard/log.php'));
        self::assertStringNotContainsString('bf-about-log', $about);
        self::assertStringNotContainsString('dashboard.showLog', $view);
        self::assertStringNotContainsString('function showLog', $controller);
        self::assertStringContainsString('breezingforms_install2.log', (string) file_get_contents($base . '/src/Service/InstallLogReader.php'));
    }

    public function testSampleFormInstallIsATokenProtectedPostThatNeverOverwrites(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $controller = (string) file_get_contents($base . '/src/Controller/PackagesController.php');
        $install = substr($controller, (int) strpos($controller, 'public function installSample'));
        $install = substr($install, 0, (int) strpos($install, 'public function import'));

        self::assertStringContainsString('task=packages.installSample', $this->samplesTemplate());
        self::assertStringContainsString("HTMLHelper::_('form.token')", $this->samplesTemplate());
        // The confirmation names the forms ticked: it lives in the script of the card, not in the template.
        $script = (string) file_get_contents(__DIR__ . '/../../media/com_breezingformsng/js/admin/tools-samples.js');
        self::assertStringContainsString('window.confirm', $script);
        self::assertStringContainsString('data-confirm', $this->samplesTemplate());
        self::assertStringContainsString('$this->checkToken();', $install);
        self::assertStringContainsString('$this->assertAuthorised();', $install);
        self::assertStringContainsString('mayTransferTemplates()', $install);
        // An installed sample is never replaced: the form may have been edited.
        self::assertLessThan(
            (int) strpos($install, '->import('),
            (int) strpos($install, 'getInstalledFormId() > 0')
        );
    }

    public function testTheFormNameOfASampleIsALinkOnlyWhenTheFormExists(): void
    {
        $template = $this->samplesTemplate();
        $view = (string) file_get_contents(__DIR__ . '/../../administrator/components/com_breezingformsng/src/View/Packages/HtmlView.php');

        self::assertStringContainsString("'name' => \$sampleService->formName(),", $view);
        // The form name takes the place of the former Manage button.
        self::assertStringNotContainsString('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_MANAGE', $template);
        self::assertStringNotContainsString('btn btn-link', $template);
        self::assertSame(2, substr_count($template, "<?= Cast::string(\$view->escape(\$sample['name'])); ?>"));

        $row = substr($template, (int) strpos($template, "if (\$sample['manageId'] > 0)"));
        $row = substr($row, 0, (int) strpos($row, '<?php endif; ?>'));
        [$withForm, $withoutForm] = explode('<?php else : ?>', $row, 2);

        self::assertStringContainsString('<a class="bf-sample-form', $withForm);
        self::assertStringContainsString('task=quickmode.display&form=', $withForm);
        self::assertStringNotContainsString('<a ', $withoutForm);
        self::assertStringNotContainsString('href=', $withoutForm);
        self::assertStringContainsString('<span class="bf-sample-form', $withoutForm);
    }

    public function testSampleInstallButtonIsDisabledWhenTheSampleNameIsTaken(): void
    {
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $controller = (string) file_get_contents($base . '/src/Controller/PackagesController.php');
        $install = substr($controller, (int) strpos($controller, 'public function installSample'));
        $install = substr($install, 0, (int) strpos($install, 'public function import'));

        self::assertStringContainsString('!$sample[\'nameTaken\']', $this->samplesTemplate());
        // A name already in use is a notice, never a "could not be installed" error.
        self::assertStringNotContainsString(
            "throw new \\RuntimeException(Text::_('COM_BREEZINGFORMSNG_TOOLS_SAMPLE_ALREADY'))",
            $install
        );
    }

    public function testToolsTranslationKeysExistInEveryLanguage(): void
    {
        preg_match_all("/'(COM_BREEZINGFORMSNG_TOOLS_[A-Z_]+)'/", $this->template() . $this->samplesTemplate(), $matches);
        self::assertNotEmpty($matches[1]);
        // The sample keys are built from the catalog: a prefix in the template, the whole key checked here.
        $keys = array_filter($matches[1], static fn (string $key): bool => !str_ends_with($key, '_'));
        foreach (['contact', 'event', 'quote', 'survey', 'widgets'] as $slug) {
            $keys[] = 'COM_BREEZINGFORMSNG_TOOLS_SAMPLE_' . strtoupper($slug) . '_ITEM';
            $keys[] = 'COM_BREEZINGFORMSNG_TOOLS_SAMPLE_' . strtoupper($slug) . '_DESC';
        }
        foreach (['business', 'technical'] as $category) {
            $keys[] = 'COM_BREEZINGFORMSNG_TOOLS_SAMPLE_GROUP_' . strtoupper($category);
        }

        foreach (['en-GB', 'fr-FR', 'de-DE', 'it-IT', 'es-ES', 'hu-HU', 'nl-NL', 'tr-TR'] as $lang) {
            $ini = (string) file_get_contents(
                __DIR__ . "/../../administrator/components/com_breezingformsng/language/$lang/com_breezingformsng.ini"
            );
            foreach (array_unique($keys) as $key) {
                self::assertMatchesRegularExpression('/^' . $key . '="[^"]+"/m', $ini, "$key missing in $lang");
            }
        }
    }

    public function testTheSampleDataHaveTheirOwnScreenOpenedByTheExamplesBox(): void
    {
        $template = $this->samplesTemplate();
        $view = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/View/Packages/HtmlView.php'
        );
        $controller = (string) file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/Controller/PackagesController.php'
        );

        self::assertStringContainsString('<section class="card" id="bf-tools-sample"', $template);
        self::assertStringNotContainsString('accordion', $template);
        self::assertStringContainsString("if (\$this->getLayout() === 'samples')", $view);
        self::assertStringContainsString("'samples' => Text::_('COM_BREEZINGFORMSNG_TOOLS_TILE_SAMPLES')", $view);
        // After an installation the user comes back to the screen of the samples, to see the result.
        self::assertStringContainsString('view=packages&layout=samples', $controller);
    }

    public function testSamplesAreTickedThenInstalledTogetherWithOneButton(): void
    {
        $template = $this->samplesTemplate();
        $base = __DIR__ . '/../../administrator/components/com_breezingformsng';
        $controller = (string) file_get_contents($base . '/src/Controller/PackagesController.php');

        // One form, one token and one button for the whole list; an installed sample is ticked and cannot be changed.
        self::assertSame(1, substr_count($template, 'id="bf-tools-sample-form"'));
        $card = substr($template, (int) strpos($template, 'id="bf-tools-sample"'));
        self::assertSame(1, substr_count($card, "HTMLHelper::_('form.token')"));
        self::assertStringContainsString('name="samples[]"', $template);
        self::assertStringContainsString("\$installed ? 'checked'", $template);
        self::assertStringContainsString("\$selectable ? '' : 'disabled'", $template);
        // The controller installs each ticked sample on its own: one failure does not stop the others.
        self::assertStringContainsString("get('samples', [], 'array')", $controller);
        self::assertStringContainsString('private function installOneSample', $controller);
        self::assertStringContainsString('foreach ($slugs as $slug)', $controller);
    }
}
