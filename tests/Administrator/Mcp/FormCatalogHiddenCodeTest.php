<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Mcp;

use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\FormCatalog;

require_once __DIR__ . '/McpTestDoubles.php';

final class FormCatalogHiddenCodeTest extends TestCase
{
    private const PHP = '<?php return UserValueResolver::current("field.civilite"); ?>';

    protected function setUp(): void
    {
        if (!class_exists(\Joomla\Database\ParameterType::class)) {
            class_alias(FormCatalogHiddenCodeParameterType::class, \Joomla\Database\ParameterType::class);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWithoutCodeASettingThatHoldsPhpIsHiddenAndListed(): void
    {
        $form = $this->read(false);

        self::assertStringNotContainsString('<?', (string) json_encode($form, JSON_UNESCAPED_SLASHES));
        self::assertNull($form['description']);
        self::assertNull($form['elements'][0]['data1']);
        self::assertSame('plain', $form['elements'][0]['data2']);
        // The call the server writes for a value from the user shows its key only, and is not hidden code.
        self::assertSame('', $form['elements'][0]['quickmode_settings']['initial_value']);
        self::assertSame('field.civilite', $form['elements'][0]['quickmode_settings']['default_from_user']);
        self::assertNull($form['elements'][0]['quickmode_settings']['help_hint']);
        self::assertSame('Your title', $form['elements'][0]['quickmode_settings']['placeholder']);
        self::assertSame(
            [
                'description',
                'elements.0.data1',
                'elements.0.quickmode_settings.help_hint',
            ],
            $form['hidden_code']
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWithCodeEverySettingIsReturnedAsStored(): void
    {
        $form = $this->read(true);

        self::assertSame(self::PHP, $form['elements'][0]['data1']);
        self::assertSame(self::PHP, $form['elements'][0]['quickmode_settings']['initial_value']);
        self::assertSame('field.civilite', $form['elements'][0]['quickmode_settings']['default_from_user']);
        self::assertArrayNotHasKey('hidden_code', $form);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnyOtherPhpValueStaysHiddenWithoutCode(): void
    {
        $form = $this->read(false, '<?php echo 1; ?>');

        self::assertNull($form['elements'][0]['quickmode_settings']['initial_value']);
        self::assertNull($form['elements'][0]['quickmode_settings']['default_from_user']);
        self::assertContains('elements.0.quickmode_settings.initial_value', $form['hidden_code']);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(bool $withCode, string $value = self::PHP): array
    {
        $field = ['properties' => [
            'type' => 'element', 'dbId' => 5, 'bfType' => 'bfTextfield', 'value' => $value,
            'placeholder' => 'Your title', 'hint' => 'Help <?= $user ?>',
        ]];
        $page = ['properties' => ['type' => 'page'], 'children' => [$field]];
        $tree = ['properties' => ['type' => 'root'], 'children' => [$page]];
        $row = [
            'id' => 1, 'name' => 'contact', 'title' => 'Contact', 'description' => '<p><?PHP echo 1; ?></p>',
            'published' => 1, 'package' => '', 'pages' => 1, 'created' => null, 'modified' => null,
            'quickmode' => 1, 'has_notification_address' => 0,
            'template_code' => base64_encode((string) json_encode($tree)),
        ];
        $settings = [
            'emailntf', 'emaillog', 'emailxml', 'dblog', 'double_opt', 'prevmode', 'width', 'widthmode',
            'height', 'heightmode', 'autoheight',
        ];
        $row += array_fill_keys($settings, 0);
        $element = [
            'id' => 5, 'name' => 'civilite', 'title' => 'Civilite', 'type' => 'Text', 'page' => 1, 'ordering' => 1,
            'published' => 1, 'logging' => 1, 'flag1' => 0, 'flag2' => 0, 'data1' => self::PHP, 'data2' => 'plain',
            'data3' => '', 'mailback' => 0,
        ];
        // The form, its record count, then its elements.
        $db = new FormCatalogHiddenCodeDatabase([[$row], [], [$element]]);
        $form = (new FormCatalog($db))->getForm(1, null, $withCode);
        self::assertNotNull($form);

        return $form;
    }
}

// Test doubles exercise the catalog without a Joomla runtime.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses
final class FormCatalogHiddenCodeParameterType
{
    public const INTEGER = 'integer';
}

final class FormCatalogHiddenCodeDatabase implements DatabaseInterface
{
    /** @param list<list<array<string, mixed>>> $results The rows of each query, in the order they run. */
    public function __construct(private array $results)
    {
    }

    public function createQuery(): FormCatalogHiddenCodeQuery
    {
        return new FormCatalogHiddenCodeQuery();
    }

    public function quoteName(string|array $name): string|array
    {
        return $name;
    }

    public function setQuery(FormCatalogHiddenCodeQuery $query): self
    {
        return $this;
    }

    public function loadAssocList(): array
    {
        return array_shift($this->results) ?? [];
    }
}

final class FormCatalogHiddenCodeQuery
{
    /** @param list<mixed> $arguments */
    public function __call(string $name, array $arguments): self
    {
        return $this;
    }

    public function bind(mixed $name, mixed &$value, mixed $type = null): self
    {
        return $this;
    }
}
// phpcs:enable PSR1.Classes.ClassDeclaration.MultipleClasses
