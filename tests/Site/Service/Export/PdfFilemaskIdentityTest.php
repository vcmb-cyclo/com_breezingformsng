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

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Export;

use PHPUnit\Framework\TestCase;

final class PdfFilemaskIdentityTest extends TestCase
{
    public function testAccountNamesAreMadeSafeInThePdfFilename(): void
    {
        $source = (string) file_get_contents(
            dirname(__DIR__, 4) . '/components/com_breezingformsng/src/Service/Export/ExportEngine.php'
        );

        foreach (['username', 'name'] as $property) {
            self::assertStringContainsString(
                "str_replace('{filemask:_" . $property . "}', File::makeSafe(trim(Cast::string(\$user->get('" . $property . "')))), \$fm)",
                $source
            );
            self::assertStringNotContainsString(
                "str_replace('{filemask:_" . $property . "}', trim(",
                $source
            );
        }
    }
}
