<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Rendering\QuickMode;

\defined('_JEXEC') or die;

/**
 * The inline script of one upload field: it hands the settings of the field to quickmode-upload.js.
 */
final class QuickModeUploadScriptBuilder
{
    /**
     * @param array{extensions: string, maxBytes: int, multiple: bool, ...} $options
     * @param array{choose: string, cancel: string, tooLarge: string, extension: string, failed: string} $messages
     */
    public function build(
        int $formId,
        string $fieldName,
        int $elementId,
        string $ticket,
        string $url,
        string $cancelImage,
        array $options,
        bool $hideWhenFull,
        array $messages
    ): string {
        $extensions = array_values(array_filter(
            array_map(
                static fn(string $extension): string => strtolower(trim($extension)),
                explode(',', $options['extensions'])
            ),
            static fn(string $extension): bool => $extension !== ''
        ));

        $config = json_encode(
            [
                'formId' => $formId,
                'fieldName' => $fieldName,
                'elementId' => $elementId,
                'ticket' => $ticket,
                'url' => $url,
                'cancelImage' => $cancelImage,
                'extensions' => $extensions,
                'maxBytes' => $options['maxBytes'],
                'multiple' => $options['multiple'],
                'hideWhenFull' => $hideWhenFull,
                'messages' => $messages,
            ],
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return '<script>' . "\n"
            . "bfFlashUploaders.push('ff_elem" . $elementId . "');\n"
            . 'JQuery(document).ready(function () { bfCreateUploader(' . $config . '); });' . "\n"
            . '</script>' . "\n";
    }
}
