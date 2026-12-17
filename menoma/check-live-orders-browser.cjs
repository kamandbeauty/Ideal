const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const { chromium } = require('playwright-core');

const script = fs.readFileSync(require('node:path').join(__dirname, 'restaurant-menu/assets/live-orders.js'));
const order = (id, state) => `<article data-srm-order-id="${id}" data-srm-order-state="${state}">سفارش ${id}
<label>وضعیت سفارش ${id}<select><option value="new">تازه</option><option value="ready">آماده</option></select></label></article>`;
const pageHtml = `<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><script defer src="/live-orders.js"></script>
<main data-srm-live data-url="/ajax" data-restaurant="41" data-nonce="sample" data-ids="[1]">
<button data-srm-refresh>به‌روزرسانی</button><button data-srm-sound>صدا</button>
<label hidden data-srm-order-filter-label>فیلتر وضعیت<select data-srm-order-filter>
<option value="">همه</option><option value="new">تازه</option><option value="ready">آماده</option>
</select></label><p hidden data-srm-filter-empty>سفارشی در این وضعیت نیست.</p>
<p data-srm-live-status role="status"></p><section data-srm-orders>${order(1, 'new')}</section></main></html>`;

(async () => {
  const calls = [];
  let respond;
  async function responseControl() {
    const deadline = Date.now() + 3000;
    while (!respond && Date.now() < deadline) await new Promise(resolve => setTimeout(resolve, 10));
    assert.ok(respond, 'expected a request to the local fixture');
    return respond;
  }
  const server = http.createServer(async (req, res) => {
    if (req.url === '/live-orders.js') return res.writeHead(200, {'Content-Type':'text/javascript'}).end(script);
    if (req.url === '/') return res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'}).end(pageHtml);
    if (req.url !== '/ajax' || req.method !== 'POST') return res.writeHead(404).end();
    let body = '';
    for await (const chunk of req) body += chunk;
    calls.push(Object.fromEntries(new URLSearchParams(body)));
    respond = () => res.writeHead(200, {'Content-Type':'application/json'}).end(
      JSON.stringify({success:true,data:{ids:[2,1],html:order(2,'ready')+order(1,'new')}})
    );
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  let browser;
  try {
    browser = await chromium.launch({executablePath:process.env.CHROMIUM_EXECUTABLE, args:['--no-sandbox']});
    const page = await browser.newPage({viewport:{width:390,height:844},isMobile:true,hasTouch:true});
    page.setDefaultTimeout(4500);
    const errors = [];
    page.on('pageerror', err => errors.push(err.message));
    await page.goto('http://127.0.0.1:'+server.address().port);
    const refresh = page.getByRole('button',{name:'به‌روزرسانی'});
    const filter = page.getByLabel('فیلتر وضعیت');
    const edit = page.getByLabel('وضعیت سفارش 1');
    await filter.selectOption('new');
    await refresh.focus();
    await page.keyboard.press('Enter');
    await page.getByText('در حال دریافت سفارش‌ها…').waitFor();
    assert.equal(await refresh.getAttribute('aria-disabled'), 'true');
    assert.equal(await refresh.evaluate(el => el === document.activeElement), true);
    await page.keyboard.press('Enter');
    await edit.selectOption('ready');
    const finishFirst = await responseControl();
    assert.deepEqual(calls, [{action:'srm_live_orders',restaurant:'41',nonce:'sample'}]);
    finishFirst();
    await page.getByText(/۱ سفارش جدید در انتظار نمایش/).waitFor();
    assert.equal(await edit.inputValue(), 'ready');
    assert.equal(await refresh.getAttribute('aria-disabled'), null);
    assert.equal(await page.locator('[data-srm-order-id="2"]').count(), 0);
    assert.equal(await page.locator('[data-srm-last-sync]').isVisible(), false);

    respond = null;
    page.once('dialog', dialog => dialog.accept());
    await refresh.tap();
    (await responseControl())();
    await page.getByText(/۱ سفارش جدید خارج از فیلتر فعلی/).waitFor();
    assert.equal(await filter.inputValue(), 'new');
    assert.equal(await page.locator('[data-srm-order-id="2"]').isVisible(), false);
    assert.equal(await page.locator('[data-srm-last-sync]').isVisible(), true);
    assert.equal(await edit.inputValue(), 'new');
    await page.getByRole('button',{name:'نمایش همهٔ سفارش‌ها'}).tap();
    assert.equal(await filter.inputValue(), '');
    assert.equal(await page.locator('[data-srm-order-id="2"]').isVisible(), true);
    assert.equal(calls.length, 2);
    assert.deepEqual(errors, []);
    console.log('MenuMa Chromium mobile layout: duplicate refresh blocked, draft retained, filter and fresh orders verified.');
  } finally {
    await browser?.close();
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
  }
})().catch(err => { console.error(err); process.exitCode = 1; });
