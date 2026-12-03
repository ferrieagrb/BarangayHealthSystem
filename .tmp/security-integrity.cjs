const fs = require('node:fs'), path = require('node:path'), crypto = require('node:crypto');
const walk = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(e => e.isDirectory() ? walk(path.join(dir, e.name)) : [path.join(dir, e.name)]);
const hash = file => 'sha384-' + crypto.createHash('sha384').update(fs.readFileSync(file)).digest('base64');
if (hash('public/vendor/apexcharts.min.js') !== hash('.tmp/apexcharts-pinned.js')) throw Error('ApexCharts version mismatch');
const styles = {
    'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css': '.tmp/fontawesome.css',
    'https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css': '.tmp/boxicons.css',
    'https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css': '.tmp/cropper.css',
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css': '.tmp/leaflet.css',
};
for (const file of walk('resources/views')) {
    let source = fs.readFileSync(file, 'utf8');
    const before = source;
    for (const [url, local] of Object.entries(styles)) {
        // Use a simple URL token match; Blade expressions contain > characters.
        const escaped = url.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        source = source.replace(new RegExp(`href=(["'])${escaped}\\1(?: integrity="[^"]*" crossorigin="[^"]*")?`, 'g'),
            `href="${url}" integrity="${hash(local)}" crossorigin="anonymous"`);
    }
    for (const name of Object.keys(JSON.parse(fs.readFileSync('public/vendor/manifest.json')))) {
        const token = `src="{{ asset('vendor/${name}') }}"`;
        const escaped = token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        source = source.replace(new RegExp(escaped + '(?: integrity="[^"]*" crossorigin="[^"]*")?', 'g'),
            `${token} integrity="${hash('public/vendor/' + name)}" crossorigin="anonymous"`);
    }
    source = source.replace(/^.*<link[^\n]*https:\/\/cdn\.jsdelivr\.net\/npm\/fullcalendar@6\.1\.15\/index\.global\.min\.css[^\n]*\r?\n/gm, '');
    source = source.replace('https://unpkg.com; style-src', 'https://unpkg.com; style-src');
    if (source !== before) fs.writeFileSync(file, source);
}
console.log('Pinned script and stylesheet integrity annotations updated.');
