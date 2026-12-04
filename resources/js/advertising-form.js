export function displayAdvertisingMoney(value) {
    const [whole, fraction] = String(value ?? '').replace(',', '.').split('.');
    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction === undefined ? '' : ',' + fraction);
}

export function readAdvertisingMoney(value, decimals) {
    const clean = value.trim();
    if (!clean) return '';
    if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d*)?$/.test(clean)) return null;
    const [whole, fraction = ''] = clean.replaceAll('.', '').split(',');
    if (whole.length > 14 || fraction.length > decimals || (decimals === 0 && clean.includes(','))) return null;
    return whole.replace(/^0+(?=\d)/, '') + (fraction ? '.' + fraction : '');
}

window.advertisingMoney = (initial, decimals) => ({
    amount: String(initial ?? '').replace(',', '.'),
    editing: false,
    sync(value, input) {
        if (!this.editing) input.value = displayAdvertisingMoney(value);
    },
    read(input) {
        this.editing = true;
        const raw = readAdvertisingMoney(input.value, decimals);
        input.setCustomValidity(raw === null
            ? (decimals ? 'Ingresa un importe válido. Usa coma para separar los decimales.' : 'Ingresa un importe entero válido.')
            : '');
        this.amount = raw ?? '!';
    },
    finish(input) {
        this.editing = false;
        if (input.validity.valid) this.sync(this.amount, input);
    },
});

function loadLeaflet() {
    return Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')])
        .then(([module]) => module.default ?? module);
}

const searchable = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

window.advertisingLocations = (countries, state, limit, tiles, modified = false) => {
    let map, layers, L;
    let destroyed = false;
    return {
        location: state,
        search: '',
        opened: false,
        loading: false,
        placing: false,
        dirty: modified,
        mapReady: false,
        mapError: '',
        manual: false,
        latitude: '',
        longitude: '',
        coordinateError: '',
        sequence: 0,
        get matchingCountries() {
            const query = searchable(this.search.trim());
            return Object.entries(countries).filter(([code, name]) => searchable(name + ' ' + code).includes(query));
        },
        get selectedCountries() {
            return this.location.countries.map((code) => countries[code] ?? code).join(', ');
        },
        get pins() {
            return this.location.locations;
        },
        keys: new WeakMap(),
        pinKey(pin) {
            if (!this.keys.has(pin)) this.keys.set(pin, ++this.sequence);
            return this.keys.get(pin);
        },
        async toggleMap() {
            this.opened = !this.opened;
            if (!this.opened) {
                this.placing = false;
                return;
            }
            if (map) {
                this.$nextTick(() => map?.invalidateSize());
                return;
            }
            this.loading = true;
            try {
                L = await loadLeaflet();
                if (destroyed) return;
                const first = this.pins[0];
                map = L.map(this.$refs.locationMap, { scrollWheelZoom: false, worldCopyJump: true })
                    .setView(first ? [first.latitude, first.longitude] : [4.711, -74.072], 8);
                L.tileLayer(tiles, {
                    maxZoom: 19, referrerPolicy: 'strict-origin-when-cross-origin',
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
                }).on('tileerror', () => { this.mapError = 'Algunos datos del mapa no cargaron. También puedes ingresar coordenadas.'; }).addTo(map);
                layers = L.layerGroup().addTo(map);
                map.on('click', ({ latlng }) => {
                    if (this.placing) this.addPin(latlng.lat, latlng.wrap().lng);
                });
                this.drawPins();
                this.mapReady = true;
                this.$nextTick(() => map?.invalidateSize());
            } catch {
                this.mapError = 'No se pudo cargar el mapa. Agrega marcadores ingresando las coordenadas.';
                this.manual = true;
            } finally {
                this.loading = false;
            }
        },
        addPin(latitude, longitude) {
            if (this.pins.length >= limit) return;
            const pin = {latitude: Number(Number(latitude).toFixed(6)), longitude: Number(Number(longitude).toFixed(6)), radius: 16, distance_unit: 'kilometer'};
            this.pins.push(pin);
            this.placing = false;
            this.dirty = true;
            this.drawPins();
        },
        addCoordinates() {
            const latitude = Number(String(this.latitude).replace(',', '.'));
            const longitude = Number(String(this.longitude).replace(',', '.'));
            if (String(this.latitude).trim() === '' || String(this.longitude).trim() === ''
                || !Number.isFinite(latitude) || !Number.isFinite(longitude) || Math.abs(latitude) > 90 || Math.abs(longitude) > 180) {
                this.coordinateError = 'Ingresa una latitud entre −90 y 90 y una longitud entre −180 y 180.';
                return;
            }
            this.addPin(latitude, longitude);
            map?.panTo([latitude, longitude]);
            this.coordinateError = this.latitude = this.longitude = '';
        },
        maxRadius(pin) {
            return pin.distance_unit === 'mile' ? 50 : 80;
        },
        setRadius(pin, value) {
            if (!Number.isFinite(Number(value)) || Number(value) < 1 || Number(value) > this.maxRadius(pin)) return;
            pin.radius = Number(value);
            this.dirty = true;
            this.drawPins();
        },
        removePin(index) {
            this.pins.splice(index, 1);
            this.dirty = true;
            this.drawPins();
        },
        focusPin(pin) {
            map?.panTo([pin.latitude, pin.longitude]);
        },
        drawPins() {
            if (!layers) return;
            layers.clearLayers();
            this.pins.forEach((pin) => {
                const center = [pin.latitude, pin.longitude];
                const color = '#7c3aed';
                L.circle(center, {radius: pin.radius * (pin.distance_unit === 'mile' ? 1609.344 : 1000), color, fillOpacity: 0.2, interactive: false}).addTo(layers);
                L.circleMarker(center, {radius: 8, color: '#fff', fillColor: color, fillOpacity: 1, interactive: false}).addTo(layers);
            });
        },
        destroy() {
            destroyed = true;
            map?.remove();
            map = layers = null;
        },
    };
};
