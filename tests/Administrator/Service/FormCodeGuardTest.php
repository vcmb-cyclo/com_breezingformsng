<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\FormCodeGuard;

if (!defined('_JEXEC')) {
    define('_JEXEC', 1);
}

final class FormCodeGuardTest extends TestCase
{
    public function testExecutableDefaultsAndTranslationsCannotBeIntroducedOrChanged(): void
    {
        $guard = new FormCodeGuard();
        foreach (
            ['value', 'list', 'group', 'choiceDefaultValue', 'value_translationfr-FR', 'list_translationde-DE', 'group_translationtr-TR',
            'uploadDirectory', 'allowedFileExtensions', 'image'] as $key
        ) {
            foreach (['<?php return "marker"; ?>', '<?= "marker" ?>', '<?PHP return "marker"; ?>'] as $php) {
                $node = ['properties' => ['type' => 'element', 'dbId' => 7, $key => $php]];
                $result = $guard->applyToTree($node, [], null, [], false);
                self::assertSame('', $result['tree']['properties'][$key], $key);
                self::assertContains($key, $result['ignored']);
                self::assertSame($node, $guard->applyToTree($node, [], null, [], true)['tree']);
            }
        }
    }

    public function testStoredPhpDefaultsSurvivePlainEditsAndOmittedTranslations(): void
    {
        $php = '<?php return "authorised"; ?>';
        $stored = [7 => ['type' => 'Text', 'data1' => $php, 'options' => ['value_translationfr-FR' => $php, 'choiceDefaultValue' => $php]]];
        $node = ['properties' => ['type' => 'element', 'dbId' => 7, 'value' => 'changed', 'choiceDefaultValue' => 'changed']];
        $result = (new FormCodeGuard())->applyToTree($node, $stored, null, [], false);
        foreach (['value', 'value_translationfr-FR', 'choiceDefaultValue'] as $key) {
            self::assertSame($php, $result['tree']['properties'][$key]);
        }
        $plain = ['properties' => ['type' => 'element', 'dbId' => 8, 'value' => 'ordinary edit']];
        self::assertSame('ordinary edit', (new FormCodeGuard())->applyToTree($plain, [], null, [], false)['tree']['properties']['value']);
    }

    public function testInsertAndTypeChangesCannotAuthorisePhpWrittenThroughInertColumns(): void
    {
        $guard = new FormCodeGuard();
        $php = '<?php return "transition-marker"; ?>';
        foreach (['File Upload', 'PayPal', 'Stripe'] as $type) {
            $insert = $guard->applyToElement(['type' => $type, 'data1' => $php, 'data2' => $php, 'data3' => $php], null, false)['data'];
            foreach (['data1', 'data2', 'data3'] as $column) {
                self::assertSame('', $insert[$column]);
            }
            // Also handle inert values left by RC12: their mere presence is not authorisation.
            $stored = ['type' => $type, 'data1' => $php, 'data2' => $php];
            $changed = $guard->applyToElement(['type' => 'Text', 'data1' => $php], $stored, false)['data'];
            self::assertSame('', $changed['data1']);
            $node = ['properties' => ['type' => 'element', 'dbId' => 9, 'bfType' => 'bfTextfield', 'value' => $php]];
            self::assertSame('', $guard->applyToTree($node, [9 => $stored], null, [], false)['tree']['properties']['value']);
        }
        $authorised = ['type' => 'Text', 'data1' => $php];
        self::assertSame($php, $guard->applyToElement($authorised, $authorised, false)['data']['data1']);
        self::assertSame('', $guard->applyToElement(['type' => 'File Upload', 'data1' => $php], $authorised, false)['data']['data1']);
        self::assertSame($authorised, $guard->applyToElement($authorised, null, true)['data']);
    }

    public function testArraysAndObjectsAreRejectedBeforeAnyCastRegardlessOfCodePermission(): void
    {
        $guard = new FormCodeGuard();
        foreach (
            ['value', 'list', 'group', 'uploadDirectory', 'allowedFileExtensions', 'image', 'mailbackfile',
            'choiceDefaultValue', 'value_translationfr-FR', 'initCode', 'filepath', 'placeholder', 'hint',
            'placeholder_translationfr-FR', 'hint_translationde-DE'] as $key
        ) {
            foreach ([['unexpected'], (object) ['unexpected' => 'value']] as $invalid) {
                foreach ([false, true] as $permission) {
                    try {
                        $guard->applyToTree(['properties' => ['type' => 'element', $key => $invalid]], [], null, [], $permission);
                        self::fail('A structured text value was accepted: ' . $key);
                    } catch (\UnexpectedValueException $e) {
                        self::assertSame('An element text value must be scalar.', $e->getMessage());
                    }
                }
            }
        }
        $this->expectException(\UnexpectedValueException::class);
        $guard->applyToElement(['data1' => ['unexpected']], null, true);
    }

