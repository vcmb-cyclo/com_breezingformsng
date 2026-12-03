<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Cleans the upload folder earlier versions kept inside the component: only the fragments of
 * unfinished uploads go. A site may keep files of its own there, so everything else stays.
 */
final class LegacyUploadFolderCleanup
{
    private const FRAGMENT_SUFFIXES = ['_chunktmp', '_flashtmp'];

    /**
     * @return array{removed: int, kept: bool, failed: list<string>} Fragments removed, whether the
     *         folder is still there, and the paths that could not be removed.
     */
    public static function clean(string $directory): array
    {
        $result = ['removed' => 0, 'kept' => false, 'failed' => []];

        if (is_link($directory)) {
            $result['kept'] = true;
        } elseif (is_dir($directory)) {
            self::removeFragments($directory, $result);
            self::removeIfHoldingNothing($directory . '/chunks', $result);
            self::removeIfHoldingNothing($directory, $result);
            $result['kept'] = is_dir($directory);
        }

        return $result;
    }

    /** @param array{removed: int, kept: bool, failed: list<string>} $result */
    private static function removeFragments(string $directory, array &$result): void
    {
        $entries = self::entries($directory);

        if ($entries === null) {
            $result['failed'][] = $directory;

            return;
        }

        foreach ($entries as $entry) {
            $path = $directory . '/' . $entry;

            // A link may lead anywhere on the server: neither followed nor removed.
            if (is_link($path)) {
                continue;
            }

            if (is_dir($path)) {
                self::removeFragments($path, $result);
            } elseif (self::isFragment($entry)) {
                if (@unlink($path)) {
                    $result['removed']++;
                } else {
                    $result['failed'][] = $path;
                }
            }
        }
    }

    /**
     * Removes a folder that is empty, or holds only the blank index.html placed there to stop
     * its listing.
     *
     * @param array{removed: int, kept: bool, failed: list<string>} $result
     */
    private static function removeIfHoldingNothing(string $directory, array &$result): void
    {
        if (is_link($directory) || !is_dir($directory)) {
            return;
        }

        $entries = self::entries($directory);
        $index = $directory . '/index.html';

        if ($entries === ['index.html'] && self::isBlankPage($index)) {
            if (!@unlink($index)) {
                $result['failed'][] = $index;

                return;
            }

            $entries = [];
        }

        if ($entries === [] && !@rmdir($directory)) {
            $result['failed'][] = $directory;
        }
    }

    /** @return list<string>|null Null when the folder cannot be read. */
    private static function entries(string $directory): ?array
    {
        $entries = @scandir($directory);

        return $entries === false ? null : array_values(array_diff($entries, ['.', '..']));
    }

    private static function isFragment(string $name): bool
    {
        foreach (self::FRAGMENT_SUFFIXES as $suffix) {
            if (str_ends_with($name, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private static function isBlankPage(string $path): bool
    {
        if (is_link($path) || !is_file($path)) {
            return false;
        }

        $size = @filesize($path);

        if ($size === false || $size > 200) {
            return false;
        }

        $contents = @file_get_contents($path);

        return $contents !== false && trim(strip_tags($contents)) === '';
    }
}
