<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormCodeGuard;
use Vcmb\Component\BreezingformsNG\Administrator\Service\QuickmodePropertySchema;

final class QuickmodePropertySchemaTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function malformedNodes(): iterable
    {
        $leaf = ['attributes' => ['id' => 'element'], 'properties' => ['type' => 'element']];
        yield 'non-node child' => ['x'];
        yield 'missing properties' => [['attributes' => ['id' => 'element']]];
        yield 'missing attributes' => [['properties' => ['type' => 'element']]];
        yield 'numeric node id' => [['attributes' => ['id' => 1], 'properties' => ['type' => 'element']]];
        foreach (['x', null, ['a' => 'x'], ['x'], [null]] as $index => $children) {
            yield 'invalid children ' . $index => [$leaf + ['children' => $children]];
        }
    }

    #[DataProvider('malformedNodes')]
    public function testEveryNestedNodeUsesTheEditorContract(mixed $node): void
    {
        $this->expectException(\UnexpectedValueException::class);
        QuickmodePropertySchema::assertTree([
            'attributes' => ['id' => 'root'], 'properties' => ['type' => 'root'], 'children' => [$node],
        ]);
    }

    public function testValidTreeAndOptionalChildrenArePreserved(): void
    {
        $tree = ['attributes' => ['id' => 'root', 'mdata' => ['supported' => true]],
            'properties' => ['type' => 'root'], 'data' => ['title' => 'Form'], 'children' => [
                ['attributes' => ['id' => 'page'], 'properties' => ['type' => 'page', 'validityPages' => ['before']], 'children' => [
                    ['attributes' => ['id' => 'section'], 'properties' => ['type' => 'section'], 'children' => [
                        ['attributes' => ['id' => 'element'], 'properties' => ['type' => 'element']],
                    ]],
                ]],
                ['attributes' => ['id' => 'emptyPage'], 'properties' => ['type' => 'page'], 'children' => []],
            ]];
        $original = $tree;
        QuickmodePropertySchema::assertTree($tree);
        self::assertSame($original, $tree);
    }

    public function testMalformedPropertyContainersAndUnknownTypesAreRejected(): void
    {
        foreach ([['x'], [], ['label' => 'Missing type'], ['type' => 'unknown'], ['type' => ['element']], null, 'x'] as $properties) {
            $tree = ['properties' => ['type' => 'root'], 'children' => [['properties' => $properties]]];
            try {
                FormCodeGuard::assertTreeValues($tree);
                self::fail('Accepted malformed properties.');
            } catch (\UnexpectedValueException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testTreeContainersAndGeneratedWidgetStructuresRemainSupported(): void
    {
        $tree = ['attributes' => ['id' => 'root'], 'data' => ['state' => ['opened' => true]],
            'properties' => ['type' => 'root', 'description' => 'Introduction'], 'children' => [
                ['properties' => ['type' => 'page', 'validityPages' => ['before']], 'children' => [
                    ['properties' => ['type' => 'section', 'description' => 'Section']],
                ]],
            ]];
        $original = $tree;
        FormCodeGuard::assertTreeValues($tree);
        self::assertSame($original, $tree);
        $areas = (string) json_encode([['elements' => [['name' => 'address', 'options' => [
            'widget' => 'address', 'widgetOptions' => ['fill' => ['street' => 'address'], 'countries' => ['fr']],
        ]]]]]);
        self::assertSame($areas, (new FormCodeGuard())->applyToAreas($areas, []));
    }

    public function testScalarPropertiesAndExplicitPageListsArePreserved(): void
    {
        $properties = ['type' => 'page', 'validityPages' => ['before', 'after', 'full'],
            'description' => '<p>Introduction</p>', 'width' => 100, 'required' => false,
            'futureProperty' => null, 'description_translationfr' => 'Bonjour'];
        QuickmodePropertySchema::assertProperties($properties);
        self::assertSame(['before', 'after', 'full'], $properties['validityPages']);
    }

    public function testEveryPropertyRejectsUnspecifiedCompositeValues(): void
    {
        foreach (['size', 'labelPosition', 'width', 'description', 'newUnknownKey', 'description_translationfr'] as $key) {
            foreach ([['bad'], ['nested' => ['bad']], (object) ['bad' => true]] as $value) {
                try {
                    QuickmodePropertySchema::assertProperties(['type' => 'section', $key => $value]);
                    self::fail('Accepted composite property: ' . $key);
                } catch (\UnexpectedValueException $e) {
                    self::assertNotEmpty($e->getMessage());
                }
            }
        }
    }

    public function testCompositeExceptionsValidateTheirContentsAndNodeKind(): void
    {
        foreach (['bad', ['before' => 'after'], [['before']], ['unknown']] as $value) {
            try {
                QuickmodePropertySchema::assertProperties(['type' => 'page', 'validityPages' => $value]);
                self::fail('Accepted invalid validityPages');
            } catch (\UnexpectedValueException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        $this->expectException(\UnexpectedValueException::class);
        QuickmodePropertySchema::assertProperties(['type' => 'element', 'validityPages' => []]);
    }
}
