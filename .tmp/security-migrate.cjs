const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const walk = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(e => e.isDirectory() ? walk(path.join(dir, e.name)) : [path.join(dir, e.name)]);
const replacements = new Map([
    ['https://cdn.jsdelivr.net/npm/apexcharts', "{{ asset('vendor/apexcharts.min.js') }}"],
    ['https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', "{{ asset('vendor/leaflet.js') }}"],
    ['https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js', "{{ asset('vendor/fullcalendar.min.js') }}"],
    ['https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js', "{{ asset('vendor/html5-qrcode.min.js') }}"],
    ['https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js', "{{ asset('vendor/cropper.min.js') }}"],
]);
const nonce = `nonce="{{ request()->attributes->get('csp_nonce') }}"`;
const simple = new Set(['openAddModal','closeAddModal','closeEditModal','openCategoryModal','openCatalogModal','closeCategoryModal','resetCategoryForm','closeCatalogModal','closeDepositModal','closeModal','closeCitizenSuccessPopup','enableEdit','handlePreSaveCheck','disableEdit','closeDeceasedModal','openFamilyRegistrationModal','closeFamilyRegistrationModal','closeFamilyModal','openCitizenPicker','closeCitizenPicker','filterCitizens','closeSubgroupPicker','filterSubgroups','resetFamilySubgroupFilter']);
let changed = 0;
for (const file of walk('resources/views').filter(f => f.endsWith('.blade.php'))) {
    const before = fs.readFileSync(file, 'utf8');
    let source = before;
    for (const [url, local] of replacements) source = source.replaceAll(`src="${url}"`, `src="${local}"`);
    // Explicit template annotations only; never authorize scripts in response HTML.
    source = source.replace(/<(script|style)\b(?![^>]*\bnonce=)/g, `<$1 ${nonce}`);
    if (/<head\s*>/.test(source) && !/pdf|export/i.test(file) && !source.includes("partials.security-runtime")) source = source.replace(/<head\s*>/, "$&\n@include('partials.security-runtime')");
    source = source.replace(/\bon(click|change|input|error)="([\s\S]*?)"/g, (attribute, event, raw) => {
        const code = raw.trim().replace(/;$/, '');
        const eventAttr = event === 'click' ? '' : ` data-csp-event="${event}"`;
        const action = name => `data-csp-action="${name}"${eventAttr}`;
        const call = code.match(/^(\w+)\(\)$/);
        if (call && simple.has(call[1])) return action(call[1]);
        if (code === 'this.form.submit()') return action('submitForm');
        if (code === 'this.form.requestSubmit()') return action('requestSubmitForm');
        if (code === 'event.stopPropagation()') return 'data-csp-stop-click';
        if (code === 'window.print()') return action('printPage');
        if (code === "document.getElementById('excelFileInput').click()") return action('chooseCitizenImport');
        if (code === "document.getElementById('importForm').requestSubmit()") return action('submitCitizenImport');
        if (code === "document.getElementById('familyPageAlert').remove()") return action('dismissFamilyAlert');
        if (code === 'openFamilyModal(this)') return action('openFamilyModal');
        if (code === 'openResetModal(this)') return action('openResetModal');
        if (code.startsWith('openEditModal(this.dataset.')) return action('openEditModal');
        if (code === 'openDepositModalForItem(@js($name))') return `${action('openDepositModalForItem')} data-item-name="{{ $name }}"`;
        if (/^editCategory\(/.test(code)) return `${action('editCategory')} data-category-id="{{ $cat->id }}" data-category-name="{{ $cat->name }}"`;
        const arg = code.match(/^(printCitizenSection|openSubgroupPicker|openPermissionModal|closePermissionModal)\('([^']*)'\)$/);
        if (arg) return `${action(arg[1])} data-csp-arg="${arg[2]}"`;
        const backdrop = code.match(/^handleModalBackdrop\(event, '([^']*)'\)$/);
        if (backdrop) return `${action('handleModalBackdrop')} data-csp-arg="${backdrop[1]}"`;
        const packs = code.match(/^togglePackRow\('([^']*)', this\)$/);
        if (packs) return `${action('togglePackRow')} data-csp-arg="${packs[1]}"`;
        const page = code.match(/^(changeCitizenPage|changeSubgroupPage)\((-?1)\)$/);
        if (page) return `${action(page[1])} data-csp-arg="${page[2]}"`;
        if (event === 'error' && code.includes('this.onerror=null;this.src=')) return 'data-csp-fallback-src="{{ $logoUrl }}"';
        throw new Error(`Unmapped handler in ${file}: ${code}`);
    });
    // Escaped JSON avoids breaking an HTML attribute on names containing apostrophes.
    source = source.replaceAll("data-family='{!! json_encode($fam) !!}'", 'data-family="{{ json_encode($fam) }}"');
    if (source !== before) { fs.writeFileSync(file, source); changed++; }
}
console.log(`Updated ${changed} Blade templates.`);
const sources = {
    'apexcharts.min.js': 'https://cdn.jsdelivr.net/npm/apexcharts@8.10.0/dist/apexcharts.min.js',
    'leaflet.js': 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
    'fullcalendar.min.js': 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js',
    'html5-qrcode.min.js': 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js',
    'cropper.min.js': 'https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js',
};
const manifest = Object.fromEntries(Object.entries(sources).map(([name, url]) => [name, {
    source: url, sha384: crypto.createHash('sha384').update(fs.readFileSync('public/vendor/' + name)).digest('base64'),
}]));
fs.writeFileSync('public/vendor/manifest.json', JSON.stringify(manifest, null, 2) + '\n');
const calendar = fs.readFileSync('public/vendor/fullcalendar.min.js', 'utf8');
console.log('FullCalendar nonce support:', calendar.match(/.{0,60}nonce.{0,80}/g)?.slice(0, 3));
