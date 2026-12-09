/* Disposable localhost installation only. See README for the fixture setup. */
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:8092';
(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await page.goto(`${base}/wp-login.php`);
        await page.locator('#user_login').fill('import-test');
        await page.locator('#user_pass').fill(process.env.NUPSG_IMPORT_TEST_PASSWORD || 'nupsg-local-import-test');
        await Promise.all([page.waitForURL('**/wp-admin/'), page.locator('#wp-submit').click()]);
        await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=import`);
        await page.waitForFunction(() => !document.querySelector('#nupsg-import-preview').disabled);
        assert.equal(await page.locator('#nupsg-import-start').isDisabled(), true);
        await page.route('**/admin-ajax.php', async route => {
            if ((route.request().postData() || '').includes('operation=step')) await new Promise(resolve => setTimeout(resolve, 300));
            await route.continue();
        });
        const step = () => page.waitForRequest(request => (request.postData() || '').includes('action=nupsg_import') && (request.postData() || '').includes('operation=step'));
        const firstStep = step();
        await page.locator('#nupsg-import-preview').click();
        await firstStep;
        await page.locator('#nupsg-import-pause').click();
        await page.locator('#nupsg-import-resume').waitFor({ state: 'visible' });
        assert.match(await page.locator('#nupsg-import-status').innerText(), /Paused/);
        await page.reload();
        await page.locator('#nupsg-import-resume').waitFor({ state: 'visible' });
        await page.locator('#nupsg-import-resume').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-import-status').textContent.includes('Preview complete'));
        assert.match(await page.locator('#nupsg-import-counts').innerText(), /Articles checked\s+61/);
        assert.equal(await page.locator('#nupsg-import-start').isEnabled(), true);
        assert.match(await page.locator('#nupsg-import-reasons').innerText(), /Template could not be resolved/);
        console.log('PASS Browser preview, pause/reload/resume and skipped-field report');
        const importStep = step();
        await page.locator('#nupsg-import-start').click();
        await importStep;
        await page.locator('#nupsg-import-pause').click();
        await page.locator('#nupsg-import-resume').waitFor({ state: 'visible' });
        await page.reload();
        await page.locator('#nupsg-import-resume').waitFor({ state: 'visible' });
        await page.locator('#nupsg-import-resume').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-import-status').textContent.includes('Import complete'));
        assert.match(await page.locator('#nupsg-import-counts').innerText(), /Fields copied\s+60/);
        assert.match(await page.locator('#nupsg-import-counts').innerText(), /Existing fields protected\s+1/);
        await page.screenshot({ path: '/tmp/nupsg-importer-browser.png', fullPage: true });
        console.log('PASS Browser import and reload/resume preserve existing fields');
        await page.locator('#nupsg-import-preview').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-import-status').textContent.includes('Preview complete'));
        assert.match(await page.locator('#nupsg-import-counts').innerText(), /Fields eligible\s+0/);
        assert.equal(await page.locator('#nupsg-import-start').isDisabled(), true);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.deepEqual(errors, []);
        console.log('PASS Repeat preview finds no remaining fields; mobile layout and JavaScript checks pass');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
