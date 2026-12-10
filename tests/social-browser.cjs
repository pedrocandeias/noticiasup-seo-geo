/* Disposable localhost installation only; see README. Edits article 1. */
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:8092';
const classic = process.env.NUPSG_TEST_CLASSIC === '1';
(async () => {
    const browser = await chromium.launch({headless:true,args:['--no-sandbox']});
    const context = await browser.newContext({viewport:{width:1440,height:1100},permissions:['clipboard-read','clipboard-write']});
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    async function openSocial() {
        await page.locator('#nupsg-tab-social').waitFor({state:'attached'});
        if (!classic) {
            await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId?.() === 1);
            await page.evaluate(() => wp.data.dispatch('core/preferences').set('core/edit-post', 'metaBoxesMainIsOpen', true));
        }
        if (await page.locator('#nupsg-editor.closed').count()) await page.locator('#nupsg-editor .handlediv').click();
        await page.locator('#nupsg-tab-social').waitFor({state:'visible'});
        await page.locator('#nupsg-tab-social').click();
    }
    async function save() {
        if (classic) {
            // Repeated saves redirect to the same URL; wait for navigation,
            // not a URL condition that may already be true before submitting.
            await Promise.all([page.waitForNavigation({waitUntil:'load'}),page.locator('#publish').click()]);
        } else {
            await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
            await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost());
        }
        await page.reload();
        await openSocial();
    }
    try {
        await page.goto(`${base}/wp-login.php`);
        await page.locator('#user_login').fill('import-test');
        await page.locator('#user_pass').fill(process.env.NUPSG_IMPORT_TEST_PASSWORD || 'nupsg-local-import-test');
        await Promise.all([page.waitForURL('**/wp-admin/'),page.locator('#wp-submit').click()]);
        await page.goto(`${base}/wp-admin/post.php?post=1&action=edit`);
        if (!classic) {
            await page.waitForFunction(() => window.wp?.data?.select('core/editor')?.getCurrentPostId?.() === 1);
            const close = page.getByRole('button',{name:'Close',exact:true});
            if (await close.count() && await close.first().isVisible()) await close.first().click();
        }
        await openSocial();
        assert.equal(await page.locator('#nupsg-network option').count(),9);
        await page.locator('#nupsg-social_title').fill('Shared social title');
        await page.locator('#nupsg-social_description').fill('Shared social description');
        await page.locator('#nupsg-social_keywords').fill('ciência, U.Porto');
        const networks = await page.locator('#nupsg-network option').evaluateAll(options => options.map(o=>o.value));
        for (const network of networks) {
            await page.locator('#nupsg-network').selectOption(network);
            await page.locator(`#nupsg-social_${network}_title`).fill(`${network} title ${classic ? 'classic' : 'block'}`);
            await page.locator(`#nupsg-social_${network}_description`).fill(`Descrição ${network}\nSecond line.`);
            await page.locator(`#nupsg-social_${network}_keywords`).fill(`Porto, #${network}`);
        }
        await page.locator('#nupsg-network').selectOption('youtube');
        await page.locator('[data-field="nupsg-social_youtube_image"].nupsg-choose-image').click();
        const library = page.getByRole('tab',{name:'Media Library',exact:true});
        if (await library.count()) await library.click();
        await page.locator('.attachments .attachment:has(img[src*="logo-uporto"])').first().click();
        await page.getByRole('button',{name:'Use this image',exact:true}).click();
        const image = await page.locator('#nupsg-social_youtube_image').inputValue();
        assert.match(image, /logo-uporto/);
        await page.locator('[data-network="youtube"] .nupsg-image-preview').waitFor({state:'visible'});
        await page.locator('#nupsg-copy-social').click();
        const copied = await page.evaluate(() => navigator.clipboard.readText());
        assert.match(copied,/youtube title/);
        assert.match(copied,/#youtube/);
        assert.match(copied,/logo-uporto/);
        for (const network of ['facebook','x']) {
            await page.locator('#nupsg-network').selectOption(network);
            await page.locator(`#nupsg-social_${network}_image`).fill(`${image}?network=${network}`);
        }
        await save();
        for (const network of networks) {
            await page.locator('#nupsg-network').selectOption(network);
            assert.equal(await page.locator(`#nupsg-social_${network}_title`).inputValue(),`${network} title ${classic ? 'classic' : 'block'}`);
            assert.equal(await page.locator(`#nupsg-social_${network}_description`).inputValue(),`Descrição ${network}\nSecond line.`);
            assert.equal(await page.locator(`#nupsg-social_${network}_keywords`).inputValue(),`Porto, #${network}`);
        }
        assert.equal(await page.locator('#nupsg-social_youtube_image').inputValue(),image);
        await page.locator('#nupsg-editor').screenshot({path:`/tmp/nupsg-social-${classic ? 'classic' : 'block'}.png`});
        const frontend = await context.newPage();
        await frontend.goto(`${base}/?p=1`);
        assert.equal(await frontend.locator('meta[property="og:title"]').count(),1);
        assert.equal(await frontend.locator('meta[property="og:title"]').getAttribute('content'),`facebook title ${classic ? 'classic' : 'block'}`);
        assert.equal(await frontend.locator('meta[name="twitter:title"]').getAttribute('content'),`x title ${classic ? 'classic' : 'block'}`);
        assert.equal(await frontend.locator('meta[property="og:image"]').getAttribute('content'),`${image}?network=facebook`);
        assert.equal(await frontend.locator('meta[name="twitter:image"]').getAttribute('content'),`${image}?network=x`);
        await page.locator('[data-field="nupsg-social_youtube_image"].nupsg-clear-image').click();
        await page.locator('#nupsg-social_youtube_title').fill('');
        assert.match(await page.locator('#nupsg-publishing-details').inputValue(),/Shared social title/);
        await save();
        await page.locator('#nupsg-network').selectOption('youtube');
        assert.equal(await page.locator('#nupsg-social_youtube_image').inputValue(),'');
        assert.equal(await page.locator('#nupsg-social_youtube_title').inputValue(),'');
        await page.setViewportSize({width:390,height:844});
        assert.equal(await page.locator('.nupsg-editor').evaluate(el => el.scrollWidth <= el.clientWidth),true);
        assert.deepEqual(errors,[]);
        console.log(`PASS ${classic ? 'Classic' : 'Block'} editor: nine network profiles, image picker, clipboard, save/reload, fallbacks, distinct public cards and mobile layout`);
    } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
