<?php

/**
 * BreezingForms NG - A Joomla Forms Application
 *
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator;

use PHPUnit\Framework\TestCase;

final class QuickmodeOptionsSaveTest extends TestCase
{
    public function testTheOptionsSaveKeepsItsMessagesForThePage(): void
    {
        $controller = $this->read('administrator/components/com_breezingformsng/src/Controller/FormsController.php');
        $html = $this->read('administrator/components/com_breezingformsng/src/Helper/QuickmodeHtml.php');
        $app = $this->read('media/com_breezingformsng/js/admin/quickmode-app.js');

        self::assertStringContainsString('<input type="hidden" name="task" value="forms.saveOptions">', $html);
        self::assertStringNotContainsString('bfOptionsSaveFrame', $html . $app);
        self::assertStringContainsString("\$this->checkToken('post', false)", $controller);
        self::assertStringContainsString("set('application.queue', \$app->getMessageQueue())", $controller);
    }

    public function testTheOptionsPostDoesNotPutBackWhatTheTreeSaved(): void
    {
        $save = $this->read('media/com_breezingformsng/js/admin/quickmode-save.js');

        self::assertStringContainsString("JQuery('#jf_pages').val(app.dataObject.children.length);", $save);
        // The tree gives the number of pages: the editor posts it without a field to type it in.
        $layout = $this->read('administrator/components/com_breezingformsng/layouts/forms/advanced_options.php');
        self::assertStringContainsString('<input type="hidden" id="jf_pages" name="pages"', $layout);
        self::assertStringContainsString("JQuery('#jf_emailadr').val(recipient);", $save);
        self::assertStringContainsString("wrap.find('[name=\"script2code\"]').val(mdata.submittedScriptCode);", $save);
    }

    public function testAPublicationFromTheEditorKeepsItsNextSavePossible(): void
    {
        $controller = $this->read('administrator/components/com_breezingformsng/src/Controller/FormsController.php');
        $toggle = $this->read('media/com_breezingformsng/js/admin/admin-toggle-published.js');
        $save = $this->read('media/com_breezingformsng/js/admin/quickmode-save.js');
        $layout = $this->read('administrator/components/com_breezingformsng/layouts/forms/advanced_options.php');

        // The publication changes the revision: the page takes the new one only if it held the one before it.
        self::assertStringContainsString("['Revision' => [\$before, \$this->revisionOf(\$id)]]", $controller);
        self::assertStringContainsString("new CustomEvent('bfqm:published'", $toggle);
        self::assertStringContainsString('revision && revision[0] === formRevision', $save);
        // The options save posts what the icon shows.
        self::assertStringContainsString('<input type="hidden" id="jf_published" name="published"', $layout);
        self::assertStringContainsString("getElementById('jf_published')", $toggle);
    }

    public function testASaveCanBeTriedAgainAfterAFailure(): void
    {
        $save = $this->read('media/com_breezingformsng/js/admin/quickmode-save.js');

        self::assertStringContainsString('function optionsSaveFailed(message)', $save);
        self::assertStringContainsString("randomAdd = Math.random();\n            chunkIndex = 0;", $save);
    }

    public function testAnEmptyFormNameFallsBackToTheSanitizedTitle(): void
    {
        $model = $this->read('administrator/components/com_breezingformsng/src/Model/QuickmodeModel.php');
        $properties = $this->read('administrator/components/com_breezingformsng/layouts/quickmode/properties_form.php');
        $app = $this->read('media/com_breezingformsng/js/admin/quickmode-app.js');

        self::assertStringContainsString('$formName = self::normaliseFormName($formTitle);', $model);
        self::assertStringContainsString("replace(/[^a-zA-Z0-9]+/g, '_')", $app);
        self::assertStringContainsString(".toLowerCase()", $app);
        self::assertStringContainsString('id="bfFormName" required', $properties);
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(__DIR__ . '/../../' . $path);
        self::assertIsString($contents);

        return $contents;
    }
}
