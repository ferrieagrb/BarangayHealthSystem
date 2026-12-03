// Run after exporting AppearancePreferencesTest fixtures with their response
// headers. Uses native Node WebSocket and an isolated Edge CDP endpoint.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const fixtures = process.env.BHEAMS_SECURITY_FIXTURES;
if (!fixtures) throw Error('Set BHEAMS_SECURITY_FIXTURES to the exported fixture directory.');
const endpoint = process.env.BHEAMS_CDP || 'http://127.0.0.1:9337';
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));

async function connect() {
    const target = await (await fetch(endpoint + '/json/new?about:blank', { method: 'PUT' })).json();
    const socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let id = 0;
    const pending = new Map();
    const errors = [];
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.id) {
            const promise = pending.get(message.id);
            pending.delete(message.id);
            message.error ? promise.reject(Error(message.error.message)) : promise.resolve(message.result);
        } else if (message.method === 'Runtime.exceptionThrown') {
            errors.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
        }
    };
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const number = ++id;
        pending.set(number, { resolve, reject });
        socket.send(JSON.stringify({ id: number, method, params }));
    });
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
        return result.result.value;
    };
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Page.addScriptToEvaluateOnNewDocument', { source: `window.__violations=[];document.addEventListener('securitypolicyviolation',event=>window.__violations.push({directive:event.effectiveDirective,blocked:event.blockedURI,sample:event.sample}));` });
    return { send, evaluate, errors, close: async () => { await send('Page.close'); socket.close(); } };
}

