const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

async function checkExport(timedOut, format = 'pdf', gatewayFailure = false) {
    const listeners = {};
    const timers = new Map();
    let timerId = 0;
    let downloaded = false;
    let loaderVisible = false;
    const pdfButton = {
        value: format, textContent: 'Export to ' + format.toUpperCase(), disabled: false,
        setAttribute() {}, removeAttribute() {},
    };
    const feedback = { hidden: true, textContent: '' };
    const form = {
        action: 'https://example.test/reports',
        querySelectorAll: () => [pdfButton],
        addEventListener: (name, handler) => { listeners[name] = handler; },
    };
    const document = {
        addEventListener: (name, handler) => { listeners[name] = handler; },
        getElementById: id => id === 'reportBuilder' ? form : feedback,
        createElement: () => ({ click() { downloaded = true; }, remove() {} }),
        body: { appendChild() {} },
    };
    const window = {
        location: { href: form.action },
        showLoader() { loaderVisible = true; }, hideLoader() { loaderVisible = false; },
        setTimeout(fn, delay) { timers.set(++timerId, { fn, delay }); return timerId; },
        clearTimeout(id) { timers.delete(id); },
    };
    class DownloadUrl extends URL {
        static createObjectURL() { return 'blob:report'; }
        static revokeObjectURL() {}
    }
    const fetch = async (url, options) => {
        assert.equal(url.searchParams.get('export_format'), format);
        assert.equal(url.searchParams.get('report_type'), 'citizens');
        if (timedOut) {
            return new Promise((resolve, reject) => {
                options.signal.addEventListener('abort', () => reject(new Error('Aborted')));
            });
        }
        return {
            ok: !gatewayFailure,
            status: gatewayFailure ? 504 : 200,
            headers: new Map([['Content-Type', format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']]),
            blob: async () => new Blob(['%PDF-1.7']),
        };
    };
    vm.runInNewContext(fs.readFileSync('public/js/bhw/reports-inline-1.js', 'utf8'), {
        document, window, fetch, URL: DownloadUrl, URLSearchParams, AbortController,
        FormData: class { *[Symbol.iterator]() { yield ['report_type', 'citizens']; } },
    });
    listeners.DOMContentLoaded();
    const completion = listeners.submit({ submitter: pdfButton, preventDefault() {} });
    assert.equal(pdfButton.disabled, true);
    const timeoutDelay = format === 'pdf' ? 300000 : 90000;
    assert.ok([...timers.values()].some(timer => timer.delay === timeoutDelay));
    if (format === 'pdf') assert.equal([...timers.values()].some(timer => timer.delay === 90000), false, 'PDF generation must not abort at the old 90-second limit.');
    if (timedOut) {
        [...timers.values()].find(timer => timer.delay === timeoutDelay).fn();
    }
    await completion;
    assert.equal(pdfButton.disabled, false);
    assert.equal(pdfButton.textContent, 'Export to ' + format.toUpperCase());
    assert.equal(loaderVisible, false);
    assert.equal(downloaded, !timedOut && !gatewayFailure);
    assert.equal(feedback.hidden, !timedOut && !gatewayFailure);
    assert.equal([...timers.values()].some(timer => timer.delay === timeoutDelay), false);
    if (timedOut) assert.match(feedback.textContent, /export took too long/);
    if (timedOut || gatewayFailure) assert.match(feedback.textContent, /Count mode only/);
    if (gatewayFailure) assert.match(feedback.textContent, /hosting server/);
}

(async () => {
    await checkExport(false);
    await checkExport(true);
    await checkExport(false, 'xlsx');
    await checkExport(true, 'xlsx');
    await checkExport(false, 'pdf', true);
    console.log('PDF/Excel downloads, separate timeout budgets, gateway failures, and button recovery passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
