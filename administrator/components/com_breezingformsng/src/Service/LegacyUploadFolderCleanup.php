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
     * Whether a manifest installed in this folder lists the upload folder among the site files.
     * Joomla then deletes it, with everything in it, when the next package no longer lists it.
     */
    public static function isListedByInstalledManifest(string $manifestDirectory): bool
    {
        foreach (glob($manifestDirectory . '/*.xml') ?: [] as $file) {
            $manifest = @simplexml_load_file($file);

            if ($manifest === false || $manifest->getName() !== 'extension' || !isset($manifest->files)) {
                continue;
            }

            foreach ($manifest->files->folder as $folder) {
                if (trim((string) $folder) === 'uploads') {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Moves the folder out of Joomla's reach while it replaces the files of the component.
     *
     * @return bool False when the folder is there and could not be moved.
     */
    public static function setAside(string $directory, string $aside): bool
    {
        if (!is_dir($directory)) {
            return true;
        }

        return !file_exists($aside) && !is_link($aside) && @rename($directory, $aside);
    }

    /**
     * Brings a folder set aside back, also after an update that stopped halfway.
     *
     * @return bool False when it is still aside.
     */
    public static function restore(string $directory, string $aside): bool
    {
        if (!is_dir($aside)) {
            return true;
        }

        return !file_exists($directory) && !is_link($directory) && @rename($aside, $directory);
    }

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

        if ($contents === false) {
            return false;
        }

        // Only the bare skeleton of a page: a redirection, an image or a script is a page of the site.
        $skeleton = '/<!doctype html[^>]*>|<!--.*?-->|<title>\s*<\/title>|<\/?(?:html|head)\s*>'
            . '|<body(?:\s+bgcolor="[#a-z0-9]*")?\s*>|<\/body\s*>|\s+/is';

        return preg_replace($skeleton, '', $contents) === '';
    }
}
