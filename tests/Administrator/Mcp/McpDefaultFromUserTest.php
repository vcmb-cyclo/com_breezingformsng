<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Mcp;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpFieldUpdateValidator;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\McpFormInputNormalizer;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\ToolException;

require_once __DIR__ . '/McpWriterDoubles.php';

/** A default value taken from the logged-in user, set through MCP with a key and never with PHP. */
#[AllowMockObjectsWithoutExpectations]
final class McpDefaultFromUserTest extends TestCase
{
    private const CALL = '<?php return UserValueResolver::current("user.email"); ?>';

    private FakeWriterDatabase $db;
    private McpFormInputNormalizer $input;

    protected function setUp(): void
    {
        $this->db = new FakeWriterDatabase();
        $this->input = new McpFormInputNormalizer($this->db);
    }

    /** @return list<array<string, mixed>> */
    private function normalize(array $field): array
    {
        return $this->input->normalizeFields([['type' => 'text', 'name' => 'mail', 'label' => 'Mail'] + $field]);
    }

    public function testAKeyBecomesTheCallTheEditorWrites(): void
    {
        $fields = $this->normalize(['default_from_user' => 'user.email']);

        self::assertSame(self::CALL, $fields[0]['default_value']);
    }

    public function testATextareaAcceptsIt(): void
    {
        $fields = $this->input->normalizeFields([
            ['type' => 'textarea', 'name' => 'note', 'label' => 'Note', 'default_from_user' => 'user.email'],
        ]);

        self::assertSame(self::CALL, $fields[0]['default_value']);
    }

    public function testAPublishedCustomFieldIsAccepted(): void
    {
        $this->db->result = '1';
        $fields = $this->normalize(['default_from_user' => 'field.civilite']);

        self::assertSame('<?php return UserValueResolver::current("field.civilite"); ?>', $fields[0]['default_value']);
        self::assertContains('civilite', $this->db->queries[0]->bound);
    }

    public function testAnUnknownCustomFieldIsRefused(): void
    {
        $this->db->result = null;
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'field.nothing']);
    }

    public function testAPublishedUserValuePieceIsAccepted(): void
    {
        $this->db->result = '1';
        $fields = $this->normalize(['default_from_user' => 'piece.gn_get_vcmb_prenom']);

        self::assertSame('<?php return UserValueResolver::current("piece.gn_get_vcmb_prenom"); ?>', $fields[0]['default_value']);
        self::assertContains('gn_get_vcmb_prenom', $this->db->queries[0]->bound);
        self::assertContains('User Value', $this->db->queries[0]->bound);
    }

    public function testAPieceThatIsNotAUserValueIsRefused(): void
    {
        $this->db->result = null;
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'piece.ff_query']);
    }

    public function testAPieceNameThatIsNotAFunctionNameIsRefused(): void
    {
        $this->db->result = '1';
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'piece.Foo::bar']);
    }

    public function testAnUnknownKeyIsRefused(): void
    {
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'user.password']);
    }

    public function testCodeIsNeverAccepted(): void
    {
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'user.id"); system("id']);
    }

    public function testItCannotBeCombinedWithADefaultValue(): void
    {
        $this->expectException(ToolException::class);

        $this->normalize(['default_from_user' => 'user.email', 'default_value' => 'x']);
    }

    public function testAnotherFieldTypeRefusesIt(): void
    {
        $this->expectException(ToolException::class);

        $this->input->normalizeFields([
            ['type' => 'number', 'name' => 'qty', 'label' => 'Quantity', 'default_from_user' => 'user.id'],
        ]);
    }

    public function testPhpAsADefaultValueIsStillRefused(): void
    {
        $this->expectException(ToolException::class);

        $this->normalize(['default_value' => self::CALL]);
    }

    public function testAnUpdateReplacesTheStoredValueWithTheCall(): void
    {
        $change = $this->validate(['name' => 'mail', 'default_from_user' => 'user.email']);

        self::assertSame(self::CALL, $change['default_value']);
        self::assertArrayNotHasKey('default_from_user', $change);
    }

    public function testAnUpdateThatDoesNotMentionTheValueLeavesItAlone(): void
    {
        $change = $this->validate(['name' => 'mail', 'label' => 'E-mail']);

        self::assertArrayNotHasKey('default_value', $change);
    }

    public function testAnUpdateWithATextValueReplacesTheUserValue(): void
    {
        $change = $this->validate(['name' => 'mail', 'default_value' => 'Plain']);

        self::assertSame('Plain', $change['default_value']);
    }

    public function testAnUpdateCannotCombineBothOrTargetAnotherType(): void
    {
        foreach (
            [
                ['name' => 'mail', 'default_from_user' => 'user.email', 'default_value' => 'x'],
                ['name' => 'qty', 'default_from_user' => 'user.id'],
            ] as $update
        ) {
            try {
                $this->validate($update);
                self::fail('The update must be refused.');
            } catch (ToolException) {
                self::assertTrue(true);
            }
        }
    }

    /**
     * @param array<string, mixed> $update
     * @return array<string, mixed>
     */
    private function validate(array $update): array
    {
        $current = [
            'mail' => ['bfType' => 'bfTextfield', 'bfName' => 'mail', 'value' => 'Old'],
            'qty' => ['bfType' => 'bfNumberInput', 'bfName' => 'qty', 'value' => '1'],
        ];
        $nodeIds = ['mail' => 'bfQuickModeElement1_mail', 'qty' => 'bfQuickModeElement2_qty'];
        [$byName] = (new McpFieldUpdateValidator($this->input))->validate([$update], $current, $nodeIds, [], 1);

        return $byName[strtolower($update['name'])];
    }
}
