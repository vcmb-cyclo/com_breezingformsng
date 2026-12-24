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
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpFormInputNormalizer;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpQuickModeTree;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpReorder;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpVisibilityRules;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\ToolException;

require_once __DIR__ . '/McpWriterDoubles.php';

/** Sections: titled groups of fields inside a page, created, read, edited and reordered through MCP. */
#[AllowMockObjectsWithoutExpectations]
final class McpSectionsTest extends TestCase
{
    use BuildsFormWriter;

    private McpQuickModeTree $tree;

    protected function setUp(): void
    {
        $this->buildWriter();
        $this->tree = new McpQuickModeTree($this->options, $this->quickmode, new McpFormInputNormalizer($this->db));
    }

    /** @return array<string, mixed> */
    private static function field(string $name, string $section = '', string $description = ''): array
    {
        return ['type' => 'text', 'name' => $name, 'label' => ucfirst($name), 'section' => $section, 'section_description' => $description];
    }

    /** @param list<string> $names @return array<string, mixed> */
    private static function sectionNode(string $id, string $title, array $names, int $firstDbId): array
    {
        return [
            'attributes' => ['class' => 'bfQuickModeSectionClass', 'id' => $id, 'mdata' => '{"deletable":true,"type":"section"}'],
            'properties' => ['bfType' => 'normal', 'type' => 'section', 'displayType' => 'breaks', 'title' => $title,
                'name' => $id, 'description' => 'About ' . $title, 'off' => false],
            'children' => array_map(
                static fn (string $name, int $index): array => self::elementNode($name, $firstDbId + $index),
                $names,
                array_keys($names)
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function elementNode(string $name, int $dbId): array
    {
        return [
            'attributes' => ['id' => 'bfQuickModeElement' . $dbId . '_' . strtolower($name)],
            'properties' => [
                'type' => 'element', 'bfType' => 'bfTextfield', 'value' => '', 'label' => ucfirst($name),
                'bfName' => $name, 'orderNumber' => $dbId, 'tabIndex' => 0, 'logging' => 1,
                'validationId' => 0, 'validationCode' => '', 'validationMessage' => '',
                'validationFunctionName' => '', 'validationCondition' => 0,
                'initId' => 0, 'initCode' => '', 'initFunctionName' => '', 'initCondition' => 0,
                'actionId' => 0, 'actionFunctionName' => '', 'dbId' => $dbId,
            ],
            'children' => [],
        ];
    }

    /**
     * Page 1: lead, a section "Identity" (first, last), "Contact" (email), then a field after the sections.
     *
     * @param list<array<string, mixed>>|null $children
     */
    private function storeTemplate(?array $children = null): void
    {
        $children ??= [
            self::elementNode('lead', 10),
            self::sectionNode('bfQuickModeSection7', 'Identity', ['first', 'last'], 11),
            self::sectionNode('bfQuickModeSection8', 'Contact', ['email'], 13),
            self::elementNode('note', 14),
        ];
        $template = json_encode([
            'attributes' => ['id' => 'bfQuickModeRoot'],
            'properties' => ['type' => 'root', 'submittedScriptCondidtion' => -1],
            'children' => [[
                'attributes' => ['id' => 'bfQuickModePage1'],
                'properties' => ['type' => 'page', 'pageNumber' => 1, 'pageIntro' => ''],
                'children' => $children,
            ]],
        ]);
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('getTemplateCode')->willReturn((string) $template);
    }

    /**
     * Runs manageFields and returns the saved tree. The ContentBuilder sync that follows the save needs the
     * Joomla application, which unit tests do not have: its failure is not what is tested here.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function manage(array $arguments): array
    {
        $saved = null;
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree;

            return $id;
        });
        try {
            $this->writer->manageFields(['id' => 7] + $arguments, McpTestDoubles::user(['core.edit']));
        } catch (ToolException $e) {
            throw $e;
        } catch (\Throwable) {
            // After the save, in the ContentBuilder sync.
        }
        self::assertNotNull($saved, 'The tree was not saved.');

        return $saved;
    }

    /** @param array<string, mixed> $page @return list<string> */
    private static function outline(array $page): array
    {
        $lines = [];
        foreach ($page['children'] as $node) {
            if (($node['properties']['type'] ?? '') === 'section') {
                $lines[] = '[' . $node['properties']['title'] . ']';
                foreach ($node['children'] as $child) {
                    $lines[] = '  ' . $child['properties']['bfName'];
                }
                continue;
            }
            $lines[] = $node['properties']['bfName'];
        }

        return $lines;
    }

    // --- creation ---

    public function testCreateGroupsConsecutiveFieldsInASectionLikeTheEditor(): void
    {
        $tree = $this->tree->create('f', 'F', '', (new McpFormInputNormalizer($this->db))->normalizeFields([
            self::field('lead'),
            self::field('first', 'Identity', 'Who you are'),
            self::field('last', 'Identity'),
            self::field('email', 'Contact'),
        ]), '');

        $page = $tree['children'][0];
        self::assertSame(['lead', '[Identity]', '  first', '  last', '[Contact]', '  email'], self::outline($page));
        $section = $page['children'][1];
        self::assertSame('bfQuickModeSectionClass', $section['attributes']['class']);
        self::assertSame('{"deletable":true,"type":"section"}', $section['attributes']['mdata']);
        self::assertSame('bfQuickModeSection1', $section['attributes']['id']);
        self::assertSame(
            ['bfType' => 'section', 'type' => 'section', 'displayType' => 'breaks', 'title' => 'Identity',
                'name' => 'bfQuickModeSection1', 'description' => 'Who you are', 'off' => false],
            $section['properties']
        );
        self::assertSame('Identity', $section['data']['title']);
        self::assertArrayNotHasKey('section', $page['children'][1]['children'][0], 'The working marker is not saved.');
        self::assertSame('bfQuickModeSection2', $page['children'][2]['attributes']['id']);
    }

    public function testCreateSavesTheSectionsThroughTheWriter(): void
    {
        $saved = [];
        $this->quickmode->method('save')->willReturnCallback(function (int $id, array $tree) use (&$saved): int {
            $saved = $tree;

            return 5;
        });
        $result = $this->writer->create([
            'name' => 'a', 'title' => 'A',
            'fields' => [self::field('first', 'Identity'), self::field('last', 'Identity')],
        ], McpTestDoubles::user(['core.create']));

        self::assertSame(2, $result['field_count']);
        self::assertSame(['[Identity]', '  first', '  last'], self::outline($saved['children'][0]));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badSectionProvider(): iterable
    {
        yield 'markup in the title' => [['section' => 'Who <b>'], 'plain text'];
        yield 'a title that is not text' => [['section' => 5], 'section title'];
        yield 'a multi-line title' => [['section' => "A\nB"], 'single-line'];
        yield 'a title that is too long' => [['section' => str_repeat('a', 256)], '255 characters'];
        yield 'a description without title' => [['section_description' => 'x'], 'needs the section title'];
        yield 'markup in the description' => [['section' => 'A', 'section_description' => '{module}'], 'markup'];
    }

    /** @param array<string, mixed> $extra */
    #[DataProvider('badSectionProvider')]
    public function testCreateRefusesAnInvalidSection(array $extra, string $message): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage($message);
        $this->writer->create(
            ['name' => 'a', 'title' => 'A', 'fields' => [['type' => 'text', 'name' => 'x', 'label' => 'X'] + $extra]],
            McpTestDoubles::user(['core.create'])
        );
    }

    // --- reading a managed tree ---

    public function testManagedAcceptsSectionsAndFlattenPutsTheirFieldsBackOnThePage(): void
    {
        $this->storeTemplate();
        $tree = $this->tree->managed(7);
        [$flat, $sections] = $this->tree->flatten($tree);

        self::assertSame(['lead', 'first', 'last', 'email', 'note'], array_map(
            static fn (array $node): string => $node['properties']['bfName'],
            $flat['children'][0]['children']
        ));
        self::assertSame(['bfQuickModeSection7', 'bfQuickModeSection8'], array_keys($sections));
        self::assertSame([], $sections['bfQuickModeSection7']['children']);
        self::assertSame('bfQuickModeSection7', $flat['children'][0]['children'][1]['section']);
        $nested = $this->tree->nest($flat['children'][0]['children'], $sections);
        self::assertSame($tree['children'][0]['children'], $nested, 'Nesting what was flattened gives the same page.');
    }

    /** @return iterable<string, array{callable(array<string, mixed>): array<string, mixed>}> */
    public static function unsafeSectionProvider(): iterable
    {
        yield 'a section inside a section' => [static function (array $section): array {
            $section['children'][0] = self::sectionNode('bfQuickModeSection9', 'Inner', ['deep'], 30);

            return $section;
        }];
        yield 'a section without title' => [static function (array $section): array {
            unset($section['properties']['title']);

            return $section;
        }];
        yield 'a section that is not a list' => [static function (array $section): array {
            $section['children'] = ['a' => $section['children'][0]];

            return $section;
        }];
        yield 'a section with the id of another' => [static function (array $section): array {
            $section['attributes']['id'] = 'bfQuickModeSection8';

            return $section;
        }];
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $break */
    #[DataProvider('unsafeSectionProvider')]
    public function testManagedRefusesASectionItCannotPreserve(callable $break): void
    {
        $this->storeTemplate([
            $break(self::sectionNode('bfQuickModeSection7', 'Identity', ['first', 'last'], 11)),
            self::sectionNode('bfQuickModeSection8', 'Contact', ['email'], 13),
        ]);

        $this->expectException(ToolException::class);
        $this->tree->managed(7);
    }

    // --- editing through manage_form_fields ---

    public function testAFieldAddedWithAnExistingSectionTitleJoinsThatSection(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['add' => [self::field('phone', 'identity')]]);

        self::assertSame(
            ['lead', '[Identity]', '  first', '  last', '  phone', '[Contact]', '  email', 'note'],
            self::outline($saved['children'][0])
        );
    }

    public function testAFieldAddedWithANewSectionTitleStartsASectionAtTheEndOfThePage(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['add' => [
            self::field('street', 'Address', 'Where you live'), self::field('city', 'Address'),
        ]]);

        $outline = self::outline($saved['children'][0]);
        self::assertSame(['[Address]', '  street', '  city'], array_slice($outline, -3));
        $section = $saved['children'][0]['children'][4];
        self::assertSame('bfQuickModeSection9', $section['attributes']['id']);
        self::assertSame('Where you live', $section['properties']['description']);
    }

    public function testExistingSectionsAndTheirSettingsAreKeptWhenOtherFieldsChange(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['update' => [['name' => 'first', 'label' => 'Given name']]]);

        self::assertSame(
            ['lead', '[Identity]', '  first', '  last', '[Contact]', '  email', 'note'],
            self::outline($saved['children'][0])
        );
        self::assertSame('Given name', $saved['children'][0]['children'][1]['children'][0]['properties']['label']);
        self::assertSame('About Identity', $saved['children'][0]['children'][1]['properties']['description']);
    }

    public function testAFieldMovesIntoAnotherSectionOrOutOfItsSection(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['update' => [
            ['name' => 'note', 'section' => 'Contact'],
            ['name' => 'lead', 'section' => 'Identity'],
            ['name' => 'last', 'section' => ''],
        ]]);

        self::assertSame(
            ['[Identity]', '  first', '  lead', '[Contact]', '  email', '  note', 'last'],
            self::outline($saved['children'][0])
        );
    }

