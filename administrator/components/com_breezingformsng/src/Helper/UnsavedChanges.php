<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Language\Text;

/** The single confirmation shown before an edit screen discards unsaved changes. */
final class UnsavedChanges
{
    public static function useConfirmation(Document $document): void
    {
        $document->getWebAssetManager()->useScript('com_breezingformsng.admin-confirm-discard');
        Text::script('COM_BREEZINGFORMSNG_CONFIRM_DISCARD_CHANGES');
        // Buttons of the joomla.dialog confirm.
        Text::script('JYES');
        Text::script('JNO');
    }
}
