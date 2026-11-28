<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeErrorRuntimeConfigBuilder;

/**
 * How a form shows its validation errors: in the page, or in an alert window.
 */
final class FormErrorDisplayTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const ADMIN = self::ROOT . 'administrator/components/com_breezingformsng/';

    private function read(string $path): string
    {
        $source = file_get_contents($path);
        self::assertIsString($source);

        return $source;
    }

    public function testWithoutAlertTheErrorsAreAlwaysShownInThePage(): void
    {
        self::assertSame(
            "var bfUseErrorAlerts = false;\nvar bfShowDefaultErrors = true;\n"
            . "var bfShowErrorSummary = false;\nvar bfErrorPageScoped = true;\n",
            QuickModeErrorRuntimeConfigBuilder::build(true, false, "\n")
        );

        foreach (['ClassicRenderer', 'BootstrapRenderer', 'OnePageRenderer'] as $renderer) {
            $source = $this->read(
                self::ROOT . 'components/com_breezingformsng/src/Service/Rendering/QuickMode/' . $renderer . '.php'
            );

            // A form saved with the former "balloon errors only" must not hide its errors.
            self::assertStringNotContainsString('$this->useBalloonErrors', $source, $renderer);
            // A form saved before this setting keeps its summary.
            self::assertStringContainsString("(\$this->rootMdata['showErrorSummary'] ?? true) !== false", $source);
        }
    }

    public function testTheEditorOffersOneChoiceAndKeepsTheStoredProperties(): void
    {
        $layout = $this->read(self::ADMIN . 'layouts/quickmode/advanced_form.php');
        $script = $this->read(self::ROOT . 'media/com_breezingformsng/js/admin/quickmode-app-properties.js');

        self::assertStringContainsString('<select id="bfElementAdvancedErrorDisplay"', $layout);
        self::assertStringNotContainsString('bfElementAdvancedUse', $layout . $script);
        self::assertStringContainsString(
            "mdata.useErrorAlerts = JQuery('#bfElementAdvancedErrorDisplay').val() === 'alert';",
            $script
        );
        self::assertStringContainsString('<option value="fields">', $layout);
        self::assertStringContainsString(
            "mdata.showErrorSummary = JQuery('#bfElementAdvancedErrorDisplay').val() !== 'fields';",
            $script
        );
        self::assertStringContainsString('mdata.useDefaultErrors = true;', $script);
        self::assertStringContainsString('mdata.useBalloonErrors = false;', $script);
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
        $strings = parse_ini_file(self::ADMIN . 'language/' . $tag . '/com_breezingformsng.ini');
        self::assertIsArray($strings);

        foreach (['ERROR_DISPLAY', 'ERROR_DISPLAY_PAGE', 'ERROR_DISPLAY_FIELDS', 'ERROR_DISPLAY_ALERT', 'QM_ERROR_DISPLAY'] as $key) {
            self::assertNotEmpty($strings['COM_BREEZINGFORMSNG_' . $key] ?? '', $key);
        }
    }
}
