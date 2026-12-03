// Exercise the actual Blade initializer with synthetic aggregates and strict
// chart/map adapters, without requiring a database, CDN, or browser install.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

const view = fs.readFileSync(path.join(__dirname, '../../resources/views/bhw/analytics.blade.php'), 'utf8');
const initializer = view.match(/<script[^\n]*>\s*(document\.addEventListener[\s\S]*?)<\/script>/)[1];

function initialize({ empty = false, libraries = true } = {}) {
    const area = { id: 1, purok_id: 1, type: 'purok', name: 'Test area', records_count: 6, citizens_count: 3 };
    const values = {
        "$diseaseMonitoringData['mapAreas']": empty ? [] : [area],
        '$supplyRecommendations': empty ? [] : [{ name: 'Test supply', quantity: 20, forecast_quantity: 5 }],
        '$forecastAvailable': !empty,
        '[$previousCount, $currentCount, $forecast]': [10, 12, 14],
        "$diseaseMonitoringData['diagnosisRankings']": empty ? [] : [{ diagnosis: 'Test diagnosis', diagnosis_key: 'test diagnosis', record_count: 6 }],
        "$diseaseMonitoringData['trend']": { labels: ['Dec 1'], recordCounts: [6], citizenCounts: [3] },
        "$diseaseMonitoringData['areaRankings']": empty ? [] : [{ ...area, area: area.name }],
    };
    let script = initializer;
    for (const [expression, value] of Object.entries(values)) {
        script = script.replaceAll(`@json(${expression})`, JSON.stringify(value));
    }
    assert.ok(!script.includes('@json'), 'Every server value must be resolved before executing');

    const elements = new Map();
    const ids = ['diseaseFilters', 'diseasePeriod', 'diseaseDateRange', 'diseaseStart', 'diseaseEnd', 'diseaseHeatmapStatus', 'healthDemandChart'];
    if (!empty) ids.push('diseaseMonitoringMap', 'supplyPlanningChart', 'diagnosisRankingChart', 'diagnosisTrendChart', 'diagnosisAreaChart');
    for (const id of ids) elements.set(id, { id, value: 'last30', style: {}, addEventListener() {}, append() {} });
    const rendered = [];
    const mapCalls = [];
    const document = {
        getElementById: id => elements.get(id) || null,
        querySelector: selector => elements.get(selector.slice(1)) || null,
        createElement: () => ({ append() {} }),
        addEventListener: (event, callback) => { assert.equal(event, 'DOMContentLoaded'); callback(); },
    };
    const context = { document, URLSearchParams, FormData: class {}, window: {} };
    if (libraries) {
        context.ApexCharts = class {
            constructor(element, options) {
                assert.ok(element, 'Charts must have an existing container');
                assert.ok(options.chart.type);
                assert.ok(Array.isArray(options.series));
                this.id = element.id;
            }
            render() { rendered.push(this.id); return Promise.resolve(); }
        };
        const layer = { addTo() { return this; }, bindPopup() { return this; } };
        const map = { setView() { return this; }, fitBounds() {} };
        context.L = {
            map: element => { assert.equal(element.id, 'diseaseMonitoringMap'); return map; },
            layerGroup: () => layer,
            circle: () => layer,
            featureGroup: () => ({ getBounds: () => ({ pad() {} }) }),
        };
        context.DiagnosisHeatmap = {
            addBasemap: () => mapCalls.push('basemap'),
            location: () => ({ lat: 14.06, lng: 120.85 }),
            addToLeaflet: (_map, areas) => { assert.equal(areas.length, 1); mapCalls.push('heatmap'); },
        };
    }
    vm.runInNewContext(script, context, { filename: 'bhw-analytics-inline.js' });
    return { rendered, mapCalls, elements };
}

test('populated analytics initializes the heatmap and every visible chart', () => {
    const { rendered, mapCalls, elements } = initialize();
    assert.deepEqual(mapCalls, ['basemap', 'heatmap']);
    assert.deepEqual(rendered.sort(), ['diagnosisAreaChart', 'diagnosisRankingChart', 'diagnosisTrendChart', 'healthDemandChart', 'supplyPlanningChart']);
    assert.equal(elements.get('diseaseStart').disabled, true);
});

test('empty analytics does not initialize charts with missing containers', () => {
    const { rendered, mapCalls } = initialize({ empty: true });
    assert.deepEqual(rendered, []);
    assert.deepEqual(mapCalls, []);
});

test('unavailable libraries leave filters usable and report the map failure', () => {
    const { elements } = initialize({ libraries: false });
    assert.equal(elements.get('diseaseStart').disabled, true);
    assert.match(elements.get('diseaseHeatmapStatus').textContent, /could not load/);
});