    public function testASectionLeftWithoutFieldIsRemoved(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['remove' => ['email']]);

        self::assertSame(['lead', '[Identity]', '  first', '  last', 'note'], self::outline($saved['children'][0]));
    }

    public function testASectionCanBeRenamedAndDescribed(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['update_sections' => [
            ['page' => 1, 'title' => 'contact', 'new_title' => 'Reach me', 'description' => 'How'],
        ]]);

        $section = $saved['children'][0]['children'][2];
        self::assertSame('Reach me', $section['properties']['title']);
        self::assertSame('Reach me', $section['data']['title']);
        self::assertSame('How', $section['properties']['description']);
        self::assertSame('bfQuickModeSection8', $section['attributes']['id'], 'The identity of the section stays.');
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badSectionUpdateProvider(): iterable
    {
        yield 'an unknown section' => [['update_sections' => [['page' => 1, 'title' => 'Ghost', 'new_title' => 'X']]], 'no section titled'];
        yield 'nothing to change' => [['update_sections' => [['page' => 1, 'title' => 'Contact']]], 'new title or a description'];
        yield 'a page that does not exist' => [['update_sections' => [['page' => 3, 'title' => 'Contact', 'new_title' => 'X']]], 'Each section update'];
        yield 'an empty new title' => [['update_sections' => [['page' => 1, 'title' => 'Contact', 'new_title' => '']]], 'needs a title'];
        yield 'markup in the section of a field' => [['update' => [['name' => 'note', 'section' => '<i>']]], 'plain text'];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('badSectionUpdateProvider')]
    public function testAnInvalidSectionChangeIsRefusedBeforeAnySave(array $arguments, string $message): void
    {
        $this->storeTemplate();
        $this->quickmode->expects(self::never())->method('save');

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage($message);
        $this->writer->manageFields(['id' => 7] + $arguments, McpTestDoubles::user(['core.edit']));
    }

    // --- reordering ---

    public function testFieldsOfASectionMayBeReorderedInsideIt(): void
    {
        $this->storeTemplate();
        $saved = $this->manage([
            'expected_version' => 1,
            'field_order' => [['page' => 1, 'fields' => ['lead', 'last', 'first', 'email', 'note']]],
        ]);

        self::assertSame(
            ['lead', '[Identity]', '  last', '  first', '[Contact]', '  email', 'note'],
            self::outline($saved['children'][0])
        );
    }

    public function testASectionMayMoveAsAWholeWhenItsFieldsStayTogether(): void
    {
        $this->storeTemplate();
        $saved = $this->manage([
            'expected_version' => 1,
            'field_order' => [['page' => 1, 'fields' => ['email', 'lead', 'first', 'last', 'note']]],
        ]);

        self::assertSame(
            ['[Contact]', '  email', 'lead', '[Identity]', '  first', '  last', 'note'],
            self::outline($saved['children'][0])
        );
    }

    public function testAReorderThatSplitsASectionIsRefused(): void
    {
        $this->storeTemplate();
        $this->quickmode->expects(self::never())->method('save');

        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('must stay together');
        $this->writer->manageFields([
            'id' => 7, 'expected_version' => 1,
            'field_order' => [['page' => 1, 'fields' => ['first', 'lead', 'last', 'email', 'note']]],
        ], McpTestDoubles::user(['core.edit']));
    }

    public function testPagesWithSectionsAreReorderedWholeAndVisibilityRulesSeeTheirFields(): void
    {
        $flat = [
            ['attributes' => ['id' => 'bfQuickModePage1'], 'properties' => ['type' => 'page', 'pageNumber' => 1],
                'children' => [self::elementNode('first', 1)]],
            ['attributes' => ['id' => 'bfQuickModePage2'], 'properties' => ['type' => 'page', 'pageNumber' => 2],
                'children' => [self::elementNode('email', 2)]],
        ];
        $reordered = McpReorder::pages($flat, [2, 1]);
        self::assertSame('email', $reordered[0]['children'][0]['properties']['bfName']);

        $rules = McpVisibilityRules::read("turn on element email if first is yes", ['first', 'email']);
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage('visibility rule');
        McpReorder::assertRulesKept($flat, $reordered, $rules);
    }

    public function testVisibilityRulesMayUseFieldsInsideSections(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['visibility_rules' => [
            ['target' => 'email', 'source' => 'first', 'operator' => 'equals', 'value' => 'yes', 'visible' => true],
        ]]);

        self::assertSame('turn on element email if first is yes', $saved['properties']['toggleFields']);
        self::assertSame(
            ['lead', '[Identity]', '  first', '  last', '[Contact]', '  email', 'note'],
            self::outline($saved['children'][0])
        );
    }

    public function testPageChangesKeepTheSectionsOfEachPage(): void
    {
        $this->storeTemplate();
        $saved = $this->manage(['add_pages' => 1, 'update' => [['name' => 'email', 'page' => 2]]]);

        self::assertSame(['lead', '[Identity]', '  first', '  last', 'note'], self::outline($saved['children'][0]));
        self::assertSame(['email'], self::outline($saved['children'][1]));
    }
}
