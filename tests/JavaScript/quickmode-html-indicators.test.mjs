import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { indexQuickmodeTree, quickmodeNodeIsModified } from '../../media/com_breezingformsng/js/admin/quickmode-history.js';

const source = readFileSync(new URL('../../media/com_breezingformsng/js/admin/quickmode-modification-indicators.js', import.meta.url), 'utf8')
    .replace(/^import .*;\r?\n/, '').replace('export function ', 'function ');

test('HTML edit links track page, section and translated content, including restoring the saved value', () => {
    const keys = ['pageIntro', 'pageIntro_translationfr-FR', 'description', 'description_translationfr-FR'];
    const links = keys.map(key => ({ dataset: { bfHtmlProperty: key }, marked: false,
        classList: { toggle(_name, marked) { links.find(link => link.classList === this).marked = marked; } },
    }));
    const node = { attributes: { id: 'page1' }, properties: Object.fromEntries(keys.map(key => [key, '<p>Saved</p>'])) };
    const history = { baseline: structuredClone(node) };
    const app = { selectedTreeElement: node };
    const context = { indexQuickmodeTree, quickmodeNodeIsModified,
        document: { querySelectorAll: () => links } };
    runInNewContext(source, context);
    context.installQuickmodeModificationIndicators(app, history);
    app.refreshHtmlModificationIndicators();
    assert.ok(links.every(link => !link.marked));
    for (const [index, key] of keys.entries()) {
        node.properties[key] = '<p>Edited</p>';
        app.refreshHtmlModificationIndicators();
        assert.equal(links[index].marked, true);
        node.properties[key] = '<p>Saved</p>';
        app.refreshHtmlModificationIndicators();
        assert.equal(links[index].marked, false);
    }
    node.properties.pageIntro = '<p>Saved again</p>';
    history.baseline = structuredClone(node);
    app.refreshHtmlModificationIndicators();
    assert.ok(links.every(link => !link.marked));
});