    public function testPlaceholderAndHintStringsRemainEditable(): void
    {
        $values = ['placeholder' => 'Your name', 'hint' => 'A helpful explanation',
            'placeholder_translationfr-FR' => 'Votre nom', 'hint_translationfr-FR' => 'Une explication utile'];
        foreach ([false, true] as $permission) {
            $tree = ['properties' => ['type' => 'element', 'dbId' => 7] + $values];
            $result = (new FormCodeGuard())->applyToTree($tree, [], null, [], $permission);
            foreach ($values as $key => $value) {
                self::assertSame($value, $result['tree']['properties'][$key]);
            }
        }
    }

    public function testImportsGuardColumnsAndBothCopiesOfMetadata(): void
    {
        $guard = new FormCodeGuard();
        $php = '<?php return "marker"; ?>';
        $row = ['data1' => $php, 'data2' => $php, 'mailbackfile' => '/etc/os-release'];
        $result = $guard->applyToElement($row, ['data1' => 'safe', 'data2' => '0;Safe;safe', 'mailbackfile' => '/site/media/guide.pdf'], false);
        self::assertSame('safe', $result['data']['data1']);
        self::assertSame('0;Safe;safe', $result['data']['data2']);
        self::assertSame('/site/media/guide.pdf', $result['data']['mailbackfile']);
        self::assertSame('', $guard->applyToElement($row, null, false)['data']['mailbackfile']);
        self::assertSame($row, $guard->applyToElement($row, null, true)['data']);

        $tree = ['properties' => ['type' => 'root'], 'children' => [
            ['properties' => ['type' => 'element', 'dbId' => 7, 'choiceDefaultValue' => $php, 'value_translationfr-FR' => $php]],
        ]];
        $stored = $guard->withStoredTree([7 => ['data1' => 'safe']], base64_encode((string) json_encode($tree)));
        self::assertSame($php, $stored[7]['options']['choiceDefaultValue']);
        self::assertSame([], $guard->withStoredTree([], base64_encode((string) json_encode($tree))));
        self::assertSame($stored, $guard->withStoredTree($stored, 'invalid'));

        $areas = (string) json_encode([['elements' => [['dbId' => 7, 'options' => [
            'choiceDefaultValue' => '<?php return "changed"; ?>', 'value_translationfr-FR' => $php,
        ]]]]]);
        $kept = json_decode($guard->applyToAreas($areas, [], $stored), true);
        self::assertSame($php, $kept[0]['elements'][0]['options']['choiceDefaultValue']);
        $empty = json_decode($guard->applyToAreas($areas, []), true);
        self::assertSame('', $empty[0]['elements'][0]['options']['value_translationfr-FR']);
    }

    private function stored(): object
    {
        return (object) [
            'piece1code' => "echo 'a';\n",
            'piece2code' => '',
            'piece3code' => '',
            'piece4code' => '',
            'script1code' => 'x();',
            'script2code' => '',
        ];
    }

    public function testAUserWithTheCodePermissionKeepsEverything(): void
    {
        $data   = ['title' => 'T', 'piece1code' => 'system("id");'];
        $result = (new FormCodeGuard())->apply($data, $this->stored(), true);

        self::assertSame($data, $result['data']);
        self::assertSame([], $result['ignored']);
    }

    public function testChangedCodeIsDroppedWithoutThePermission(): void
    {
        $data   = ['title' => 'T', 'piece1code' => 'system("id");', 'script2code' => 'evil();'];
        $result = (new FormCodeGuard())->apply($data, $this->stored(), false);

        self::assertSame(['title' => 'T'], $result['data']);
        self::assertSame(['script2code', 'piece1code'], $result['ignored']);
    }

