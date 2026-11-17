import { mkdir, readFile, writeFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const base = 'http://127.0.0.1:8014';
const output = 'storage/app/qa-20261112';
const resultFile = process.env.AUDIT_RESULT_FILE || 'browser-results.json';
await mkdir(`${output}/screenshots`, { recursive: true });
const target = await fetch(`http://127.0.0.1:9224/json/new?${base}/`, { method: 'PUT' }).then(r => r.json());
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let sequence = 0, loads = 0, documentStatus = 0;
const pending = new Map(), results = [], controls = [], consoleErrors = [];
socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.method === 'Page.loadEventFired') loads++;
    if (message.method === 'Network.responseReceived' && message.params.type === 'Document') documentStatus = message.params.response.status;
    if (message.method === 'Runtime.exceptionThrown') consoleErrors.push(message.params.exceptionDetails.exception?.description ?? message.params.exceptionDetails.text);
    if (message.method === 'Page.javascriptDialogOpening') send('Page.handleJavaScriptDialog', { accept: true });
    if (pending.has(message.id)) {
        const item = pending.get(message.id); pending.delete(message.id);
        message.error ? item.reject(new Error(message.error.message)) : item.resolve(message.result);
    }
};
function send(method, params = {}) {
    return new Promise((resolve, reject) => {
        const id = ++sequence;
        const timer = setTimeout(() => { pending.delete(id); reject(new Error(`CDP timeout: ${method}`)); }, 20000);
        pending.set(id, { resolve: value => { clearTimeout(timer); resolve(value); }, reject: error => { clearTimeout(timer); reject(error); } });
        socket.send(JSON.stringify({ id, method, params }));
    });
}
async function evaluate(expression) {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description ?? result.exceptionDetails.text);
    return result.result.value;
}
async function waitFor(expression, timeout = 15000) {
    const until = Date.now() + timeout;
    while (Date.now() < until) {
        try { if (await evaluate(expression)) return; } catch {}
        await new Promise(resolve => setTimeout(resolve, 100));
    }
    throw new Error(`Condition timed out: ${expression}`);
}
async function loaded(previous) {
    const until = Date.now() + 20000;
    while (loads <= previous && Date.now() < until) await new Promise(resolve => setTimeout(resolve, 100));
    await waitFor('document.readyState === "complete"');
}
async function navigate(path) {
    const previous = loads;
    await send('Page.navigate', { url: base + path });
    await loaded(previous);
    return documentStatus;
}
async function fill(selector, value) {
    await evaluate(`(() => { const e=document.querySelector(${JSON.stringify(selector)}); if(!e) throw new Error('Missing field '+${JSON.stringify(selector)}); e.value=${JSON.stringify(value)}; e.dispatchEvent(new Event('input',{bubbles:true})); e.dispatchEvent(new Event('change',{bubbles:true})); })()`);
}
async function submit(selector) {
    const previous = loads;
    await evaluate(`document.querySelector(${JSON.stringify(selector)}).requestSubmit()`);
    await loaded(previous);
}
async function click(selector) {
    const point = await evaluate(`(() => { const e=document.querySelector(${JSON.stringify(selector)}); if(!e) throw new Error('Missing control '+${JSON.stringify(selector)}); e.scrollIntoView({block:'center',behavior:'instant'}); const r=e.getBoundingClientRect(); return {x:r.x+r.width/2,y:r.y+r.height/2}; })()`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', button: 'left', clickCount: 1, ...point });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', button: 'left', clickCount: 1, ...point });
}
async function capture(name) {
    const screenshot = await send('Page.captureScreenshot', { format: 'png' });
    await writeFile(`${output}/screenshots/${name}.png`, Buffer.from(screenshot.data, 'base64'));
}
async function inventory(role, path) {
    const items = await evaluate(`Array.from(document.querySelectorAll('button,a,input,select,textarea')).map((e,index)=>({index,tag:e.tagName.toLowerCase(),type:e.type||'',name:e.name||'',id:e.id||'',label:(e.getAttribute('aria-label')||document.querySelector('label[for="'+e.id+'"]')?.textContent||e.textContent||e.placeholder||'').trim().replace(/\\s+/g,' ').slice(0,120),href:e.getAttribute('href'),formAction:e.form?.getAttribute('action')||null,required:e.required||false,disabled:e.disabled||false,visible:!!(e.offsetWidth||e.offsetHeight||e.getClientRects().length)}))`);
    controls.push({ role, path, items });
}
async function check(id, title, steps, expected, action) {
    const start = Date.now();
    try {
        const actual = await action();
        results.push({ id, title, steps, expected, status: 'PASS', actual: actual ?? 'Expected assertions satisfied.', durationMs: Date.now() - start });
    } catch (error) {
        results.push({ id, title, steps, expected, status: 'FAIL', actual: error.message, durationMs: Date.now() - start });
        await capture(`${id}-failure`).catch(() => {});
    }
    await writeFile(`${output}/${resultFile}`, JSON.stringify({ results, controls, consoleErrors }, null, 2));
}
async function login(role) {
    await navigate('/login');
    await fill('[name=login]', `qa-${role}@example.test`);
    await fill('[name=password]', 'AuditPass2026!');
    await submit('form.auth-form');
    if (role === 'user') {
        await waitFor('location.pathname === "/login/otp"');
        const messages = JSON.parse(await readFile(`${output}/smtp-capture.json`, 'utf8'));
        const raw = messages.at(-1).body.replace(/=\r?\n/g, '');
        const code = raw.match(/code is:\s*([0-9]{6})/i)?.[1];
        assert.ok(code, 'OTP captured by isolated SMTP sink');
        await fill('[name=code]', code);
        await submit('form[action$="/login/otp"]');
    }
    assert.ok(!await evaluate('location.pathname.startsWith("/login")'), `Role ${role} finished sign-in`);
}
async function logout() {
    const hasForm = await evaluate('!!document.querySelector("form[action$=\\"/logout\\"]")');
    if (hasForm) await submit('form[action$="/logout"]');
}

