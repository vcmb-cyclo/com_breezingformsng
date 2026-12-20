import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { submitLogin } from './login.mjs';

// Real accounts against the real checks: who may open each dashboard screen and run its actions.
const ADMIN = 'administrator/index.php';
const DASHBOARD = `${ADMIN}?option=com_breezingformsng&task=dashboard.display&view=dashboard`;
const SCREENS = ['statistics', 'libraries', 'trash', 'log', 'mcp', 'extensions', 'audit', 'tools'];

const container = process.env.BFNG_E2E_CONTAINER;
const password = `Aa1!${randomBytes(12).toString('hex')}`;
const suffix = randomBytes(4).toString('hex');
const user = (profile) => `bfng_access_${profile}_${suffix}`;

const database = (...args) => execFileSync('docker', ['exec', '-i', container, 'php', '--', ...args], {
    input: readFileSync(new URL('./db.php', import.meta.url)),
}).toString();
const joomla = (...args) => execFileSync('docker', ['exec', '-u', 'www-data', container, 'php', '/var/www/html/cli/joomla.php', ...args]);

let originalRules;
const created = [];

test.beforeAll(() => {
    originalRules = database('access-profiles').trim();

    for (const [profile, group] of [['manage', 'Author'], ['code', 'Editor'], ['config', 'Manager']]) {
        joomla('user:add', `--username=${user(profile)}`, `--name=${user(profile)}`, `--password=${password}`,
            `--email=${user(profile)}@example.invalid`, `--usergroup=${group}`);
        created.push(user(profile));
    }
});

test.afterAll(() => {
    for (const username of created) {
        joomla('user:delete', `--username=${username}`, '--no-interaction');
    }

    if (originalRules) {
        database('access-profiles-restore', originalRules);
    }
});

async function signIn(browser, profile) {
    const page = await browser.newPage();
    await page.route('**/plg_system_guidedtours/**', (route) => route.abort());
    await page.goto(ADMIN);
    await submitLogin(page, user(profile), password);

    return page;
}

const status = async (page, url) => (await page.request.get(url)).status();

// The read-only action of the audit screen, posted with the token of the session.
async function auditSummary(page) {
    await page.goto(ADMIN);
    const token = await page.evaluate(() => Joomla.getOptions('csrf.token'));

    return (await page.request.post(`${ADMIN}?option=com_breezingformsng&task=dashboard.auditSummary&format=json`, {
        form: { [token]: '1' },
    })).status();
}

for (const profile of ['manage', 'code']) {
    test(`without the configuration right (${profile}), no configuration screen or action opens`, async ({ browser }) => {
        const page = await signIn(browser, profile);

        try {
            for (const layout of SCREENS) {
                expect.soft(await status(page, `${DASHBOARD}&layout=${layout}`), layout).toBe(403);
            }

            // Every task of the dashboard shares the guard of this one.
            expect(await auditSummary(page)).toBe(403);
            expect(await status(page, `${DASHBOARD}&layout=help&tmpl=component`)).toBe(200);
            expect(await status(page, DASHBOARD)).toBe(profile === 'code' ? 200 : 403);

            if (profile === 'code') {
                await page.goto(DASHBOARD);
                await expect(page.locator('#bf-tools-development .bf-tile')).toHaveCount(3);
                await expect(page.locator('#bf-tools-maintenance, #bf-tools-information')).toHaveCount(0);
                await expect(page.locator('a[href*="layout=extensions"]')).toHaveCount(0);
            }
        } finally {
            await page.close();
        }
    });
}

test('with the configuration right, every screen and action opens', async ({ browser }) => {
    const page = await signIn(browser, 'config');

    try {
        for (const layout of SCREENS.filter((name) => name !== 'tools')) {
            expect.soft(await status(page, `${DASHBOARD}&layout=${layout}`), layout).toBe(200);
        }

        expect(await auditSummary(page)).toBe(200);
        await page.goto(DASHBOARD);
        await expect(page.locator('#bf-tools-maintenance')).toBeVisible();
        await expect(page.locator('#bf-tools-development')).toHaveCount(0);
        await expect(page.locator('#toolbar a[href*="layout=extensions"]')).toBeVisible();
    } finally {
        await page.close();
    }
});
