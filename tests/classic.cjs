/* Run on the isolated loopback site with the Classic Editor enabled. */
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert = require('node:assert/strict');
const base = process.env.NUPSG_TEST_URL || 'http://127.0.0.1:8091';
assert.equal(new URL(base).hostname, '127.0.0.1');
(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await page.goto(`${base}/wp-login.php`);
        await page.locator('#user_login').fill('seo-test');
        await page.locator('#user_pass').fill(process.env.NUPSG_TEST_PASSWORD || 'nupsg-local-test-only');
        await Promise.all([page.waitForURL('**/wp-admin/'), page.locator('#wp-submit').click()]);
        await page.goto(`${base}/wp-admin/post.php?post=1&action=edit`);
        await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
        await page.evaluate(() => tinymce.get('content').setContent('<p>A Universidade do Porto apresenta um programa de investigação com trinta equipas e novos projetos para a comunidade. O programa começa em janeiro e inclui atividades para estudantes de várias faculdades.</p>'));
        await page.locator('#nupsg-title').fill('Classic editor SEO title');
        await page.waitForFunction(() => document.querySelector('#nupsg-preview-title').textContent === 'Classic editor SEO title' && !document.querySelector('#nupsg-analysis-status').textContent);
        await page.locator('#nupsg-tab-geo').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#nupsg-panel-geo').isVisible(), true);
        await page.locator('#nupsg-summary').fill('A summary saved through the Classic Editor.');
        await Promise.all([page.waitForURL('**/post.php?post=1&action=edit&message=1'), page.locator('#publish').click()]);
        assert.equal(await page.locator('#nupsg-title').inputValue(), 'Classic editor SEO title');
        await page.locator('#nupsg-tab-geo').click();
        assert.equal(await page.locator('#nupsg-summary').inputValue(), 'A summary saved through the Classic Editor.');
        assert.deepEqual(errors, []);
        console.log('PASS Classic Editor TinyMCE live analysis, accessible tabs and save/reload');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