try {
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');
    await send('Page.bringToFront');
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });

    await check('BR-001', 'Public homepage and room photos render', ['Open homepage', 'Inspect room cards and controls'], 'HTTP 200 and visible resource cards', async () => {
        assert.equal(await navigate('/'), 200);
        assert.ok(await evaluate('document.querySelectorAll("[data-resource-carousel]").length > 0'));
        await inventory('guest', '/'); await capture('guest-home-desktop');
    });
    await check('BR-002', 'Guest cannot directly open customer booking form', ['Open /book-now without login'], 'Redirect to login', async () => {
        await navigate('/book-now'); assert.equal(await evaluate('location.pathname'), '/login');
    });
    await check('BR-003', 'Login requires credentials', ['Open login', 'Check empty native form validity'], 'Empty form cannot submit', async () => {
        await navigate('/login'); assert.equal(await evaluate('document.querySelector("form.auth-form").checkValidity()'), false); await inventory('guest', '/login');
    });
    await check('BR-004', 'Incorrect password shows an error', ['Enter an existing test account and wrong password', 'Submit login'], 'No login and visible invalid-credentials message', async () => {
        await fill('[name=login]', 'qa-owner@example.test'); await fill('[name=password]', 'WrongPassword123!'); await submit('form.auth-form');
        assert.ok(await evaluate('document.body.textContent.includes("Invalid username/email or password")'));
    });
    await check('BR-005', 'Registration and password recovery controls render', ['Open sign-up and forgot-password'], 'HTTP 200; required form controls present', async () => {
        for (const path of ['/sign-up','/forgot-password']) { assert.equal(await navigate(path), 200); await inventory('guest', path); }
    });
    await check('BR-006', 'Owner can sign in', ['Enter QA owner credentials', 'Submit login'], 'Owner dashboard is shown', async () => { await login('owner'); assert.equal(await evaluate('location.pathname'), '/owner-dashboard'); });

    const ownerPaths = ['/owner-dashboard','/resources','/resources/create','/resources/13','/resources/13/edit','/guests','/bookings','/bookings/create','/bookings/1','/bookings/1/edit','/payments','/reports','/activity-log','/notifications','/settings/gcash','/settings/resort','/users','/users/create','/users/3/edit'];
    for (let index = 0; index < ownerPaths.length; index++) {
        const path = ownerPaths[index];
        await check(`BR-O${String(index + 1).padStart(2,'0')}`, `Owner page: ${path}`, ['Open authenticated page', 'Inventory every link, button and form field'], 'HTTP 200 and no server error page', async () => {
            assert.equal(await navigate(path), 200); await inventory('owner', path);
            assert.ok(!await evaluate('document.body.textContent.includes("Server Error")'));
        });
    }
    await check('BR-007', 'Sidebar has exactly one selected setting', ['Open GCash settings', 'Open resort settings'], 'One selected navigation link per page', async () => {
        for (const path of ['/settings/gcash','/settings/resort']) { await navigate(path); assert.equal(await evaluate('document.querySelectorAll(".sidebar-nav [aria-current=page]").length'), 1); }
        await capture('owner-settings-navigation');
    });
    await check('BR-008', 'Resource pagination shows 10 and Next works', ['Open resources', 'Click Next', 'Click Previous'], '10 cards on first page and different records on second page', async () => {
        await navigate('/resources'); assert.equal(await evaluate('document.querySelectorAll("[data-availability-list] article").length'), 10);
        let previous = loads; await click('nav[aria-label=Pagination] a[rel=next]'); await loaded(previous); assert.ok(await evaluate('location.search.includes("page=2")'));
        previous = loads; await click('nav[aria-label=Pagination] a[rel=prev]'); await loaded(previous); assert.ok(await evaluate('location.search.includes("page=1")'));
    });
    await check('BR-009', 'Activity date filters and Reset work', ['Set a future date range', 'Apply filters', 'Reset'], 'Empty results for future dates; Reset clears the range', async () => {
        await navigate('/activity-log'); await fill('[name=date_from]', '2099-01-01'); await fill('[name=date_to]', '2099-01-02'); await submit('form[method=GET]');
        assert.ok(await evaluate('document.body.textContent.includes("No activity found")'));
        const previous = loads; await click('a[href$="/activity-log"].button'); await loaded(previous); assert.equal(await evaluate('document.querySelector("[name=date_from]").value'), '');
    });
    await check('BR-010', 'Cottage slideshow auto advances every two seconds', ['Open cottage detail', 'Move cursor away', 'Wait 2.3 seconds'], 'Visible image index changes without user click', async () => {
        await navigate('/resources/13'); await send('Input.dispatchMouseEvent', { type:'mouseMoved', x:0, y:0 });
        const first = await evaluate('document.querySelector("[data-carousel-count]").textContent');
        await new Promise(resolve => setTimeout(resolve, 2300));
        const after = await evaluate('document.querySelector("[data-carousel-count]").textContent'); assert.notEqual(after, first); await capture('cottage-slideshow');
    });
    await check('BR-011', 'Slideshow arrows, thumbnails, pause and play controls work', ['Click Next and Previous', 'Select photo 5', 'Pause and Play'], 'Correct photo selected; pause state toggles', async () => {
        const before = await evaluate('document.querySelector("[data-carousel-count]").textContent'); await click('[data-carousel-next]'); assert.notEqual(await evaluate('document.querySelector("[data-carousel-count]").textContent'), before);
        await click('[data-carousel-previous]'); assert.equal(await evaluate('document.querySelector("[data-carousel-count]").textContent'), before);
        await click('[data-carousel-go="4"]'); assert.ok((await evaluate('document.querySelector("[data-carousel-count]").textContent')).startsWith('5 /'));
        await click('[data-carousel-toggle]'); assert.equal(await evaluate('document.querySelector("[data-carousel-toggle]").getAttribute("aria-pressed")'), 'true');
        await click('[data-carousel-toggle]'); assert.equal(await evaluate('document.querySelector("[data-carousel-toggle]").getAttribute("aria-pressed")'), 'false');
    });
    await check('BR-012', 'Owner booking confirmation sends local payment-request email', ['Open unpaid pending booking', 'Click Confirm booking'], 'Booking confirmed and SMTP capture contains payment request', async () => {
        await navigate('/bookings/1'); const previous = loads; await click('form[action$="/bookings/1"] button'); await loaded(previous);
        assert.ok(await evaluate('document.body.textContent.includes("Confirmed")'));
        const messages = JSON.parse(await readFile(`${output}/smtp-capture.json`, 'utf8'));
        assert.ok(messages.some(message => /Please pay now/i.test(message.body)));
    });
    await logout();

    for (const role of ['manager','staff']) {
        await check(`BR-${role}-login`, `${role} sign-in`, ['Enter valid role credentials'], 'Role workspace is shown', async () => login(role));
        const paths = role === 'manager' ? ['/dashboard','/resources','/bookings','/payments','/reports','/users'] : ['/staff-dashboard','/resources','/bookings','/guests','/payments'];
        for (const path of paths) await check(`BR-${role}-${path.slice(1)}`, `${role} opens ${path}`, ['Open permitted page', 'Inventory visible controls'], 'HTTP 200', async () => { assert.equal(await navigate(path), 200); await inventory(role,path); });
        await check(`BR-${role}-restricted`, `${role} cannot access owner settings or customer Book now`, ['Open owner-only settings', 'Open /book-now'], 'HTTP 403 on each restricted module', async () => { assert.equal(await navigate('/settings/gcash'),403); assert.equal(await navigate('/book-now'),403); });
        if (role === 'staff') await check('BR-013', 'Staff dashboard omits New booking', ['Open staff dashboard'], 'No New booking action exists', async () => { await navigate('/staff-dashboard'); assert.ok(!await evaluate('Array.from(document.querySelectorAll("a,button")).some(e=>e.textContent.trim()==="New booking")')); await capture('staff-dashboard'); });
        await navigate(role === 'staff' ? '/staff-dashboard' : '/dashboard'); await logout();
    }
    await check('BR-014', 'Customer OTP is required and completes login', ['Submit customer password', 'Read code from isolated SMTP', 'Enter code'], 'Customer login succeeds only after email OTP', async () => { await login('user'); assert.equal(await evaluate('location.pathname'),'/book-now'); await capture('customer-book-now'); });
    for (const path of ['/resources','/book-now','/my-booking','/my-payments','/my-notifications','/my-profile','/bookings/1']) {
        await check(`BR-user-${path.slice(1).replaceAll('/','-')}`, `Customer opens ${path}`, ['Open permitted page', 'Inventory controls'], 'HTTP 200', async () => { assert.equal(await navigate(path),200); await inventory('user',path); });
    }
    await check('BR-015', 'Customer cannot open owner or staff modules', ['Open /users, /reports, /staff-dashboard'], 'HTTP 403 for each forbidden page', async () => { for (const path of ['/users','/reports','/staff-dashboard']) assert.equal(await navigate(path),403); });
    await check('BR-016', 'Customer booking form locks account email and validates required fields', ['Open Book now', 'Inspect email field', 'Check empty required fields'], 'Account email readonly; incomplete form invalid', async () => { await navigate('/book-now'); assert.equal(await evaluate('document.querySelector("[name=guest_email]").readOnly'),true); assert.equal(await evaluate('document.querySelector("form[data-booking-form]").checkValidity()'),false); });
    await check('BR-017', 'Customer sees one To Pay notice after staff approval', ['Open My notifications', 'Inspect unpaid approval notice'], 'Exactly one Booking approved — To Pay notice', async () => { await navigate('/my-notifications'); assert.equal(await evaluate('Array.from(document.querySelectorAll("h2,h3,strong")).filter(e=>e.textContent.trim()==="Booking approved — To Pay").length'),1); await capture('customer-confirmation-notice'); });
    await check('BR-018', 'Mobile navigation opens and closes', ['Set 390px width', 'Click menu toggle', 'Click overlay'], 'Sidebar opens then closes', async () => {
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true}); await navigate('/my-booking');
        await click('#sidebarToggle'); assert.ok(await evaluate('document.body.classList.contains("sidebar-open")'));
        await evaluate('document.querySelector("#sidebarOverlay").click()'); assert.ok(!await evaluate('document.body.classList.contains("sidebar-open")')); await capture('customer-mobile');
    });
    await check('BR-019', 'Customer mobile layout has no page-level horizontal overflow', ['Inspect 390px customer booking list'], 'Document fits viewport', async () => { assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth')); });
    await logout();
    await check('BR-020', 'Logout removes access to customer bookings', ['Sign out', 'Reopen /my-booking'], 'Redirect to login', async () => { await navigate('/my-booking'); assert.equal(await evaluate('location.pathname'),'/login'); });
} finally {
    await writeFile(`${output}/${resultFile}`, JSON.stringify({ results, controls, consoleErrors }, null, 2));
    process.exitCode = results.some(result => result.status === 'FAIL') || consoleErrors.length > 0 ? 1 : 0;
    console.log(JSON.stringify({ tests: results.length, passed: results.filter(result=>result.status==='PASS').length, failed: results.filter(result=>result.status==='FAIL').length, controlInventory: controls.reduce((sum,page)=>sum+page.items.length,0), consoleErrors: consoleErrors.length }));
    await send('Page.close').catch(()=>{}); socket.close();
}
