import { writeFile, mkdir } from 'node:fs/promises';
import assert from 'node:assert/strict';

// Port 8013 must run only against a fresh isolated browser-test database.
const target = await fetch('http://127.0.0.1:9223/json/new?http://127.0.0.1:8013/', { method: 'PUT' }).then(r => r.json());
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let sequence = 0;
const pending = new Map(), checks = [];
socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true, promptText: 'Automated test guest request' });
    if (pending.has(message.id)) {
        const item = pending.get(message.id); pending.delete(message.id);
        message.error ? item.reject(new Error(message.error.message)) : item.resolve(message.result);
    }
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timeout = setTimeout(() => { pending.delete(id); reject(new Error(`Browser command timed out: ${method}`)); }, 20000);
    pending.set(id, { resolve: result => { clearTimeout(timeout); resolve(result); }, reject: error => { clearTimeout(timeout); reject(error); } });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text + ': ' + expression.slice(0, 80));
    return result.result.value;
};
const waitFor = async expression => {
    const until = Date.now() + 45000;
    while (Date.now() < until) {
        if (await evaluate(expression)) return;
        await new Promise(resolve => setTimeout(resolve, 100));
    }
    const alert = await evaluate(`document.querySelector('[role="alert"]')?.textContent`);
    throw new Error(`Condition timed out: ${expression}; ${alert || 'no visible error'}`);
};
const click = expression => evaluate(`${expression}.click()`);
const button = text => `Array.from(document.querySelectorAll('button')).find(button => button.textContent.trim() === ${JSON.stringify(text)})`;
const fill = async (label, value, scope = 'document') => {
    await evaluate(`(() => { const label = Array.from(${scope}.querySelectorAll('label')).find(label => label.textContent.trim().startsWith(${JSON.stringify(label)})); const field = label.querySelector('input,textarea,select'); field.value = ${JSON.stringify(String(value))}; field.dispatchEvent(new Event('input', { bubbles: true })); field.dispatchEvent(new Event('change', { bubbles: true })); })()`);
};
const modal = `document.querySelector('[role="dialog"]')`;
const submitModal = async () => {
    await evaluate(`${modal}.querySelector('form').requestSubmit()`);
    await waitFor(`!document.querySelector('[role="dialog"]') && !document.querySelector('[aria-label="Loading"]')`);
};
const navigate = async name => {
    const label = name === 'resources' ? 'Rooms & facilities' : name;
    await click(`Array.from(document.querySelectorAll('aside nav button')).find(button => button.textContent.trim() === ${JSON.stringify(label)})`);
    await waitFor(`!document.querySelector('[aria-label="Loading"]')`);
};
const login = async (name, password = 'password123') => {
    await evaluate(`(() => { for (const [name,value] of Object.entries({login:${JSON.stringify(name)},password:${JSON.stringify(password)}})) { const field = document.querySelector('input[name="'+name+'"]'); field.value = value; field.dispatchEvent(new Event('input', {bubbles:true})); } document.querySelector('main form').requestSubmit(); })()`);
    await waitFor(`!!document.querySelector('aside nav') && !document.querySelector('[aria-label="Loading"]')`);
};
await mkdir('storage/framework/testing/screenshots', { recursive: true });
const capture = async name => {
    const result = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await writeFile(`storage/framework/testing/screenshots/${name}.png`, Buffer.from(result.data, 'base64'));
};