(async () => {
    let origin;
    const server = http.createServer((request, response) => {
        const url = new URL(request.url, origin);
        // Calendar fixtures have no database-backed event endpoint in this server.
        if (['/events', '/publicevents'].includes(url.pathname)) {
            response.writeHead(200, { 'Content-Type': 'application/json' }).end('[]');
            return;
        }
        const fixture = url.pathname.endsWith('.html');
        const base = fixture ? fixtures : path.join(root, 'public');
        const probe = url.pathname === '/csp-probe.html';
        const file = path.resolve(base, '.' + (probe ? '/admin-admin_home.html' : url.pathname));
        if (!file.startsWith(path.resolve(base) + path.sep) || !fs.existsSync(file)) { response.writeHead(404).end(); return; }
        const types = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png' };
        if (fixture) {
            response.writeHead(200, { 'Content-Type': 'text/html', ...JSON.parse(fs.readFileSync(file.replace('.html', '.headers.json'))) });
            let html = fs.readFileSync(file, 'utf8').replaceAll('http://localhost', origin);
            if (probe) html = html.replace('</body>', `<script>window.__injected=true</script><style>#cspProbe{display:none}</style><button id="cspProbe" onclick="window.__handlerInjected=true">Probe</button></body>`);
            response.end(html);
        } else response.writeHead(200, { 'Content-Type': types[path.extname(file)] || 'application/octet-stream' }).end(fs.readFileSync(file));
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    let browser;
    try {
        browser = await connect();
        const pages = ['bhw-home', 'bhw-analytics', 'admin-admin_home', 'admin-admin_analytics', 'admin-admin_users', 'admin-admin_supplies', 'bhw-families-show', 'citizen-ecard', 'superadmin-dashboard', 'admin-permissions', 'bhw-calendar', 'citizen-calendar', 'bhw-qr_scanner', 'bhw-addcitizen', 'bhw-citizendetails', 'bhw-supply_create'];
        for (const name of pages) {
            browser.errors.length = 0;
            await browser.send('Page.navigate', { url: `${origin}/${name}.html` });
            for (let attempt = 0; attempt < 100; attempt++) {
                if (await browser.evaluate(`document.readyState !== 'loading' && !!document.querySelector('meta[name="csp-nonce"]')`)) break;
                await delay(50);
            }
            await delay(600);
            const violations = await browser.evaluate('window.__violations');
            assert.deepEqual(violations, [], `${name}: CSP violations ${JSON.stringify(violations)}`);
            // Superadmin fixture APIs have no backing server in this isolated QA.
            assert.deepEqual(browser.errors, [], `${name}: JavaScript errors`);
            if (name === 'admin-admin_home') {
                assert.ok(await browser.evaluate(`document.querySelectorAll('.apexcharts-canvas').length >= 3`), 'Admin charts should render under CSP');
            }
            if (name === 'admin-admin_users') {
                assert.equal(await browser.evaluate(`document.querySelector('[data-csp-action="openAddModal"]').click();getComputedStyle(document.getElementById('addModal')).display`), 'flex');
            }
            if (name === 'admin-admin_supplies') {
                assert.equal(await browser.evaluate(`document.querySelector('[data-csp-action="openCategoryModal"]').click();getComputedStyle(document.getElementById('categoryModal')).display`), 'flex');
            }
            if (name === 'bhw-citizendetails') {
                assert.notEqual(await browser.evaluate(`document.getElementById('editBtn').click();getComputedStyle(document.getElementById('saveBtn')).display`), 'none');
                assert.equal(await browser.evaluate(`document.getElementById('markDeceasedCheckbox').disabled`), false);
                assert.equal(await browser.evaluate(`document.getElementById('cancelBtn').click();getComputedStyle(document.getElementById('saveBtn')).display`), 'none');
                assert.equal(await browser.evaluate(`document.getElementById('markDeceasedCheckbox').disabled`), true);
            }
            if (name === 'bhw-supply_create') {
                const viewports = [[320, 740], [360, 800], [390, 844], [430, 900], [640, 900], [641, 900], [700, 900], [760, 900], [768, 900], [769, 900], [900, 420], [1440, 900]];
                for (const [theme, width, height] of ['light', 'dark'].flatMap(theme => viewports.map(size => [theme, ...size]))) {
                    await browser.evaluate(`document.documentElement.dataset.theme='${theme}';document.body.classList.remove('theme-light','theme-dark');document.body.classList.add('theme-${theme}')`);
                    await browser.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
                    const layout = await browser.evaluate(`(() => {
                        const form = document.getElementById('supplyForm');
                        const grid = form.querySelector('.form-grid').getBoundingClientRect();
                        const notes = form.querySelector('[name="description"]');
                        const field = notes.closest('.form-group');
                        return {
                            gridWidth:grid.width, fieldWidth:field.getBoundingClientRect().width,
                            textareaWidth:notes.getBoundingClientRect().width,
                            labelHeight:field.querySelector('label').getBoundingClientRect().height,
                            pageWidth:document.documentElement.scrollWidth,
                            fieldsFit:Array.from(form.querySelectorAll('.form-group')).every(item=>{
                                const r=item.getBoundingClientRect();return r.left>=grid.left-1 && r.right<=grid.right+1;
                            })
                        };
                    })()`);
                    assert.ok(layout.fieldWidth >= layout.gridWidth - 2, `Description must span the form at ${width}px (${theme})`);
                    assert.ok(layout.textareaWidth >= layout.fieldWidth - 30, `Description input must fill its field at ${width}px`);
                    assert.ok(layout.labelHeight < 60, `Description label must not collapse into a vertical strip at ${width}px`);
                    assert.ok(layout.fieldsFit && layout.pageWidth <= width + 1, `Supply form must fit the page at ${width}px`);
                    await browser.evaluate(`document.querySelector('.supply-form-trigger').scrollIntoView({block:'center'})`);
                    await delay(100);
                    await browser.evaluate(`document.querySelector('.supply-form-trigger').click()`);
                    const bounds = await browser.evaluate(`(() => {
                        const list = document.querySelector('.supply-form-options');
                        const r = list.getBoundingClientRect();
                        return {height:r.height, top:r.top, bottom:r.bottom, left:r.left, right:r.right, scrollable:list.scrollHeight>list.clientHeight};
                    })()`);
                    assert.ok(bounds.height <= 260 && bounds.height > 0, `Dropdown height at ${width}px`);
                    assert.ok(bounds.top >= 0 && bounds.bottom <= height && bounds.left >= 0 && bounds.right <= width, 'Dropdown must fit the viewport');
                    assert.ok(bounds.scrollable, 'Long medicine-form list must scroll');
                    await browser.evaluate(`Array.from(document.querySelectorAll('.supply-form-option')).find(row=>row.textContent==='Syrup').click()`);
                    assert.equal(await browser.evaluate(`new FormData(document.getElementById('supplyForm')).get('dosage_form')`), 'Syrup');
                    await browser.evaluate(`document.querySelector('.supply-form-trigger').click();document.querySelector('[name="strength"]').dispatchEvent(new PointerEvent('pointerdown',{bubbles:true}))`);
                    assert.equal(await browser.evaluate(`document.querySelector('.supply-form-options').hidden`), true);
                    await browser.evaluate(`document.querySelector('.supply-form-trigger').focus()`);
                    for (const key of ['Home', 'ArrowDown', 'Enter']) {
                        await browser.send('Input.dispatchKeyEvent', {type:'keyDown', key});
                        await browser.send('Input.dispatchKeyEvent', {type:'keyUp', key});
                    }
                    assert.equal(await browser.evaluate(`document.querySelector('[name="dosage_form"]').value`), 'Tablet', 'Keyboard selection must update the submitted form');
                }
                await browser.send('Emulation.clearDeviceMetricsOverride');
            }
            assert.deepEqual(browser.errors, [], `${name}: JavaScript errors after interactions`);
            console.log(`PASS ${name}: no CSP violations or JavaScript errors`);
        }
        await browser.send('Page.navigate', { url: `${origin}/csp-probe.html` });
        for (let attempt = 0; attempt < 100; attempt++) {
            if (await browser.evaluate(`!!document.getElementById('cspProbe')`)) break;
            await delay(50);
        }
        await browser.evaluate(`document.getElementById('cspProbe').click()`);
        await delay(100);
        assert.equal(await browser.evaluate('window.__injected === undefined'), true, 'An injected inline script must be blocked');
        assert.equal(await browser.evaluate('window.__handlerInjected === undefined'), true, 'An injected event handler must be blocked');
        assert.notEqual(await browser.evaluate(`getComputedStyle(document.getElementById('cspProbe')).display`), 'none', 'An injected style block must be blocked');
        const blocked = await browser.evaluate('window.__violations.map(event=>event.directive)');
        for (const directive of ['script-src-elem', 'script-src-attr', 'style-src-elem']) assert.ok(blocked.includes(directive), `Missing enforcement of ${directive}`);
        console.log('PASS injected script, event handler and style block are blocked');
    } finally {
        try {
            if (browser) await browser.close();
        } finally {
            server.closeAllConnections();
            await new Promise(resolve => server.close(resolve));
        }
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
