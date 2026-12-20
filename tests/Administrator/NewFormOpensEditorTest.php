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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * "New" opens the QuickMode editor: forms.edit runs on the stand-ins of
 * fixtures/admin-controller-acl.php, and only answers with a redirect.
 */
final class NewFormOpensEditorTest extends TestCase
{
    #[DataProvider('requests')]
    public function testFormsEditRedirects(array $request, string $target): void
    {
        $process = proc_open(
            [
                PHP_BINARY, __DIR__ . '/fixtures/admin-controller-acl.php', 'forms', 'edit', 'valid', 'core.create',
                json_encode((object) $request, JSON_THROW_ON_ERROR),
            ],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error . $output);

        $marker = strrpos($output, "\n@@RESULT@@");
        self::assertNotFalse($marker, $error . $output);
        $result = json_decode(substr($output, $marker + strlen("\n@@RESULT@@")), true, 512, JSON_THROW_ON_ERROR);

        self::assertNull($result['stopped']);
        // A redirect and nothing else: no model is asked to create the form.
        self::assertSame([['redirect' => 'index.php?option=com_breezingformsng&' . $target]], $result['events']);
    }

    public function testOnlyASavedFormShowsThePublishedAndDebugIcons(): void
    {
        $new = $this->runFixture('form-state-actions', ['0']);
        self::assertStringContainsString('id="bfFormStateActions"', $new);
        self::assertStringNotContainsString('js-bf-form-state', $new);

        $saved = $this->runFixture('form-state-actions', ['5']);
        self::assertStringContainsString('id="bfFormPublishedToggle"', $saved);
        self::assertStringContainsString('id="bfFormDebugToggle"', $saved);
    }

    public function testANewFormGetsTheDefaultCssClass(): void
    {
        [$operation, $bindings] = json_decode(
            $this->runFixture('quickmode-initial-package', ['0', '']),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame('insert', $operation);
        self::assertSame('content_outline', $bindings[':class1']);
    }

    /** @param list<string> $arguments */
    private function runFixture(string $fixture, array $arguments): string
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/' . $fixture . '.php', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error . $output);
        self::assertSame('', $error);

        return $output;
    }

    public static function requests(): iterable
    {
        yield 'new form' => [[], 'task=quickmode.display&form=0&pkg='];
        yield 'new form, old options screen asked' => [['advanced' => 1], 'task=quickmode.display&form=0&pkg='];
        yield 'existing form' => [['id' => 5], 'task=quickmode.display&form=5&pkg='];
        yield 'existing form, old options screen asked' => [['id' => 5, 'advanced' => 1], 'task=quickmode.display&form=5&pkg='];
    }
}
