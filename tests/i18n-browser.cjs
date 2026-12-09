/* Disposable localhost site: English site, pt_PT admin, Classic Editor, one
 * article with an unresolved Yoast Open Graph title. Never use on real content. */
const {chromium}=require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert=require('node:assert/strict');
const base='http://127.0.0.1:8092';
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 const page=await browser.newPage({viewport:{width:1440,height:1100}});
 const errors=[];
 page.on('pageerror',error=>errors.push(error.message));
 try{
  await page.goto(`${base}/wp-login.php`);
  await page.locator('#user_login').fill('import-test');
  await page.locator('#user_pass').fill(process.env.NUPSG_IMPORT_TEST_PASSWORD || 'nupsg-local-import-test');
  await Promise.all([page.waitForURL('**/wp-admin/'),page.locator('#wp-submit').click()]);
  await page.goto(`${base}/wp-admin/admin.php?page=nupsg`);
  assert.equal(await page.locator('html').getAttribute('lang'),'pt-PT');
  assert.match(await page.locator('.nupsg-app').innerText(),/Visão geral/);
  assert.match(await page.locator('.nupsg-app').innerText(),/Definições/);
  await page.locator('#nupsg-scan').click();
  await page.waitForFunction(()=>document.querySelector('#nupsg-scan-status').textContent.includes('Análise concluída'));
  await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=settings`);
  assert.match(await page.locator('.nupsg-app').innerText(),/Nome da entidade editora/);
  await page.goto(`${base}/wp-admin/post.php?post=1&action=edit`);
  assert.equal(await page.locator('#nupsg-tab-search').innerText(),'Pesquisa');
  assert.match(await page.locator('#nupsg-seo-report').innerText(),/Comprimento do título SEO/);
  await page.locator('#nupsg-refresh').click();
  await page.waitForResponse(r=>r.url().includes('admin-ajax.php') && (r.request().postData()||'').includes('nupsg_analyze'));
  await page.locator('#nupsg-tab-social').click();
  assert.match(await page.locator('#nupsg-panel-social').innerText(),/Valores predefinidos comuns/);
  await page.locator('#nupsg-network').selectOption('youtube');
  assert.match(await page.locator('[data-network="youtube"]').innerText(),/URL da miniatura/);
  assert.equal(await page.locator('#nupsg-copy-social').innerText(),'Copiar dados de publicação');
  await page.locator('[data-field="nupsg-social_youtube_image"].nupsg-choose-image').click();
  assert.equal(await page.locator('.media-frame-title h1').innerText(),'Escolher imagem para redes sociais');
  await page.locator('.media-modal-close').click();
  await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=import`);
  await page.waitForFunction(()=>!document.querySelector('#nupsg-import-preview').disabled);
  await page.locator('#nupsg-import-preview').click();
  await page.waitForFunction(()=>document.querySelector('#nupsg-import-status').textContent.includes('Pré-visualização concluída'));
  assert.match(await page.locator('#nupsg-import-counts').innerText(),/Campos a rever/);
  await page.locator('#nupsg-import-details summary').click();
  assert.match(await page.locator('#nupsg-import-examples').innerText(),/Título para redes sociais/);
  await page.screenshot({path:'/tmp/nupsg-i18n-import.png',fullPage:true});
  await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=openseo`);
  await page.locator('[data-openseo="projects"]').click();
  await page.waitForFunction(()=>document.querySelector('#nupsg-openseo-status').textContent.includes('Guarde primeiro uma chave'));
  await page.route('**/admin-ajax.php',async route=>{
   if((route.request().postData()||'').includes('action=nupsg_openseo')){
    await route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{data:{rows:[{keyword:'universidade',searchVolume:100,keywordDifficulty:20,cpc:1,intent:'informational'}]},text:'',cached:true}})});
   }else await route.continue();
  });
  await page.locator('[data-openseo="keywords"]').click();
  await page.locator('#nupsg-openseo-results th').first().waitFor();
  assert.deepEqual(await page.locator('#nupsg-openseo-results th').allTextContents(),['Palavra-chave','Volume mensal','Dificuldade','CPC (USD)','Intenção de pesquisa']);
  assert.match(await page.locator('#nupsg-openseo-status').innerText(),/Resultado em cache/);
  await page.goto(`${base}/wp-admin/plugins.php`);
  const plugin=page.locator('tr[data-plugin="noticiasup-seo-geo/noticiasup-seo-geo.php"]');
  assert.match(await plugin.innerText(),/Por Pedro Candeias/);
  assert.match(await plugin.innerText(),/Metadados de pesquisa/);
  await page.goto(`${base}/wp-admin/admin.php?page=nupsg&tab=import`);
  await page.setViewportSize({width:390,height:844});
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  assert.deepEqual(errors,[]);
  console.log('PASS pt_PT user preference, dashboard, editor, media dialog, analysis AJAX, importer reports, OpenSEO errors/table, author credit and mobile layout.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
