import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { runInNewContext } from 'node:vm';

// Execute the actual PHP-generated builtins rather than a copy of the focus function.
const php = String.raw`
namespace Joomla\CMS\Uri {
    final class Uri {
        public static function root(bool $pathOnly): string { return ''; }
    }
}
namespace {
    define('_JEXEC', 1);
    foreach (['_FF_STATUS_OK', '_FF_STATUS_UNPUBLISHED', '_FF_STATUS_SAVERECORD_FAILED',
        '_FF_STATUS_SAVESUBRECORD_FAILED', '_FF_STATUS_UPLOAD_FAILED',
        '_FF_STATUS_SENDMAIL_FAILED', '_FF_STATUS_ATTACHMENT_FAILED'] as $status) {
        define($status, 0);
    }
    function nl(): string { return "\n"; }
    class HTML_facileFormsProcessor extends \stdClass {
        public function trim(string $value): bool { return trim($value) !== ''; }
    }
    require 'administrator/components/com_breezingformsng/src/Helper/Cast.php';
    require 'components/com_breezingformsng/src/Service/Scripting/RequestParameterJavascript.php';
    require 'components/com_breezingformsng/src/Service/Rendering/QuickMode/QuickModeThankYouPage.php';
    require 'components/com_breezingformsng/src/Service/Scripting/ScriptingEngine.php';
    $ff_request = [];
    $processor = new HTML_facileFormsProcessor();
    $processor->dying = false;
    $processor->homepage = '';
    $processor->page = 1;
    $processor->images = '';
    $processor->form_id = 'ff_form1';
    $processor->form = 1;
    $processor->inline = false;
    $processor->inframe = false;
    $processor->showgrid = false;
    $processor->app = new class {
        public function isClient(string $client): bool { return false; }
    };
    $processor->formrow = (object) [
        'pages' => 2, 'script1cond' => 0,
        'heightmode' => 0, 'template_code_processed' => 'QuickMode',
    ];
    $processor->rows = [
        (object) ['id' => 1, 'name' => 'Email', 'type' => 'Text', 'page' => 1,
            'script1cond' => 0, 'script3cond' => 2, 'script3msg' => ''],
        (object) ['id' => 2, 'name' => 'Choice', 'type' => 'Radio Group', 'page' => 1,
            'script1cond' => 2, 'script1flag1' => 0, 'script1flag2' => 1,
            'script3cond' => 2, 'script3msg' => ''],
    ];
    $processor->rowcount = count($processor->rows);
    if (($argv[1] ?? '') === 'hidden-validation') {
        $processor->rows[1]->type = 'Hidden Input';
    }
    if (($argv[1] ?? '') === 'thank-you') {
        $processor->formrow->template_code = base64_encode(json_encode([
            'properties' => ['lastPageThankYou' => true],
            'children' => [
                ['properties' => ['pageNumber' => 1]],
                ['properties' => ['pageNumber' => 2, 'thankYouPage' => true]],
                ['properties' => ['pageNumber' => 3]],
            ],
        ]));
        $processor->formrow->pages = 3;
        $processor->rows[1]->page = 2;
    }
    $library = [];
    (new \Vcmb\Component\BreezingformsNG\Site\Service\Scripting\ScriptingEngine($processor))
        ->loadBuiltins($library);
    $wanted = ['ff_validationFocus', 'ff_getPageByName', 'ff_getElementByName',
        'ff_switchpage', 'ff_initialize', 'ff_elements', 'ff_currentpage', 'ff_validationFocusName',
        'ff_validation', 'bfInputPage'];
    foreach ($library as [$name, $script]) {
        if (in_array($name, $wanted, true)) {
            echo $script . "\n";
        }
    }
}
`;
const script = execFileSync('php', ['-r', php], { encoding: 'utf8' });

function formContext(currentPage = 1, generatedScript = script) {
    const state = { name: 'Edited name', choice: 'new choice', initializations: 0, focused: 0 };
    const pages = { bfPage1: { style: {} }, bfPage2: { style: {} } };
    const email = { name: 'ff_nm_Email[]', focus() { state.focused++; } };
    const choice = { name: 'ff_nm_Choice[]' };
    const context = {
        console,
        document: {
            ff_form1: {
                ff_elem1: email,
                ff_elem2: choice,
                'ff_nm_Email[]': email,
                'ff_nm_Choice[]': choice,
            },
            getElementById(id) { return pages[id] || null; },
        },
        // A page-entry script that restores a choice from a profile or stored record.
        ff_Choice_init() {
            state.initializations++;
            state.choice = 'stored choice';
        },
    };
    runInNewContext(generatedScript, context);
    context.ff_currentpage = currentPage;
    return { context, state, pages };
}

