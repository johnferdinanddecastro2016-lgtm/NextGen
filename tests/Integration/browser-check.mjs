import { mkdir, writeFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

// Attach only to the dedicated local headless browser, never a user's normal profile.
const target = await fetch('http://127.0.0.1:9223/json/new?http://127.0.0.1:8012/', { method: 'PUT' }).then(r => r.json());
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let sequence = 0;
const pending = new Map();
socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.id && pending.has(message.id)) {
        const item = pending.get(message.id);
        pending.delete(message.id);
        message.error ? item.reject(new Error(message.error.message)) : item.resolve(message.result);
    }
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    pending.set(id, { resolve, reject });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
    return result.result.value;
};
const waitFor = async expression => {
    const deadline = Date.now() + 45000;
    while (Date.now() < deadline) {
        if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 150));
    }
    throw new Error(`Browser condition timed out: ${expression}`);
};
await mkdir('storage/framework/testing/screenshots', { recursive: true });
const capture = async name => {
    const result = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await writeFile(`storage/framework/testing/screenshots/${name}.png`, Buffer.from(result.data, 'base64'));
};
const checks = [];
try {
    await send('Page.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
    await waitFor(`document.querySelector('h2')?.textContent === 'Welcome back'`);
    assert.equal(await evaluate(`document.querySelector('input[name="password"]').type`), 'password');
    assert.equal(await evaluate(`document.documentElement.scrollWidth <= innerWidth`), true);
    await capture('login-desktop');
    checks.push('Desktop login renders at 1440×1000 with no horizontal overflow.');

    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: true });
    await evaluate('new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))');
    assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true);
    await capture('login-mobile');
    checks.push('Mobile login renders at 390×844 with no horizontal overflow.');

    await evaluate(`Array.from(document.querySelectorAll('button')).find(button => button.textContent.trim() === 'Browse the resort').click()`);
    await waitFor(`!!document.querySelector('#spaces') && !document.querySelector('[aria-label="Loading"]')`);
    assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true);
    assert.equal(await evaluate(`!!document.querySelector('input[type="date"]')`), true);
    await capture('resort-mobile');
    checks.push('Public resort navigation and date filters render on mobile.');

    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
    await evaluate('new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)))');
    assert.equal(await evaluate('document.documentElement.scrollWidth <= innerWidth'), true);
    await capture('resort-desktop');
    checks.push('Public resort renders at desktop width without horizontal overflow.');
    console.log(JSON.stringify({ result: 'passed', checks, screenshots: 'storage/framework/testing/screenshots', scope: 'Read-only public browser checks; no booking/payment/application record mutations.' }, null, 2));
} finally {
    await send('Page.close');
    socket.close();
}
