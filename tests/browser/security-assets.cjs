const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const { test } = require('node:test');
const root = path.resolve(__dirname, '../..');
const walk = dir => fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => entry.isDirectory()
    ? walk(path.join(dir, entry.name)) : [path.join(dir, entry.name)]);

test('every trusted Blade script/style has an explicit nonce and no inline event attributes remain', () => {
    for (const file of walk(path.join(root, 'resources/views')).filter(file => file.endsWith('.blade.php'))) {
        const source = fs.readFileSync(file, 'utf8');
        assert.doesNotMatch(source, /<(script|style)\b(?! nonce=)/, file);
        assert.doesNotMatch(source, /\son(?:click|change|input|error|load|submit|keydown|keyup|focus|blur)\s*=/i, file);
    }
});

test('locally hosted vendor files match their fixed integrity manifest', () => {
    const manifest = JSON.parse(fs.readFileSync(path.join(root, 'public/vendor/manifest.json')));
    for (const [name, entry] of Object.entries(manifest)) {
        const hash = crypto.createHash('sha384').update(fs.readFileSync(path.join(root, 'public/vendor', name))).digest('base64');
        assert.equal(hash, entry.sha384, name);
        assert.match(entry.source, /@\d+\.\d+\.\d+\//, 'Vendor sources must have exact versions');
    }
});
