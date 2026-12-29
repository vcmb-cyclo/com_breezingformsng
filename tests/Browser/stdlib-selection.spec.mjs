import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const packageXml = readFileSync(new URL('../../administrator/components/com_breezingformsng/packages/stdlib.english.xml', import.meta.url), 'utf8');

// Match ImportModel::textValue(), which decodes the exporter's C-style escapes.
function decodePackageText(value) {
    return value.replace(/\\(x[0-9a-f]{1,2}|[0-7]{1,3}|[\s\S])/gi, (match, escape) => {
        if (escape[0] === 'x') {
            return String.fromCharCode(parseInt(escape.substring(1), 16));
        }
        if (/^[0-7]/.test(escape)) {
            return String.fromCharCode(parseInt(escape, 8));
        }
        return ({ n: '\n', r: '\r', t: '\t', v: '\v', f: '\f', a: '\x07', b: '\b', '\\': '\\' })[escape] ?? escape;
    });
}

const scripts = [...packageXml.matchAll(/<script\b[^>]*>([\s\S]*?)<\/script\b[^>]*>/gi)].map(match => {
    const name = decodePackageText(match[1].match(/<name>([\s\S]*?)<\/name>/)[1]);
    const code = decodePackageText(match[1].match(/<code>([\s\S]*?)<\/code>/)[1]);
    return [name, code];
});

const names = new Set([
    'ff_setSelected', 'ff_setSelected_Gil', 'gn_setCheckboxList', 'ff_selectedValues',
    'ff_selectedValuesCheckboxes', 'ff_checkedValue', 'gn_getRadioValue', 'gn_format_email',
    'ff_setChecked', 'gn_setChecked', 'gn_setSelected_NEW', 'gn_format_coordonnees',
    'gn_getBFElementName', 'gn_format_trimSpaces', 'gn_format_code_postal',
    'gn_format_telephone', 'gn_format_ville',
]);
const library = scripts.filter(([name]) => names.has(name)).map(([, code]) => code).join('\n');

const choices = ['Dimanche', 'Mercredicienne', 'Féminines', 'Sortie du soir', 'dimanche', 'Paris, France', '0', 'false', ''];
const escapeAttribute = value => value.replaceAll('&', '&amp;').replaceAll('"', '&quot;');
const inputs = (name, type) => choices.map((value, index) =>
    `<input id="${name}${index}" type="${type}" name="ff_nm_${name}[]" value="${escapeAttribute(value)}">`).join('');
const select = (name, multiple) => `<select id="${name}" name="ff_nm_${name}[]" ${multiple ? 'multiple' : ''}>`
    + choices.map(value => `<option value="${escapeAttribute(value)}">${value || '(empty)'}</option>`).join('') + '</select>';

async function open(page) {
    await page.setContent('<!doctype html><meta charset="utf-8"><form name="ff_form1">'
        + inputs('Activites', 'checkbox') + inputs('Radio', 'radio')
        + select('List', false) + select('Multi', true)
        + '<input id="Email" name="ff_nm_Email[]"><input id="Alltricks_Email" name="ff_nm_Alltricks_Email[]">'
        + '</form>');
    await page.addScriptTag({ content: `
        var ff_elements = Array.from(document.ff_form1.elements).map(function (element) {
            return [element.id, '', element.name.substring(6, element.name.length - 2), 1, element.id];
        });
        function ff_getElementByIndex(index) {
            if (index >= 0 && index < ff_elements.length) {
                return document.ff_form1[ff_elements[index][0]];
            }
            return null;
        }
        function ff_getElementByName(name) {
            if (name.substr(0, 6) === 'ff_nm_') name = name.substring(6, name.length - 2);
            for (var i = 0; i < ff_elements.length; i++) {
                if (ff_elements[i][2] === name) return document.ff_form1[ff_elements[i][0]];
            }
            return null;
        }
        ${library}
    ` });
}

const checked = (page, name) => page.locator(`input[name="ff_nm_${name}[]"]:checked`).evaluateAll(elements => elements.map(element => element.value));
const selected = (page, name) => page.locator(`#${name} option:checked`).evaluateAll(elements => elements.map(element => element.value));

for (const setter of ['ff_setSelected', 'ff_setSelected_Gil', 'gn_setCheckboxList']) {
    test(`${setter} accepts spaced CSV and preserves exact choice values`, async ({ page }) => {
        await open(page);
        const expected = ['Dimanche', 'Mercredicienne', 'Féminines'];
        for (const values of ['Dimanche,Mercredicienne,Féminines', 'Dimanche, Mercredicienne, Féminines', '  Dimanche ; Mercredicienne ; Féminines  ']) {
            await page.evaluate(({ setter, values }) => {
                document.querySelectorAll('input[type="checkbox"]').forEach(element => { element.checked = false; });
                window[setter]('Activites', values);
            }, { setter, values });
            expect(await checked(page, 'Activites')).toEqual(expected);
        }
        await page.evaluate(setter => window[setter]('Activites', ['Sortie du soir', 'Paris, France', 0, false]), setter);
        expect(await checked(page, 'Activites')).toEqual([...expected, 'Sortie du soir', 'Paris, France', '0', 'false']);
        await expect(page.locator('#Activites4')).not.toBeChecked();
        await page.evaluate(setter => window[setter]('Activites', 'Dimanche, Féminines', false), setter);
        expect(await checked(page, 'Activites')).toEqual(['Mercredicienne', 'Sortie du soir', 'Paris, France', '0', 'false']);
    });

    test(`${setter} handles absent and scalar values without selecting an empty choice`, async ({ page }) => {
        await open(page);
        await page.evaluate(setter => {
            window[setter]('Activites', null);
            window[setter]('Activites', undefined);
            window[setter]('Activites', [null, undefined]);
            window[setter]('Activites', []);
            window[setter]('Activites', 0);
            window[setter]('Activites', false);
        }, setter);
        expect(await checked(page, 'Activites')).toEqual(['0', 'false']);
        await expect(page.locator('#Activites8')).not.toBeChecked();
        await page.evaluate(setter => window[setter]('Activites', ''), setter);
        await expect(page.locator('#Activites8')).toBeChecked();
    });

    test(`${setter} changes radios and actual select options`, async ({ page }) => {
        await open(page);
        await page.evaluate(setter => {
            window[setter]('Radio', 'Féminines');
            window[setter]('List', 'Sortie du soir');
            window[setter]('Multi', 'Dimanche, Féminines');
        }, setter);
        expect(await checked(page, 'Radio')).toEqual(['Féminines']);
        expect(await selected(page, 'List')).toEqual(['Sortie du soir']);
        expect(await selected(page, 'Multi')).toEqual(['Dimanche', 'Féminines']);
        await page.evaluate(setter => {
            window[setter]('Multi', ['Paris, France']);
            window[setter]('Multi', 'Dimanche', false);
        }, setter);
        expect(await selected(page, 'Multi')).toEqual(['Féminines', 'Paris, France']);
    });
}

