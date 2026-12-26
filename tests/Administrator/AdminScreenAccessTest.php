<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Any controller inheriting display() can show a view: the screens holding code
 * or submitted data check the right themselves, before reading anything.
 */
final class AdminScreenAccessTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function screens(): iterable
    {
        $byId = "\\? 'core\\.edit' : 'core\\.create';";

        yield 'form editor' => ['Quickmode', "getInt\\('form', 0\\) > 0 " . $byId, 'getQuickmodeModel\\(\\)'];
        yield 'menu' => ['Menu', "getInt\\('id', 0\\);\\s+\\\$action = \\\$id > 0 " . $byId, 'getItem\\(\\)'];
        yield 'record' => ['Record', '', 'getItem\\(\\)'];
    }

    public function testBackendAccessAloneDoesNotGrantResponseAccess(): void
    {
        $src = __DIR__ . '/../../administrator/components/com_breezingformsng/src/';
        $model = file_get_contents($src . 'Model/RecordModel.php');
        $export = file_get_contents($src . 'Model/RecordsExportModel.php');
        $policy = file_get_contents($src . 'Service/RecordAccess.php');
        self::assertIsString($model);
        self::assertIsString($export);
        self::assertIsString($policy);
        self::assertStringContainsString('->check([$pk])', $model);
        self::assertStringContainsString('FormAccess::DELETERECORDS', $model);
        self::assertStringContainsString('FormAccess::EXPORTRECORDS', $export);
        self::assertStringContainsString('->granted($asset, $rules, $this->user, FormAccess::VIEWRECORDS)', $policy);
        self::assertStringContainsString('->granted($asset, $rules, $this->user, $action)', $policy);
    }

    #[DataProvider('screens')]
    public function testTheRightIsCheckedBeforeTheDataIsRead(string $view, string $action, string $read): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../administrator/components/com_breezingformsng/src/View/' . $view . '/HtmlView.php'
        );
        self::assertIsString($source);

        $right = $action === '' ? "'core\\.manage'" : '\\$action';

        self::assertMatchesRegularExpression(
            '/' . ($action === '' ? '' : $action . '.*?')
            . 'if \\(!\\$this->getCurrentUser\\(\\)->authorise\\(' . $right . ", 'com_breezingformsng'\\)\\) \\{\\s+"
            . 'throw new NotAllowed\\(.*?' . $read . '/s',
            $source
        );
    }
}
