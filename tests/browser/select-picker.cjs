const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const publicRoot = path.resolve(__dirname, '../../public');

const groups = Array.from({ length: 6 }, (_, index) => {
    const purok = index + 1;
    return `<optgroup label="Purok ${purok}">${['a', 'b', 'c'].map(group =>
        `<option value="${purok}${group}">${purok}${group}</option>`).join('')}</optgroup>`;
}).join('');

async function assertFits(page, list) {
    await list.waitFor({ state: 'visible' });
    const bounds = await list.boundingBox();
    const { width, height } = page.viewportSize();
    assert(bounds.x >= 0 && bounds.y >= 0 && bounds.x + bounds.width <= width && bounds.y + bounds.height <= height);
    assert(bounds.height <= 260);
}

(async () => {
    const browser = await chromium.launch({
        executablePath: process.env.BHEAMS_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    });

    try {
        for (const [role, width] of [['bhw', 320], ['citizen', 390], ['admin', 768], ['superadmin', 1366]]) {
            const page = await browser.newPage({ viewport: { width, height: 570 }, hasTouch: width <= 390 });
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.setContent(`<body data-appearance-role="${role}">
                <main style="width: min(100%, 420px); margin-inline-start: auto">
                    <form id="filters">
                        <label><span>Purok / subgroup</span>
                            <select id="subgroup" name="subgroup"><option value="">All assigned subgroups</option>${groups}</select>
                        </label>
                        <select id="native" aria-label="Native select" data-native-select><option>Original</option></select>
                        <select id="multi" multiple aria-label="Multiple values"><option>Original</option></select>
                        <select id="vaccine" aria-label="Vaccine" data-medical-autocomplete="vaccine"><option>Original</option></select>
                    </form>
                    <dialog id="edit">
                        <label for="category">Category</label>
                        <select id="category" required><option value="" disabled selected>Choose a category</option>
                            <option value="medicine">Medicine</option><option value="equipment">Equipment</option></select>
                    </dialog>
                </main>
            </body>`);
            await page.addStyleTag({ path: path.join(publicRoot, 'css/supply-form-picker.css') });
            await page.addScriptTag({ path: path.join(publicRoot, 'js/supply-form-picker.js') });
            const trigger = page.locator('#subgroup_trigger');
            const list = page.locator('#subgroup_options');
            await trigger.click();
            await assertFits(page, list);
            assert.equal(await list.getByRole('group').count(), 6);
            assert(await list.evaluate(el => el.scrollHeight > el.clientHeight));

            await page.evaluate(() => {
                window.selectionEvents = [];
                const select = document.querySelector('#subgroup');
                for (const type of ['input', 'change']) {
                    select.addEventListener(type, event => window.selectionEvents.push(event.type));
                }
            });
            await trigger.press('End');
            await trigger.press('Enter');
            assert.equal(await trigger.textContent(), '6c');
            assert.equal(await page.locator('#filters').evaluate(form => new FormData(form).get('subgroup')), '6c');
            assert.deepEqual(await page.evaluate(() => window.selectionEvents), ['input', 'change']);

            await page.locator('#subgroup').evaluate(select => { select.value = '2a'; });
            assert.equal(await trigger.textContent(), '2a');
            await trigger.click();
            assert.equal(await list.getByRole('option', { name: '2a' }).getAttribute('aria-selected'), 'true');
            await trigger.press('Escape');
            assert.equal(await trigger.getAttribute('aria-expanded'), 'false');
            assert(await trigger.evaluate(el => el === document.activeElement));
            await page.locator('#filters').evaluate(form => form.reset());
            await page.getByRole('combobox', { name: /Purok \/ subgroup/ }).getByText('All assigned subgroups').waitFor();
            assert.equal(await page.locator('#native.select-picker-native, #multi.select-picker-native, #vaccine.select-picker-native').count(), 0);

            await page.locator('#edit').evaluate(dialog => dialog.showModal());
            const category = page.getByRole('combobox', { name: 'Category', exact: true });
            await category.click();
            const dialogList = page.locator('#category_options');
            await assertFits(page, dialogList);
            await category.press('Escape');
            assert(await page.locator('#edit').evaluate(dialog => dialog.open));
            await dialogList.waitFor({ state: 'hidden' });
            await category.click();
            await dialogList.getByRole('option', { name: 'Equipment' }).click();
            assert.equal(await page.locator('#category').inputValue(), 'equipment');
            await page.locator('#category').evaluate(select => select.add(new Option('Consumable', 'consumable')));
            await category.click();
            assert(await dialogList.getByRole('option', { name: 'Consumable' }).isVisible());
            await page.locator('#edit').evaluate(dialog => dialog.close());
            await dialogList.waitFor({ state: 'hidden' });
            assert.deepEqual(errors, []);
            console.log(`${role} at ${width}px: grouped, scrollable picker, native form values, keyboard, and dialog options passed.`);
            await page.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
