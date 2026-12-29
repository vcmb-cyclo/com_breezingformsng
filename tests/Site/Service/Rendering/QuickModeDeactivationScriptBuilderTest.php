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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Rendering;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode\QuickModeDeactivationScriptBuilder;

final class QuickModeDeactivationScriptBuilderTest extends TestCase
{
    public function testBuildsHistoricalDeactivatedSectionScript(): void
    {
        self::assertSame(
            "<script type=\"text/javascript\">bfRegisterDeactivatedSection(\"billing\");</script>\n",
            (new QuickModeDeactivationScriptBuilder())->section('billing')
        );
    }

    public function testEscapesSectionNameAsJsonString(): void
    {
        $script = (new QuickModeDeactivationScriptBuilder())->section('billing"\nsection');

        self::assertStringContainsString('billing\\u0022', $script);
        self::assertStringContainsString('section', $script);
    }

    public function testBuildsHistoricalDeactivatedFieldScript(): void
    {
        self::assertSame(
            "<script type=\"text/javascript\">bfRegisterDeactivatedField(\"email\");</script>\n",
            (new QuickModeDeactivationScriptBuilder())->field('email')
        );
    }

    public function testANameCannotCloseTheGeneratedScript(): void
    {
        $builder = new QuickModeDeactivationScriptBuilder();
        $name = '</script><img src=x onerror="alert(1)">';
        foreach ([$builder->section($name), $builder->field($name)] as $script) {
            self::assertSame(1, substr_count($script, '</script>'));
            self::assertStringNotContainsString('<img', $script);
            self::assertStringContainsString('\\u003C', $script);
            self::assertStringContainsString('\\u0022', $script);
        }
    }
}
