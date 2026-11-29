/* Render fixtures with BHEAMS_SUPERADMIN_FIXTURES and SuperAdminModulesTest.
   Start a dedicated headless Chrome with --remote-debugging-port=9223.
   All API responses below are synthetic; no live account or service is used. */
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');
const fixtures = process.env.BHEAMS_SUPERADMIN_FIXTURES;
if (!fixtures) throw new Error('Set BHEAMS_SUPERADMIN_FIXTURES first.');
const publicRoot = path.resolve(__dirname, '../../public');
let base, failConnections = false;
const errors = [];
const api = {
    '/superadmin/user-analytics': [{ date: '2026-11-28', count: 3 }, { date: '2026-11-29', count: 5 }],
    '/superadmin/website-performance': [{ date: '2026-11-28', views: 25, avg_load_time: 120 }, { date: '2026-11-29', views: 31, avg_load_time: 100 }],
    '/superadmin/active-sessions-json': { count: 1, sessions: [{ name: 'Sample user', email: 'sample@example.test', location: 'Local network', time_ago: '2 minutes ago', last_activity: 123456789 }] },
    '/superadmin/system-analytics-data': { records: { total_users: 123, active_sessions: 1, total_page_views: 456 }, server: { disk_used_text: '45 MB', disk_total_text: null, disk_usage_percent: null, db_size_mb: 12 }, errors: { failed_jobs: 0 }, top_pages: [{ url: '/dashboard', total_views: 25 }], demographics: [{ browser: 'Chrome', total: 30 }, { browser: 'Safari', total: 12 }] },
    '/superadmin/system-connections/status': { checked_at: '2026-11-29T10:00:00+08:00', connections: [{ name: 'Database', state: 'healthy', status: 'Connected', detail: 'Database connection is available.' }, { name: 'Email', state: 'warning', status: 'Not configured', detail: 'Configure email delivery before enabling email notifications.' }] }
};
const server = http.createServer((request, response) => {
    const url = new URL(request.url, base);
    if (api[url.pathname]) {
        response.setHeader('Content-Type', 'application/json');
        if (url.pathname.endsWith('/system-connections/status') && failConnections) { response.statusCode = 503; response.end('{}'); }
        else response.end(JSON.stringify(api[url.pathname]));
        return;
    }
    const fixture = path.join(fixtures, path.basename(url.pathname));
    const asset = path.resolve(publicRoot, '.' + url.pathname);
    if (url.pathname.endsWith('.html') && fs.existsSync(fixture)) {
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        response.end(fs.readFileSync(fixture, 'utf8').replaceAll('http://localhost', base));
    } else if (asset.startsWith(publicRoot + path.sep) && fs.existsSync(asset) && fs.statSync(asset).isFile()) {
        response.setHeader('Content-Type', ({ '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.jpg': 'image/jpeg' })[path.extname(asset)] || 'application/octet-stream');
        response.end(fs.readFileSync(asset));
    } else { response.statusCode = 404; response.end('Not found'); }
});

