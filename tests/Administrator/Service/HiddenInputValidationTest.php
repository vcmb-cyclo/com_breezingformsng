<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\HiddenInputValidation;

final class HiddenInputValidationTest extends TestCase
{
    public function testNullableTemplatesRemainNull(): void
    {
        self::assertNull(HiddenInputValidation::storedTemplate(null));
        self::assertNull(HiddenInputValidation::areas(null));
    }

    public function testHiddenRowLosesOnlyValidationAndCleanupIsIdempotent(): void
    {
        $row = ['type' => 'Hidden Input', 'name' => 'Age', 'data1' => '42', 'script1code' => 'initialize()',
            'script2code' => 'changed()', 'script3cond' => 2, 'script3id' => 13,
            'script3code' => 'validate()', 'script3msg' => 'Stale message'];
        $clean = HiddenInputValidation::element($row);
        self::assertSame(0, $clean['script3cond']);
        self::assertSame('', $clean['script3code']);
        self::assertSame('', $clean['script3msg']);
        foreach (['name', 'data1', 'script1code', 'script2code'] as $key) {
            self::assertSame($row[$key], $clean[$key]);
        }
        self::assertSame($clean, HiddenInputValidation::element($clean));
        $row['type'] = 'Text';
        self::assertSame($row, HiddenInputValidation::element($row));
    }

    public function testNestedTreeKeepsToggleOffTextValidationAndOtherScripts(): void
    {
        $hidden = ['bfType' => 'bfHidden', 'bfName' => 'Age', 'validationCondition' => 1,
            'validationId' => 13, 'validationMessage' => 'Old', 'initCode' => 'initialize()'];
        $text = ['bfType' => 'bfTextfield', 'bfName' => 'FamilleLicence', 'off' => true,
            'validationCondition' => 1, 'validationId' => 13];
        $tree = ['children' => [['children' => [['properties' => $hidden], ['properties' => $text]]]]];
        $clean = HiddenInputValidation::tree($tree);
        self::assertSame(0, $clean['children'][0]['children'][0]['properties']['validationCondition']);
        self::assertSame('initialize()', $clean['children'][0]['children'][0]['properties']['initCode']);
        self::assertSame($text, $clean['children'][0]['children'][1]['properties']);
        self::assertSame($clean, HiddenInputValidation::tree($clean));
        $stored = base64_encode(json_encode($tree, JSON_THROW_ON_ERROR));
        self::assertSame($clean, json_decode(base64_decode(HiddenInputValidation::storedTemplate($stored)), true));
        self::assertSame('not-base64', HiddenInputValidation::storedTemplate('not-base64'));
    }

    public function testRenderAreasAreNormalizedWithoutChangingVisibleFields(): void
    {
        $areas = [['elements' => [
            ['bfType' => 'Hidden Input', 'script3cond' => 1, 'script3id' => 13],
            ['bfType' => 'Text', 'script3cond' => 1, 'script3id' => 13],
        ]]];
        $clean = json_decode(HiddenInputValidation::areas(json_encode($areas)), true);
        self::assertSame(0, $clean[0]['elements'][0]['script3cond']);
        self::assertSame($areas[0]['elements'][1], $clean[0]['elements'][1]);
    }
}
