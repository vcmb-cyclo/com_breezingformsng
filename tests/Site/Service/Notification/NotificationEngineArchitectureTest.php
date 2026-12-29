<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

declare(strict_types=1);

namespace VcmbComponent\BreezingformsNG\Tests\Site\Service\Notification;

use PHPUnit\Framework\TestCase;

final class NotificationEngineArchitectureTest extends TestCase
{
    public function testNotificationEngineDelegatesExportsAndMailToExportEngine(): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../../../components/com_breezingformsng/src/Service/Notification/NotificationEngine.php'
        );

        self::assertIsString($source);
        self::assertStringContainsString(
            'private readonly ExportEngine $exportEngine',
            $source
        );

        foreach (['expxml', 'expcsv', 'exppdf', 'sendMail'] as $method) {
            self::assertStringContainsString('$this->exportEngine->' . $method . '(', $source);
            self::assertStringNotContainsString('$this->processor->' . $method . '(', $source);
        }
    }

    /**
     * The administrator mail follows email_custom_html and the visitor confirmation follows mb_email_custom_html:
     * with only one of them in HTML, the built-in values of the other mail must stay as they were.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function mailsAndTheirHtmlOption(): iterable
    {
        yield 'administrator mail' => ['function sendEmailNotification()', 'function sendMailbackNotification()', 'email_custom_html'];
        yield 'visitor confirmation' => ['function sendMailbackNotification()', 'function ', 'mb_email_custom_html'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('mailsAndTheirHtmlOption')]
    public function testBuiltInValuesFollowTheHtmlOptionOfTheirOwnMail(string $start, string $end, string $option): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../../../components/com_breezingformsng/src/Service/Notification/NotificationEngine.php'
        );
        self::assertIsString($source);

        $from = strpos($source, $start);
        self::assertIsInt($from);
        $to = strpos($source, $end, $from + strlen($start));
        $body = substr($source, $from, ($to === false ? strlen($source) : $to) - $from);

        preg_match_all("/\\{BF_[A-Z_]+:value\\}', MailTemplateValue::escape\\([^;]*->formrow->(\\w+)\\)/", $body, $matches);

        self::assertCount(13, $matches[1]);
        self::assertSame([$option], array_values(array_unique($matches[1])));
    }

    public function testNotificationTranslationsStayInsideNotificationEngine(): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../../../components/com_breezingformsng/src/Service/Notification/NotificationEngine.php'
        );

        self::assertIsString($source);

        foreach (['getFormTitleTranslated', 'getFieldTranslated'] as $method) {
            self::assertStringContainsString('$this->' . $method . '(', $source);
            self::assertStringNotContainsString('$this->processor->' . $method . '(', $source);
        }
    }

    public function testFacadeSharesItsExportEngineWithNotificationEngine(): void
    {
        $source = file_get_contents(
            __DIR__ . '/../../../../components/com_breezingformsng/src/Support/processor_facade.php'
        );

        self::assertIsString($source);
        self::assertStringContainsString(
            'new NotificationEngine($this, $this->exportEngine())',
            $source
        );
    }
}
