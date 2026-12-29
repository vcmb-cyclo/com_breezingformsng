<?php
/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2008-2020 by Markus Bopp
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 **/

defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Editor\Editor;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** @var \Joomla\CMS\Application\CMSApplication $app */
$app = Factory::getApplication();
$document = $app->getDocument() ?? throw new \RuntimeException('The document is not available.');

// Save & Close posts the iframe to this page: only then the modal closes.
if ($app->getInput()->getMethod() === 'POST') {
    $document->getWebAssetManager()->addInlineScript('
    parent.document.querySelector(".modal.show .btn-close")?.click();
    ');
}

$active_language_code = $app->getInput()->getString('active_language_code', '');
if ($active_language_code != '') {
    $active_language_code = '_translation' . $active_language_code;
}

$document->getWebAssetManager()->useScript('com_breezingformsng.quickmode-editor');
$document->getWebAssetManager()->useStyle('com_breezingformsng.quickmode-editor-style');
$document->addScriptOptions('com_breezingformsng.quickmode-editor', [
    'langSuffix' => $active_language_code,
]);

$editor = Editor::getInstance(Cast::string($app->get('editor')));
?>
<form action="index.php" method="post" name="adminForm" id="adminForm" class="bfng-html-editor">
    <div id="bfModalContainer" class="bfng-html-editor__content">
        <?php echo $editor->display('bfEditor', '', '100%', '400', 40, 20, false, 'bfEditor'); ?>
    </div>
    <div class="bfng-html-editor__actions">
        <input type="submit" class="btn btn-primary" value="<?php echo Text::_('JSAVE'); ?>" onclick="return saveText();" disabled />
    </div>

    <input type="hidden" name="option" value="com_breezingformsng" />
    <input type="hidden" name="task" value="quickmode.editor" />
    <input type="hidden" name="tmpl" value="component" />
</form>
