/* Disposable localhost WordPress only. Mutates its post 1, options and plugins. */
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const base = 'http://127.0.0.1:8092';
const root = '/tmp/nupsg-importer-wp';
const wp = (...args) => execFileSync('wp', [`--path=${root}`, ...args], {encoding:'utf8'}).trim();
const get = path => fetch(base + path, {redirect:'manual'});
(async () => {
    assert.equal(wp('config','get','DB_NAME'),'nupsg_importer_test');
    wp('option','update','blog_public','1');
    wp('post','meta','update','1','_nupsg_noindex','0');
    wp('option','update','permalink_structure','/%postname%/');
    wp('rewrite','flush');
    fs.mkdirSync(`${root}/wp-content/mu-plugins`,{recursive:true});
    fs.writeFileSync(`${root}/wp-content/mu-plugins/sitemap-test.php`,'<?php add_filter("nupsg_sitemap_entries_per_page", static function(){return 2;});');
    wp('eval','set_post_thumbnail(1,get_posts(array("post_type"=>"attachment","numberposts"=>1,"fields"=>"ids"))[0]);');
    for (let i=0;i<4;i++) wp('post','create','--post_status=publish',`--post_title=Sitemap fixture ${i}`,'--porcelain');
    const response = await get('/sitemap_index.xml');
    assert.equal(response.status,200);
    assert.match(response.headers.get('content-type'),/application\/xml/);
    assert.match(response.headers.get('x-robots-tag'),/noindex/);
    const index = await response.text();
    assert.match(index,/<sitemapindex/);
    assert.match(index,/post-sitemap3.xml/);
    assert.doesNotMatch(index,/<html/i);
    for (const alias of ['/sitemap.xml','/wp-sitemap.xml']) {
        const r = await get(alias);
        assert.equal(r.status,301);
        assert.equal(r.headers.get('location'),`${base}/sitemap_index.xml`);
    }
    for (let page=1;page<=3;page++) {
        const r = await get(`/post-sitemap${page===1?'':page}.xml`);
        assert.equal(r.status,200);
        const text = await r.text();
        assert.ok((text.match(/<url>/g)||[]).length<=2);
        if (page===1) assert.match(text,/<image:image>/);
    }
    assert.equal((await get('/post-sitemap99999.xml')).status,404);
    assert.equal((await get('/unknown-sitemap.xml')).status,404);
    assert.equal((await get('/?nupsg_sitemap=post&nupsg_page[]=1')).status,404);
    const robots = await (await get('/robots.txt')).text();
    assert.match(robots,/Sitemap: http:\/\/127.0.0.1:8092\/sitemap_index.xml/);
    const postUrl = wp('eval','echo get_permalink(1);');
    wp('post','meta','update','1','_nupsg_noindex','1');
    assert.equal((await (await get('/post-sitemap.xml')).text()).includes(`<loc>${postUrl}</loc>`),false);
    wp('option','update','blog_public','0');
    assert.equal((await get('/sitemap_index.xml')).status,404);
    assert.equal((await get('/sitemap.xml')).status,404);
    assert.equal((await (await get('/robots.txt')).text()).includes('Sitemap:'),false);
    wp('option','update','blog_public','1');
    wp('plugin','activate','wordpress-seo');
    wp('rewrite','flush');
    assert.equal((await get('/sitemap_index.xml')).status,200);
    wp('plugin','deactivate','wordpress-seo');
    // No rewrite flush here: the replacement must work immediately after Yoast.
    const after = await get('/sitemap_index.xml');
    assert.equal(after.status,200);
    assert.match(await after.text(),/post-sitemap3.xml/);
    console.log('PASS HTTP XML, index pagination, featured images, aliases, 404s, query validation, robots.txt, immediate noindex/privacy changes and Yoast deactivation without flushing permalinks.');
})().catch(error => {console.error(error);process.exitCode=1;});
