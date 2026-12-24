<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\InstallSummary;

/**
 * The screen shown at the end of an installation or update.
 */
final class InstallSummaryTest extends TestCase
{
    public function testChangedBadgeKeepsWhiteTextOnNavyInInstallerMessages(): void
    {
        $html = InstallSummary::render('1.0.0', [], ['change' => ['Updated.']], static fn (string $key): string => $key, self::LINKS);
        self::assertStringContainsString('style="color:#fff!important;background-color:#2f70b9!important"', $html);
    }

    private const ROOT = __DIR__ . '/../../';

    private const LINKS = [
        'logo' => '/media/com_breezingformsng/images/bf_logo.png',
        'forms' => 'index.php?option=com_breezingformsng&view=forms',
        'samples' => 'index.php?option=com_breezingformsng&view=packages',
        'site' => 'https://breezingforms-ng.vcmb.fr',
        'support' => 'https://github.com/vcmb-cyclo/com_breezingformsng/issues',
    ];

    public function testTheNotesOfTheInstalledVersionComeFromTheShippedReleaseNotes(): void
    {
        $changelog = '<changelogs><changelog><version>2.0.0</version><fix><item>Newer.</item></fix></changelog>'
            . '<changelog><version>1.0.0</version><addition><item> One. </item><item>Two.</item></addition>'
            . '<security><item>Safe.</item></security></changelog></changelogs>';

        self::assertSame(
            ['security' => ['Safe.'], 'addition' => ['One.', 'Two.']],
            InstallSummary::releaseNotes($changelog, '1.0.0')
        );
        self::assertSame([], InstallSummary::releaseNotes($changelog, '3.0.0'));
        self::assertSame([], InstallSummary::releaseNotes('not xml', '1.0.0'));
    }

    public function testTheReleaseNotesOfTheProjectCanBeRead(): void
    {
        $changelog = file_get_contents(self::ROOT . 'com_breezingformsng_changelog.xml');
        self::assertIsString($changelog);
        self::assertNotEmpty(InstallSummary::releaseNotes($changelog, '6.1.2-RC5'));
    }

    public function testTheScreenShowsStatesSamplesAndButtonsEscaped(): void
    {
        $html = InstallSummary::render(
            '1.0.0 <x>',
            [['name' => 'Module <b>', 'enabled' => true], ['name' => 'Plugin', 'enabled' => false]],
            ['fix' => ['Fixed <script>.']],
            static fn (string $key): string => $key,
            self::LINKS
        );

        self::assertStringContainsString('bf_logo.png', $html);
        self::assertStringContainsString('1.0.0 &lt;x&gt;', $html);
        self::assertStringContainsString('Module &lt;b&gt;', $html);
        self::assertStringContainsString('bg-success">COM_BREEZINGFORMSNG_INSTALL_SUMMARY_ENABLED', $html);
        self::assertStringContainsString('bg-secondary">COM_BREEZINGFORMSNG_INSTALL_SUMMARY_DISABLED', $html);
        self::assertStringContainsString('Fixed &lt;script&gt;.', $html);
        self::assertStringContainsString('INSTALL_SUMMARY_SAMPLES<', $html);
        self::assertStringContainsString('view=packages"', $html);
        self::assertStringContainsString('view=forms"', $html);
        self::assertSame(2, substr_count($html, 'rel="noopener noreferrer"'));
        // Readable in the message area of the installer, which colours its links.
        self::assertSame(4, substr_count($html, '<a class="btn text-white '));
        self::assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
    }

    public function testWithoutNotesNorExtensionsTheirTitlesAreLeftOut(): void
    {
        $html = InstallSummary::render('1.0.0', [], [], static fn (string $key): string => $key, self::LINKS);

        self::assertStringNotContainsString('INSTALL_SUMMARY_NEWS', $html);
        self::assertStringNotContainsString('INSTALL_SUMMARY_EXTENSIONS', $html);
        self::assertStringContainsString('INSTALL_SUMMARY_SAMPLES', $html);
    }

    public function testTheInstallerShowsItAfterASuccessAndThePackageShipsTheNotes(): void
    {
        $script = file_get_contents(self::ROOT . 'script.php');
        self::assertIsString($script);
        // After the failure branch, which throws; never outside the administrator.
        self::assertMatchesRegularExpression(
            '/postflight failed.*\$this->showInstallSummary\(\$adapter, \$packageVersion\);/s',
            $script
        );
        self::assertMatchesRegularExpression(
            "/function showInstallSummary.*?isClient\\('administrator'\\).*?catch \\(\\\\Throwable/s",
            $script
        );
        $build = file_get_contents(self::ROOT . 'scripts/build-package.sh');
        self::assertIsString($build);
        self::assertStringContainsString("        com_breezingformsng_changelog.xml \\\n", $build);
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('languages')]
    public function testTheTextsAreTranslated(string $tag): void
    {
        $strings = parse_ini_file(
            self::ROOT . 'administrator/components/com_breezingformsng/language/' . $tag . '/com_breezingformsng.ini'
        );
        self::assertIsArray($strings);

        $keys = [
            'EXTENSIONS', 'ENABLED', 'DISABLED', 'NEWS', 'SECURITY', 'ADDITION', 'CHANGE', 'FIX', 'SAMPLES',
            'SAMPLES_BUTTON', 'FORMS_BUTTON', 'SITE_BUTTON', 'SUPPORT_BUTTON', 'MODULE', 'UNAVAILABLE',
        ];

        foreach ($keys as $key) {
            self::assertNotEmpty($strings['COM_BREEZINGFORMSNG_INSTALL_SUMMARY_' . $key] ?? '', $key);
        }
    }
}
