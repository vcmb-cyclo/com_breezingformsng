<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\ReferenceTablePlan;

final class ReferenceTablePlanTest extends TestCase
{
    public function testAFreeNameTakesThePrefixOfTheSite(): void
    {
        self::assertSame('abc_my_contacts', ReferenceTablePlan::tableName(' my_contacts ', 'abc_', [], []));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedNames(): iterable
    {
        yield 'empty' => ['', 'INVALID'];
        yield 'capital' => ['Contacts', 'INVALID'];
        yield 'digit first' => ['1contacts', 'INVALID'];
        yield 'injection' => ['a`; drop table x', 'INVALID'];
        yield 'new line' => ["a\nb", 'INVALID'];
        yield 'too long' => [str_repeat('a', 41), 'INVALID'];
        yield 'existing' => ['taken', 'EXISTS'];
        yield 'Joomla' => ['users', 'RESERVED'];
        yield 'BreezingForms NG' => ['facileforms_mine', 'RESERVED'];
        yield 'installed component' => ['jce_mine', 'RESERVED'];
    }

    #[DataProvider('refusedNames')]
    public function testANameThatIsNotFreeIsRefused(string $name, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_' . $reason);

        ReferenceTablePlan::tableName($name, 'abc_', ['ABC_Taken'], ['com_jce']);
    }

    public function testOneColumnIsMadeForEachInputField(): void
    {
        $element = static fn (int $id, string $name, string $type): \stdClass
            => (object) ['id' => $id, 'name' => $name, 'type' => $type];

        $columns = ReferenceTablePlan::columns([
            $element(1, 'bfFakeName', 'Text'),
            $element(2, 'LastName', 'Text'),
            $element(3, 'Last Name', 'Text'),
            $element(4, 'id', 'Hidden Input'),
            $element(5, '2nd', 'Select List'),
            $element(6, 'Options', 'Checkbox Group'),
            $element(7, 'Options', 'Checkbox Group'),
            $element(8, 'Send', 'Regular Button'),
            $element(9, 'Code', 'Captcha'),
            $element(10, 'Photo', 'File Upload'),
        ]);

        self::assertSame(
            ['lastname', 'last_name', 'id_2', 'field_2nd', 'options', 'photo'],
            array_column($columns, 'column')
        );
        self::assertSame([2, 3, 4, 5, 6, 10], array_column($columns, 'element'));
        self::assertSame('MEDIUMTEXT', $columns[5]['type']);
    }

    public function testTheStatementNeverAcceptsAnExistingTable(): void
    {
        $sql = ReferenceTablePlan::createStatement(
            'abc_new',
            [['element' => 2, 'column' => 'lastname', 'type' => 'TEXT']],
            static fn (string $identifier): string => '`' . $identifier . '`'
        );

        self::assertStringStartsWith('CREATE TABLE `abc_new` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT', $sql);
        self::assertStringContainsString('`lastname` TEXT NULL', $sql);
        self::assertStringNotContainsString('IF NOT EXISTS', $sql);
        self::assertStringNotContainsString('DROP', $sql);
    }

    public function testTheTextsAreTranslated(): void
    {
        $base = __DIR__ . '/../../../administrator/components/com_breezingformsng/language/';

        foreach (['de-DE', 'en-GB', 'es-ES', 'fr-FR', 'hu-HU', 'it-IT', 'nl-NL', 'tr-TR'] as $tag) {
            $strings = parse_ini_file($base . $tag . '/com_breezingformsng.ini');
            self::assertIsArray($strings, $tag);

            $keys = ['OPTION', 'NAME', 'HINT', 'INVALID', 'EXISTS', 'RESERVED', 'NO_FIELD', 'CREATED'];

            foreach ($keys as $key) {
                self::assertNotEmpty($strings['COM_BREEZINGFORMSNG_INTEGRATOR_NEW_TABLE_' . $key] ?? '', $tag . $key);
            }
        }
    }
}