    public function testUnchangedCodeIsNotReportedAsIgnored(): void
    {
        $data   = ['title' => 'T', 'piece1code' => "echo 'a';\r\n", 'script1code' => 'x();'];
        $result = (new FormCodeGuard())->apply($data, $this->stored(), false);

        self::assertSame(['title' => 'T'], $result['data']);
        self::assertSame([], $result['ignored']);
    }

    public function testAFieldTheScreenDidNotPostIsNoChange(): void
    {
        // The controller sets every code field it did not receive to null.
        $data   = ['title' => 'T', 'piece1code' => null, 'script1code' => null, 'piece2code' => 'evil();'];
        $result = (new FormCodeGuard())->apply($data, $this->stored(), false);

        self::assertSame(['piece2code'], $result['ignored']);
        self::assertSame(['title' => 'T'], $result['data']);
    }

    public function testANewFormWithoutThePermissionStartsWithoutCode(): void
    {
        $result = (new FormCodeGuard())->apply(['title' => 'T', 'piece3code' => 'evil();'], null, false);

        self::assertSame('', $result['data']['piece3code']);
        self::assertSame('', $result['data']['script1code']);
        self::assertSame(['piece3code'], $result['ignored']);
        foreach (FormCodeGuard::CODE_COLUMNS as $column) {
            self::assertSame('', $result['data'][$column]);
        }
    }

    public function testEveryColumnThatHoldsRunnableCodeIsGuarded(): void
    {
        self::assertSame(
            ['script1code', 'script2code', 'piece1code', 'piece2code', 'piece3code', 'piece4code'],
            FormCodeGuard::CODE_COLUMNS
        );
    }

    public function testWhichScriptOrPieceRunsIsNotGuarded(): void
    {
        $data   = ['title' => 'T', 'piece1id' => '3', 'script1cond' => '2', 'piece2id' => '8'];
        $result = (new FormCodeGuard())->apply($data, $this->stored(), false);

        self::assertSame($data, $result['data']);
        self::assertSame([], $result['ignored']);
    }

    public function testAnElementKeepsItsStoredCodeWithoutThePermission(): void
    {
        $stored = ['script1code' => "a();\n", 'script3id' => '9'];
        $row = ['name' => 'f', 'script1code' => "a();\r\n", 'script3id' => 4, 'script2code' => 'evil();', 'script3code' => null,
            'script3msg' => 'Message'];
        $result = (new FormCodeGuard())->applyToElement($row, $stored, false);

        self::assertSame(['script2code'], $result['ignored']);
        self::assertSame("a();\n", $result['data']['script1code']);
        self::assertSame('', $result['data']['script2code']);
        self::assertSame('', $result['data']['script3code']);
        // The choice of a library script and the validation message are not code.
        self::assertSame(4, $result['data']['script3id']);
        self::assertSame('Message', $result['data']['script3msg']);
    }

    public function testANewElementStartsWithoutCodeAndAUserWithThePermissionIsNotTouched(): void
    {
        $row = ['script1code' => 'x();', 'script3id' => 4];
        $result = (new FormCodeGuard())->applyToElement($row, null, false);

        self::assertSame(['script1code'], $result['ignored']);
        self::assertSame(4, $result['data']['script3id']);
        self::assertSame($row, (new FormCodeGuard())->applyToElement($row, null, true)['data']);
    }

    public function testEveryElementColumnThatHoldsCodeIsGuarded(): void
    {
        self::assertSame(['script1code', 'script2code', 'script3code'], FormCodeGuard::ELEMENT_CODE_COLUMNS);
    }

    public function testThePaymentFileOfAnImportedFormComesFromTheElementOfTheSameName(): void
    {
        $areas = (string) json_encode([['elements' => [
            ['name' => 'pay', 'options' => ['filepath' => '/etc/passwd']],
            ['name' => 'new', 'options' => ['filepath' => '/x']],
            ['name' => 'text', 'options' => ['placeholder' => 'p']],
        ]]]);
        $kept = json_decode((new FormCodeGuard())->applyToAreas($areas, ['pay' => '/srv/a.pdf']), true);

        self::assertSame('/srv/a.pdf', $kept[0]['elements'][0]['options']['filepath']);
        self::assertSame('', $kept[0]['elements'][1]['options']['filepath']);
        self::assertSame(['placeholder' => 'p'], $kept[0]['elements'][2]['options']);
        self::assertSame('not json', (new FormCodeGuard())->applyToAreas('not json', []));
    }
}
