/* Run only against the isolated /tmp WordPress test installation. */
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert = require('node:assert/strict');
const base = process.env.NUPSG_TEST_URL || 'http://127.0.0.1:8091';
assert.equal(new URL(base).hostname, '127.0.0.1', 'Browser tests require the isolated loopback site');

(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await page.goto(`${base}/wp-login.php`);
        await page.locator('#user_login').fill('seo-test');
        await page.locator('#user_pass').fill(process.env.NUPSG_TEST_PASSWORD || 'nupsg-local-test-only');
        await Promise.all([page.waitForURL('**/wp-admin/'), page.locator('#wp-submit').click()]);
        await page.goto(`${base}/wp-admin/admin.php?page=nupsg`);
        await page.locator('#nupsg-scan').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-scan-status').textContent.includes('Scan complete'));
        console.log('PASS Site-wide scan completes through authenticated AJAX');
        await page.reload();
        await page.screenshot({ path: '/tmp/nupsg-overview.png', fullPage: true });

        await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=settings`);
        await page.locator('#setting-organization').fill('Universidade do Porto');
        await page.locator('#setting-llms').check();
        await Promise.all([page.waitForResponse(response => response.url().endsWith('/wp-admin/options.php') && response.request().method() === 'POST'), page.locator('#submit').click()]);
        await page.waitForLoadState('domcontentloaded');
        await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=settings`);
        assert.equal(await page.locator('#setting-organization').inputValue(), 'Universidade do Porto');
        assert.equal(await page.locator('#setting-llms').isChecked(), true);
        assert.equal(await page.locator('#setting-openseo_key').inputValue(), '');
        console.log('PASS Settings save and reload without exposing credentials');

        await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=openseo`);
        await page.locator('[data-openseo="projects"]').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-openseo-status').textContent.includes('API key'));
        console.log('PASS OpenSEO missing-credentials state is actionable');

        await page.goto(`${base}/wp-admin/post.php?post=1&action=edit`);
        await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId?.() === 1);
        const close = page.getByRole('button', { name: 'Close', exact: true });
        if (await close.count() && await close.first().isVisible()) await close.first().click();
        await page.evaluate(() => {
            wp.data.dispatch('core/editor').editPost({ title: 'Universidade do Porto lança programa de investigação', excerpt: 'A Universidade do Porto apresenta um programa de investigação com novas oportunidades para estudantes e investigadores.' });
            wp.data.dispatch('core/block-editor').resetBlocks(wp.blocks.parse('<p>A Universidade do Porto lança um programa de investigação em 2026 para apoiar estudantes e investigadores. A iniciativa reúne 30 equipas e cria novas oportunidades de colaboração com a comunidade local.</p><h2>Quem pode participar?</h2><p>Segundo Maria Silva, “Este programa permite aproximar a ciência das pessoas e criar conhecimento”. As candidaturas abrem em janeiro de 2026.</p><h2>Como participar?</h2><p>Consulte as condições no <a href="https://www.up.pt/">portal da Universidade</a> e a <a href="/">cobertura anterior</a>.</p>'));
        });
        if (!(await page.locator('#nupsg-keyword').isVisible())) {
            await page.getByRole('button', { name: /Meta Boxes/i }).first().press('Enter');
        }
        await page.locator('#nupsg-keyword').fill('Universidade do Porto');
        await page.locator('#nupsg-title').fill('Investigação na Universidade do Porto');
        await page.locator('#nupsg-description').fill('Conheça o programa de investigação da Universidade do Porto e descubra as oportunidades para estudantes, equipas e investigadores.');
        await page.locator('#nupsg-refresh').click();
        await page.waitForFunction(() => document.querySelector('#nupsg-preview-title').textContent === 'Investigação na Universidade do Porto' && !document.querySelector('#nupsg-analysis-status').textContent);
        assert.equal(await page.locator('#nupsg-seo-report .nupsg-check').count(), 10);
        await page.locator('#nupsg-tab-geo').click();
        assert.equal(await page.locator('#nupsg-geo-report .nupsg-check').count(), 12);
        await page.locator('#nupsg-summary').fill('A Universidade do Porto abre um programa de investigação em 2026.');
        await page.locator('#nupsg-tab-social').click();
        await page.locator('#nupsg-social_title').fill('Investigação U.Porto');
        await page.locator('#nupsg-tab-advanced').click();
        await page.locator('[name="nupsg[noindex]"]').check();
        await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
        await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost());
        await page.reload();
        await page.waitForSelector('#nupsg-title', { state: 'attached' });
        if (!(await page.locator('#nupsg-title').isVisible())) await page.getByRole('button', { name: /Meta Boxes/i }).first().press('Enter');
        assert.equal(await page.locator('#nupsg-title').inputValue(), 'Investigação na Universidade do Porto');
        await page.locator('#nupsg-tab-advanced').click();
        assert.equal(await page.locator('[name="nupsg[noindex]"]').isChecked(), true);
        await page.locator('#nupsg-tab-geo').click();
        assert.equal(await page.locator('#nupsg-summary').inputValue(), 'A Universidade do Porto abre um programa de investigação em 2026.');
        await page.locator('#nupsg-tab-search').click();
        await page.locator('#nupsg-editor').scrollIntoViewIfNeeded();
        await page.locator('#nupsg-editor').screenshot({ path: '/tmp/nupsg-editor.png' });
        console.log('PASS Gutenberg analysis, all tabs and legacy metabox save/reload');

        const frontend = await browser.newPage();
        await frontend.goto(`${base}/?p=1`);
        assert.equal(await frontend.title(), 'Investigação na Universidade do Porto');
        assert.match(await frontend.locator('meta[name="robots"]').getAttribute('content'), /noindex/);
        assert.equal(await frontend.locator('link[rel="canonical"]').count(), 1);
        assert.equal(await frontend.locator('meta[property="og:title"]').getAttribute('content'), 'Investigação U.Porto');
        assert.match(await frontend.locator('.nupsg-summary').innerText(), /programa de investigação/);
        const graph = JSON.parse(await frontend.locator('script[type="application/ld+json"]').textContent());
        assert.equal(graph['@graph'].find(node => node['@type'] === 'Organization').name, 'Universidade do Porto');
        console.log('PASS Front-end title, canonical, robots, social, visible summary and JSON-LD');
        const llms = await frontend.request.get(`${base}/llms.txt`);
        assert.equal(llms.status(), 200);
        assert.match(llms.headers()['content-type'], /text\/plain/);
        assert.equal((await llms.text()).includes('Universidade do Porto lança programa'), false);
        console.log('PASS llms.txt HTTP route excludes noindex content');
        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`${base}/wp-admin/admin.php?page=nupsg`);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        await page.screenshot({ path: '/tmp/nupsg-mobile.png', fullPage: true });
        assert.deepEqual(errors, []);
        console.log('PASS Mobile dashboard layout and no uncaught JavaScript errors');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