(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    base = `http://127.0.0.1:${server.address().port}`;
    const pages = await (await fetch(`http://127.0.0.1:${process.env.BHEAMS_CDP_PORT || 9223}/json`)).json();
    const socket = new WebSocket(pages.find(page => page.type === 'page').webSocketDebuggerUrl);
    await new Promise(resolve => socket.addEventListener('open', resolve, { once: true }));
    let nextId = 0;
    const pending = new Map();
    socket.addEventListener('message', event => {
        const data = JSON.parse(event.data);
        if (data.method === 'Runtime.exceptionThrown') errors.push(data.params.exceptionDetails.exception?.description || data.params.exceptionDetails.text);
        if (pending.has(data.id)) {
            const task = pending.get(data.id); pending.delete(data.id); clearTimeout(task.timer);
            data.error ? task.reject(new Error(data.error.message)) : task.resolve(data.result);
        }
    });
    socket.addEventListener('close', () => { for (const task of pending.values()) { clearTimeout(task.timer); task.reject(new Error('Preview browser disconnected')); } pending.clear(); });
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++nextId;
        const timer = setTimeout(() => { pending.delete(id); reject(new Error('Preview request timed out: ' + method)); }, 15000);
        pending.set(id, { resolve, reject, timer }); socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
        return result.result.value;
    };
    const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
    async function navigate(file) {
        await send('Page.navigate', { url: `${base}/${file}.html` });
        await delay(1000);
        await evaluate("document.querySelector('#global-loader')?.remove()");
    }
    try {
        await send('Runtime.enable');
        await send('Page.enable');
        await send('Network.enable');
        await send('Network.setBlockedURLs', { urls: ['*cdn.jsdelivr.net*', '*cdn.tailwindcss.com*', '*fonts.googleapis.com*', '*fonts.gstatic.com*', '*unpkg.com*'] });
        await send('Page.addScriptToEvaluateOnNewDocument', { source: `
            window.ApexCharts = class {
                constructor(element, options) { this.element = element; this.options = options; }
                render() { this.element.innerHTML = '<svg viewBox="0 0 400 180" width="100%" height="240" aria-label="Synthetic chart preview"><path d="M5 150 L70 130 L140 145 L210 80 L280 100 L390 30" fill="none" stroke="#3269b5" stroke-width="3"/></svg>'; return Promise.resolve(); }
                destroy() { this.element.replaceChildren(); }
                updateOptions() {}
            };
        ` });
        const files = ['dashboard', 'users', 'system.analytics.page', 'system.connections.page', 'audit-logs', 'system.settings', 'users.create'];
        let layouts = 0;
        for (const width of [1440, 390]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 500 });
            for (const file of files) {
                await navigate(file);
                for (const theme of ['light', 'dark']) {
                    await evaluate(`document.documentElement.dataset.theme = '${theme}'; document.body.classList.toggle('theme-dark', '${theme}' === 'dark'); document.body.classList.toggle('theme-light', '${theme}' === 'light');`);
                    const geometry = await evaluate(`(() => {
                        const main = document.querySelector('.main-content'), title = main.querySelector('h1');
                        const m = main.getBoundingClientRect(), t = title.getBoundingClientRect();
                        return { overflow: main.scrollWidth > main.clientWidth + 2, titleLeft: t.left, expectedLeft: m.left + parseFloat(getComputedStyle(main).paddingLeft), title: document.title };
                    })()`);
                    assert.equal(geometry.overflow, false, `${file} ${width} ${theme}: main content overflows`);
                    assert.ok(Math.abs(geometry.titleLeft - geometry.expectedLeft) < 2, `${file}: heading alignment`);
                    assert.match(geometry.title, /BHEAMS/);
                    layouts++;
                    console.log('PASS layout:', file, width, theme);
                    if (theme === 'light' && ['dashboard', 'users', 'system.settings'].includes(file)) {
                        const shot = await send('Page.captureScreenshot', { format: 'png' });
                        fs.writeFileSync(path.join(fixtures, `${file}-${width}.png`), Buffer.from(shot.data, 'base64'));
                    }
                }
                if (file === 'users') {
                    for (const [button, modal] of [['#openAddUserModal', '#addModal'], ['.js-edit-user', '#editModal'], ['.js-reset-user', '#resetModal']]) {
                        if (!await evaluate(`!!document.querySelector('${button}')`)) continue;
                        await evaluate(`document.querySelector('${button}').click()`); await delay(100);
                        assert.equal(await evaluate(`document.querySelector('${modal}').classList.contains('is-open')`), true);
                        assert.equal(await evaluate(`document.querySelector('${modal}').parentElement === document.body`), true);
                        const trap = await evaluate(`(() => {
                            const modal = document.querySelector('${modal}'); const buttons = [...modal.querySelectorAll('button:not([disabled]),input:not([type="hidden"]),select,a[href]')].filter(el => el.getClientRects().length);
                            buttons.at(-1).focus(); document.dispatchEvent(new KeyboardEvent('keydown', {key:'Tab',bubbles:true,cancelable:true}));
                            return document.activeElement === buttons[0];
                        })()`);
                        assert.equal(trap, true, `${modal}: Tab should stay inside the dialog`);
                        await evaluate("document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))");
                        assert.equal(await evaluate(`document.querySelector('${modal}').classList.contains('is-open')`), false);
                    }
                }
            }
        }
        await navigate('dashboard');
        assert.equal(await evaluate("document.querySelectorAll('#userAnalyticsApexChart svg, #websitePerformanceChart svg').length"), 2, 'Both chart widgets should render the supplied analytics');
        assert.match(await evaluate("document.querySelector('#active-sessions-table-body').textContent"), /2 minutes ago/);
        assert.doesNotMatch(await evaluate("document.querySelector('#active-sessions-table-body').textContent"), /123456789/);
        await evaluate("document.querySelector('#refreshDashboard').click()"); await delay(250);
        assert.equal(await evaluate("document.querySelector('#refreshDashboard').disabled"), false);
        await navigate('system.analytics.page');
        assert.equal(await evaluate("document.querySelector('#disk-progress-track').hidden"), true);
        await evaluate("document.querySelector('#refreshAnalytics').click()"); await delay(250);
        assert.equal(await evaluate("document.querySelector('#refreshAnalytics').disabled"), false);
        failConnections = true;
        await navigate('system.connections.page');
        assert.match(await evaluate("document.querySelector('#connectionGrid').textContent"), /Connection check failed/);
        failConnections = false;
        await evaluate("document.querySelector('#refreshConnections').click()"); await delay(250);
        assert.equal(await evaluate("document.querySelectorAll('.connection-card').length"), 2);
        assert.equal(await evaluate("document.querySelector('#refreshConnections').disabled"), false);
        await navigate('system.settings');
        const documentTree = await send('DOM.getDocument');
        const upload = await send('DOM.querySelector', { nodeId: documentTree.root.nodeId, selector: '#logoUpload' });
        await send('DOM.setFileInputFiles', { nodeId: upload.nodeId, files: [path.join(publicRoot, 'images/barangay-amuyong.png')] });
        await delay(150);
        assert.equal(await evaluate("document.querySelector('#logoPreviewModal').classList.contains('is-visible')"), true);
        await evaluate("document.querySelector('#maxFailedLoginAttempts').value = '100'; document.querySelector('#confirmLogoUpload').click()");
        assert.equal(await evaluate("document.querySelector('#logoPreviewModal').classList.contains('is-visible')"), false, 'Invalid settings must reveal the field rather than lock the preview');
        assert.equal(await evaluate("document.querySelector('#confirmLogoUpload').disabled"), false);
        assert.equal(await evaluate("document.querySelector('#logoUpload').files.length"), 1, 'The selected logo must be retained while fixing validation');
        assert.deepEqual(errors, [], 'No unhandled JavaScript exceptions');
        console.log(`PASS: ${layouts} desktop/mobile and light/dark layouts; modal open/close/focus; chart bindings; session timestamps; analytics refresh; connection failure/retry; logo preview validation; no JavaScript exceptions.`);
    } finally {
        await send('Browser.close').catch(() => {});
        socket.close(); server.close();
    }
})().catch(error => { console.error(error); server.close(); process.exitCode = 1; });
