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

namespace Vcmb\Component\BreezingformsNG\Site\Service\Notification;

\defined('_JEXEC') or die;

use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadExtensionPolicy;

/** Static mail-back attachments must be documents inside the site's media folder. */
final class MailbackAttachmentPolicy
{
    public function __construct(private readonly string $mediaRoot)
    {
    }

    public function resolve(string $path): ?string
    {
        $real = realpath(trim($path));
        $root = realpath($this->mediaRoot);

        if ($real === false || $root === false || !is_file($real) || !is_readable($real)) {
            return null;
        }

        $normalPath = str_replace('\\', '/', $real);
        $normalRoot = rtrim(str_replace('\\', '/', $root), '/') . '/';
        if (PHP_OS_FAMILY === 'Windows') {
            $normalPath = strtolower($normalPath);
            $normalRoot = strtolower($normalRoot);
        }

        if (!str_starts_with($normalPath, $normalRoot)) {
            return null;
        }

        foreach (explode('/', substr($normalPath, strlen($normalRoot))) as $part) {
            if (str_starts_with($part, '.')) {
                return null;
            }
        }

        $name = basename($real);
        if (pathinfo($name, PATHINFO_EXTENSION) === '' || !(new UploadExtensionPolicy())->isAccepted($name, [])) {
            return null;
        }

        return $real;
    }
}
