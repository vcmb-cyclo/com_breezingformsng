<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Mcp;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpNumberSettings;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpReorder;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\ToolException;
use Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator;

require_once __DIR__ . '/McpWriterDoubles.php';

/** Number fields, field and page order, and required fields written through MCP. */
#[AllowMockObjectsWithoutExpectations]
final class McpNumberOrderRequiredTest extends TestCase
{
    use BuildsFormWriter;

    protected function setUp(): void
    {
        $this->buildWriter();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badNumberProvider(): iterable
    {
        yield 'a zero step' => [['step' => '0'], 'greater than zero'];
        yield 'a negative step' => [['step' => '-1'], 'greater than zero'];
        yield 'an empty step' => [['step' => ''], 'decimal number'];
        yield 'crossed bounds' => [['min' => '10', 'max' => '9.5'], 'cannot exceed'];
        yield 'a value below the minimum' => [['min' => '1', 'default_value' => '0'], 'between the minimum'];
        yield 'an exponent' => [['max' => '1e3'], 'decimal number'];
        yield 'a number given as such' => [['min' => 1], 'decimal text'];
        yield 'choices' => [['options' => [['label' => 'A', 'value' => 'a']]], 'cannot have choice options'];
    }

    /** @param array<string, mixed> $settings */
    #[DataProvider('badNumberProvider')]
    public function testCreateRefusesAnInconsistentNumberField(array $settings, string $message): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage($message);
        $this->writer->create(
            ['name' => 'a', 'title' => 'A', 'fields' => [['type' => 'number', 'name' => 'qty', 'label' => 'Quantity'] + $settings]],
            McpTestDoubles::user(['core.create'])
        );
    }

