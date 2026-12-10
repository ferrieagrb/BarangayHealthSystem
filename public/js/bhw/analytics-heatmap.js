(function () {
    'use strict';
    const heat = window.DiagnosisHeatmap;

    heat.addBasemap = function (map, prefix) {
        const streets = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        });
        const satellite = L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 19,
            attribution: 'Imagery &copy; <a href="https://doc.arcgis.com/en/data-appliance/latest/imagery-elevation/world-imagery.htm">Esri</a>, Maxar, Earthstar Geographics, and the GIS User Community'
        });
        const warn = () => {
            const status = document.getElementById(prefix + 'Status');
            if (status) status.textContent = 'The background map could not load. Try the other map view or reload the page.';
        };
        streets.on('tileerror', warn);
        satellite.on('tileerror', warn);
        satellite.addTo(map);
        const toolbar = document.getElementById(prefix + 'MapTools');
        let returnButton;
        if (toolbar) {
            const select = toolbar.querySelector('select');
            const layers = { satellite, street: streets };
            select.value = 'satellite';
            select.addEventListener('change', () => {
                const selected = layers[select.value];
                Object.values(layers).forEach(layer => {
                    if (layer !== selected) map.removeLayer(layer);
                });
                selected.addTo(map);
            });
            returnButton = toolbar.querySelector('button');
            toolbar.hidden = false;
        } else {
            const basemaps = L.control.layers({ 'Satellite': satellite, 'Street map': streets }, null, { collapsed: false }).addTo(map);
            returnButton = L.DomUtil.create('button', 'heatmap-return-button', basemaps.getContainer());
        }
        returnButton.type = 'button';
        returnButton.textContent = 'Balik sa Amuyong';
        returnButton.title = 'Ibalik ang mapa sa Barangay Amuyong';
        L.DomEvent.disableClickPropagation(returnButton);
        L.DomEvent.on(returnButton, 'click', () => {
            map.closePopup();
            map.setView([14.0668, 120.8531], 15, { animate: false });
        });
        L.control.scale({ imperial: false }).addTo(map);
    };

    heat.addDiagnosisDots = function (map, areas, prefix) {
        const dots = L.layerGroup().addTo(map);
        const types = new Map();
        const markerSizes = [];
        areas.forEach(area => {
            const entries = (area.diagnoses || []).filter(entry => Number(entry.count) > 0)
                .sort((a, b) => a.diagnosis.localeCompare(b.diagnosis));
            if (!entries.length) return;
            const positions = heat.scatterLocations(area, entries.length);
            entries.forEach((entry, index) => {
                const position = positions[index];
                if (!position) return;
                const name = entry.diagnosis.trim();
                types.set(name.toLowerCase(), name);
                const dot = document.createElement('button');
                dot.type = 'button';
                dot.className = 'diagnosis-dot';
                dot.style.setProperty('--diagnosis-dot-color', heat.diagnosisColor(name));
                markerSizes.push({ dot, position, clearance: heat.boundaryClearance(position, area.boundary || area.dot_boundary) });
                dot.title = `${name}: ${entry.count} diagnosis records`;
                dot.setAttribute('aria-label', `${area.label || area.name}: ${dot.title}`);
                L.DomEvent.disableClickPropagation(dot);
                dot.addEventListener('click', () => {
                    const popup = document.createElement('div');
                    const title = document.createElement('strong');
                    title.textContent = name;
                    const details = document.createElement('div');
                    details.textContent = `${area.label || area.name}: ${entry.count} diagnosis records`;
                    const note = document.createElement('small');
                    note.textContent = 'Representative position within this area; not an individual household.';
                    popup.append(title, details, note);
                    L.popup().setLatLng([position.lat, position.lng]).setContent(popup).openOn(map);
                });
                L.marker([position.lat, position.lng], {
                    icon: L.divIcon({ html: dot, className: 'diagnosis-dot-marker', iconSize: [10, 10], iconAnchor: [5, 5] }),
                    keyboard: false, zIndexOffset: 500
                }).addTo(dots);
            });
        });
        const resizeDots = () => {
            markerSizes.forEach(({ dot, position, clearance }) => {
                const size = Math.min(10, Math.floor(2 * (clearance / heat.metersPerPixel(position.lat, map.getZoom()) - 6)));
                dot.hidden = size < 4;
                dot.style.setProperty('--diagnosis-dot-size', Math.max(4, size) + 'px');
            });
        };
        map.on('zoomend', resizeDots);
        resizeDots();
        const legend = document.getElementById(prefix + 'DiagnosisLegend');
        if (legend) {
            legend.replaceChildren();
            [...types.values()].sort((a, b) => a.localeCompare(b)).forEach(name => {
                const item = document.createElement('span');
                const swatch = document.createElement('i');
                swatch.style.backgroundColor = heat.diagnosisColor(name);
                swatch.setAttribute('aria-hidden', 'true');
                item.append(swatch, document.createTextNode(name));
                legend.append(item);
            });
            if (!types.size) legend.textContent = 'No diagnosis types are available for display in these areas.';
        }
        const toggle = document.getElementById(prefix + 'Dots');
        toggle?.addEventListener('change', () => {
            if (toggle.checked) dots.addTo(map);
            else map.removeLayer(dots);
        });
        return dots;
    };

    heat.addToLeaflet = function (map, areas, boundaries, prefix) {
        heat.addDiagnosisDots(map, areas, prefix);
        const points = areas.map(area => {
            const center = heat.location(area);
            return center ? { ...center, weight: Number(area.records_count) } : null;
        }).filter(point => point?.weight > 0);
        const maximum = Math.max(1, ...points.map(point => point.weight));
        const pane = map.createPane('diagnosisHeat');
        pane.style.zIndex = '350';
        pane.style.pointerEvents = 'none';
        const HeatLayer = L.Layer.extend({
            onAdd() {
                this.canvas = L.DomUtil.create('canvas', 'diagnosis-heatmap-canvas', pane);
                this.canvas.setAttribute('aria-hidden', 'true');
                this.redraw();
            },
            onRemove() { cancelAnimationFrame(this.frame); this.canvas.remove(); },
            getEvents() { return { move: this.redraw, zoomend: this.redraw, resize: this.redraw, viewreset: this.redraw }; },
            redraw() {
                cancelAnimationFrame(this.frame);
                this.frame = requestAnimationFrame(() => {
                    if (!this._map) return;
                    const origin = map.containerPointToLayerPoint([0, 0]);
                    L.DomUtil.setPosition(this.canvas, origin);
                    const size = map.getSize();
                    const projected = points.map(point => {
                        const pixel = map.latLngToContainerPoint([point.lat, point.lng]);
                        return { x: pixel.x, y: pixel.y, weight: point.weight };
                    });
                    heat.render(this.canvas, size.x, size.y, projected,
                        settings.radius / heat.metersPerPixel(map.getCenter().lat, map.getZoom()), maximum);
                });
            }
        });
        const layer = new HeatLayer();
        const settings = heat.controls(prefix, () => layer.redraw(), visible => {
            if (visible) boundaries.addTo(map);
            else map.removeLayer(boundaries);
        });
        layer.addTo(map);
        const observer = new ResizeObserver(() => map.invalidateSize());
        observer.observe(map.getContainer());
        map.once('unload', () => observer.disconnect());
        document.getElementById(prefix + 'Status').textContent = points.length ? '' : 'No mapped diagnoses match these filters.';
        return layer;
    };
})();
