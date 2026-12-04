<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering\QuickMode;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeUploadScriptBuilder;

final class QuickModeUploadScriptBuilderTest extends TestCase
{
    public function testHandsTheSettingsOfTheFieldToTheUploader(): void
    {
        $config = $this->config($this->build(' JPG, png ,', 'attachment'));

        self::assertSame(
            [
                'formId' => 7,
                'fieldName' => 'attachment',
                'elementId' => 61,
                'ticket' => 'abc',
                'url' => '/index.php?view=form',
                'cancelImage' => '/cancel.png',
                'extensions' => ['jpg', 'png'],
                'maxBytes' => 2048,
                'multiple' => true,
                'hideWhenFull' => false,
                'messages' => $this->messages(),
            ],
            $config
        );
    }

    public function testRegistersTheFieldBeforeTheDocumentIsReady(): void
    {
        $script = $this->build('', 'attachment');

        self::assertStringContainsString("bfFlashUploaders.push('ff_elem61');", $script);
        self::assertStringContainsString('JQuery(document).ready(function () { bfCreateUploader(', $script);
        self::assertSame([], $this->config($script)['extensions']);
    }

    public function testAStoredValueCannotLeaveTheScript(): void
    {
        $name = "</script><img src=x onerror=alert(1)>'\"";
        $script = $this->build('txt', $name);

        self::assertSame(1, substr_count($script, '</script>'));
        self::assertStringNotContainsString('<img', $script);
        self::assertSame($name, $this->config($script)['fieldName']);
    }

    private function build(string $extensions, string $fieldName): string
    {
        return (new QuickModeUploadScriptBuilder())->build(
            7,
            $fieldName,
            61,
            'abc',
            '/index.php?view=form',
            '/cancel.png',
            ['extensions' => $extensions, 'maxBytes' => 2048, 'multiple' => true],
            false,
            $this->messages()
        );
    }

    /** @return array{choose: string, cancel: string, tooLarge: string, extension: string, failed: string} */
    private function messages(): array
    {
        return [
            'choose' => 'Choose',
            'cancel' => 'Cancel',
            'tooLarge' => '%1$s %2$s',
            'extension' => '%1$s %2$s',
            'failed' => 'Failed',
        ];
    }

    /** @return array<string, mixed> */
    private function config(string $script): array
    {
        self::assertSame(1, preg_match('/bfCreateUploader\((\{.*\})\); \}\);/', $script, $matches));

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }
}
