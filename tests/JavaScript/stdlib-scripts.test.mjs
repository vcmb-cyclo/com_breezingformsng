import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

// Run the scripts of the standard library as they are installed, decoded like ImportModel does.
const xml = readFileSync('administrator/components/com_breezingformsng/packages/stdlib.english.xml', 'utf8');

function decode(text) {
    const entities = text.replace(/&(lt|gt|quot|apos|amp);/g, (m, e) => ({ lt: '<', gt: '>', quot: '"', apos: "'", amp: '&' })[e]);

    return entities.replace(/\\(x[0-9A-Fa-f]{1,2}|[0-7]{1,3}|.)/g, (m, c) => {
        if (c[0] === 'x') return String.fromCharCode(parseInt(c.substring(1), 16));
        if (/^[0-7]+$/.test(c)) return String.fromCharCode(parseInt(c, 8));
        return { n: '\n', r: '\r', t: '\t', a: '\x07', b: '\b', f: '\f', v: '\v' }[c] ?? c;
    });
}

function script(name) {
    const match = xml.match(new RegExp('<script id="\\d+">\\s*<package>[^<]*</package>\\s*<name>' + name + '</name>[\\s\\S]*?<code>([\\s\\S]*?)</code>'));
    assert.ok(match, name);

    return decode(match[1]);
}

function load(names, globals = {}) {
    const context = { focused: [], ...globals };
    context.ff_validationFocus = (name) => context.focused.push(name);
    runInNewContext(names.map(script).join('\n'), context);

    return context;
}

test('gn_format_ville capitalises the words of accented town names', () => {
    const { gn_format_ville } = load(['gn_format_ville']);

    assert.equal(gn_format_ville('orléans'), 'Orléans');
    assert.equal(gn_format_ville('ÉVRY'), 'Évry');
    assert.equal(gn_format_ville('saint-étienne'), 'Saint-Étienne');
    assert.equal(gn_format_ville("l'isle-adam"), "L'Isle-Adam");
    assert.equal(gn_format_ville('  aix en   provence 13 '), 'Aix En Provence');
});

test('the email checks accept the addresses that mail services give', () => {
    for (const name of ['ff_validemail', 'ff_validemail_repeat']) {
        const context = load([name], {
            ff_getElementByName: () => ({ value: 'name+club@example.com' }),
        });
        const check = context[name];
        const field = (value) => ({ name: 'ff_nm_mail[]', value });

        assert.equal(check(field('name+club@example.com'), ''), '', name);
        if (name === 'ff_validemail') {
            assert.equal(check(field("o'brien@example.fr"), ''), '', name);
            assert.equal(check(field('first.last@mail.example.museum'), ''), '', name);
        }
        for (const wrong of ['name@', 'name@example', '@example.com', 'na me@example.com', 'name@-example.com', 'name@example.c0m']) {
            assert.notEqual(check(field(wrong), ''), '', name + ' ' + wrong);
        }
    }
});

test('gn_format_email keeps the apostrophe of an address', () => {
    const { gn_format_email } = load(['gn_format_email']);

    assert.equal(gn_format_email(" O'Brien@Example.FR "), "o'brien@example.fr");
    assert.equal(gn_format_email('<name>@example.com;'), 'name@example.com');
});

test('gn_format_telephone writes a French number given with its country code as a French one', () => {
    const { gn_format_telephone } = load(['gn_format_telephone']);

    assert.equal(gn_format_telephone('+33 6 12 34 56 78'), '06 12 34 56 78');
    assert.equal(gn_format_telephone('+33 (0)6 12 34 56 78'), '06 12 34 56 78');
    assert.equal(gn_format_telephone('0033 6 12 34 56 78'), '06 12 34 56 78');
    assert.equal(gn_format_telephone('06.12.34.56.78'), '06 12 34 56 78');
    assert.equal(gn_format_telephone('612345678'), '06 12 34 56 78');
});
