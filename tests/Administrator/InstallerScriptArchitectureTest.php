<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class InstallerScriptArchitectureTest extends TestCase
{
    public function testPreflightDocumentsItsBooleanContract(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertStringContainsString(
            '* @return bool',
            $this->sectionBefore($source, 'public function preflight(string $type, InstallerAdapter $adapter): bool')
        );
    }

    public function testScriptImplementsTheInstallerScriptInterface(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertStringContainsString(
            'class com_breezingformsngInstallerScript implements InstallerScriptInterface',
            $source
        );

        foreach (
            [
                'public function install(InstallerAdapter $adapter): bool',
                'public function update(InstallerAdapter $adapter): bool',
                'public function uninstall(InstallerAdapter $adapter): bool',
                'public function preflight(string $type, InstallerAdapter $adapter): bool',
                'public function postflight(string $type, InstallerAdapter $adapter): bool',
            ] as $signature
        ) {
            self::assertStringContainsString($signature, $source);
        }
    }

    public function testPluginUninstallUsesTheJoomlaSixArgumentList(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertStringNotContainsString("->uninstall('plugin', \$extensionId, 1)", $source);
        self::assertStringNotContainsString("->uninstall('plugin', \$id, 1)", $source);
        self::assertSame(2, substr_count($source, "->uninstall('plugin', \$"));
    }

    public function testUninstallAlsoRemovesTheSiteModule(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertSame(1, substr_count($source, "->uninstall('module', \$moduleId)"));
    }

    public function testPostflightRemovesTheObsoleteGlobalPdfTemplate(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        foreach (
            [
            "JPATH_SITE . '/language/fr-FR/fr-FR.com_breezingforms.ini'",
            "JPATH_SITE . '/language/en-GB/en-GB.com_breezingforms.ini'",
            "JPATH_SITE . '/media/breezingforms/pdftpl/pdf_attachment.php'",
            "JPATH_SITE . '/media/breezingforms/pdftpl/export_pdf.php'",
            "JPATH_SITE . '/media/breezingforms/downloadtpl/download.php'",
            "JPATH_SITE . '/media/breezingforms/downloadtpl/sofort_download.php'",
            "JPATH_SITE . '/media/breezingforms/downloadtpl/sofort_success.php'",
            "JPATH_SITE . '/media/breezingforms/downloadtpl/stripe_download.php'",
            "JPATH_SITE . '/media/breezingforms/downloadtpl/error.php'",
            "JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_breezingforms.ini'",
            "JPATH_ADMINISTRATOR . '/language/fr-FR/fr-FR.com_breezingforms.sys.ini'",
            "JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_breezingforms.sys.ini'",
            "JPATH_ADMINISTRATOR . '/language/en-GB/en-GB.com_breezingforms.ini'",
            ] as $obsoletePath
        ) {
            self::assertStringContainsString($obsoletePath, $source);
        }

        self::assertStringContainsString('This generic Joomla 3 PDF template is superseded', $source);
        self::assertStringContainsString(
            '$this->removeObsoleteComponentFiles();',
            $source
        );
    }

    public function testPackageLayoutRenameCleansTheOldTemplateOnUpdate(): void
    {
        $root = __DIR__ . '/../..';
        $source = file_get_contents($root . '/script.php');

        self::assertIsString($source);
        self::assertStringContainsString(
            "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/tmpl/packages/delete.php',",
            $source
        );
        self::assertFileDoesNotExist(
            $root . '/administrator/components/com_breezingformsng/tmpl/packages/delete.php'
        );
        self::assertFileExists(
            $root . '/administrator/components/com_breezingformsng/tmpl/packages/update.php'
        );
    }

    public function testPostflightReportsLegacyPdfCustomisations(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertStringContainsString('$this->reportLegacyPdfCustomisations();', $source);
        // Templates are checked against the installed PdfDocument methods
        // (see PdfDocumentTest), loaded without redeclaring a class and
        // without aborting the update when it cannot be loaded.
        foreach (
            [
                "preg_match('/_(?:header|footer)(?:_pdf)?\\.php\$/', \$name) === 1",
                "if (!class_exists(\$namespace . 'Helper\\\\VendorHelper', false)) {",
                'if (!class_exists($class, false)) {',
                "\$this->log('Unable to check the PDF templates: ' . \$e->getMessage(), Log::WARNING);",
            ] as $expected
        ) {
            self::assertStringContainsString($expected, $source);
        }
        self::assertStringNotContainsString('$legacyCall', $source);

        $keys = [
            'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_LEGACY_TEMPLATES',
            'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_IGNORED_TEMPLATES',
            'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_LEGACY_FONTS',
            'COM_BREEZINGFORMSNG_INSTALLER_WARNING_PDF_BFPDF_CODE',
        ];
        $languages = glob(
            __DIR__ . '/../../administrator/components/com_breezingformsng/language/*/com_breezingformsng.ini'
        );
        self::assertIsArray($languages);
        self::assertCount(8, $languages);

        foreach ($keys as $key) {
            self::assertStringContainsString("'{$key}'", $source);
            foreach ($languages as $language) {
                $strings = parse_ini_file($language);
                self::assertIsArray($strings);
                $label = basename(dirname($language)) . ' ' . $key;
                self::assertStringEndsWith(': %s', $strings[$key] ?? '', $label);
            }
        }
    }

    public function testPostflightRecognisesUnmodifiedGenericPdfTemplates(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');
        $footer = file_get_contents(__DIR__ . '/Fixtures/legacy-generic-pdf-footer.php.txt');

        self::assertIsString($source);
        self::assertIsString($footer);
        self::assertSame(
            1,
            preg_match('/STOCK_GENERIC_PDF_FOOTERS = \[(.+?)\];/s', $source, $footers)
        );

        // The installer normalises line endings and trailing whitespace, so
        // a copy converted by an FTP client is still recognised as unmodified.
        foreach ([$footer, str_replace("\n", "\r\n", $footer), $footer . "\n\n"] as $copy) {
            $hash = hash('sha256', rtrim(str_replace("\r\n", "\n", $copy)));
            self::assertStringContainsString("'{$hash}'", $footers[1]);
        }

        $customised = hash('sha256', rtrim($footer) . "\n// site customisation");
        self::assertStringNotContainsString($customised, $source);

        foreach (
            [
                "'export_header_pdf.php' => [",
                "'export_footer_pdf.php' => self::STOCK_GENERIC_PDF_FOOTERS,",
                "'pdf_attachment_header.php' => [",
                "'pdf_attachment_footer.php' => self::STOCK_GENERIC_PDF_FOOTERS,",
                "\$this->log('Unmodified generic PDF template removed: ' . \$name);",
                'use Joomla\\Filesystem\\Exception\\FilesystemException;',
            ] as $expected
        ) {
            self::assertStringContainsString($expected, $source);
        }
    }

    public function testFormNameMigrationUsesAStableSanitizedTitleAndRunsOnInstallAndUpdate(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        self::assertGreaterThanOrEqual(2, substr_count($source, '$this->migrateMissingFormNames();'));
        self::assertStringContainsString("quoteName(['id', 'name', 'title', 'package'])", $source);
        self::assertStringContainsString("preg_replace('/[^A-Za-z0-9]+/', '_',", $source);
        self::assertStringContainsString("strtolower(trim((string) preg_replace", $source);
    }

    public function testAReadOnlyMediaFolderDoesNotAbortTheUpdate(): void
    {
        $source = file_get_contents(__DIR__ . '/../../script.php');

        self::assertIsString($source);
        $start = strpos($source, 'private function reportLegacyPdfCustomisations(): void');
        self::assertNotFalse($start);
        $body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);

        // File::delete() throws instead of returning false.
        self::assertMatchesRegularExpression(
            '/try \{\s+File::delete\(\$path\);.+?\} catch \(FilesystemException \$e\) \{/s',
            $body
        );
    }

    public function testAboutPageUsesOnlyTheCurrentManifestPath(): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/tmpl/dashboard/default.php'
        );

        self::assertIsString($source);
        self::assertSame(
            1,
            substr_count(
                $source,
                "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/breezingformsng.xml'"
            )
        );

        foreach (
            [
            "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/com_breezingformsng.xml'",
            "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/breezingforms.xml'",
            "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/com_breezingformsng_ng.xml'",
            "JPATH_ADMINISTRATOR . '/components/com_breezingformsng/com_breezingformsng-ng.xml'",
            ] as $obsoleteManifestPath
        ) {
            self::assertStringNotContainsString($obsoleteManifestPath, $source);
        }
    }

    private function sectionBefore(string $source, string $needle): string
    {
        $position = strpos($source, $needle);

        self::assertIsInt($position);

        return substr($source, max(0, $position - 250), 250);
    }

    /**
     * The cleanup must never name a file or a folder the package still ships:
     * it would delete it right after the update installed it.
     */
    public function testObsoleteCleanupOnlyNamesPathsThePackageNoLongerShips(): void
    {
        $root = __DIR__ . '/../..';
        $source = file_get_contents($root . '/script.php');

        self::assertIsString($source);

        $start = strpos($source, 'private function removeObsoleteComponentFiles(): void');
        self::assertNotFalse($start);
        $body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
        // Long paths are split into concatenated literals: join them back.
        $body = (string) preg_replace("/'\\s*\\.\\s*'/", '', $body);

        self::assertSame(
            1,
            preg_match_all(
                "/JPATH_(SITE|ADMINISTRATOR) \\. '(\\/[^']+)'/",
                $body,
                $matches,
                PREG_SET_ORDER
            ) > 100 ? 1 : 0
        );

        foreach ($matches as [, $base, $path]) {
            if ($path === '/components/com_breezingformsng/vendor/tecnickcom/tcpdf') {
                // The ignored local Composer vendor can still contain the old
                // package; the release validator proves it is absent from ZIPs.
                $validator = file_get_contents($root . '/scripts/validate-package.sh');
                self::assertIsString($validator);
                self::assertStringContainsString('vendor/tecnickcom/tcpdf/', $validator);
                continue;
            }

            $shipped = $root . ($base === 'ADMINISTRATOR' ? '/administrator' : '') . $path;

            self::assertFileDoesNotExist($shipped, "The cleanup would delete a shipped path: {$path}");
        }

        self::assertStringContainsString("/components/com_breezingformsng/libraries/jquery/ladda',", $body);
        self::assertStringContainsString("/components/com_breezingformsng/src/Service/ScriptManager.php',", $body);
        self::assertStringContainsString("/components/com_breezingformsng/vendor/tecnickcom/tcpdf',", $body);
        // The classic skins may hold site customisations: they are not removed.
        self::assertStringNotContainsString("/themes/quickmode/aqua'", $body);
    }

    public function testTheUnusedFontAwesome4CopyIsRemovedByExactPathsOnly(): void
    {
        $root = __DIR__ . '/../..';
        $source = (string) file_get_contents($root . '/script.php');
        $validator = (string) file_get_contents($root . '/scripts/validate-package.sh');
        $files = [
            'css/font-awesome.css', 'css/font-awesome.min.css', 'fonts/FontAwesome.otf',
            'fonts/fontawesome-webfont.eot', 'fonts/fontawesome-webfont.svg', 'fonts/fontawesome-webfont.ttf',
            'fonts/fontawesome-webfont.woff', 'fonts/fontawesome-webfont.woff2',
        ];

        foreach ($files as $file) {
            self::assertStringContainsString("JPATH_SITE . '/media/com_breezingformsng/font-awesome/{$file}',", $source, $file);
            self::assertStringContainsString("\"media/com_breezingformsng/font-awesome/{$file}\"", $validator, $file);
            self::assertFileDoesNotExist($root . '/media/com_breezingformsng/font-awesome/' . $file, $file);
        }

        // No recursive deletion of the folder: only the exact files, then the
        // folders they leave empty, so that a file a site added is kept.
        self::assertStringNotContainsString("/media/com_breezingformsng/font-awesome',\n", $source);
        self::assertStringContainsString("foreach (['css', 'fonts', ''] as \$subfolder) {", $source);
        self::assertStringContainsString('count(scandir($directory)) === 2 && rmdir($directory)', $source);

        // The protected assets of the package stay shipped.
        self::assertFileExists($root . '/media/com_breezingformsng/images/bfng-easter-egg-2026.webp');
    }
}
