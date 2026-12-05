// A headless Chrome over the DevTools protocol, to run audio code in the browser's own engine:
// the same MP3 decoder and Web Audio graph the games use. Set CHROME_PATH if Chrome is elsewhere.
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

const CANDIDATES = [
    process.env.CHROME_PATH,
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    '/usr/bin/google-chrome',
    '/usr/bin/chromium',
];

export async function openChrome({ port = 9351 } = {}) {
    const binary = CANDIDATES.find((p) => p && fs.existsSync(p));
    if (!binary) throw new Error('Google Chrome not found: set CHROME_PATH');
    const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'orange-audio-'));
    const proc = spawn(binary, ['--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`,
        '--autoplay-policy=no-user-gesture-required', '--no-first-run', 'about:blank'], { stdio: 'ignore' });
    let list = null;
    for (let i = 0; i < 80 && !list; i++) {
        try {
            list = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
        } catch {
            await new Promise((r) => setTimeout(r, 250));
        }
    }
    if (!list) throw new Error(`Chrome did not open its debugging port ${port}`);
    const ws = new WebSocket(list.find((t) => t.type === 'page').webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });
    let id = 0;
    const pending = new Map();
    ws.onmessage = (m) => {
        const d = JSON.parse(m.data);
        if (d.id && pending.has(d.id)) {
            pending.get(d.id)(d);
            pending.delete(d.id);
        }
    };
    const send = (method, params = {}) => new Promise((resolve) => {
        const i = ++id;
        pending.set(i, resolve);
        ws.send(JSON.stringify({ id: i, method, params }));
    });

    return {
        /** Evaluates an expression in the page and returns its (awaited) value. */
        async evaluate(expression) {
            const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
            if (r.error) throw new Error(JSON.stringify(r.error));
            if (r.result.exceptionDetails) throw new Error(JSON.stringify(r.result.exceptionDetails).slice(0, 2000));
            return r.result.result.value;
        },
        /** Loads a script file into the page. */
        async load(file) {
            return this.evaluate(fs.readFileSync(file, 'utf8'));
        },
        close() {
            ws.close();
            proc.kill();
            setTimeout(() => fs.rmSync(profile, { recursive: true, force: true }), 500);
        },
    };
}
