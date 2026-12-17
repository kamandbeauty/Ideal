/* Run with playwright-core, local Chromium, Pillow and ZBar. Uses only synthetic localhost restaurants. */
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const http = require('node:http');
const {once} = require('node:events');
const {spawnSync} = require('node:child_process');
const path = require('node:path');
const {chromium} = require('playwright-core');
const root = path.join(__dirname, 'restaurant-menu');
async function run() {
  const template = await fs.readFile(path.join(root,'includes','qr.php'),'utf8');
  const css = template.match(/<style>([\s\S]*?)<\/style>/)?.[1];
  const controls = template.match(/<form id="srm-qr-form"[\s\S]*?<\/main>/)?.[0];
  assert.ok(css && controls, 'The fixture must exercise the actual QR page controls and styles');
  const menus = [];
  let base;
  const server = http.createServer(async(req,res)=>{
    try{
      const url = new URL(req.url,base);
      if(url.pathname==='/qr'){
        const menuUrl=base+'/?srm_menu=12';
        const content=controls.replace(/<\?php echo esc_html\(get_the_title\(\$rid\)\); \?>/g,'رستوران آزمایشی')
          .replace(/<\?php echo esc_(?:url|html)\(srm_public_url\(\$rid\)\); \?>/g,menuUrl);
        assert.ok(!content.includes('<?php'));
        res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'}).end(`<!doctype html><html dir="rtl" lang="fa"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${css}</style><main><div class="controls">${content}<script src="/qr-engine.js"></script><script src="/qr-page.js"></script></html>`);
        return;
      }
      if(url.pathname==='/qr-engine.js'||url.pathname==='/qr-page.js'){
        const data = await fs.readFile(path.join(root,'assets',url.pathname.slice(1)));
        res.writeHead(200,{'Content-Type':'text/javascript'}).end(data);
        return;
      }
      if(url.pathname==='/'&&url.searchParams.get('srm_menu')==='12'){
        const table=url.searchParams.get('srm_table');
        menus.push({table});
        res.writeHead(200,{'Content-Type':'text/plain; charset=utf-8'}).end(table||'منوی عمومی نمونه');
        return;
      }
      res.writeHead(404).end();
    }catch{res.writeHead(500).end();}
  });
  let browser;
  try{
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    base='http://127.0.0.1:'+server.address().port;
    browser=await chromium.launch({executablePath:process.env.CHROMIUM_EXECUTABLE||undefined, args:['--no-sandbox']});
    const page=await browser.newPage({viewport:{width:390,height:844},isMobile:true,hasTouch:true,acceptDownloads:true});
    page.setDefaultTimeout(5000);
    await page.goto(base+'/qr');
    const link=page.getByRole('link',{name:'دانلود PNG'}), canvas=page.getByRole('img',{name:'کد QR منو'});
    async function checkDownload(url){
      await link.waitFor({state:'visible'});
      assert.equal(await canvas.isVisible(),true);
      assert.equal(await page.locator('#srm-qr-url').getAttribute('href'),url);
      const pending=page.waitForEvent('download');
      await link.tap();
      const download=await pending;
      assert.equal(download.suggestedFilename(),'restaurant-menu-qr.png');
      const downloaded=await fs.readFile(await download.path());
      const scanned=spawnSync(process.env.PYTHON||'python3',[path.join(__dirname,'check-qr-raster.py'),'--png',url],{input:downloaded});
      assert.equal(scanned.status,0,String(scanned.stderr||scanned.error||'Scanner did not run'));
      assert.deepEqual(scanned.stdout,downloaded,'The scanned bytes must be the actual download');
    }
    await checkDownload(base+'/?srm_menu=12');
    await page.getByLabel('شماره یا نام میز (اختیاری)').fill(' سالن ۷ ');
    assert.equal(await link.count(),0,'The old download must be unavailable during edits');
    assert.equal(await page.locator('#srm-qr-download').getAttribute('href'),null);
    assert.equal(await canvas.count(),0);
    assert.equal(await page.getByRole('button',{name:'چاپ کارت'}).isDisabled(),true);
    await page.getByRole('button',{name:'ساخت کد'}).tap();
    const expected=new URL(base+'/?srm_menu=12');expected.searchParams.set('srm_table','سالن ۷');
    await checkDownload(expected.href);
    await Promise.all([page.waitForURL(expected.href),page.locator('#srm-qr-url').tap()]);
    assert.deepEqual(menus,[{table:'سالن ۷'}]);
    assert.match(await page.locator('body').innerText(),/سالن ۷/);
    console.log('MenuMa Chromium mobile QR: two downloads independently scanned at original and reduced rotated size.');
  }finally{try{await browser?.close()}finally{server.close()}}
}
run().catch(error=>{console.error(error);process.exitCode=1;});
