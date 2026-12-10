/* Disposable localhost WordPress: post 1 with featured attachment 4; pt_PT user.
 * Run twice with NUPSG_TEST_CLASSIC=1/0 and matching nupsg_test_classic option.
 * Never run fixture browser tests against real content. */
const {chromium}=require(process.env.PLAYWRIGHT_MODULE || '/usr/lib/node_modules/playwright');
const assert=require('node:assert/strict');
const base='http://127.0.0.1:8092';
const classic=process.env.NUPSG_TEST_CLASSIC==='1';
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
 const page=await browser.newPage({viewport:{width:1600,height:1200}});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 async function setField(name,value){await page.locator(`[name="nupsg[${name}]"]`).fill(value);}
 async function tab(name){await page.locator(`#nupsg-tab-${name}`).click();}
 async function featured(id){
  if(classic){
   await page.evaluate(id=>wp.media.featuredImage.set(id||-1),id);
   await page.waitForFunction(id=>Number(document.querySelector('#_thumbnail_id').value)===(id||-1),id);
  }else await page.evaluate(id=>wp.data.dispatch('core/editor').editPost({featured_media:id}),id);
 }
 try{
  await page.goto(base+'/wp-login.php');
  await page.locator('#user_login').fill('import-test');await page.locator('#user_pass').fill(process.env.NUPSG_IMPORT_TEST_PASSWORD || 'nupsg-local-import-test');
  await Promise.all([page.waitForURL('**/wp-admin/'),page.locator('#wp-submit').click()]);
  await page.goto(base+'/wp-admin/post.php?post=1&action=edit');
  if(!classic){
   await page.waitForFunction(()=>window.wp?.data?.select('core/editor')?.getCurrentPostId?.()===1);
   const close=page.getByRole('button',{name:/^(Close|Fechar)$/});
   if(await close.count() && await close.first().isVisible()) await close.first().click();
  }
  await page.locator('#nupsg-tab-search').waitFor({state:'attached'});
  if(!await page.locator('#nupsg-tab-search').isVisible()) await page.getByRole('button',{name:/Meta Boxes|Caixas de metadados/i}).first().press('Enter');
  await tab('search');
  await page.waitForFunction(()=>document.querySelector('#nupsg-google-image').complete && document.querySelector('#nupsg-google-image').naturalWidth>0);
  const original=await page.locator('#nupsg-google-image').getAttribute('src');
  assert.match(original,/logo-uporto/);
  // Hold analysis responses: previewing typed text must not depend on AJAX.
  await page.route('**/admin-ajax.php',async route=>{
   if((route.request().postData()||'').includes('action=nupsg_analyze')) return route.abort();
   return route.continue();
  });
  const immediate=await page.evaluate(()=>{
   const input=document.querySelector('#nupsg-title');input.value='Ciência na U.Porto';input.dispatchEvent(new Event('input',{bubbles:true}));
   return document.querySelector('#nupsg-preview-title').textContent;
  });
  assert.equal(immediate,'Ciência na U.Porto');
  await setField('description','Uma descoberta aproxima a ciência da comunidade.');
  assert.equal(await page.locator('#nupsg-preview-description').textContent(),'Uma descoberta aproxima a ciência da comunidade.');
  const mobileWidth=await page.locator('#nupsg-google-preview').evaluate(el=>el.clientWidth);
  await page.locator('[aria-controls="nupsg-google-preview"][data-preview-device="desktop"]').click();
  assert.ok(await page.locator('#nupsg-google-preview').evaluate(el=>el.clientWidth)>mobileWidth);
  await page.locator('[aria-controls="nupsg-google-preview"][data-preview-device="mobile"]').click();
  await page.locator('#nupsg-google-preview').screenshot({path:`/tmp/nupsg-google-${classic?'classic':'block'}.png`});
  await setField('title','');await setField('description','');
  if(classic){
   await page.locator('#title').fill('Novo título do artigo');
   if(!await page.locator('#excerpt').isVisible()){
    await page.locator('#show-settings-link').click();await page.locator('#postexcerpt-hide').check();await page.locator('#show-settings-link').click();
    if(!await page.locator('#excerpt').isVisible()) await page.locator('#postexcerpt .handlediv').click();
   }
   await page.locator('#excerpt').fill('Excerto atualizado sem guardar.');
  }
  else await page.evaluate(()=>wp.data.dispatch('core/editor').editPost({title:'Novo título do artigo',excerpt:'Excerto atualizado sem guardar.'}));
  await page.waitForFunction(()=>document.querySelector('#nupsg-preview-title').textContent.includes('Novo título do artigo'));
  assert.equal(await page.locator('#nupsg-preview-description').textContent(),'Excerto atualizado sem guardar.');
  await tab('social');
  await setField('social_title','Título comum');await setField('social_description','Descrição comum');await setField('social_keywords','ciência, Porto');
  await setField('social_image',original+'?shared=1');
  for(const name of ['facebook','instagram','linkedin','x','threads','bluesky','mastodon','tiktok','youtube']){
   await page.locator('#nupsg-network').selectOption(name);
   await setField(`social_${name}_title`,`${name} título`);
   await setField(`social_${name}_description`,`${name} descrição`);
   await setField(`social_${name}_keywords`,`${name}, ciência`);
   await setField(`social_${name}_image`,original+`?network=${name}`);
   assert.equal(await page.locator('#nupsg-social-card-title').textContent(),`${name} título`);
   assert.equal(await page.locator('#nupsg-social-card-description').textContent(),`${name} descrição`);
   assert.equal(await page.locator('#nupsg-social-card-keywords').textContent(),`${name}, ciência`);
   assert.equal(await page.locator('#nupsg-social-card-image').getAttribute('src'),original+`?network=${name}`);
   assert.equal(await page.locator('#nupsg-social-image-source').textContent(),'Imagem da rede');
   assert.match(await page.locator('#nupsg-publishing-details').inputValue(),new RegExp(name+' título'));
  }
  assert.match(await page.locator('#nupsg-social-preview-note').textContent(),/não altera nem publica um vídeo/);
  await page.locator('#nupsg-social-preview').screenshot({path:`/tmp/nupsg-youtube-${classic?'classic':'block'}.png`});
  await setField('social_youtube_image','');await setField('social_youtube_title','');
  assert.equal(await page.locator('#nupsg-social-card-title').textContent(),'Título comum');
  assert.equal(await page.locator('#nupsg-social-image-source').textContent(),'Imagem comum para redes sociais');
  assert.equal(await page.locator('#nupsg-social-card-image').getAttribute('src'),original+'?shared=1');
  await setField('social_image','');await setField('social_title','');
  assert.match(await page.locator('#nupsg-social-card-title').textContent(),/Novo título do artigo/);
  assert.equal(await page.locator('#nupsg-social-card-image').getAttribute('src'),original);
  assert.equal(await page.locator('#nupsg-social-image-source').textContent(),'Imagem destacada');
  await setField('social_youtube_image','javascript:alert(1)');
  assert.equal(await page.locator('#nupsg-social-card-image').getAttribute('src'),null);
  await setField('social_youtube_image',base+'/missing-preview-image.png');
  await page.waitForFunction(()=>document.querySelector('#nupsg-social-empty-image').textContent.includes('Não foi possível'));
  await setField('social_youtube_image','');
  await featured(0);
  await page.waitForFunction(()=>document.querySelector('#nupsg-google-image').hidden && document.querySelector('#nupsg-social-card-image').hidden);
  assert.equal(await page.locator('#nupsg-social-image-source').textContent(),'Sem imagem selecionada');
  await featured(4);
  await page.waitForFunction(()=>!document.querySelector('#nupsg-social-card-image').hidden && document.querySelector('#nupsg-social-card-image').naturalWidth>0);
  if(process.env.NUPSG_PREVIEW_SECOND_MEDIA){
   await featured(Number(process.env.NUPSG_PREVIEW_SECOND_MEDIA));
   await page.waitForFunction(original=>!document.querySelector('#nupsg-social-card-image').hidden && document.querySelector('#nupsg-social-card-image').src!==original && document.querySelector('#nupsg-social-card-image').naturalWidth>0,original);
   await page.locator('#nupsg-social-preview').screenshot({path:`/tmp/nupsg-youtube-photo-${classic?'classic':'block'}.png`});
   await tab('search');await page.locator('#nupsg-google-preview').screenshot({path:`/tmp/nupsg-google-photo-${classic?'classic':'block'}.png`});await tab('social');
   await featured(4);
   await page.waitForFunction(original=>document.querySelector('#nupsg-social-card-image').src===original,original);
  }
  await setField('social_youtube_title','<script>window.previewXss=1</script>Título seguro');
  assert.equal(await page.locator('#nupsg-social-card-title').textContent(),'Título seguro');
  assert.equal(await page.evaluate(()=>window.previewXss),undefined);
  await tab('advanced');await page.locator('[name="nupsg[noindex]"]').check();
  await tab('search');assert.equal(await page.locator('#nupsg-preview-noindex').isVisible(),true);
  await page.setViewportSize({width:390,height:844});
  assert.equal(await page.locator('.nupsg-editor').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
  await tab('social');
  assert.equal(await page.locator('.nupsg-editor').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
  await page.locator('.nupsg-social-preview-panel').screenshot({path:`/tmp/nupsg-preview-mobile-${classic?'classic':'block'}.png`});
  assert.deepEqual(errors,[]);
  console.log(`PASS ${classic?'Classic':'Block'} live Google + nine social previews, immediate offline typing, device widths, excerpt updates, copy values, image priority/removal/replacement, unsafe/broken images, noindex, escaped text and mobile layout.`);
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