test('invalid input on the current page keeps edited choices and still focuses the error', () => {
    const { context, state } = formContext();
    context.ff_validationFocus('ff_nm_Email[]');
    context.ff_validationFocus();
    context.ff_validationFocus();
    assert.equal(state.focused, 2);
    assert.equal(state.initializations, 0);
    assert.equal(state.choice, 'new choice');
    assert.equal(state.name, 'Edited name');
    assert.equal(context.ff_currentpage, 1);
});

test('an error on another page still changes page, runs its initializers and focuses the field', () => {
    const { context, state, pages } = formContext(2);
    context.ff_validationFocus('ff_nm_Email[]');
    context.ff_validationFocus();
    assert.equal(context.ff_currentpage, 1);
    assert.equal(pages.bfPage1.style.display, '');
    assert.equal(pages.bfPage2.style.display, 'none');
    assert.equal(state.initializations, 1);
    assert.equal(state.focused, 1);
});

test('no recorded validation error leaves the page and its values alone', () => {
    const { context, state } = formContext(2);
    context.ff_validationFocus();
    assert.equal(context.ff_currentpage, 2);
    assert.equal(state.initializations, 0);
    assert.equal(state.focused, 0);
    assert.equal(state.choice, 'new choice');
});

test('validation summaries omit internal element IDs and retain message numbers, inline errors and focus', () => {
    const { context, state } = formContext();
    const emailMessage = '  Adresse e-mail invalide.\n';
    const choiceMessage = '  18 ans minimum, 2 choix requis.\n';
    context.inlineErrorElements = [['Previous', 'Old error']];
    context.ff_Email_validation = (element) => {
        context.ff_validationFocus(element.name);
        return emailMessage;
    };
    context.ff_Choice_validation = (element) => {
        context.ff_validationFocus(element.name);
        return choiceMessage;
    };

    assert.equal(context.ff_validation(0), 'Adresse e-mail invalide.\n18 ans minimum, 2 choix requis.\n');
    assert.deepEqual(JSON.parse(JSON.stringify(context.inlineErrorElements)), [
        ['Email', emailMessage],
        ['Choice', choiceMessage],
    ]);
    assert.equal(context.ff_validationFocusName, 'ff_nm_Email[]');
    context.ff_validationFocus();
    assert.equal(state.focused, 1);
    assert.equal(state.initializations, 0);
    assert.equal(state.choice, 'new choice');
});

test('a completion page in the middle is skipped by navigation and aggregate validation', () => {
    const generated = execFileSync('php', ['-r', php, 'thank-you'], { encoding: 'utf8' });
    const { context } = formContext(1, generated);
    context.ff_Email_validation = () => '';
    context.ff_Choice_validation = () => { throw new Error('Completion field must not be validated'); };
    assert.equal(context.bfInputPage(1, 1), 3);
    assert.equal(context.bfInputPage(3, -1), 1);
    assert.equal(context.ff_validation(0), '');
});

test('hidden inputs with retained custom validation do not block submission', () => {
    const generated = execFileSync('php', ['-r', php, 'hidden-validation'], { encoding: 'utf8' });
    const { context } = formContext(1, generated);
    context.ff_Email_validation = () => 'Visible field is required';
    context.ff_Choice_validation = () => { throw new Error('Hidden field validation must not run'); };
    assert.equal(context.ff_validation(0), 'Visible field is required\n');
    context.ff_Email_validation = () => '';
    assert.equal(context.ff_validation(0), '');
});

test('custom validation of a text field follows repeated activation changes', () => {
    const { context } = formContext();
    let calls = 0;
    context.ff_Email_validation = () => { calls++; return 'Required'; };
    context.ff_Choice_validation = () => '';
    context.bfDeactivateField = {};
    for (const inactive of [false, true, false, true]) {
        const before = calls;
        context.bfDeactivateField['ff_nm_Email[]'] = inactive;
        assert.equal(context.ff_validation(0), inactive ? '' : 'Required\n');
        assert.equal(calls - before, inactive ? 0 : 1);
    }
});
