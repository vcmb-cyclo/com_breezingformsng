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
use Vcmb\Component\BreezingformsNG\Administrator\Mcp\ToolException;

require_once __DIR__ . '/McpWriterDoubles.php';

/**
 * Behaviour of the MCP write operations on doubles of the models and a fake
 * database: what each one refuses, and what it hands to the models.
 */
#[AllowMockObjectsWithoutExpectations]
final class McpFormWriterTest extends TestCase
{
    use BuildsFormWriter;

    protected function setUp(): void
    {
        $this->buildWriter();
    }

    private function expectRefusal(string $message): void
    {
        $this->expectException(ToolException::class);
        $this->expectExceptionMessage($message);
    }

    // --- create ---

    public function testCreateIsRefusedWithoutTheCreateRight(): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('not allowed to create');
        $this->writer->create(['name' => 'a', 'title' => 'A'], McpTestDoubles::user(['core.manage', 'core.edit']));
    }

    public function testCreateRefusesAnEmptyNameOrTitle(): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('must not be empty');
        $this->writer->create(['name' => '  ', 'title' => 'A'], McpTestDoubles::user(['core.create']));
    }

    /** @return iterable<string, array{string}> */
    public static function badNamesProvider(): iterable
    {
        yield 'a hyphen' => ['contact-us'];
        yield 'a space' => ['contact us'];
        yield 'a dot' => ['contact.us'];
        yield 'an inner newline' => ["ab\ncd"];
    }

    #[DataProvider('badNamesProvider')]
    public function testCreateRefusesANameThatIsNotAnIdentifierWithAToolException(string $name): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('letters, digits and underscores');
        $this->writer->create(['name' => $name, 'title' => 'A'], McpTestDoubles::user(['core.create']));
    }

    /** @return iterable<string, array{list<array<string, mixed>>, string}> */
    public static function badFieldsProvider(): iterable
    {
        yield 'name starting with a digit' => [[['type' => 'text', 'name' => '1bad', 'label' => 'L']], 'Field names must start'];
        yield 'unknown type' => [[['type' => 'password', 'name' => 'up', 'label' => 'L']], 'Supported field types'];
        yield 'markup in the label' => [[['type' => 'text', 'name' => 'a', 'label' => '<b>L</b>']], 'plain text'];
        yield 'duplicate names' => [[
            ['type' => 'text', 'name' => 'a', 'label' => 'L'],
            ['type' => 'textarea', 'name' => 'A', 'label' => 'M'],
        ], 'unique'];
        yield 'a choice field without choices' => [[['type' => 'select', 'name' => 'c', 'label' => 'L']], 'at least one choice'];
        yield 'a submit control name' => [[['type' => 'text', 'name' => 'bfFakeName', 'label' => 'L']], 'reserved'];
        yield 'an unknown widget' => [[['type' => 'text', 'name' => 'phone', 'label' => 'Phone', 'widget' => 'robot']], 'Supported text-field widgets'];
        yield 'a widget on a textarea' => [[['type' => 'textarea', 'name' => 'phone', 'label' => 'Phone', 'widget' => 'phone']], 'Widgets can only'];
    }

    /** @param list<array<string, mixed>> $fields */
    #[DataProvider('badFieldsProvider')]
    public function testCreateRefusesInvalidFieldsBeforeTouchingTheDatabase(array $fields, string $message): void
    {
        $this->quickmode->expects(self::never())->method('save');

        try {
            $this->writer->create(['name' => 'a', 'title' => 'A', 'fields' => $fields], McpTestDoubles::user(['core.create']));
            self::fail('The invalid field was accepted.');
        } catch (ToolException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertSame([], $this->db->log, 'No transaction may start for an invalid request.');
    }

    public function testCreateSavesAnUnpublishedFormWithItsFieldsInOneTransaction(): void
    {
        $saved = [];
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree, int $published, bool $flag) use (&$saved): int {
                $saved = [$id, $tree, $published];

                return 42;
            }
        );

        $result = $this->writer->create([
            'name' => ' contact ',
            'title' => 'Contact us',
            'fields' => [
                ['type' => 'text', 'name' => 'email', 'label' => 'Email'],
                ['type' => 'textarea', 'name' => 'msg', 'label' => 'Message'],
                ['type' => 'text', 'name' => 'phone', 'label' => 'Phone', 'widget' => 'phone'],
            ],
        ], McpTestDoubles::user(['core.create']));

        self::assertSame(42, $result['id']);
        self::assertSame('contact', $result['name']);
        self::assertFalse($result['published']);
        self::assertSame(3, $result['field_count']);
        self::assertSame(0, $saved[0], 'A new form has no id yet.');
        self::assertSame(0, $saved[2], 'A form created through MCP is not published.');
        self::assertSame('contact', $saved[1]['properties']['name']);
        self::assertTrue($saved[1]['properties']['submitInclude'], 'A visitor must be able to send the form.');
        self::assertTrue($saved[1]['properties']['pagingInclude'], 'A page added later must be reachable.');
        $names = array_map(static fn (array $node): string => $node['properties']['bfName'], $saved[1]['children'][0]['children']);
        self::assertSame(['email', 'msg', 'phone'], $names);
        self::assertSame('phone', $saved[1]['children'][0]['children'][2]['properties']['widget']);
        self::assertSame('start', $this->db->log[0]);
        self::assertContains('commit', $this->db->log);
        self::assertNotContains('rollback', $this->db->log);
    }

    public function testCreateBuildsSeveralPagesWithTheirIntrosAndSections(): void
    {
        $saved = [];
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                return 43;
            }
        );

        $this->writer->create([
            'name' => 'multi',
            'title' => 'Multi',
            'pages' => 3,
            'page_intros' => [['page' => 2, 'intro' => 'Second page']],
            'fields' => [
                ['type' => 'text', 'name' => 'a', 'label' => 'A', 'section' => 'Identity'],
                ['type' => 'text', 'name' => 'b', 'label' => 'B', 'page' => 2, 'section' => 'Identity'],
                ['type' => 'text', 'name' => 'c', 'label' => 'C', 'page' => 2],
            ],
        ], McpTestDoubles::user(['core.create']));

        self::assertCount(3, $saved['children']);
        self::assertSame('bfQuickModePage2', $saved['children'][1]['attributes']['id']);
        self::assertSame('Second page', $saved['children'][1]['properties']['pageIntro']);
        self::assertSame([], $saved['children'][2]['children'], 'A page without field is created empty.');
        self::assertSame('section', $saved['children'][0]['children'][0]['properties']['type']);
        self::assertSame('section', $saved['children'][1]['children'][0]['properties']['type'], 'A section does not run over a page.');
        self::assertSame('c', $saved['children'][1]['children'][1]['properties']['bfName']);
    }

    public function testCreateAddsCalendarFileSeparatorAndSignatureFields(): void
    {
        $saved = [];
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                return 44;
            }
        );

        $this->writer->create([
            'name' => 'simple',
            'title' => 'Simple',
            'fields' => [
                ['type' => 'calendar', 'name' => 'day', 'label' => 'Day'],
                ['type' => 'file', 'name' => 'doc', 'label' => 'Document', 'allowed_extensions' => 'PDF, .docx'],
                ['type' => 'separator', 'name' => 'line', 'label' => 'Line'],
                ['type' => 'signature', 'name' => 'sign', 'label' => 'Signature', 'hint' => 'Sign here'],
            ],
        ], McpTestDoubles::user(['core.create']));

        $properties = array_column($saved['children'][0]['children'], 'properties');
        self::assertSame(['bfCalendar', 'bfFile', 'bfSeparator', 'bfSignature'], array_column($properties, 'bfType'));
        self::assertSame('pdf,docx', $properties[1]['allowedFileExtensions']);
        self::assertSame('Sign here', $properties[3]['hint']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badSimpleFields(): iterable
    {
        yield 'executable extension' => [['type' => 'file', 'name' => 'f', 'label' => 'F', 'allowed_extensions' => 'pdf,php'], 'is not allowed through MCP'];
        yield 'svg extension' => [['type' => 'file', 'name' => 'f', 'label' => 'F', 'allowed_extensions' => 'svg'], 'is not allowed through MCP'];
        yield 'extensions on a calendar' => [['type' => 'calendar', 'name' => 'c', 'label' => 'C', 'allowed_extensions' => 'pdf'], 'Only file fields support allowed extensions'];
        yield 'required calendar' => [['type' => 'calendar', 'name' => 'c', 'label' => 'C', 'required' => true], 'can use the required setting'];
        yield 'placeholder on a signature' => [['type' => 'signature', 'name' => 's', 'label' => 'S', 'placeholder' => 'x'], 'do not support a placeholder'];
    }

    /** @param array<string, mixed> $field */
    #[DataProvider('badSimpleFields')]
    public function testCreateRefusesBadCalendarFileSeparatorAndSignatureSettings(array $field, string $message): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal($message);
        $this->writer->create(['name' => 'simple', 'title' => 'Simple', 'fields' => [$field]], McpTestDoubles::user(['core.create']));
    }

    public function testCreateSetsAValidationTheMailbackAndTheDatetimeOptions(): void
    {
        $this->db->result = '3';
        $saved = [];
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                return 45;
            }
        );

        $this->writer->create([
            'name' => 'valid',
            'title' => 'Valid',
            'fields' => [
                ['type' => 'text', 'name' => 'mail', 'label' => 'Email', 'validation' => 'ff_validemail', 'validation_message' => 'Bad address', 'mailback' => true, 'required' => true],
                ['type' => 'text', 'name' => 'born', 'label' => 'Born', 'widget' => 'datetime', 'widget_mode' => 'date', 'widget_max' => 'now'],
                ['type' => 'text', 'name' => 'slot', 'label' => 'Slot', 'widget' => 'datetime', 'widget_min' => 'now', 'widget_step' => 15],
            ],
        ], McpTestDoubles::user(['core.create']));

        $properties = array_column($saved['children'][0]['children'], 'properties');
        self::assertSame('ff_validemail', $properties[0]['validationFunctionName']);
        self::assertSame(3, $properties[0]['validationId']);
        self::assertSame('Bad address', $properties[0]['validationMessage']);
        self::assertTrue($properties[0]['mailback']);
        self::assertTrue($properties[0]['required']);
        self::assertSame('date', $properties[1]['widgetMode']);
        self::assertSame('now', $properties[1]['widgetMax']);
        self::assertSame(15, $properties[2]['widgetStep']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badValidationFields(): iterable
    {
        yield 'unknown validation' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'validation' => 'ff_anything'], 'Supported validations are'];
        yield 'validation on a number' => [['type' => 'number', 'name' => 'a', 'label' => 'A', 'validation' => 'ff_integer'], 'only be set on a text field without widget'];
        yield 'validation with a widget' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'widget' => 'phone', 'validation' => 'ff_integer'], 'only be set on a text field without widget'];
        yield 'message without validation' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'validation_message' => 'x'], 'A validation message needs a validation'];
        yield 'mailback without email validation' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'validation' => 'ff_integer', 'mailback' => true], 'with the ff_validemail validation'];
        yield 'datetime options without the widget' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'widget_step' => 15], 'settings need the datetime widget'];
        yield 'bad datetime bound' => [['type' => 'text', 'name' => 'a', 'label' => 'A', 'widget' => 'datetime', 'widget_mode' => 'date', 'widget_min' => 'tomorrow'], 'widget_min setting must be'];
    }

    /** @param array<string, mixed> $field */
    #[DataProvider('badValidationFields')]
    public function testCreateRefusesBadValidationMailbackAndDatetimeSettings(array $field, string $message): void
    {
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal($message);
        $this->writer->create(['name' => 'valid', 'title' => 'Valid', 'fields' => [$field]], McpTestDoubles::user(['core.create']));
    }

    public function testCreateRollsBackAndRethrowsWhenTheSaveFails(): void
    {
        $this->quickmode->method('save')->willThrowException(new \RuntimeException('disk full'));

        try {
            $this->writer->create(['name' => 'a', 'title' => 'A'], McpTestDoubles::user(['core.create']));
            self::fail('The failure was swallowed.');
        } catch (\RuntimeException $e) {
            self::assertSame('disk full', $e->getMessage());
        }
        self::assertContains('rollback', $this->db->log);
        self::assertNotContains('commit', $this->db->log);
    }

    // --- update ---

    public function testUpdateIsRefusedWithoutTheEditRight(): void
    {
        $this->options->expects(self::never())->method('getForm');
        $this->options->expects(self::never())->method('saveForm');

        $this->expectRefusal('not allowed to edit');
        $this->writer->update(['id' => 7, 'title' => 'X'], McpTestDoubles::user(['core.manage', 'core.create']));
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>, list<string>, string}> */
    public static function updateRefusalsProvider(): iterable
    {
        yield 'a missing form' => [['title' => 'X'], ['published' => null], ['core.edit'], 'not found'];
        yield 'a trashed form' => [['title' => 'X'], ['published' => -2], ['core.edit'], 'not found'];
        yield 'an empty title' => [['title' => ' '], [], ['core.edit'], 'must not be empty'];
        yield 'an invalid recipient' => [['notification_recipient' => 'not-an-email'], [], ['core.edit'], 'one valid email'];
        yield 'notifications without a recipient' => [['email_notifications' => true], [], ['core.edit'], 'valid notification recipient'];
        yield 'publishing without the state right' => [['published' => true], [], ['core.edit'], 'not allowed to publish'];
        yield 'a percent width above 100' => [['widthmode' => 1, 'width' => 150], [], ['core.edit'], 'width must be between 1 and 100'];
        yield 'a pixel width below 100' => [['width' => 50], [], ['core.edit'], 'width must be between 100 and 2000'];
        yield 'no change at all' => [[], [], ['core.edit'], 'at least one'];
        yield 'a form checked out' => [['title' => 'X'], ['checked_out' => 5], ['core.edit'], 'checked out'];
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $form
     * @param list<string>         $rights
     */
    #[DataProvider('updateRefusalsProvider')]
    public function testUpdateRefusesWithoutSavingAnything(array $arguments, array $form, array $rights, string $message): void
    {
        $missing = array_key_exists('published', $form) && $form['published'] === null;
        $this->options->method('getForm')->willReturn($missing ? null : self::storedForm($form));
        $this->options->expects(self::never())->method('saveForm');
        $this->forms->expects(self::never())->method('checkout');

        $this->expectRefusal($message);
        $this->writer->update(['id' => 7] + $arguments, McpTestDoubles::user($rights));
    }

    public function testUpdateRefusesAFormLockedByAnotherUser(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(false);
        $this->options->expects(self::never())->method('saveForm');

        $this->expectRefusal('checked out by another user');
        $this->writer->update(['id' => 7, 'title' => 'X'], McpTestDoubles::user(['core.edit']));
    }

    public function testUpdateHandsOnlyTheAllowedColumnsToTheModelAndReleasesTheForm(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(true);
        $this->forms->expects(self::once())->method('checkin')->with(7);
        $this->quickmode->method('getTemplateCode')->willReturn('{"properties":{}}');
        $saved = null;
        $this->options->expects(self::once())->method('saveForm')->willReturnCallback(
            function (array $data) use (&$saved): int {
                $saved = $data;

                return 7;
            }
        );

        // The code columns are not part of the operation: they are not forwarded even when sent.
        $result = $this->writer->update([
            'id' => 7,
            'title' => ' New title ',
            'piece1code' => 'system("id");',
            'script2code' => 'evil();',
            'checked_out' => 99,
        ], McpTestDoubles::user(['core.edit']));

        self::assertSame(['id' => 7, 'title' => 'New title'], $saved);
        self::assertSame('New title', $result['title']);
        self::assertFalse($result['published']);
        self::assertSame(600, $result['settings']['width']);
    }

    public function testUpdateAppliesAnInstalledBootstrapTheme(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('getThemesBootstrap')->willReturn(['carte', 'Azure']);
        $this->quickmode->method('getTemplateCode')->willReturn('{"properties":{"title":"A"}}');
        $this->options->method('saveForm')->willReturn(7);

        $result = $this->writer->update(['id' => 7, 'theme' => 'carte'], McpTestDoubles::user(['core.edit']));

        $stored = '';
        foreach ($this->db->queries as $query) {
            foreach ($query->bound as $value) {
                if (is_string($value) && base64_decode($value, true) !== false && str_contains((string) base64_decode($value), 'themebootstrap')) {
                    $stored = (string) base64_decode($value);
                }
            }
        }
        $properties = json_decode($stored, true, 512, JSON_THROW_ON_ERROR)['properties'];
        self::assertSame('bootstrap', $properties['themebootstrapThemeEngine']);
        self::assertSame('carte', $properties['themebootstrap']);
        self::assertSame('carte', $properties['themebootstrapbefore']);
        self::assertSame('A', $properties['title']);
        self::assertSame('carte', $result['theme']);
    }

    public function testUpdateRefusesAThemeThatIsNotInstalled(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getThemesBootstrap')->willReturn(['carte']);
        $this->options->expects(self::never())->method('saveForm');

        $this->expectRefusal('Available themes: carte');
        $this->writer->update(['id' => 7, 'theme' => '../evil'], McpTestDoubles::user(['core.edit']));
    }

    public function testUpdatePublishesOnlyWithTheStateRight(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('getTemplateCode')->willReturn('{"properties":{}}');
        $saved = [];
        $this->options->method('saveForm')->willReturnCallback(
            function (array $data) use (&$saved): int {
                $saved = $data;

                return 7;
            }
        );

        $result = $this->writer->update(['id' => 7, 'published' => true], McpTestDoubles::user(['core.edit', 'core.edit.state']));

        self::assertSame(1, $saved['published']);
        self::assertTrue($result['published']);
    }

    public function testUpdateReleasesTheFormWhenTheSaveFails(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->forms->method('checkout')->willReturn(true);
        $this->forms->expects(self::once())->method('checkin')->with(7);
        $this->options->method('saveForm')->willThrowException(new \RuntimeException('failed'));

        $this->expectException(\RuntimeException::class);
        $this->writer->update(['id' => 7, 'title' => 'X'], McpTestDoubles::user(['core.edit']));
    }

    // --- manageFields ---

    public function testManageFieldsIsRefusedWithoutTheEditRight(): void
    {
        $this->options->expects(self::never())->method('getForm');

        $this->expectRefusal('not allowed to edit');
        $this->writer->manageFields(['id' => 7, 'add_pages' => 1], McpTestDoubles::user(['core.manage']));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function pageArgumentProvider(): iterable
    {
        yield 'too many pages' => [['add_pages' => 11], 'At most 10'];
        yield 'adding and removing pages together' => [['add_pages' => 1, 'remove_pages' => [1]], 'separate calls'];
        yield 'removals that are not a list' => [['remove_pages' => ['a' => 1]], 'list of at most 10'];
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('pageArgumentProvider')]
    public function testManageFieldsRefusesBadPageArgumentsBeforeReadingTheForm(array $arguments, string $message): void
    {
        $this->options->expects(self::never())->method('getForm');

        $this->expectRefusal($message);
        $this->writer->manageFields(['id' => 7] + $arguments, McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsRefusesAMissingOrTrashedForm(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['published' => -2]));

        $this->expectRefusal('not found or cannot be edited');
        $this->writer->manageFields(['id' => 7, 'add_pages' => 1], McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsOnlyEditsQuickModeFormsItCanPreserve(): void
    {
        // A form whose layout is not in QuickMode format, whatever its package.
        $this->options->method('getForm')->willReturn(self::storedForm(['template_code_processed' => '<div>legacy</div>']));
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('Only QuickMode forms');
        $this->writer->manageFields(['id' => 7, 'add_pages' => 1], McpTestDoubles::user(['core.edit']));
    }

    #[DataProvider('packages')]
    public function testManageFieldsEditsAQuickModeFormOfAnyPackage(string $package): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['package' => $package]));
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());

        // The form passes the QuickMode check: the refusal is the one that follows it.
        $this->expectRefusal('at least one field or page change');
        $this->writer->manageFields(['id' => 7], McpTestDoubles::user(['core.edit']));
    }

    /** @return array<string, array{string}> */
    public static function packages(): array
    {
        return ['sample' => ['Sample'], 'legacy' => ['Legacy'], 'none' => ['']];
    }

    public function testManageFieldsRefusesWhenThereIsNothingToDo(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());

        $this->expectRefusal('at least one field or page change');
        $this->writer->manageFields(['id' => 7], McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsRefusesANameAlreadyUsedOnTheForm(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('already exists');
        $this->writer->manageFields(
            ['id' => 7, 'add' => [['type' => 'text', 'name' => 'EMAIL', 'label' => 'Again']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    public function testManageFieldsRefusesToUpdateAFieldThatDoesNotExist(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());

        $this->expectRefusal('existing field');
        $this->writer->manageFields(['id' => 7, 'update' => [['name' => 'ghost', 'label' => 'X']]], McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsDoesNotEditAFormCheckedOutByAnotherUser(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['checked_out' => 3]));
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->forms->expects(self::never())->method('checkout');
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('checked out');
        $this->writer->manageFields(['id' => 7, 'add_pages' => 1], McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsRefusesAChangeThatCameInAfterTheFormWasRead(): void
    {
        $this->options->method('getForm')->willReturnOnConsecutiveCalls(
            self::storedForm(),
            self::storedForm(),
            self::storedForm(['version' => 2]),
        );
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->forms->method('checkout')->willReturn(true);
        $this->forms->expects(self::once())->method('checkin')->with(7);
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('changed while this request was being prepared');
        $this->writer->manageFields(['id' => 7, 'add_pages' => 1], McpTestDoubles::user(['core.edit']));
    }

    public function testManageFieldsRefusesToRemoveAFieldOnceTheFormHasSubmissions(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->db->result = '3';
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('submissions');
        $this->writer->manageFields(['id' => 7, 'remove' => ['email']], McpTestDoubles::user(['core.edit']));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function visibilityFieldChanges(): iterable
    {
        yield 'remove source' => [['remove' => ['email']]];
        yield 'remove target' => [['remove' => ['message']]];
        yield 'rename source' => [['update' => [['name' => 'email', 'new_name' => 'contact']]]];
        yield 'rename target' => [['update' => [['name' => 'message', 'new_name' => 'details']]]];
    }

    /** @param array<string, mixed> $change */
    #[DataProvider('visibilityFieldChanges')]
    public function testReferencedFieldsCannotChangeWithoutUpdatingVisibilityRules(array $change): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithVisibility());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('Update visibility rules');
        $this->writer->manageFields(['id' => 7] + $change, McpTestDoubles::user(['core.edit']));
    }

    public function testRemovingAReferencedFieldCanReplaceItsRulesInTheSameRequest(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithVisibility());
        $this->forms->expects(self::once())->method('checkout')->willReturn(false);
        $this->quickmode->expects(self::never())->method('save');

        // The request reaches checkout: the replacement was accepted before any write.
        $this->expectRefusal('checked out');
        $this->writer->manageFields(
            ['id' => 7, 'remove' => ['email'], 'visibility_rules' => []],
            McpTestDoubles::user(['core.edit'])
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function protectedWidgetChanges(): iterable
    {
        foreach (['consent', 'robot', 'rating'] as $widget) {
            yield 'remove ' . $widget => [$widget, ''];
            yield 'replace ' . $widget => [$widget, 'email'];
        }
    }

    #[DataProvider('protectedWidgetChanges')]
    public function testAWidgetMcpCannotConfigureStaysOnItsField(string $widget, string $replacement): void
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties']['widget'] = $widget;
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(json_encode($tree, JSON_THROW_ON_ERROR));
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('cannot be changed or removed through MCP');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'widget' => $replacement]]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    public function testACaseOnlyRenameFollowsIntoTheVisibilityRules(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithVisibility());
        $this->forms->method('checkout')->willReturn(true);
        // Stops once the tree to save is known: nothing after it is looked at here.
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [['name' => 'email', 'new_name' => 'Email']]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        self::assertSame('turn on element message if Email is yes', $saved['properties']['toggleFields']);
    }

    public function testManageFieldsKeepsHiddenFieldsAndButtonsAndEditsTheOthers(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithHiddenAndButton());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [['name' => 'email', 'label' => 'Courriel']]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        $types = array_column(array_column($saved['children'][0]['children'], 'properties'), 'bfType');
        self::assertContains('bfHidden', $types);
        self::assertContains('bfSubmitButton', $types);
        self::assertContains('bfCalendar', $types);
        self::assertContains('bfFile', $types);
        self::assertContains('bfSeparator', $types);
    }

    public function testManageFieldsCombinesRequiredWithEmailValidationAndMailback(): void
    {
        $this->db->result = '3';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::quickmodeTemplate());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree): int {
                $properties = $tree['children'][0]['children'][0]['properties'];
                self::assertSame('ff_validemail', $properties['validationFunctionName']);
                self::assertSame(3, $properties['validationId']);
                self::assertSame(1, $properties['validationCondition']);
                self::assertSame('', $properties['validationCode']);
                self::assertSame('Bad address', $properties['validationMessage']);
                self::assertTrue($properties['required']);
                self::assertTrue($properties['mailback']);

                throw new \RuntimeException('Tree captured.');
            }
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tree captured.');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [[
                'name' => 'email', 'required' => true, 'validation' => 'ff_validemail',
                'validation_message' => 'Bad address', 'mailback' => true,
            ]]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    #[DataProvider('retainedDatetimeBounds')]
    public function testManageFieldsRefusesAModeChangeWithAnIncompatibleRetainedBound(string $property, string $input): void
    {
        $tree = json_decode(self::templateWithDateModeWidget(), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties'][$property] = '2026-01-01';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(json_encode($tree, JSON_THROW_ON_ERROR));
        $this->quickmode->expects(self::never())->method('save');
        $this->forms->expects(self::never())->method('checkout');

        $this->expectRefusal($input . ' setting must be');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'widget_mode' => 'datetime']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    /** @return iterable<string, array{string, string}> */
    public static function retainedDatetimeBounds(): iterable
    {
        yield 'minimum' => ['widgetMin', 'widget_min'];
        yield 'maximum' => ['widgetMax', 'widget_max'];
    }

    #[DataProvider('replacementDatetimeBounds')]
    public function testManageFieldsCanReplaceOrClearBoundsDuringAModeChange(string $minimum): void
    {
        $tree = json_decode(self::templateWithDateModeWidget(), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties']['widgetMin'] = '2026-01-01';
        $tree['children'][0]['children'][0]['properties']['widgetMax'] = 'now';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(json_encode($tree, JSON_THROW_ON_ERROR));
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->expects(self::once())->method('save')->willReturnCallback(
            function (int $id, array $tree) use ($minimum): int {
                $properties = $tree['children'][0]['children'][0]['properties'];
                self::assertSame('datetime', $properties['widgetMode']);
                self::assertSame($minimum, $properties['widgetMin']);
                self::assertSame('now', $properties['widgetMax']);

                throw new \RuntimeException('Tree captured.');
            }
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tree captured.');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'widget_mode' => 'datetime', 'widget_min' => $minimum]]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    /** @return iterable<string, array{string}> */
    public static function replacementDatetimeBounds(): iterable
    {
        yield 'replacement' => ['2026-01-01T09:00'];
        yield 'clear' => [''];
    }

    private static function templateWithDateModeWidget(): string
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties']['widget'] = 'datetime';
        $tree['children'][0]['children'][0]['properties']['widgetMode'] = 'date';

        return json_encode($tree, JSON_THROW_ON_ERROR);
    }

    public function testManageFieldsChecksNewBoundsAgainstTheModeTheFieldAlreadyHas(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithDateModeWidget());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [['name' => 'email', 'widget_max' => '2026-12-31']]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        $properties = $saved['children'][0]['children'][0]['properties'];
        self::assertSame('2026-12-31', $properties['widgetMax']);
        self::assertSame('date', $properties['widgetMode']);
    }

    public function testManageFieldsRefusesABoundOfAnotherModeThanTheFieldHas(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithDateModeWidget());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('widget_max setting must be');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'widget_max' => '2026-12-31T09:00']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    private static function templateWithEmailValidation(bool $required): string
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        $properties = &$tree['children'][0]['children'][0]['properties'];
        $properties['validationId'] = 3;
        $properties['validationFunctionName'] = 'ff_validemail';
        $properties['validationCondition'] = 1;
        $properties['validationMessage'] = 'Bad address';
        $properties['required'] = $required;

        return json_encode($tree, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $change @return array<string, mixed> The properties saved for the email field. */
    private function savedEmailProperties(string $template, array $change): array
    {
        $saved = [];
        $this->db->result = '3';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn($template);
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(['id' => 7, 'update' => [['name' => 'email'] + $change]], McpTestDoubles::user(['core.edit']));
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        return $saved['children'][0]['children'][0]['properties'];
    }

    /** @return iterable<string, array{bool}> */
    public static function requiredFlagsBeforeLibraryValidation(): iterable
    {
        yield 'required flag' => [true];
        yield 'legacy check without flag' => [false];
    }

    #[DataProvider('requiredFlagsBeforeLibraryValidation')]
    public function testManageFieldsReplacesTheStandardRequiredCheckWithEmailValidation(bool $required): void
    {
        $tree = json_decode(self::templateWithEmailValidation($required), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties']['validationFunctionName'] = 'ff_valuenotempty';
        $properties = $this->savedEmailProperties(json_encode($tree, JSON_THROW_ON_ERROR), [
            'validation' => 'ff_validemail', 'validation_message' => 'Invalid address', 'mailback' => true,
        ]);

        self::assertTrue($properties['required']);
        self::assertSame('ff_validemail', $properties['validationFunctionName']);
        self::assertSame('Invalid address', $properties['validationMessage']);
        self::assertSame(1, $properties['validationCondition']);
        self::assertTrue($properties['mailback']);
    }

    public function testManageFieldsDoesNotReplaceACustomRequiredValidation(): void
    {
        $tree = json_decode(self::templateWithEmailValidation(true), true, 512, JSON_THROW_ON_ERROR);
        $tree['children'][0]['children'][0]['properties']['validationFunctionName'] = 'ff_valuenotempty';
        $tree['children'][0]['children'][0]['properties']['validationCode'] = 'custom validation code';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(json_encode($tree, JSON_THROW_ON_ERROR));
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('another validation');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'validation' => 'ff_validemail']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    public function testManageFieldsMakesAFieldWithALibraryValidationRequiredAndKeepsTheValidation(): void
    {
        $properties = $this->savedEmailProperties(self::templateWithEmailValidation(false), ['required' => true]);

        self::assertTrue($properties['required']);
        self::assertSame('ff_validemail', $properties['validationFunctionName']);
        self::assertSame('Bad address', $properties['validationMessage']);
    }

    public function testManageFieldsRemovingTheValidationOfARequiredFieldRestoresTheRequiredCheck(): void
    {
        $properties = $this->savedEmailProperties(self::templateWithEmailValidation(true), ['validation' => '']);

        self::assertSame(\Vcmb\Component\BreezingformsNG\Site\Service\Submission\RequiredAnswerValidator::requiredCheck('bfTextfield'), $properties['validationFunctionName']);
        self::assertSame(1, $properties['validationCondition']);
    }

    public function testManageFieldsRefusesARequiredMessageOnAFieldWithALibraryValidation(): void
    {
        $this->db->result = '3';
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithEmailValidation(true));
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('validation_message');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'email', 'required_message' => 'Needed']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    private static function templateWithSignature(): string
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        $node = $tree['children'][0]['children'][0];
        $node['attributes']['id'] = 'bfQuickModeElement2_signature';
        // A signature has no value property.
        unset($node['properties']['value']);
        $node['properties'] = [
            'bfType' => 'bfSignature', 'bfName' => 'signature', 'label' => 'Sign', 'hint' => 'Old hint',
            'dbId' => 12, 'orderNumber' => 2, 'penColor' => '#000000',
        ] + $node['properties'];
        $tree['children'][0]['children'][] = $node;

        return json_encode($tree, JSON_THROW_ON_ERROR);
    }

    public function testManageFieldsEditsAFormWithASignatureAndOnlyChangesItsLabelAndHint(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithSignature());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [
                    ['name' => 'email', 'label' => 'Courriel'],
                    ['name' => 'signature', 'label' => 'Signature', 'hint' => 'Sign with your finger'],
                ]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        $original = json_decode(self::templateWithSignature(), true, 512, JSON_THROW_ON_ERROR)['children'][0]['children'][1]['properties'];
        $nodes = array_column(array_column($saved['children'][0]['children'], 'properties'), null, 'bfName');
        $properties = $nodes;
        self::assertSame('Courriel', $properties['email']['label']);
        self::assertSame('Signature', $properties['signature']['label']);
        self::assertSame('Sign with your finger', $properties['signature']['hint']);
        self::assertSame(
            array_diff_key($original, ['label' => 1, 'hint' => 1]),
            array_diff_key($properties['signature'], ['label' => 1, 'hint' => 1])
        );
    }

    public function testManageFieldsRefusesToChangeTheValueOfAHiddenField(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithHiddenAndButton());
        $this->quickmode->expects(self::never())->method('save');

        $this->expectRefusal('Only the label');
        $this->writer->manageFields(
            ['id' => 7, 'update' => [['name' => 'secret', 'default_value' => 'X']]],
            McpTestDoubles::user(['core.edit'])
        );
    }

    public function testManageFieldsChangesTheLabelOfAButtonAndItsDisplayedText(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithHiddenAndButton());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [['name' => 'send', 'label' => 'Envoyer']]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        $button = array_values(array_filter(
            $saved['children'][0]['children'],
            static fn (array $node): bool => ($node['properties']['bfName'] ?? '') === 'send'
        ))[0]['properties'];
        self::assertSame('Envoyer', $button['label']);
        self::assertSame('Envoyer', $button['value']);
    }

    public function testManageFieldsChangesTheHintAndExtensionsOfAnUpload(): void
    {
        $saved = [];
        $this->options->method('getForm')->willReturn(self::storedForm());
        $this->quickmode->method('getTemplateCode')->willReturn(self::templateWithHiddenAndButton());
        $this->forms->method('checkout')->willReturn(true);
        $this->quickmode->method('save')->willReturnCallback(
            function (int $id, array $tree) use (&$saved): int {
                $saved = $tree;

                throw new \RuntimeException('Tree captured.');
            }
        );

        try {
            $this->writer->manageFields(
                ['id' => 7, 'update' => [['name' => 'upload', 'hint' => 'PDF only', 'allowed_extensions' => 'pdf']]],
                McpTestDoubles::user(['core.edit'])
            );
            self::fail('The form was not saved.');
        } catch (\RuntimeException $e) {
            self::assertSame('Tree captured.', $e->getMessage());
        }

        $upload = array_values(array_filter(
            $saved['children'][0]['children'],
            static fn (array $node): bool => ($node['properties']['bfName'] ?? '') === 'upload'
        ))[0]['properties'];
        self::assertSame('PDF only', $upload['hint']);
        self::assertSame('pdf', $upload['allowedFileExtensions']);
    }

    private static function templateWithHiddenAndButton(): string
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        foreach (['bfHidden' => ['secret', 12], 'bfSubmitButton' => ['send', 13], 'bfCalendar' => ['day', 14], 'bfFile' => ['upload', 15], 'bfSeparator' => ['line', 16]] as $type => [$name, $dbId]) {
            $node = $tree['children'][0]['children'][0];
            $node['attributes']['id'] = 'bfQuickModeElement' . $dbId . '_' . $name;
            $node['properties']['bfType'] = $type;
            $node['properties']['bfName'] = $name;
            $node['properties']['dbId'] = $dbId;
            $node['properties']['orderNumber'] = $dbId;
            if ($type === 'bfFile' || $type === 'bfSeparator') {
                // An upload field or a separator has no value property.
                unset($node['properties']['value']);
            }
            $tree['children'][0]['children'][] = $node;
        }

        return json_encode($tree, JSON_THROW_ON_ERROR);
    }

    private static function templateWithVisibility(): string
    {
        $tree = json_decode(self::quickmodeTemplate(), true, 512, JSON_THROW_ON_ERROR);
        $message = $tree['children'][0]['children'][0];
        $message['attributes']['id'] = 'bfQuickModeElement2_message';
        $message['properties']['bfName'] = 'message';
        $message['properties']['dbId'] = 12;
        $message['properties']['orderNumber'] = 2;
        $tree['children'][0]['children'][] = $message;
        $tree['properties']['toggleFields'] = 'turn on element message if email is yes';

        return json_encode($tree, JSON_THROW_ON_ERROR);
    }

    // --- trash and restore ---

    /** @return iterable<string, array{list<string>}> */
    public static function insufficientTrashRights(): iterable
    {
        yield 'neither right' => [['core.manage']];
        yield 'delete only' => [['core.manage', 'core.delete']];
        yield 'state only' => [['core.manage', 'core.edit.state']];
    }

    /** @param list<string> $rights */
    #[DataProvider('insufficientTrashRights')]
    public function testTrashNeedsTheDeleteAndTheStateRights(array $rights): void
    {
        $this->forms->expects(self::never())->method('publish');

        $this->expectRefusal('not allowed to move forms to the trash');
        $this->writer->trashForm(['id' => 7], McpTestDoubles::user($rights));
    }

    public function testTrashMovesTheFormToTheTrashAndOnlyThere(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm());
        $published = [];
        $this->forms->expects(self::once())->method('publish')->willReturnCallback(
            function (&$pks, $value) use (&$published): bool {
                $published = [$pks, $value];

                return true;
            }
        );

        $result = $this->writer->trashForm(['id' => 7], McpTestDoubles::user(['core.delete', 'core.edit.state']));

        self::assertSame([[7], -2], $published);
        self::assertSame(['id' => 7, 'state' => 'trashed'], $result);
    }

    public function testTrashRefusesAMissingOrAlreadyTrashedForm(): void
    {
        $this->options->method('getForm')->willReturnOnConsecutiveCalls(null, self::storedForm(['published' => -2]));
        $this->forms->expects(self::never())->method('publish');
        $user = McpTestDoubles::user(['core.delete', 'core.edit.state']);

        foreach ([0, 1] as $attempt) {
            try {
                $this->writer->trashForm(['id' => 7], $user);
                self::fail('Attempt ' . $attempt . ' was accepted.');
            } catch (ToolException $e) {
                self::assertStringContainsString('not found or already in the trash', $e->getMessage());
            }
        }
    }

    public function testTrashRefusesACheckedOutFormAndReportsAModelFailure(): void
    {
        $this->options->method('getForm')->willReturnOnConsecutiveCalls(self::storedForm(['checked_out' => 4]), self::storedForm());
        $this->forms->expects(self::once())->method('publish')->willReturn(false);
        $user = McpTestDoubles::user(['core.delete', 'core.edit.state']);

        try {
            $this->writer->trashForm(['id' => 7], $user);
            self::fail('The checked out form was trashed.');
        } catch (ToolException $e) {
            self::assertStringContainsString('checked out', $e->getMessage());
        }

        $this->expectRefusal('could not be moved to the trash');
        $this->writer->trashForm(['id' => 7], $user);
    }

    public function testRestoreNeedsTheStateRight(): void
    {
        $this->forms->expects(self::never())->method('publish');

        $this->expectRefusal('not allowed to restore');
        $this->writer->restoreForm(['id' => 7], McpTestDoubles::user(['core.manage', 'core.edit', 'core.delete']));
    }

    public function testRestoreRefusesAFormThatIsNotInTheTrash(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['published' => 1]));
        $this->forms->expects(self::never())->method('publish');

        $this->expectRefusal('No trashed form');
        $this->writer->restoreForm(['id' => 7], McpTestDoubles::user(['core.edit.state']));
    }

    public function testRestoreBringsTheFormBackUnpublished(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['published' => -2]));
        $published = [];
        $this->forms->expects(self::once())->method('publish')->willReturnCallback(
            function (&$pks, $value) use (&$published): bool {
                $published = [$pks, $value];

                return true;
            }
        );

        $result = $this->writer->restoreForm(['id' => 7], McpTestDoubles::user(['core.edit.state']));

        self::assertSame([[7], 0], $published, 'A restored form must not be published again.');
        self::assertSame(['id' => 7, 'state' => 'unpublished'], $result);
    }

    public function testRestoreRefusesACheckedOutForm(): void
    {
        $this->options->method('getForm')->willReturn(self::storedForm(['published' => -2, 'checked_out' => 2]));
        $this->forms->expects(self::never())->method('publish');

        $this->expectRefusal('checked out');
        $this->writer->restoreForm(['id' => 7], McpTestDoubles::user(['core.edit.state']));
    }
}
