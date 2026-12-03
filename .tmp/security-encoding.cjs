const fs = require('node:fs'), cp = require('node:child_process');
const decoder = new TextDecoder('windows-1252');
const files = cp.execFileSync('git', ['diff', '--name-only'], { encoding: 'utf8' }).trim().split(/\r?\n/);
for (const file of files.filter(file => file.endsWith('.blade.php'))) {
    let text = fs.readFileSync(file, 'utf8');
    if (!text.includes('password-toggle.js')) continue;
    const original = cp.execFileSync('git', ['show', 'HEAD:' + file], { encoding: 'utf8' });
    const before = text;
    for (const token of new Set(original.match(/[^\x00-\x7f]+/g) || [])) {
        const garbled = decoder.decode(Buffer.from(token));
        if (token !== garbled) text = text.replaceAll(garbled, token);
    }
    if (text !== before) { fs.writeFileSync(file, text); console.log('Preserved UTF-8 in ' + file); }
}