test('selection readers handle missing fields, radios and lists without leaking loop variables', async ({ page }) => {
    await open(page);
    const result = await page.evaluate(() => {
        document.querySelector('#Activites2').checked = true;
        document.querySelector('#Activites3').checked = true;
        document.querySelector('#Radio3').checked = true;
        document.querySelector('#Multi').options[2].selected = true;
        document.querySelector('#Multi').options[3].selected = true;
        window.i = 91;
        window.e = 'existing value';
        return {
            missing: ff_selectedValues('Missing'),
            missingCheckboxes: ff_selectedValuesCheckboxes('Missing'),
            checkboxes: ff_selectedValues('Activites'),
            checkboxReader: ff_selectedValuesCheckboxes('Activites'),
            radio: ff_selectedValues('Radio'),
            radioLogical: gn_getRadioValue('Radio'),
            radioHtml: gn_getRadioValue('ff_nm_Radio'),
            multi: ff_selectedValues('Multi'),
            checked: ff_checkedValue('Radio'),
            i: window.i,
            e: window.e,
        };
    });
    expect(result).toEqual({
        missing: '', missingCheckboxes: '', checkboxes: 'Féminines,Sortie du soir',
        checkboxReader: 'Féminines,Sortie du soir', radio: 'Sortie du soir',
        radioLogical: 'Sortie du soir', radioHtml: 'Sortie du soir',
        multi: 'Féminines,Sortie du soir', checked: 'Sortie du soir', i: 91, e: 'existing value',
    });
});

test('email library keeps string calls and applies Change actions for both field names', async ({ page }) => {
    await open(page);
    const result = await page.evaluate(() => {
        for (const id of ['Email', 'Alltricks_Email']) {
            const element = document.getElementById(id);
            element.value = ' TEST @EXAMPLE.ORG ';
            gn_format_email(element, 'change');
        }
        return [gn_format_email(' TEST @EXAMPLE.ORG '), document.getElementById('Email').value,
            document.getElementById('Alltricks_Email').value];
    });
    expect(result).toEqual(['test@example.org', 'test@example.org', 'test@example.org']);
});

for (const setter of ['ff_setChecked', 'gn_setChecked']) {
    test(`${setter} preserves numeric matching and explicit unchecking without leaking its group`, async ({ page }) => {
        await open(page);
        await page.evaluate(setter => {
            window.radiobuttons = 'existing group';
            window[setter]('Activites', 0);
            window[setter]('Activites', 'Féminines');
            window[setter]('Radio', 0);
        }, setter);
        expect(await checked(page, 'Activites')).toEqual(['Féminines', '0']);
        expect(await checked(page, 'Radio')).toEqual(['0']);
        await page.evaluate(setter => window[setter]('Activites', 0, false), setter);
        expect(await checked(page, 'Activites')).toEqual(['Féminines']);
        expect(await page.evaluate(() => window.radiobuttons)).toBe('existing group');
    });
}

test('gn_setSelected_NEW declines non-select fields and retains scalar option matching', async ({ page }) => {
    await open(page);
    const result = await page.evaluate(() => ({
        absent: gn_setSelected_NEW('Missing', 'Dimanche'),
        input: gn_setSelected_NEW('Email', 'Dimanche'),
        number: gn_setSelected_NEW('List', 0),
        selected: document.getElementById('List').value,
        unknown: gn_setSelected_NEW('List', 'Unknown'),
        retained: document.getElementById('List').value,
    }));
    expect(result).toEqual({ absent: false, input: false, number: true, selected: '0', unknown: false, retained: '0' });
});

test('GN formatters keep personal values out of the browser console by default', async ({ page }) => {
    await open(page);
    const messages = [];
    page.on('console', message => messages.push(message.text()));
    const result = await page.evaluate(() => {
        const element = document.getElementById('Email');
        element.value = ' PERSON @EXAMPLE.ORG ';
        gn_format_coordonnees(element);
        return {
            email: element.value,
            postal: gn_format_code_postal('78 180'),
            phone: gn_format_telephone('0612345678'),
            city: gn_format_ville('MONTIGNY'),
        };
    });
    expect(result).toEqual({ email: 'person@example.org', postal: '78180', phone: '06 12 34 56 78', city: 'Montigny' });
    expect(messages).toEqual([]);
});
