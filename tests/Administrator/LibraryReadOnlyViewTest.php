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

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The read-only reading of a library script or piece checks nothing out, runs nothing and changes nothing. */
final class LibraryReadOnlyViewTest extends TestCase
{
    private const BASE = __DIR__ . '/../../administrator/components/com_breezingformsng';

    /** @return array<string, array{string}> */
    public static function kinds(): array
    {
        return ['script' => ['script'], 'piece' => ['piece']];
    }

    #[DataProvider('kinds')]
    public function testTheTemplateOnlyShowsTheItem(string $kind): void
    {
        $template = (string) file_get_contents(self::BASE . '/tmpl/' . $kind . '/view.php');

        self::assertStringContainsString('COM_BREEZINGFORMSNG_LIBRARY_VIEW_READONLY', $template);
        self::assertStringContainsString('$auditUserIds = $this->auditUserIds;', $template);
        self::assertStringContainsString('static function (string $stored, string $shown) use ($auditUserIds)', $template);
        self::assertStringNotContainsString('$this->auditUserIds[$stored]', $template);
        self::assertStringNotContainsString('<form', $template);
        self::assertStringNotContainsString('<textarea', $template);
        self::assertStringNotContainsString('<input', $template);
        self::assertStringNotContainsString('<button', $template);
        self::assertStringNotContainsString('<script', $template);
        // The code is escaped, never interpreted.
        self::assertStringContainsString('<pre class="mb-0"><?php echo $escape($item->code); ?></pre>', $template);
    }

    #[DataProvider('kinds')]
    public function testTheViewLayoutLoadsNoScriptAndChecksNothingOut(string $kind): void
    {
        $view = (string) file_get_contents(self::BASE . '/src/View/' . ucfirst($kind) . '/HtmlView.php');
        $start = (int) strpos($view, 'private function prepareView()');
        $method = substr($view, $start, (int) strpos($view, 'private function prepareTest(', $start) - $start);

        self::assertStringContainsString("task={$kind}.edit", $method);
        self::assertStringNotContainsString('registerAndUseScript', $method);
        self::assertStringNotContainsString('addScriptOptions', $method);
        self::assertStringNotContainsString('checkout', $method);
        // The layout is handled before the test one, which runs the code.
        self::assertLessThan(
            (int) strpos($view, "getLayout() === 'test'"),
            (int) strpos($view, "getLayout() === 'view'")
        );
    }

    public function testTheAuditLinksOpenTheReadOnlyViewInANewTab(): void
    {
        $audit = (string) file_get_contents(self::BASE . '/tmpl/dashboard/audit.php');

        self::assertStringContainsString("'&layout=view&id=' . \$libraryId", $audit);
        self::assertStringNotContainsString('.edit&id=\' . $libraryId', $audit);
        self::assertStringContainsString('target="_blank" rel="noopener"', $audit);
    }
}
