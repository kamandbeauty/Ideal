const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');
const root = path.join(__dirname, 'restaurant-menu');
const markup = fs.readFileSync(path.join(root, 'restaurant-menu.php'), 'utf8');
const heading = markup.match(/<h3 id="<\?php[^\n]*?\?>" (tabindex="-1" data-srm-summary-heading)>[^<]+<\/h3>/)?.[0]?.replace(/ id="<\?php.*?\?>"/,'');
assert.ok(heading, 'the real cart heading must be programmatically focusable');
const rows = ['سوپ', 'سالاد', 'برنج'].map(title => `<article data-srm-item data-price="45000" data-title="${title}">
  <button type="button" data-srm-minus>−</button><input data-srm-qty type="number" min="0" max="20" step="1" value="0"><button type="button" data-srm-plus>+</button>
</article>`).join('');
const spans = ['discount','payable','count','total','bar-count','bar-total','error','coupon-status','empty','net']
  .map(which=>`<span data-srm-${which}></span>`).join('');
const dom = new JSDOM(`<form class="srm-cart-form">${rows}
  <div data-srm-checkout>${heading}<section data-srm-summary><ul data-srm-lines></ul>${spans}
  <input name="restaurant" value="123"><input name="srm_nonce" value="test"><input name="customer" value="آزمایشی"><input name="coupon"><details><summary>Club</summary><input name="club_consent" type="checkbox"><input name="club_phone"></details>
  <input data-srm-quote><input data-srm-discount-quote><button type="button" data-srm-apply></button>
  <button type="button" data-srm-clear></button><button data-srm-submit></button></section></div>
  <div data-srm-bar><button type="button" data-srm-review></button></div></form>`, {runScripts:'outside-only'});
