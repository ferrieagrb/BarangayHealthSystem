const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const { test } = require('node:test');
const sandbox = {};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/bhw/diagnosis-heatmap.js'), 'utf8'), sandbox);
const scatter = sandbox.DiagnosisHeatmap.scatterLocations;
const square = (x, y, size) => [[x, y], [x + size, y], [x + size, y + size], [x, y + size], [x, y]];
const plain = value => JSON.parse(JSON.stringify(value));

test('dots scatter in two dimensions inside a concave boundary and remain stable', () => {
    const area = { id: 1, boundary: { type: 'Polygon', coordinates: [
        [[0, 0], [4, 0], [4, 1], [1, 1], [1, 4], [0, 4], [0, 0]],
    ] }, location: { lat: 3, lng: 3 } }; // The saved pin lies outside the polygon.
    const points = scatter(area, 12);
    assert.equal(points.length, 12);
    assert.deepEqual(plain(points), plain(scatter(area, 12)));
    for (const { lat, lng } of points) {
        assert.ok(lat > 0 && lat < 4 && lng > 0 && lng < 4);
        assert.ok(lat < 1 || lng < 1, 'No dots may enter the concave cutout');
    }
    assert.equal(new Set(points.map(p => p.lat)).size, 12);
    assert.equal(new Set(points.map(p => p.lng)).size, 12);
    const [a, b, c] = points;
    assert.ok(Math.abs((b.lng - a.lng) * (c.lat - a.lat) - (c.lng - a.lng) * (b.lat - a.lat)) > 0.01);
});

test('polygon holes are excluded, including GeoJSON Feature boundaries', () => {
    const points = scatter({ boundary: { type: 'Feature', geometry: {
        type: 'Polygon', coordinates: [square(0, 0, 10), square(2, 2, 6)],
    } } }, 30);
    assert.equal(points.length, 30);
    for (const { lat, lng } of points) {
        assert.ok(lat > 0 && lat < 10 && lng > 0 && lng < 10);
        assert.ok(lat < 2 || lat > 8 || lng < 2 || lng > 8, 'No dot may be placed inside a hole');
    }
});

test('multipolygon scatter remains within its separate islands', () => {
    const points = scatter({ boundary: { type: 'MultiPolygon', coordinates: [[square(0, 0, 1)], [square(10, 10, 1)]] } }, 8);
    assert.equal(points.length, 8);
    for (const { lat, lng } of points) {
        assert.ok((lat > 0 && lat < 1 && lng > 0 && lng < 1) || (lat > 10 && lat < 11 && lng > 10 && lng < 11));
    }
    assert.ok(points.some(p => p.lat < 1) && points.some(p => p.lat > 10));
});

test('pin-only subgroups use their mother Purok boundary when available', () => {
    const points = scatter({ location: { lat: 20, lng: 20 }, dot_boundary: { type: 'Polygon', coordinates: [square(0, 0, 1)] } }, 6);
    assert.equal(points.length, 6);
    assert.ok(points.every(p => p.lat > 0 && p.lat < 1 && p.lng > 0 && p.lng < 1));
});

test('pin-only areas have a stable radial fallback, and unmapped areas have no dots', () => {
    const area = { location: { lat: 14.06, lng: 120.85 } };
    const points = scatter(area, 5);
    assert.equal(points.length, 5);
    assert.deepEqual(plain(points), plain(scatter(area, 5)));
    assert.equal(new Set(points.map(p => p.lat)).size, 5);
    assert.ok(points.every(p => Math.abs(p.lat - 14.06) < 0.001 && Math.abs(p.lng - 120.85) < 0.001));
    assert.equal(scatter({}, 5).length, 0);
    assert.equal(scatter(area, 0).length, 0);
});

test('Leaflet gives each diagnosis its own scattered marker and retains popup and toggle behavior', () => {
    const heat = sandbox.DiagnosisHeatmap;
    const markers = [];
    const toggle = { checked: true, addEventListener: (_event, callback) => { toggle.change = callback; } };
    const map = { getZoom: () => 15, on() {}, removeLayer: layer => { map.removed = layer; } };
    const group = { addTo() { return this; } };
    const popup = { setLatLng(point) { this.point = point; return this; }, setContent(content) { this.content = content; return this; }, openOn() {} };
    const context = {
        window: { DiagnosisHeatmap: heat },
        document: {
            getElementById: id => id.endsWith('Dots') ? toggle : null,
            createElement: () => ({ style: { setProperty(name, value) { this[name] = value; } }, setAttribute() {}, append(...items) { this.children = items; }, addEventListener(_event, callback) { this.click = callback; } }),
        },
        L: {
            layerGroup: () => group,
            DomEvent: { disableClickPropagation() {} },
            divIcon: options => options,
            marker: (point, options) => { markers.push({ point, options }); return { addTo() {} }; },
            popup: () => popup,
        },
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/bhw/analytics-heatmap.js'), 'utf8'), context);
    const area = { name: 'Test Purok', boundary: { type: 'Polygon', coordinates: [square(0, 0, 1)] }, diagnoses: [
        { diagnosis: 'Cough', count: 6 }, { diagnosis: 'Dengue', count: 3 }, { diagnosis: 'Hidden', count: 0 },
    ] };
    heat.addDiagnosisDots(map, [area], 'test');
    assert.equal(markers.length, 2);
    assert.notDeepEqual(plain(markers[0].point), plain(markers[1].point));
    const button = markers[0].options.icon.html;
    assert.equal(button.style['--diagnosis-dot-color'], heat.diagnosisColor('Cough'));
    assert.deepEqual(plain(markers[0].options.icon.iconSize), [10, 10]);
    button.click();
    assert.deepEqual(plain(popup.point), plain(markers[0].point));
    assert.equal(popup.content.children[0].textContent, 'Cough');
    assert.match(popup.content.children[2].textContent, /not an individual household/);
    toggle.checked = false;
    toggle.change();
    assert.equal(map.removed, group);
});

test('scatter keeps a useful inset from outer edges and hole boundaries', () => {
    const boundary = { type: 'Polygon', coordinates: [square(120.85, 14.06, 0.003), square(120.851, 14.061, 0.001)] };
    const points = scatter({ boundary }, 20);
    assert.equal(points.length, 20);
    for (const point of points) {
        assert.ok(sandbox.DiagnosisHeatmap.boundaryClearance(point, boundary) >= 20, 'Dots must have at least a 20m interior buffer where the polygon permits it');
    }
    assert.equal(sandbox.DiagnosisHeatmap.boundaryClearance({ lat:14.0615, lng:120.8515 }, boundary), 0, 'A hole is outside the permitted interior');
});

test('thin polygons retain interior dots without putting their centers on the edge', () => {
    const boundary = { type:'Polygon', coordinates:[[[120.85,14.06],[120.85003,14.06],[120.85003,14.063],[120.85,14.063],[120.85,14.06]]] };
    const points = scatter({ boundary }, 5);
    assert.equal(points.length, 5);
    assert.ok(points.every(point => sandbox.DiagnosisHeatmap.boundaryClearance(point, boundary) > 0.9));
});