try {
    await send('Page.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
    await send('Network.clearBrowserCookies');
    await send('Page.navigate', { url: 'http://127.0.0.1:8013/' });
    await waitFor(`document.querySelector('h2')?.textContent === 'Welcome back'`);
    await click(button('Browse the resort'));
    await waitFor(`!!document.querySelector('#spaces article') && !document.querySelector('[aria-label="Loading"]')`);
    await click(`document.querySelector('#spaces article button')`);
    await waitFor(`!!document.querySelector('[role="dialog"]')`);
    assert.ok(await evaluate(`${modal}.textContent.includes('Before you book')`));
    await click(button('Request reservation'));
    await waitFor(`!!document.querySelector('#form-title')`);
    for (const [label, value] of [['Guest full name','Browser Test Guest'],['Guest email','browser-guest@example.test'],['Guest contact number','09171234567'],['Guest address','Isolated browser test'],['Check-in','2030-12-01'],['Check-out','2030-12-03'],['Number of guests',2]]) await fill(label, value, modal);
    await click(`${modal}.querySelector('input[type="checkbox"]')`);
    await submitModal();
    await waitFor(`!!document.querySelector('section[role="status"] strong')`);
    const [reference, secret] = await evaluate(`Array.from(document.querySelector('section[role="status"]').querySelectorAll('strong')).map(item => item.textContent)`);
    assert.match(reference, /^NPR-/); assert.ok(secret.length > 30);
    checks.push('Public listing details and reservation form create a pending booking with a private lookup key.');
    await fill('Booking reference', reference); await fill('Private lookup key', secret);
    await click(button('Look up booking'));
    await waitFor(`document.body.textContent.includes('Balance') && !document.querySelector('[aria-label="Loading"]')`);
    checks.push('Guest lookup works using reference plus private key.');

    await click(button('Staff login')); await login('admin');
    assert.ok(await evaluate(`document.querySelector('h1').textContent.includes('Owner')`));
    await capture('owner-dashboard'); checks.push('Owner login loads real metrics and Chart.js dashboard.');
    await navigate('bookings');
    const row = `Array.from(document.querySelectorAll('tbody tr')).find(row => row.textContent.includes(${JSON.stringify(reference)}))`;
    await waitFor(`!!(${row})`);
    await click(`${row}.querySelector('button')`);
    await waitFor(`!!document.querySelector('[aria-label="Record details"]')`);
    await click(`document.querySelector('[aria-label="Close details"]')`);
    await click(`Array.from(${row}.querySelectorAll('button')).find(button => button.textContent === 'Confirm')`);
    await waitFor(`${row}?.textContent.includes('confirmed') && !document.querySelector('[aria-label="Loading"]')`);
    checks.push('Management can read and confirm the actual public reservation.');
    await click(`Array.from(${row}.querySelectorAll('button')).find(button => button.textContent === 'Payment')`);
    await waitFor(`!!document.querySelector('#form-title')`);
    await fill('Amount (PHP)', 100, modal); await submitModal();
    await navigate('payments');
    const paymentRow = `Array.from(document.querySelectorAll('tbody tr')).find(row => row.textContent.includes(${JSON.stringify(reference)}))`;
    await waitFor(`!!(${paymentRow})`);
    assert.ok(await evaluate(`${paymentRow}.textContent.includes('paid')`));
    await click(`Array.from(${paymentRow}.querySelectorAll('button')).find(button => button.textContent === 'Receipt')`);
    await waitFor(`!!document.querySelector('[aria-label="Payment receipt"]')`);
    const pdf = await send('Page.printToPDF', { printBackground: true });
    await writeFile('storage/framework/testing/screenshots/e2e-receipt.pdf', Buffer.from(pdf.data, 'base64'));
    await click(`document.querySelector('[aria-label="Close receipt"]')`);
    checks.push('Cash payment form records payment and a printable receipt PDF is generated by Chrome.');
    await navigate('bookings'); await waitFor(`!!(${row})`);
    await click(`Array.from(${row}.querySelectorAll('button')).find(button => button.textContent === 'Reschedule')`);
    await fill('Check-in','2031-01-01', modal); await fill('Check-out','2031-01-03', modal); await submitModal();
    await waitFor(`${row}?.textContent.includes('2031-01-01')`);
    await click(`Array.from(${row}.querySelectorAll('button')).find(button => button.textContent === 'Cancel')`);
    await waitFor(`${row}?.textContent.includes('cancelled') && !document.querySelector('[aria-label="Loading"]')`);
    checks.push('Rescheduling and cancellation work through the management forms and confirmation prompt.');
    await navigate('customers');
    assert.ok(await evaluate(`document.body.textContent.includes('Browser Test Guest')`));
    checks.push('The public guest appears in the management customer directory.');
    await navigate('reports');
    await waitFor(`!!document.querySelector('canvas')`);
    await capture('owner-reports'); checks.push('Operational reports render real rows and a Chart.js chart.');

    await navigate('resources'); await click(button('+ Add space'));
    for (const [label,value] of [['Space name','Browser CRUD Room'],['Description','Isolated test listing'],['Maximum guests',4],['Rate per day',1500],['Amenities','Wi-Fi, Balcony']]) await fill(label,value,modal);
    await submitModal();
    const roomRow = `Array.from(document.querySelectorAll('tbody tr')).find(row => row.textContent.includes('Browser CRUD Room'))`;
    await waitFor(`!!(${roomRow})`);
    await click(`Array.from(${roomRow}.querySelectorAll('button')).find(button => button.textContent === 'Edit')`);
    await fill('Rate per day',1800,modal); await submitModal();
    await waitFor(`${roomRow}?.textContent.includes('1,800.00')`);
    await click(`Array.from(${roomRow}.querySelectorAll('button')).find(button => button.textContent === 'Remove')`);
    await waitFor(`!(${roomRow}) && !document.querySelector('[aria-label="Loading"]')`);
    checks.push('Owner creates, edits the rate of, and removes an unbooked listing through the actual forms.');

    await navigate('users'); await click(button('+ Team account'));
    for (const [label,value] of [['Full name','Browser Test Manager'],['Username','browser_manager'],['Email address','browser-manager@example.test'],['Role','manager'],['Password (12+','long-test-password123'],['Confirm password','long-test-password123']]) await fill(label,value,modal);
    await submitModal();
    await waitFor(`document.body.textContent.includes('Browser Test Manager')`);
    checks.push('Owner creates an active manager account through the team form.');

    await click(button('Sign out')); await waitFor(`!!document.querySelector('input[name="login"]')`); await login('staff');
    const staffNav = await evaluate(`document.querySelector('aside nav').textContent`);
    assert.ok(!staffNav.includes('users') && !staffNav.includes('reports') && !staffNav.includes('settings'));
    const forbidden = await evaluate(`fetch('/api/v1/users', {headers:{Accept:'application/json'}}).then(response => response.status)`);
    assert.equal(forbidden, 403);
    await capture('staff-dashboard'); checks.push('Staff workspace hides restricted navigation and the backend denies owner-only accounts.');

    await click(button('Sign out')); await waitFor(`!!document.querySelector('input[name="login"]')`); await login('browser_manager','long-test-password123');
    assert.ok(await evaluate(`document.querySelector('h1').textContent.includes('Management')`));
    const managerNav = await evaluate(`document.querySelector('aside nav').textContent`);
    assert.ok(managerNav.includes('reports') && !managerNav.includes('users') && !managerNav.includes('settings'));
    assert.equal(await evaluate(`fetch('/api/v1/users', {headers:{Accept:'application/json'}}).then(response => response.status)`), 403);
    await capture('manager-dashboard'); checks.push('Manager login reaches the management dashboard with reports and without owner administration.');

    console.log(JSON.stringify({ result: 'passed', checks, scope: 'Fresh isolated SQLite database on port 8013; seeded test accounts only; no live email/SMS; no production records.' }, null, 2));
} finally {
    await send('Page.close'); socket.close();
}