    public function testCreateStoresANumberFieldWithItsBoundsAndStep(): void
    {
        $saved = [];
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree['children'][0]['children'][0]['properties'];

            return 1;
        });

        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [[
            'type' => 'number', 'name' => 'qty', 'label' => 'Quantity',
            'min' => '-1.5', 'max' => '10', 'step' => '0.5', 'default_value' => '2',
        ]]], McpTestDoubles::user(['core.create']));

        self::assertSame('bfNumberInput', $saved['bfType']);
        self::assertSame(['-1.5', '10', '0.5', '2'], [$saved['min'], $saved['max'], $saved['step'], $saved['value']]);
    }

    public function testNumberSettingsMayBeLeftOpen(): void
    {
        McpNumberSettings::assertConsistent('', '', '1', '');
        McpNumberSettings::assertConsistent('5', '5', '0.000001', '5');
        $this->addToAssertionCount(2);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badReorderProvider(): iterable
    {
        yield 'without a version' => [['page_order' => [1]], 'expected_version'];
        yield 'a stale version' => [['page_order' => [1], 'expected_version' => 0], 'now at version 1'];
        yield 'mixed with another change' => [['page_order' => [1], 'expected_version' => 1, 'add_pages' => 1], 'call of its own'];
        yield 'pages and fields together' => [['page_order' => [1], 'field_order' => [], 'expected_version' => 1], 'separate calls'];
        yield 'a stale version, with the defaults the server fills in' => [
            ['page_order' => [1], 'expected_version' => 0, 'add_pages' => 0, 'add' => [], 'update' => [], 'remove' => []],
            'now at version 1',
        ];
        yield 'new visibility rules' => [['page_order' => [1], 'expected_version' => 1, 'visibility_rules' => []], 'call of its own'];
        yield 'an unknown page' => [['page_order' => [2], 'expected_version' => 1], 'exactly once'];
        yield 'a duplicated field' => [['field_order' => [['page' => 1, 'fields' => ['email', 'email']]], 'expected_version' => 1], 'exactly once'];
        yield 'a missing field' => [['field_order' => [['page' => 1, 'fields' => []]], 'expected_version' => 1], 'exactly once'];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('badReorderProvider')]
    public function testAnUnsafeReorderIsRefusedBeforeAnySave(array $arguments, string $message): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage($message);
        $this->writer->manageFields(['id' => 7] + $arguments, McpTestDoubles::user(['core.edit']));
    }

    /** @param list<string> $names @return array<string, mixed> */
    private static function page(int $number, array $names): array
    {
        return [
            'attributes' => ['id' => 'bfQuickModePage' . $number],
            'properties' => ['type' => 'page', 'pageNumber' => $number, 'pageIntro' => 'intro ' . $number],
            'children' => array_map(static fn (string $name, int $index): array => [
                'attributes' => ['id' => 'bfQuickModeElement' . $index . '_' . $name],
                'properties' => ['bfName' => $name, 'orderNumber' => $index + 1, 'custom' => $name . ' setting'],
                'children' => [],
            ], $names, array_keys($names)),
        ];
    }

    public function testReorderMovesWholeNodesAndRenumbersThem(): void
    {
        $pages = [self::page(1, ['a', 'b']), self::page(2, ['c'])];

        $swapped = McpReorder::pages($pages, [2, 1]);
        self::assertSame('bfQuickModePage1', $swapped[0]['attributes']['id']);
        self::assertSame(1, $swapped[0]['properties']['pageNumber']);
        self::assertSame('intro 2', $swapped[0]['properties']['pageIntro']);
        self::assertSame($pages[0]['children'], $swapped[1]['children']);

        $reordered = McpReorder::fields($pages, [['page' => 1, 'fields' => ['B', 'a']]]);
        self::assertSame('b setting', $reordered[0]['children'][0]['properties']['custom']);
        self::assertSame(1, $reordered[0]['children'][0]['properties']['orderNumber']);
        self::assertSame($pages[0]['children'][1]['attributes'], $reordered[0]['children'][0]['attributes']);
    }

    public function testAReorderThatPutsATestedFieldBelowItsTargetIsRefused(): void
    {
        $pages = [self::page(1, ['topic', 'detail']), self::page(2, ['other'])];
        $visibility = ['supported' => true, 'rules' => [
            ['target' => 'detail', 'source' => 'topic', 'operator' => 'equals', 'value' => 'x', 'visible' => true],
        ]];
        McpReorder::assertRulesKept($pages, McpReorder::pages($pages, [2, 1]), $visibility);

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('"topic" must stay before "detail"');
        McpReorder::assertRulesKept($pages, McpReorder::fields($pages, [['page' => 1, 'fields' => ['detail', 'topic']]]), $visibility);
    }

    public function testRulesMcpCannotReadBlockAReorder(): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('cannot read');
        McpReorder::assertRulesKept([], [], ['supported' => false, 'rules' => []]);
    }

    public function testARequiredRadioNeedsTwoChoices(): void
    {
        $this->db->result = '48';
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('at least two choices');
        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [[
            'type' => 'radio', 'name' => 'ok', 'label' => 'OK', 'required' => true, 'options' => [['label' => 'Yes', 'value' => 'y']],
        ]]], McpTestDoubles::user(['core.create']));
    }

    public function testARequiredSelectKeepsItsEmptyChooseEntryAndAsksForTheServerCheck(): void
    {
        $this->db->result = '48';
        $saved = [];
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree['children'][0]['children'][0]['properties'];

            return 1;
        });

        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [[
            'type' => 'select', 'name' => 'topic', 'label' => 'Topic', 'required' => true,
            'options' => [['label' => 'Choose', 'value' => ''], ['label' => 'Sales', 'value' => 'sales']],
        ]]], McpTestDoubles::user(['core.create']));

        self::assertSame("0;Choose;\n0;Sales;sales\n", $saved['list']);
        self::assertTrue($saved['required']);
        self::assertTrue($saved[RequiredAnswerValidator::MARKER]);
        self::assertSame('ff_valuenotempty', $saved['validationFunctionName']);
    }

    public function testARequiredCheckboxMustBeTickedAndAsksForTheServerCheck(): void
    {
        $this->db->result = '48';
        $saved = [];
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree;

            return 1;
        });

        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [[
            'type' => 'checkbox', 'name' => 'rgpd', 'label' => 'I agree', 'required' => true,
        ]]], McpTestDoubles::user(['core.create']));

        $properties = $saved['children'][0]['children'][0]['properties'];
        self::assertTrue($properties['required']);
        self::assertTrue($properties[RequiredAnswerValidator::MARKER]);
        self::assertSame('ff_checked', $properties['validationFunctionName']);
        self::assertSame(1, $properties['validationCondition']);
        $validator = new RequiredAnswerValidator();
        // An unticked checkbox posts nothing; a ticked one posts its value.
        self::assertSame('rgpd', $validator->firstUnanswered($saved, static fn (): array => [])['name'] ?? null);
        self::assertNull($validator->firstUnanswered($saved, static fn (): array => ['1']));
    }

    public function testARequiredNumberAsksForTheServerCheckAndTakesZeroAsAnAnswer(): void
    {
        $this->db->result = '48';
        $saved = [];
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree;

            return 1;
        });

        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [[
            'type' => 'number', 'name' => 'seats', 'label' => 'Seats', 'required' => true,
        ]]], McpTestDoubles::user(['core.create']));

        $properties = $saved['children'][0]['children'][0]['properties'];
        self::assertTrue($properties['required']);
        self::assertTrue($properties[RequiredAnswerValidator::MARKER]);
        self::assertSame('ff_valuenotempty', $properties['validationFunctionName']);
        $validator = new RequiredAnswerValidator();
        self::assertSame('seats', $validator->firstUnanswered($saved, static fn (): array => [''])['name'] ?? null);
        self::assertNull($validator->firstUnanswered($saved, static fn (): array => ['0']));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function emptyChoiceProvider(): iterable
    {
        yield 'a radio' => [['type' => 'radio']];
        yield 'a multiple select' => [['type' => 'select', 'multiple' => true]];
        yield 'a checkbox group' => [['type' => 'checkbox_group']];
    }

    /** @param array<string, mixed> $field */
    #[DataProvider('emptyChoiceProvider')]
    public function testOnlyASingleSelectMayHaveAnEmptyChoice(array $field): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('non-empty plain text');
        $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => [$field + [
            'name' => 'c', 'label' => 'C', 'options' => [['label' => 'Choose', 'value' => '']],
        ]]], McpTestDoubles::user(['core.create']));
    }

    /**
     * @return iterable<string, array{string, array<string, list<string>>, bool}>
     *         Rules, posted values, and whether the empty "detail" field is refused.
     */
    public static function requiredProvider(): iterable
    {
        yield 'no rule' => ['', [], true];
        yield 'the empty choose entry' => ['', ['detail' => ['']], true];
        yield 'an answer' => ['', ['detail' => ['a']], false];
        yield 'shown by a matching rule' => ['turn on element detail if topic is x', ['topic' => ['x']], true];
        yield 'no rule matches' => ['turn on element detail if topic is x', ['topic' => ['y']], false];
        yield 'hidden by a matching rule' => ['turn off element detail if topic is x', ['topic' => ['x']], false];
        yield 'maybe hidden earlier' => ['turn off element detail if topic is x', ['topic' => ['y']], false];
        yield 'shown by isnot' => ['turn on element detail if topic isnot x', ['topic' => ['y']], true];
        yield 'a rule on a list of names' => ['turn off element other,detail if topic is x', [], false];
        yield 'a regular expression' => ['turn on element detail if topic is !x', ['topic' => ['x']], false];
        yield 'a rule that only tests the field' => ['turn on element topic if detail is x', [], true];
        yield 'a rule about another field' => ['turn off element detail2 if topic is x', ['topic' => ['x']], true];
    }

    /** @param array<string, list<string>> $posted */
    #[DataProvider('requiredProvider')]
    public function testTheServerDemandsOnlyAChoiceTheVisitorHasSeen(string $rules, array $posted, bool $refused): void
    {
        $missing = (new RequiredAnswerValidator())->firstUnanswered(
            self::requiredTree($rules),
            static fn (string $name): array => $posted[$name] ?? []
        );

        self::assertSame($refused ? 'detail' : null, $missing['name'] ?? null);
    }

    public function testFieldsWithoutTheMarkerOrMadeOptionalAreNotChecked(): void
    {
        $validator = new RequiredAnswerValidator();
        $none = static fn (string $name): array => [];

        $unmarked = self::requiredTree('');
        unset($unmarked['children'][0]['children'][0]['properties'][RequiredAnswerValidator::MARKER]);
        self::assertNull($validator->firstUnanswered($unmarked, $none));

        $optional = self::requiredTree('');
        $optional['children'][0]['children'][0]['properties']['validationCondition'] = 0;
        self::assertNull($validator->firstUnanswered($optional, $none));

        $thankYou = self::requiredTree('');
        $thankYou['properties']['lastPageThankYou'] = true;
        array_unshift($thankYou['children'], ['children' => []]);
        self::assertNull($validator->firstUnanswered($thankYou, $none));
    }

    /** @return array<string, mixed> */
    private static function requiredTree(string $rules): array
    {
        return [
            'properties' => ['toggleFields' => $rules],
            'children' => [['children' => [['properties' => [
                'bfType' => 'bfSelect', 'bfName' => 'detail', 'label' => 'Detail',
                'validationFunctionName' => 'ff_valuenotempty', 'validationCondition' => 1,
                RequiredAnswerValidator::MARKER => true,
            ]]]]],
        ];
    }
}
