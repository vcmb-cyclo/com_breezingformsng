<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadDirectoryProtection;

/**
 * Protects the upload folders that forms already use, when the component is updated. Before 6.1.5 the
 * HTML5 uploader wrote them without the guard files, and a folder that receives no new upload would
 * otherwise stay open. Folders whose path depends on the visitor or the form (tokens) cannot be known
 * in advance: they are counted, and protected by the next upload. Existing guard files are never replaced.
 */
final class UploadFolderReprotection
{
    private const SITE_ROOT_TOKENS = ['{mospath}', '{CBSite}', '{cbsite}'];

    /**
     * @param list<string> $destinations The upload paths stored in the file upload elements.
     * @param string $uploadsPattern The component "uploads" setting, which {ff_uploads} stands for.
     *
     * @return array{protected: int, tokenized: int}
     */
    public static function protect(array $destinations, string $webRoot, string $uploadsPattern = ''): array
    {
        $uploads = str_replace(self::SITE_ROOT_TOKENS, $webRoot, $uploadsPattern);
        $realRoot = realpath($webRoot);
        $directories = [];
        $tokenized = 0;

        foreach ($destinations as $destination) {
            $directory = self::staticDirectory($destination, $webRoot, $uploads);

            if ($directory === null) {
                if (str_contains($destination, '{')) {
                    $tokenized++;
                }

                continue;
            }

            $real = realpath($directory);

            // The site root itself is never closed: that would take the whole site down.
            if ($real === false || $real === $realRoot) {
                continue;
            }

            $directories[$real] = $real;
        }

        foreach ($directories as $directory) {
            UploadDirectoryProtection::ensureWithinWebRoot($directory, $webRoot);
        }

        return ['protected' => count($directories), 'tokenized' => $tokenized];
    }

    /** The folder an upload path names, or null when it is empty, relative or still holds tokens. */
    private static function staticDirectory(string $destination, string $webRoot, string $uploads): ?string
    {
        $path = trim(str_replace(
            array_merge(['{ff_uploads}'], self::SITE_ROOT_TOKENS),
            array_merge([$uploads === '' ? '{ff_uploads}' : $uploads], array_fill(0, count(self::SITE_ROOT_TOKENS), $webRoot)),
            $destination
        ));

        if ($path === '') {
            return null;
        }

        $path = str_replace('\\', '/', $path);
        $basename = basename($path);

        // A file mask, wherever it stands in the last segment, names the files, not the folder.
        if (str_contains($basename, '{filemask:')) {
            $path = dirname($path);
        }

        if (str_contains($path, '{') || str_contains($path, '..')) {
            return null;
        }

        $isAbsolute = str_starts_with($path, '/') || preg_match('~^[A-Za-z]:/~', $path) === 1;

        return $isAbsolute ? rtrim($path, '/') : null;
    }
}
