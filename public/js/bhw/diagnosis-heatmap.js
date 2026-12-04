(function (root) {
    'use strict';

    const colors = [[0, 55, 255], [0, 190, 255], [0, 210, 90], [255, 225, 0], [255, 120, 0], [225, 25, 30]];

    function diagnosisColor(diagnosis) {
        const key = String(diagnosis).trim().toLowerCase();
        let hash = 0;
        for (const character of key) hash = (Math.imul(hash, 31) + character.charCodeAt(0)) | 0;
        // Derive every color from its diagnosis name so new types work without
        // a maintained list and retain their color across maps and reloads.
        const value = hash >>> 0;
        return `hsl(${value % 360}, ${65 + ((value >>> 9) % 20)}%, ${40 + ((value >>> 17) % 12)}%)`;
    }

    function polygons(boundary) {
        const geometry = boundary?.type === 'Feature' ? boundary.geometry : boundary;
        if (geometry?.type === 'Polygon') return [geometry.coordinates];
        if (geometry?.type === 'MultiPolygon') return geometry.coordinates;
        return [];
    }

    function location(area) {
        const pin = area.location;
        if (pin && pin.lat !== null && pin.lng !== null && Number.isFinite(Number(pin.lat)) && Number.isFinite(Number(pin.lng))) {
            return { lat: Number(pin.lat), lng: Number(pin.lng) };
        }
        // Boundary-only areas still contribute, without inventing household locations.
        const ring = polygons(area.boundary)[0]?.[0];
        if (!ring?.length) return null;
        let twiceArea = 0, x = 0, y = 0;
        const origin = ring[0];
        for (let i = 0; i < ring.length; i++) {
            const a = [ring[i][0] - origin[0], ring[i][1] - origin[1]];
            const next = ring[(i + 1) % ring.length];
            const b = [next[0] - origin[0], next[1] - origin[1]];
            const cross = a[0] * b[1] - b[0] * a[1];
            twiceArea += cross;
            x += (a[0] + b[0]) * cross;
            y += (a[1] + b[1]) * cross;
        }
        if (Math.abs(twiceArea) < 1e-16) return { lat: origin[1], lng: origin[0] };
        return { lat: origin[1] + y / (3 * twiceArea), lng: origin[0] + x / (3 * twiceArea) };
    }

    function metersPerPixel(latitude, zoom) {
        return 156543.03392 * Math.cos(latitude * Math.PI / 180) / Math.pow(2, zoom);
    }

    function inRing(point, ring) {
        let inside = false;
        for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
            const a = ring[j], b = ring[i];
            if ((a[1] > point.lat) !== (b[1] > point.lat)
                && point.lng < (b[0] - a[0]) * (point.lat - a[1]) / (b[1] - a[1]) + a[0]) inside = !inside;
        }
        return inside;
    }

    function inPolygon(point, polygon) {
        return inRing(point, polygon[0]) && !polygon.slice(1).some(hole => inRing(point, hole));
    }

    function polygonClearance(point, polygon) {
        const longitudeScale = Math.cos(point.lat * Math.PI / 180);
        let minimum = Infinity;
        polygon.forEach(ring => {
            for (let i = 0; i < ring.length; i++) {
                const a = ring[i], b = ring[(i + 1) % ring.length];
                const ax = (a[0] - point.lng) * longitudeScale * 111320;
                const ay = (a[1] - point.lat) * 111320;
                const bx = (b[0] - point.lng) * longitudeScale * 111320;
                const by = (b[1] - point.lat) * 111320;
                const dx = bx - ax, dy = by - ay;
                const length = dx * dx + dy * dy;
                const t = length ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / length)) : 0;
                minimum = Math.min(minimum, Math.hypot(ax + t * dx, ay + t * dy));
            }
        });
        return minimum;
    }

    function boundaryClearance(point, boundary) {
        const shapes = polygons(boundary);
        if (!shapes.length) return Infinity;
        const polygon = shapes.find(shape => inPolygon(point, shape));
        return polygon ? polygonClearance(point, polygon) : 0;
    }

    // These are representative area positions, never patient coordinates.
    // Seeded sampling keeps the scatter fixed across reloads, panning and zooming.
    function scatterLocations(area, count) {
        if (!count) return [];
        const dotBoundary = area.boundary || area.dot_boundary;
        const shapes = polygons(dotBoundary).filter(polygon => polygon?.[0]?.length >= 4
            && polygon.every(ring => ring.every(coordinate => coordinate.length >= 2
                && Number.isFinite(coordinate[0]) && Number.isFinite(coordinate[1]))));
        let seed = 2166136261;
        const key = JSON.stringify([area.type, area.id, area.label || area.name, dotBoundary, area.location]);
        for (const character of key) seed = Math.imul(seed ^ character.charCodeAt(0), 16777619) >>> 0;
        const random = () => {
            seed = (seed + 0x6D2B79F5) >>> 0;
            let value = Math.imul(seed ^ (seed >>> 15), 1 | seed);
            value ^= value + Math.imul(value ^ (value >>> 7), 61 | value);
            return ((value ^ (value >>> 14)) >>> 0) / 4294967296;
        };
        if (!shapes.length) {
            // Pin-only areas have no containment boundary; use a small radial spread.
            const center = location(area);
            if (!center) return [];
            const phase = random() * Math.PI * 2;
            return Array.from({ length: count }, (_, index) => {
                const angle = phase + index * 2.399963229728653;
                const radius = count === 1 ? 0 : 25 * Math.sqrt(index + 1);
                return {
                    lat: center.lat + Math.sin(angle) * radius / 111320,
                    lng: center.lng + Math.cos(angle) * radius / (111320 * Math.max(0.01, Math.cos(center.lat * Math.PI / 180))),
                };
            });
        }
        const candidates = [];
        shapes.forEach(polygon => {
            const interior = [];
            const outer = polygon[0];
            const west = Math.min(...outer.map(point => point[0]));
            const east = Math.max(...outer.map(point => point[0]));
            const south = Math.min(...outer.map(point => point[1]));
            const north = Math.max(...outer.map(point => point[1]));
            const target = Math.max(128, count * 24);
            let accepted = 0;
            for (let attempt = 0; attempt < 8192 && accepted < target; attempt++) {
                const point = { lat: south + random() * (north - south), lng: west + random() * (east - west) };
                if (inPolygon(point, polygon)) {
                    interior.push({ point, clearance: polygonClearance(point, polygon) });
                    accepted++;
                }
            }
            // Farthest-point sampling otherwise pushes dots against the edges.
            // Keep an interior buffer, adapting to thin and irregular polygons.
            const deepest = Math.max(0, ...interior.map(candidate => candidate.clearance));
            const inset = Math.min(deepest * 0.65, Math.max(20, deepest * 0.2));
            candidates.push(...interior.filter(candidate => candidate.clearance >= inset).map(candidate => candidate.point));
        });
        if (!candidates.length) return [];
        const positions = [candidates.splice(Math.floor(random() * candidates.length), 1)[0]];
        const longitudeScale = Math.cos(positions[0].lat * Math.PI / 180);
        while (positions.length < count && candidates.length) {
            let bestIndex = 0, bestDistance = -1;
            candidates.forEach((point, index) => {
                const distance = Math.min(...positions.map(other => (point.lat - other.lat) ** 2
                    + ((point.lng - other.lng) * longitudeScale) ** 2));
                if (distance > bestDistance) { bestDistance = distance; bestIndex = index; }
            });
            positions.push(candidates.splice(bestIndex, 1)[0]);
        }
        return positions;
    }

    // Add weighted Gaussian kernels BEFORE applying the palette. Overlapping cases
    // increase intensity instead of painting one area's colour over another.
    function density(width, height, points, radius) {
        const values = new Float32Array(width * height);
        if (!(radius > 0) || !Number.isFinite(radius)) return values;
        const tail = Math.exp(-4.5);
        points.forEach(({ x, y, weight }) => {
            if (!(weight > 0) || ![x, y, weight].every(Number.isFinite)) return;
            const left = Math.max(0, Math.ceil(x - radius));
            const right = Math.min(width - 1, Math.floor(x + radius));
            const top = Math.max(0, Math.ceil(y - radius));
            const bottom = Math.min(height - 1, Math.floor(y + radius));
            for (let row = top; row <= bottom; row++) {
                for (let col = left; col <= right; col++) {
                    const distance = ((col - x) ** 2 + (row - y) ** 2) / (radius * radius);
                    if (distance < 1) values[row * width + col] += weight * (Math.exp(-4.5 * distance) - tail) / (1 - tail);
                }
            }
        });
        return values;
    }

    function render(canvas, width, height, points, radius, maximum) {
        // A half-resolution field keeps pan/zoom responsive on mobile; the browser
        // interpolates the continuous colour surface to the full viewport.
        const scale = 2;
        canvas.width = Math.ceil(width / scale);
        canvas.height = Math.ceil(height / scale);
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        const context = canvas.getContext('2d');
        if (!context || !canvas.width || !canvas.height) return;
        const values = density(canvas.width, canvas.height, points.map(p => ({ ...p, x: p.x / scale, y: p.y / scale })), radius / scale);
        const pixels = context.createImageData(canvas.width, canvas.height);
        values.forEach((value, index) => {
            if (value <= 0) return;
            const intensity = Math.min(1, value / Math.max(1, maximum));
            const stop = intensity * (colors.length - 1);
            const low = Math.min(colors.length - 2, Math.floor(stop));
            const mix = stop - low;
            const offset = index * 4;
            for (let channel = 0; channel < 3; channel++) {
                pixels.data[offset + channel] = Math.round(colors[low][channel] * (1 - mix) + colors[low + 1][channel] * mix);
            }
            pixels.data[offset + 3] = Math.round(215 * Math.min(1, intensity * 6));
        });
        context.putImageData(pixels, 0, 0);
    }

    function controls(prefix, redraw, setBoundaries) {
        const slider = document.getElementById(prefix + 'Radius');
        const toggle = document.getElementById(prefix + 'Boundaries');
        const output = document.getElementById(prefix + 'RadiusValue');
        const state = { radius: Number(slider.value) };
        slider.addEventListener('input', () => {
            state.radius = Number(slider.value);
            output.textContent = state.radius + ' m';
            redraw();
        });
        toggle.addEventListener('change', () => setBoundaries(toggle.checked));
        return state;
    }

    root.DiagnosisHeatmap = { polygons, location, scatterLocations, boundaryClearance, metersPerPixel, density, render, controls, diagnosisColor };
})(typeof window === 'undefined' ? globalThis : window);
