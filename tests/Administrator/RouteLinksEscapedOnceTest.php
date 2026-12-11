<?php

/**
 * @package     BreezingForms NG
 * @copyright   Copyright (C) 2026 by XDA+GIL
 * @license     GNU General Public License version 2 or later
 */

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

/**
 * Route::_() already returns "&amp;": a link escaped again opens a URL whose parameters are broken
 * ("&amp;view=user" instead of "&view=user").
 */
final class RouteLinksEscapedOnceTest extends TestCase
{
    public function testNoRouteIsEscapedASecondTime(): void
    {
        $root = dirname(__DIR__, 2) . '/administrator/components/com_breezingformsng';
        $offenders = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            // An escaping call that wraps the route itself must turn "&amp;" off with "false".
            foreach (preg_split('/\R/', $source) ?: [] as $line) {
                if (preg_match('/(?:escape|htmlspecialchars)\(\s*Route::_\(/', $line) && !preg_match('/,\s*false\s*\)/', $line)) {
                    $offenders[] = $file->getPathname();
                }
            }

            // A route kept in a variable that is escaped later must be built with "false" too.
            if (preg_match_all('/\$(\w+)\s*=\s*Route::_\(([^;]*)\);/', $source, $routes, PREG_SET_ORDER)) {
                foreach ($routes as $route) {
                    $escaped = preg_match('/(?:escape|htmlspecialchars)\(\s*\$' . $route[1] . '\b/', $source) === 1;

                    if ($escaped && !preg_match('/,\s*false\s*$/', trim($route[2]))) {
                        $offenders[] = $file->getPathname() . ' ($' . $route[1] . ')';
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($offenders)));
    }
}
