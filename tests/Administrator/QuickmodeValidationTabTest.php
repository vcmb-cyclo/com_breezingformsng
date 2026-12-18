<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class QuickmodeValidationTabTest extends TestCase
{
    private const COMPONENT = __DIR__ . '/../../administrator/components/com_breezingformsng';

    public function testTheValidationTabHoldsTheValidityPeriodAndTheFieldRules(): void
    {
        $html = $this->read('src/Helper/QuickmodeHtml.php');

        self::assertLessThan(strpos($html, 'id="fragment-2-tab"'), strpos($html, 'id="fragment-4-tab"'));
        self::assertGreaterThan(strpos($html, 'id="fragment-1-tab"'), strpos($html, 'id="fragment-4-tab"'));
        self::assertStringContainsString("renderSection('validation_form'", $html);
        self::assertStringContainsString("renderSection('validation_element'", $html);

        $form = $this->read('layouts/quickmode/validation_form.php');
        $element = $this->read('layouts/quickmode/validation_element.php');

        foreach (['OpenDate', 'OpenTime', 'CloseDate', 'CloseTime', 'MaxRecords', 'BeforePage', 'AfterPage', 'FullPage'] as $name) {
            self::assertStringContainsString('id="bfValidity' . $name . '"', $form);
        }

        foreach (['bfElementValidationRequired', 'bfValidationTypeNone', 'bfValidationTypeLibrary', 'bfValidationTypeCustom', 'bfValidationMessage', 'bfValidationScriptSelection'] as $id) {
            self::assertStringContainsString('id="' . $id . '"', $element);
        }

        self::assertStringNotContainsString('bfValidity', $this->read('layouts/quickmode/advanced_form.php'));
        self::assertStringNotContainsString('id="bfValidationScript"', $this->read('layouts/quickmode/properties_element.php'));
    }

    public function testTheValidationListShowsFourChoicesUnlessTheExtendedModeIsChecked(): void
    {
        self::assertStringContainsString('id="bfValidationScriptExtended"', $this->read('layouts/quickmode/validation_element.php'));

        $js = $this->read('../../../media/com_breezingformsng/js/admin/quickmode-app-properties.js');

        self::assertMatchesRegularExpression(
            "/ff_valuenotempty: 0,\\s+ff_anychecked: 1,\\s+ff_checked: 2,\\s+ff_unchecked: 3,/",
            $js
        );
        self::assertStringContainsString("['ff_valuenotempty', 'ff_anychecked', 'ff_checked', 'ff_unchecked']", $js);
        self::assertStringContainsString('String(script.id) === String(selectedId)', $js);

        foreach (glob(self::COMPONENT . '/language/*/com_breezingformsng.ini') as $file) {
            self::assertStringContainsString('COM_BREEZINGFORMSNG_QM_VALIDATION_EXTENDED_MODE=', (string) file_get_contents($file));
        }
    }

    public function testHiddenElementsDoNotExposeAnEmptyValidationTab(): void
    {
        $properties = $this->read('../../../media/com_breezingformsng/js/admin/quickmode-app-properties.js');
        $start = strrpos($properties, "case 'bfHidden':");
        $end = strpos($properties, "case 'bfTextfield':", $start);
        $hiddenCase = substr(
            $properties,
            $start,
            $end - $start
        );

        self::assertStringNotContainsString('populateElementValidationScript()', $hiddenCase);
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::COMPONENT . '/' . $path);
    }
}
