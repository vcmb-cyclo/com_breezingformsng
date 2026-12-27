<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Notification;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\MailTemplateValue;

final class MailTemplateValueTest extends TestCase
{
    public function testVisitorLinksAndImagesStayTextWhileTheTemplateKeepsItsMarkup(): void
    {
        $template = '<table><tr><td>{message:value}</td></tr></table>';
        $value = '<a href="https://example.invalid">Link</a><img src="https://example.invalid/pixel">';

        self::assertSame(
            '<table><tr><td>&lt;a href=&quot;https://example.invalid&quot;&gt;Link&lt;/a&gt;'
                . '&lt;img src=&quot;https://example.invalid/pixel&quot;&gt;</td></tr></table>',
            MailTemplateValue::replace($template, 'message', $value, true)
        );
    }

    public function testQuotesCannotBreakOutOfATemplateAttribute(): void
    {
        self::assertSame(
            '<span title="&quot; onmouseover=&quot;alert(1)">Text</span>',
            MailTemplateValue::replace(
                '<span title="{message:value}">Text</span>',
                'message',
                '" onmouseover="alert(1)',
                true
            )
        );
    }

    public function testHtmlValuesKeepAccentsLineBreaksAndLiteralEntities(): void
    {
        self::assertSame(
            '<p>Été &amp; &lt;b&gt;<br/>O&#039;Brien<br/>Fin</p>',
            MailTemplateValue::replace('<p>{message:value}</p>', 'message', "Été & <b>\r\nO'Brien\nFin", true)
        );
        self::assertSame(
            '&amp;lt;img&amp;gt;',
            MailTemplateValue::replace('{message:value}', 'message', '&lt;img&gt;', true)
        );
    }

    public function testVisitorControlledBuiltInValuesAreEscapedInHtmlMailsOnly(): void
    {
        $agent = '<img src=x onerror=alert(1)>Mozilla/5.0';

        self::assertSame('&lt;img src=x onerror=alert(1)&gt;Mozilla/5.0', MailTemplateValue::escape($agent, true));
        self::assertSame($agent, MailTemplateValue::escape($agent, false));
    }

    public function testPlainTextValuesRemainUnchanged(): void
    {
        $value = "<b>Été & O'Brien</b>\r\nNext line";

        self::assertSame(
            'Message: ' . $value,
            MailTemplateValue::replace('Message: {message:value}', 'message', $value, false)
        );
    }

    public function testEmptyValuesAndRepeatedPlaceholdersDoNotChangeOtherFields(): void
    {
        self::assertSame(
            '<p> /  / {other:value}</p>',
            MailTemplateValue::replace('<p>{message:value} / {message:value} / {other:value}</p>', 'message', '', true)
        );
    }
}
