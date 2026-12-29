<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;

/** Descriptions shared by the component's administrator toolbars. */
final class ToolbarHints
{
    /** @var array<string, string> */
    private const array BUTTONS = [
        'new' => 'NEW', 'apply' => 'APPLY', 'save' => 'SAVE',
        'save-new' => 'SAVE_NEW', 'save-copy' => 'SAVE_COPY', 'save-group' => 'SAVE_OPTIONS',
        'cancel' => 'CANCEL', 'close' => 'CANCEL', 'back' => 'BACK',
        'development_back' => 'BACK', 'about_back' => 'BACK',
        'about_extensions_back' => 'BACK', 'about_audit_back' => 'BACK',
        'edit' => 'EDIT', 'copy' => 'COPY', 'publish' => 'PUBLISH', 'unpublish' => 'UNPUBLISH',
        'checkin' => 'CHECKIN', 'trash' => 'TRASH', 'delete' => 'DELETE',
        'archive' => 'ARCHIVE', 'unarchive' => 'RESTORE',
        'categories' => 'CATEGORIES', 'options' => 'OPTIONS', 'help' => 'HELP',
        'versions' => 'VERSIONS', 'test' => 'TEST',
        'status-group' => 'STATUS', 'forms-status-group' => 'STATUS',
        'export-options' => 'EXPORT', 'mark-options' => 'MARK',
        'exportPdf' => 'EXPORT', 'exportCsv' => 'EXPORT',
        'exportXlsx' => 'EXPORT', 'exportXml' => 'EXPORT',
        'import' => 'IMPORT', 'next' => 'NEXT',
        'download' => 'EXPORT_PACKAGE', 'upload' => 'IMPORT_PACKAGE',
        'about_audit' => 'AUDIT', 'dashboard_extensions' => 'EXTENSIONS',
        'about_manage_plugins' => 'MANAGE_EXTENSIONS',
    ];

    /** @var array<string, string> */
    private const array TASKS = [
        'packages.remove' => 'REMOVE_PACKAGE', 'packages.export' => 'EXPORT_PACKAGE',
        'packages.import' => 'IMPORT_PACKAGE', 'records.publish' => 'RESTORE',
        'forms.convertLegacy' => 'CONVERT_LEGACY', 'preview_site' => 'PREVIEW_SITE',
        'save' => 'APPLY', 'save_close' => 'SAVE', 'close' => 'CANCEL',
    ];

    public static function register(HtmlDocument $document): void
    {
        $translate = static fn (string $suffix): string => Text::_('COM_BREEZINGFORMSNG_TOOLBAR_' . $suffix . '_DESC');
        $buttons = array_map($translate, self::BUTTONS);
        $tasks = array_map($translate, self::TASKS);
        $tasks['preview'] = Text::_('COM_BREEZINGFORMSNG_TOOLBAR_QUICKMODE_PREVIEW_DESC');
        $buttons['transfer'] = Text::_('COM_BREEZINGFORMSNG_TOOLBAR_TRANSFER_DESC');

        $document->addScriptOptions('com_breezingformsng.toolbar-tooltips', [
            'buttons' => $buttons,
            'tasks' => $tasks,
        ]);
        $document->getWebAssetManager()->useScript('com_breezingformsng.toolbar-tooltips');
    }
}
