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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service;

use PHPUnit\Framework\TestCase;

final class FormRendererSuffixEscapingTest extends TestCase
{
    public function testTheRequestSuffixIsAlwaysEscapedBeforeReachingClassAttributes(): void
    {
        $source = (string) file_get_contents(
            dirname(__DIR__, 3) . '/components/com_breezingformsng/src/Service/FormRenderer.php'
        );

        self::assertSame(2, substr_count($source, "getString('ff_suffix'"));
        $escaped = '/htmlentities\(\$this->application->getInput\(\)->getString\(\'ff_suffix\', [^)]*\), '
            . 'ENT_QUOTES, \'UTF-8\'\)/';
        self::assertSame(2, preg_match_all($escaped, $source));
    }
}
