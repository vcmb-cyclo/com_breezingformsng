<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class QuickmodeUserValueOptionsTest extends TestCase
{
    public function testCustomFieldOptionsUseTheTitleAsTheirVisibleLabel(): void
    {
        $method = $this->userValueOptionsMethod();

        self::assertStringContainsString("'key' => 'user.id', 'labelKey' => 'COM_BREEZINGFORMSNG_QM_USER_VALUE_ID'", $method);
        self::assertStringContainsString("'key' => 'user.email', 'labelKey' => 'COM_BREEZINGFORMSNG_QM_USER_VALUE_EMAIL'", $method);
        self::assertStringContainsString("'key' => 'user.username'", $method);
        self::assertStringContainsString("'key' => 'profile.dob'", $method);
        self::assertStringContainsString("'key' => 'field.' . \$name,", $method);
        self::assertStringContainsString("'label' => (string) (\$field->title ?: \$name)", $method);
        self::assertStringContainsString("'subGroup' => (string) (\$field->group_title ?? '')", $method);
        self::assertStringNotContainsString('Text::_(', $method);
        self::assertStringNotContainsString('Text::sprintf(', $method);
    }

    public function testOnlyThePublishedUserValuePiecesAreOfferedAsFunctions(): void
    {
        $method = $this->userValueOptionsMethod();

        self::assertStringContainsString("->where(\$this->db->quoteName('type') . ' = :type')", $method);
        self::assertStringContainsString("->where(\$this->db->quoteName('published') . ' = 1')", $method);
        self::assertStringContainsString('$pieceType = UserValueExpression::PIECE_TYPE;', $method);
        self::assertStringContainsString("'groupKey' => 'COM_BREEZINGFORMSNG_QM_USER_VALUE_GROUP_FUNCTIONS'", $method);
        self::assertStringContainsString('UserValueExpression::pieceName($key) !== null', $method);
        // The functions come before the custom fields, which stay last.
        self::assertLessThan(strpos($method, "'key' => 'field.' . \$name,"), strpos($method, 'GROUP_FUNCTIONS'));
    }

    public function testThePieceTypeIsOfferedAndTheStandardNameFunctionsUseIt(): void
    {
        $root = __DIR__ . '/../../administrator/components/com_breezingformsng/';
        self::assertStringContainsString(
            '<option value="User Value">COM_BREEZINGFORMSNG_PIECES_USERVALUE</option>',
            (string) file_get_contents($root . 'forms/piece.xml')
        );

        $library = simplexml_load_file($root . 'packages/stdlib.english.xml');
        self::assertNotFalse($library);
        $types = [];
        foreach ($library->piece as $piece) {
            $types[(string) $piece->name] = (string) $piece->type;
        }
        self::assertSame('User Value', $types['gn_get_vcmb_nom'] ?? null);
        self::assertSame('User Value', $types['gn_get_vcmb_prenom'] ?? null);

        foreach (['en-GB', 'fr-FR', 'de-DE', 'it-IT', 'es-ES', 'hu-HU', 'nl-NL', 'tr-TR'] as $language) {
            $strings = parse_ini_file($root . 'language/' . $language . '/com_breezingformsng.ini');
            self::assertIsArray($strings);
            self::assertNotSame('', $strings['COM_BREEZINGFORMSNG_PIECES_USERVALUE'] ?? '', $language);
            self::assertNotSame('', $strings['COM_BREEZINGFORMSNG_QM_USER_VALUE_GROUP_FUNCTIONS'] ?? '', $language);
        }
    }

    private function userValueOptionsMethod(): string
    {
        $source = file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/Model/QuickmodeModel.php'
        );
        self::assertIsString($source);

        $start = strpos($source, 'public function getUserValueOptions(): array');
        $end = strpos($source, 'private function guardCode', $start);
        self::assertNotFalse($start);
        self::assertNotFalse($end);

        return substr($source, $start, $end - $start);
    }
}
