import { spawn } from 'node:child_process';
import { createWriteStream } from 'node:fs';
import { mkdir, mkdtemp } from 'node:fs/promises';
import { resolve, join } from 'node:path';

// Explicit commands keep test selection reviewable; never infer dependency coverage.
const [command, ...args] = process.argv.slice(2);
if (!command) {
    console.error('Usage: npm run check:local -- <command> [arguments...]');
    process.exitCode = 2;
} else {
    await mkdir('test-results', { recursive: true });
    const directory = await mkdtemp(resolve('test-results/local-'));
    const logPath = join(directory, 'output.log');
    const log = createWriteStream(logPath, { mode: 0o600 });
    const started = Date.now();
    let tail = '';
    const child = spawn(command, args, { shell: false, stdio: ['inherit', 'pipe', 'pipe'] });
    function record(chunk) {
        log.write(chunk);
        tail = (tail + chunk.toString()).slice(-8000);
    }
    child.stdout.on('data', record);
    child.stderr.on('data', record);
    child.on('error', (error) => record(Buffer.from(`${error.message}\n`)));
    log.on('error', (error) => {
        console.error(`Cannot write test log: ${error.message}`);
        child.kill();
        process.exitCode = 1;
    });
    child.on('close', (code, signal) => {
        log.end();
        const passed = code === 0 && !process.exitCode;
        console.log(`${passed ? 'PASS' : 'FAIL'} (${((Date.now() - started) / 1000).toFixed(1)}s): ${JSON.stringify([command, ...args])}`);
        console.log(`Full output: ${logPath}`);
        if (!passed) {
            console.error(tail.split('\n').slice(-25).join('\n'));
            if (signal) console.error(`Terminated by ${signal}`);
        }
        process.exitCode = passed ? 0 : (code > 0 ? code : 1);
    });
}
