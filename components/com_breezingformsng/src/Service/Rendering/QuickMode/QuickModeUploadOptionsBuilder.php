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

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class QuickModeUploadOptionsBuilder
{
    /**
     * @param array<string, mixed> $data
     * @return array{
     *     extensions: string,
     *     maxBytes: int,
     *     multiple: bool,
     *     buttonWidth: string,
     *     buttonHeight: string
     * }
     */
    public function build(array $data): array
    {
        $bytes = $data['flashUploaderBytes'] ?? null;
        $buttonWidth = is_numeric($data['flashUploaderWidth'] ?? null) && $data['flashUploaderWidth'] > 0
            ? (string) (int) $data['flashUploaderWidth']
            : '64';
        $buttonHeight = is_numeric($data['flashUploaderHeight'] ?? null) && $data['flashUploaderHeight'] > 0
            ? (string) (int) $data['flashUploaderHeight']
            : '64';

        return [
            'extensions' => Cast::string($data['allowedFileExtensions'] ?? ''),
            'maxBytes' => is_numeric($bytes) && $bytes > 0 ? (int) $bytes : 0,
            'multiple' => !empty($data['flashUploaderMulti']),
            'buttonWidth' => $buttonWidth,
            'buttonHeight' => $buttonHeight,
        ];
    }
}