dom.window.eval(fs.readFileSync(path.join(root,'assets','cart.js'),'utf8'));
const doc = dom.window.document;
const query = sel => doc.querySelector(sel);
const all = sel => Array.from(doc.querySelectorAll(sel));
const plus = all('[data-srm-plus]');
function activate(control) { control.focus(); control.click(); }
let scrolled;
dom.window.HTMLElement.prototype.scrollIntoView = function(options) { scrolled = [this, options.block]; };
plus.forEach(button => button.click());
activate(query('[data-srm-review]'));
assert.equal(doc.activeElement, query('[data-srm-summary-heading]'));
assert.deepEqual(scrolled, [doc.activeElement, 'start']);
assert.equal(query('[name="customer"]').value, 'آزمایشی');
const minus = all('[data-srm-minus]');
activate(minus[0]);
assert.equal(minus[0].disabled, true);
assert.equal(doc.activeElement, plus[0]);
const firstQty = query('[data-srm-qty]');
firstQty.value = '19';
activate(plus[0]);
assert.equal(plus[0].disabled, true);
assert.equal(doc.activeElement, minus[0]);
activate(all('.srm-remove')[1]);
assert.equal(doc.activeElement.getAttribute('aria-label'), 'حذف برنج');
activate(doc.activeElement);
assert.equal(doc.activeElement.getAttribute('aria-label'), 'حذف سوپ');
activate(doc.activeElement);
assert.equal(doc.activeElement, query('[data-srm-summary-heading]'));
assert.equal(query('[data-srm-bar]').hidden, true);
assert.equal(query('[data-srm-submit]').disabled, true);
plus[0].click(); plus[1].click();
activate(query('[data-srm-clear]'));
assert.equal(doc.activeElement, query('[data-srm-summary-heading]'));
assert.ok(all('[data-srm-qty]').every(input => input.value === '0'));
const changeQuantity = (value) => {
  firstQty.value = value;
  firstQty.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
  firstQty.dispatchEvent(new dom.window.Event('change', {bubbles:true}));
};
plus[1].click();
for (const value of ['21','1.5','-1','1e1']) {
  changeQuantity(value);
  assert.equal(firstQty.value, value, 'Invalid entries must not be changed into another order');
  assert.equal(firstQty.getAttribute('aria-invalid'), 'true');
  assert.equal(plus[0].disabled, true);
  assert.equal(minus[0].disabled, true);
  assert.equal(query('[data-srm-submit]').disabled, true);
  assert.match(query('[data-srm-error]').textContent, /بین ۰ و ۲۰/);
}
changeQuantity('2');
assert.equal(firstQty.getAttribute('aria-invalid'), null);
assert.equal(query('[data-srm-submit]').disabled, false);
assert.equal(query('[data-srm-quote]').value, '135000');
const club = query('details');
const phone = query('[name="club_phone"]');
const consent = query('[name="club_consent"]');
assert.equal(club.open, false);
assert.equal(phone.disabled, true);
consent.click();
assert.equal(phone.required, true);
assert.equal(phone.checkValidity(), false);
assert.equal(club.open, true, 'An opted-in guest can reach an invalid phone field even after collapsing the section');
consent.click();
assert.equal(phone.disabled, true);
assert.equal(phone.required, false);
async function checkCouponCancellation() {
  const calls = [];
  dom.window.fetch = (_url, options) => new Promise(resolve => calls.push({ options, resolve }));
  const coupon = query('[name="coupon"]');
  const apply = query('[data-srm-apply]');
  const submit = query('[data-srm-submit]');
  const status = query('[data-srm-coupon-status]');
  const inputCode = value => {
    coupon.value = value;
    coupon.dispatchEvent(new dom.window.Event('input', {bubbles:true}));
  };
  const respond = async (call, discount) => {
    call.resolve({ok:true, json:async () => ({success:true,data:{discount}})});
    await new Promise(resolve => setImmediate(resolve));
  };
  inputCode('SLOW');
  apply.click();
  assert.equal(submit.disabled, true);
  inputCode('');
  assert.equal(calls[0].options.signal.aborted, true);
  assert.equal(submit.disabled, false, 'Removing a pending coupon immediately re-enables checkout');
  assert.equal(query('[data-srm-discount-quote]').value, '0');
  await respond(calls[0], 2000);
  assert.equal(status.textContent, '', 'A late response must not restore a removed coupon');
  inputCode('OLD'); apply.click();
  inputCode('NEW'); apply.click();
  await respond(calls[1], 2000);
  assert.equal(submit.disabled, true, 'An old response must not unlock an unverified new code');
  await respond(calls[2], 5000);
  assert.equal(submit.disabled, false);
  assert.equal(query('[data-srm-discount-quote]').value, '5000');

  const timers = new Map();
  let nextTimer = 0;
  dom.window.setTimeout = (fn, delay) => {
    assert.equal(delay, 8000);
    timers.set(++nextTimer, fn);
    return nextTimer;
  };
  dom.window.clearTimeout = id => timers.delete(id);
  inputCode('UNANSWERED'); apply.click();
  const onTimeout = timers.get(nextTimer);
  assert.ok(onTimeout);
  onTimeout();
  assert.equal(calls[3].options.signal.aborted, true);
  assert.equal(timers.size, 0);
  assert.match(status.textContent, /بررسی کد طول کشید/);
  assert.equal(apply.disabled, false);
  assert.equal(submit.disabled, true, 'An unanswered code must not submit or lower the total');
  assert.equal(firstQty.value, '2');
  await respond(calls[3], 5000);
  assert.match(status.textContent, /بررسی کد طول کشید/);
  assert.equal(query('[data-srm-discount-quote]').value, '0');
  apply.click();
  await respond(calls[4], 3000);
  assert.equal(submit.disabled, false);
  assert.equal(query('[data-srm-discount-quote]').value, '3000');
  assert.equal(timers.size, 0);
  inputCode('UNANSWERED');
  apply.click();
  const oldBasket = calls.at(-1);
  changeQuantity('3');
  assert.equal(oldBasket.options.signal.aborted,true);
  assert.equal(timers.size,0);
  assert.equal(apply.disabled,false,'The changed cart can validate without waiting for a stale response');
  assert.equal(submit.disabled,true,'The altered cart still needs a verified code');
  await respond(oldBasket,7000);
  assert.equal(query('[data-srm-discount-quote]').value,'0');
  assert.match(status.textContent,/سبد تغییر کرد/);
  changeQuantity('2');
  apply.click();
  await respond(calls.at(-1),3000);
  assert.equal(submit.disabled,false);
  assert.equal(query('[data-srm-discount-quote]').value,'3000');
}
checkCouponCancellation().then(() => {
  const w = dom.window, form = query('.srm-cart-form'), coupon = query('[name="coupon"]');
  const status = query('[data-srm-checkout-status]');
  let online = false;
  Object.defineProperty(w.navigator,'onLine',{configurable:true,get:()=>online});
  const submitEvent = () => new w.Event('submit',{bubbles:true,cancelable:true});
  const request = submitEvent();
  form.dispatchEvent(request);
  assert.equal(request.defaultPrevented,true);
  assert.equal(firstQty.value,'2');
  assert.equal(coupon.value,'UNANSWERED');
  assert.equal(query('[data-srm-discount-quote]').value,'3000');
  assert.match(status.textContent,/اینترنت قطع است/);
  let submissions = 0;
  form.addEventListener('submit',()=>submissions++);
  online = true;
  w.dispatchEvent(new w.Event('online'));
  assert.equal(submissions,0,'Reconnection must not submit an order');
  assert.equal(status.textContent,'');
  const manual = submitEvent();
  form.dispatchEvent(manual);
  assert.equal(manual.defaultPrevented,false);
  assert.match(status.textContent,/در حال ارسال سفارش/);
  const duplicate = submitEvent();
  form.dispatchEvent(duplicate);
  assert.equal(duplicate.defaultPrevented,true);
  w.dispatchEvent(new w.Event('pageshow'));
  assert.equal(query('[data-srm-submit]').disabled,false);
  console.log('Cart focus, quantity validation and coupon cancellation and timeout recovery passed.');
}).catch(error => {
  console.error(error);
  process.exitCode = 1;
}).finally(() => dom.window.close());
