const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const source = fs.readFileSync(path.join(__dirname, '../../public/js/dashboard-diagnosis.js'), 'utf8');

function initialize({ available = true, libraries = true, readyState = 'loading' } = {}) {
    const data = {
        rankingLabels: ['Cough'], rankingRecords: [6],
        monthlyLabels: ['Oct', 'Nov', 'Dec (partial)'], monthlyRecords: [3, null, 6], monthlyCitizens: [3, null, 3],
        forecast: { available }, forecastLabels: ['Nov', 'Dec', 'Jan', 'Feb'],
        observed: [3, null, null, null], estimated: [null, 3, 3, 3],
    };
    const elements = new Map([
        ['dashboardDiagnosisData', { textContent: JSON.stringify(data), closest: () => null }],
        ['dashboardDiagnosisRanking', {}], ['dashboardDiagnosisMonthly', {}],
    ]);
    if (available) elements.set('dashboardDiagnosisForecast', {});
    const options = [];
    const context = {
        document: {
            readyState,
            getElementById: id => elements.get(id),
            addEventListener: (event, callback) => { assert.equal(event, 'DOMContentLoaded'); callback(); },
        },
    };
    if (libraries) context.ApexCharts = class {
        constructor(element, config) { assert.ok(element); options.push(config); }
        render() { return Promise.resolve(); }
    };
    vm.runInNewContext(source, context);
    return { options, elements };
}

test('dashboard charts preserve privacy gaps and distinguish forecasts from observations', () => {
    const { options } = initialize();
    assert.equal(options.length, 3);
    assert.equal(options[0].chart.type, 'bar');
    assert.equal(options[1].series[0].data[1], null);
    assert.equal(options[2].series[0].data[1], null);
    assert.equal(options[2].series[1].data[0], null);
    assert.equal(options[2].stroke.dashArray[1], 6);
});

test('insufficient history renders observed charts without a forecast', () => {
    assert.equal(initialize({ available: false, readyState: 'complete' }).options.length, 2);
});

test('missing chart library shows a useful fallback in each visible container', () => {
    const { elements } = initialize({ libraries: false });
    for (const [id, element] of elements) {
        if (id !== 'dashboardDiagnosisData') assert.match(element.textContent, /could not load/);
    }
});
