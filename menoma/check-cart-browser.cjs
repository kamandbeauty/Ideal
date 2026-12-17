const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { chromium } = require('playwright-core');
const root = path.join(__dirname, 'restaurant-menu');
const template = fs.readFileSync(path.join(root, 'restaurant-menu.php'), 'utf8');
const readAsset = name => fs.readFileSync(path.join(root, 'assets', name));
function section(start, end) {
  const from = template.indexOf(start), to = template.indexOf(end, from + start.length);
  assert.ok(from >= 0 && to > from, 'the WordPress template must contain ' + start);
  return template.slice(from, to);
}
const checkout = section('<div class="srm-checkout" data-srm-checkout>', '</form><?php else:')
  .replace(/<\?php echo esc_attr\(\$prefix\.'-checkout'\); \?>/g, 'sample-checkout')
  .replace(/<\?php echo esc_attr\(\$table\); \?>/g, '۱۲');
assert.ok(!checkout.includes('<?php'), 'replace only known fixture values');
const prices = [45000, 54000, 30000, 32000, 41000, 25000];
const names = ['سوپ', 'سالاد', 'برنج', 'نان', 'خوراک', 'نوشیدنی'];
const quantity = section('<div class="srm-quantity">', '<?php endif; ?>');
const foods = names.map((name, i) => {
  const controls = quantity.replace(/<\?php echo esc_attr\('([^']+) '.*?\?>/g, (_, label) => label + ' ' + name)
    .replace(/<\?php echo esc_attr\(\$food->ID\); \?>/g, String(i + 1));
  assert.ok(!controls.includes('<?php'));
  return `<article class="srm-food-card" data-srm-item data-price="${prices[i]}" data-title="${name}">
  <div class="srm-food-info"><strong>${name}</strong></div>${controls}</article>`;
}).join('');
const menu = `<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/assets/cart.css"><script defer src="/assets/cart.js"></script>
<section class="srm-menu"><h2>منوی نمونه</h2><form class="srm-cart-form" data-coupon-url="/coupon" action="/order" method="post">
<input type="hidden" name="restaurant" value="123"><input type="hidden" name="srm_nonce" value="sample">
<input type="hidden" name="quoted_total" disabled data-srm-quote><div class="srm-food-group">${foods}</div>${checkout}</form></section></html>`;
(async () => {
  const orders = [], coupons = [];
  let finishCoupon,finishOrder;
  const server = http.createServer(async (req, res) => {
    const url = new URL(req.url, 'http://127.0.0.1');
    if (req.method === 'POST' && url.pathname === '/coupon') {
      let body = '';
      for await (const chunk of req) body += chunk;
      coupons.push(Object.fromEntries(new URLSearchParams(body)));
      await new Promise(resolve => { finishCoupon = resolve; res.once("close", resolve); });
      return res.writeHead(200, {'Content-Type':'application/json'}).end(JSON.stringify({success:true,data:{discount:9000}}));
    }
    if (req.method === 'POST' && url.pathname === '/order') {
      let body = '';
      for await (const chunk of req) body += chunk;
      orders.push(Object.fromEntries(new URLSearchParams(body)));
      await new Promise(resolve => { finishOrder = resolve; res.once('close', resolve); });
      res.writeHead(303, {Location: '/receipt'}).end();
      return;
    }
    const asset = {'/assets/cart.js': ['cart.js', 'text/javascript'], '/assets/cart.css': ['cart.css', 'text/css']}[url.pathname];
    if (asset) { res.writeHead(200, {'Content-Type': asset[1]}).end(readAsset(asset[0])); return; }
    if (url.pathname === '/receipt' || url.pathname === '/') {
      res.writeHead(200, {'Content-Type': 'text/html; charset=utf-8'}).end(url.pathname === '/'
        ? menu : '<!doctype html><meta charset="utf-8"><p role="status">رسید آزمایشی: ۲۷</p><a href="/">بازگشت به منو</a>');
      return;
    }
    res.writeHead(404).end();
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = `http://127.0.0.1:${server.address().port}`;
  let browser;
  try {
    browser = await chromium.launch({executablePath: process.env.CHROMIUM_EXECUTABLE || undefined, args:['--no-sandbox'], ignoreDefaultArgs:['--disable-back-forward-cache']});
    const context = await browser.newContext({viewport:{width:390,height:844}, isMobile:true, hasTouch:true});
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    await page.addInitScript(() => {
      window.addEventListener('pageshow', event => { window.menuMaRestoredFromCache = event.persisted; });
    });
    await page.goto(base);
    const form = page.locator('.srm-cart-form'), qty = page.getByRole('spinbutton',{name:'تعداد سوپ',exact:true});
    const review = page.getByRole('button',{name:'مشاهده سبد'});
    const submit = page.getByRole('button',{name:'ثبت سفارش'});
    await page.getByRole('spinbutton',{name:'تعداد سالاد',exact:true}).fill('1');
    await qty.fill('1.5');
    await qty.press('Enter');
    assert.equal(await qty.evaluate(el => document.activeElement===el),true);
    assert.equal(orders.length,0);
    assert.equal(await qty.getAttribute('aria-invalid'),'true');
    const invalidDescription = await qty.getAttribute('aria-describedby');
    assert.ok(invalidDescription);
    assert.equal(await page.locator('[data-srm-error]').getAttribute('id'),invalidDescription);
    assert.match(await page.getByRole('alert').innerText(),/بین ۰ و ۲۰/);
    assert.equal(await page.getByText('تعدادها را بررسی کنید',{exact:true}).isVisible(),true);
    assert.equal(await page.locator('[data-srm-bar-summary]').isVisible(),false);
    assert.equal(await page.locator('[data-srm-summary-totals]').isVisible(),false);
    await review.tap();
    assert.equal(await page.evaluate(() => document.activeElement?.textContent),'سبد سفارش');
    assert.equal(await submit.isDisabled(),true);
    assert.match(await page.locator('[data-srm-lines]').innerText(),/سالاد × ۱/);
    assert.equal(orders.length,0);
    await page.getByRole('button',{name:'خالی کردن سبد'}).tap();
    assert.equal(await qty.inputValue(),'0');
    assert.equal(await qty.getAttribute('aria-invalid'),null);
    assert.equal(await review.isVisible(),false);
    const quantities = page.getByRole('spinbutton');
    for (let i=0; i<5; i++) await quantities.nth(i).fill('20');
    assert.equal(await page.locator('[data-srm-summary-totals]').isVisible(),true);
    await quantities.nth(5).fill('1');
    assert.match(await page.getByRole('alert').innerText(),/حداکثر ۱۰۰/);
    assert.equal(await page.locator('[data-srm-summary-totals]').isVisible(),false);
    assert.equal(await submit.isDisabled(),true);
    await quantities.nth(5).fill('0');
    assert.equal(await page.locator('[data-srm-summary-totals]').isVisible(),true);
    await review.tap();
    await page.getByRole('button',{name:'خالی کردن سبد'}).tap();
    await page.getByRole('button',{name:'افزایش تعداد سوپ'}).tap();
    await page.getByRole('button',{name:'افزایش تعداد سوپ'}).tap();
    await review.tap();
    assert.match(await page.locator('[data-srm-lines]').innerText(),/سوپ × ۲/);
    assert.equal(await page.locator('[data-srm-bar-summary]').isVisible(),true);
    assert.equal(await page.locator('[data-srm-summary-totals]').isVisible(),true);
    assert.equal(await page.getByText('تعدادها را بررسی کنید',{exact:true}).isVisible(),false);
    assert.match(await page.locator('[data-srm-total]').innerText(),/۹۰٬۰۰۰/);
    await form.getByLabel('نام شما').fill('کاربر آزمایشی');
    await form.getByLabel('نام شما').press('Enter');
    assert.equal(page.url(),base+'/','Enter in the name field should not navigate away');
    assert.equal(orders.length,0,'Entering the name must not submit the order');
    const table = form.locator('[name=table]');
    assert.equal(await table.evaluate(el=>document.activeElement===el),true);
    assert.equal(await table.inputValue(),'۱۲');
    await table.press('Enter');
    assert.equal(page.url(),base+'/','Enter in the table field should not submit');
    assert.equal(orders.length,0);
    assert.equal(await submit.evaluate(el=>document.activeElement===el),true);
    await page.getByText('باشگاه مشتریان (اختیاری)',{exact:true}).tap();
    const consent = form.locator('[name=club_consent]');
    await consent.check();
    const clubPhone = form.getByLabel('شماره موبایل برای عضویت');
    await clubPhone.fill('09120000000');
    await clubPhone.press('Enter');
    assert.equal(page.url(),base+'/','Enter in the optional phone field should not send the order');
    assert.equal(orders.length,0);
    assert.equal(await submit.evaluate(el=>document.activeElement===el),true);
    await consent.uncheck();
    await qty.press('Enter');
    assert.equal(await page.evaluate(() => document.activeElement?.textContent),'سبد سفارش');
    assert.equal(await qty.inputValue(),'2');
    assert.equal(orders.length,0,'Enter on quantity must not submit an already valid order');
    const coupon = form.locator('[name=coupon]');
    const checkoutStatus = page.locator('[data-srm-checkout-status]');
    await coupon.fill('test10');
    assert.equal(await submit.isDisabled(),true);
    assert.match(await checkoutStatus.innerText(),/کد تخفیف را اعمال کنید یا پاک کنید/);
    await coupon.press('Enter');
    await checkoutStatus.getByText(/در حال بررسی کد تخفیف/).waitFor();
    assert.equal(await submit.isDisabled(),true);
    const deadline = Date.now()+4000;
    while (!finishCoupon && Date.now()<deadline) await new Promise(resolve=>setTimeout(resolve,10));
    assert.equal(typeof finishCoupon,'function');
    finishCoupon();
    await page.getByText('کد تخفیف اعمال شد.').waitFor();
    assert.equal(await submit.isEnabled(),true);
    assert.equal(await checkoutStatus.innerText(),'');
    assert.equal(coupons.length,1);
    assert.equal(coupons[0].coupon,'TEST10');
    assert.equal(coupons[0].subtotal,'90000');
    await coupon.press('Enter');
    assert.equal(await coupon.inputValue(),'test10');
    assert.equal(coupons.length,1,'An already applied code does not need another lookup');
    assert.equal(orders.length,0,'Checking a coupon cannot send the completed order');
    await coupon.fill('');
    await coupon.press('Enter');
    assert.equal(coupons.length,1);
    assert.equal(orders.length,0);
    await context.setOffline(true);
    await page.waitForFunction(() => !navigator.onLine);
    await submit.tap();
    assert.match(await page.locator('[data-srm-checkout-status]').innerText(),/اینترنت قطع است/);
    assert.equal(await qty.inputValue(),'2');
    assert.equal(orders.length,0);
    await context.setOffline(false);
    await page.waitForFunction(() => navigator.onLine && !document.querySelector('[data-srm-checkout-status]').textContent);
    assert.equal(orders.length,0);
    let duringCheckout;
    await page.exposeFunction('observeSampleCheckout',data=>{duringCheckout=data;});
    await form.evaluate(el=>{
      el.addEventListener('submit',event=>{
        if(event.defaultPrevented)return;
        const disabled=el.querySelector('[data-srm-submit]').disabled;
        const message=el.querySelector('[data-srm-checkout-status]').textContent;
        const duplicateBlocked=!el.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}));
        void window.observeSampleCheckout({disabled,message,duplicateBlocked});
      },{once:true});
    });
    const tapDone=submit.tap().catch(error=>error);
    const orderDeadline=Date.now()+4500;
    while((!finishOrder||!duringCheckout)&&Date.now()<orderDeadline)await new Promise(resolve=>setTimeout(resolve,10));
    assert.equal(typeof finishOrder,'function');
    assert.deepEqual(duringCheckout,{disabled:true,message:'در حال ارسال سفارش…',duplicateBlocked:true});
    assert.equal(orders.length,1);
    const responseNavigation=page.waitForURL(base+'/receipt');
    finishOrder();
    const [tapResult]=await Promise.all([tapDone,responseNavigation]);
    if(tapResult instanceof Error)throw tapResult;
    assert.match(await page.getByRole('status').innerText(),/۲۷/);
    assert.deepEqual(orders.map(order=>[order.restaurant,order.customer,order.table,order['qty[1]'],order['qty[2]'],order.quoted_total]),
      [['123','کاربر آزمایشی','۱۲','2',undefined,'90000']]);
    assert.equal(orders[0].club_phone,undefined,'An optional number is never sent after consent is unchecked');
    await page.reload();
    assert.equal(orders.length,1);
    await page.goBack();
    await page.waitForURL(base+'/');
    await page.waitForFunction(() => typeof window.menuMaRestoredFromCache === 'boolean');
    const restoredFromCache = await page.evaluate(() => window.menuMaRestoredFromCache);
    if (restoredFromCache) {
      assert.equal(await qty.inputValue(),'2');
      assert.match(await page.locator('[data-srm-checkout-status]').innerText(),/شماره/);
      assert.equal(await submit.isDisabled(),false);
    }
    assert.equal(await form.locator('[name=table]').inputValue(),'۱۲');
    assert.equal(orders.length,1,'Back must not resubmit the order');
    await page.goForward();
    await page.waitForURL(base+'/receipt');
    assert.match(await page.getByRole('status').innerText(),/۲۷/);
    assert.equal(orders.length,1,'Forward must not resubmit the order');
    console.log('Browser history: back and forward did not re-send checkout; BFCache restoration: '+restoredFromCache+'.');
    console.log('MenuMa Chromium mobile cart: native quantity validation, touch controls, offline recovery and one simulated checkout passed.');
  } finally {
    await browser?.close();
    await new Promise(resolve => server.close(resolve));
  }
})().catch(err => { console.error(err); process.exitCode = 1; });
