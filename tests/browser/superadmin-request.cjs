const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

async function check({ status = 200, redirected = false, contentType = 'application/json', timeout = false, expected } = {}) {
    const timers = new Map();
    const window = { setTimeout(fn) { timers.set(1, fn); return 1; }, clearTimeout(id) { timers.delete(id); } };
    const fetch = async (url, options) => {
        assert.equal(options.credentials, 'same-origin');
        assert.equal(options.headers.Accept, 'application/json');
        if (timeout) return new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(new Error('Aborted'))));
        return { ok: status >= 200 && status < 300, status, redirected, headers: new Map([['Content-Type', contentType]]), json: async () => ({ value: 1 }) };
    };
    vm.runInNewContext(fs.readFileSync('public/js/superadmin/request.js', 'utf8'), { window, fetch, AbortController });
    const result = window.BheamsAdmin.request('/test');
    if (timeout) timers.get(1)();
    if (expected) await assert.rejects(result, expected);
    else assert.equal((await result).value, 1);
    assert.equal(timers.size, 0, 'The request timer must always be cleared');
}

(async () => {
    await check();
    await check({ status: 401, expected: /session has expired/ });
    await check({ redirected: true, expected: /session has expired/ });
    await check({ status: 403, expected: /permission/ });
    await check({ status: 503, expected: /try again/ });
    await check({ contentType: 'text/html', expected: /unexpected response/ });
    await check({ timeout: true, expected: /timed out/ });
    console.log('PASS: JSON response, expired sessions, redirects, permissions, server errors, unexpected HTML, timeout and timer cleanup.');
})().catch(error => { console.error(error); process.exitCode = 1; });
