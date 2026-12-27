<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Notification;

\defined('_JEXEC') or die;

/** Inserts visitor text without letting it supply markup in a custom HTML mail. */
final class MailTemplateValue
{
    public static function replace(string $template, string $name, string $value, bool $isHtml): string
    {
        return str_replace('{' . $name . ':value}', self::escape($value, $isHtml), $template);
    }

    /** Also for the {BF_...:value} tokens: the browser, provider and user name come from the visitor. */
    public static function escape(string $value, bool $isHtml): string
    {
        if (!$isHtml) {
            return $value;
        }

        $value = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return str_replace(["\n", "\r"], ['<br/>', ''], $value);
    }
}
