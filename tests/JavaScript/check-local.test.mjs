import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, readFileSync, readdirSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { resolve, join } from 'node:path';

const runner = resolve('scripts/check-local.mjs');
const env = { ...process.env };
delete env.NODE_TEST_CONTEXT;

test('local runner preserves failure codes and full output while bounding the summary', () => {
    const cwd = mkdtempSync(join(tmpdir(), 'bfng-local-check-'));
    try {
        const result = spawnSync(process.execPath, [runner, process.execPath, '-e',
            'console.log("first-line"); console.log("x".repeat(12000)); console.error("last-line"); process.exitCode = 7;'],
        { cwd, env, encoding: 'utf8' });
        assert.equal(result.status, 7);
        assert.match(result.stdout, /FAIL/);
        assert.ok(result.stderr.length < 8200);
        assert.match(result.stderr, /last-line/);
        const directory = readdirSync(join(cwd, 'test-results'))[0];
        const log = readFileSync(join(cwd, 'test-results', directory, 'output.log'), 'utf8');
        assert.match(log, /first-line/);
        assert.ok(log.includes('x'.repeat(12000)));
        assert.match(log, /last-line/);
        const success = spawnSync(process.execPath, [runner, process.execPath, '-e', 'console.log("ok")'], { cwd, env, encoding: 'utf8' });
        assert.equal(success.status, 0);
        assert.match(success.stdout, /PASS/);
        assert.equal(readdirSync(join(cwd, 'test-results')).length, 2);
        const missing = spawnSync(process.execPath, [runner, './nonexistent-command'], { cwd, env, encoding: 'utf8' });
        assert.equal(missing.status, 1);
        assert.match(missing.stdout, /FAIL/);
    } finally {
        rmSync(cwd, { recursive: true, force: true });
    }
});
