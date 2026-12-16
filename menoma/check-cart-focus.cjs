const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');
const root = path.join(__dirname, 'restaurant-menu');
const markup = fs.readFileSync(path.join(root, 'restaurant-menu.php'), 'utf8');
const heading = markup.match(/<h3 tabindex="-1" data-srm-summary-heading>[^<]+<\/h3>/)?.[0];
assert.ok(heading, 'the real cart heading must be programmatically focusable');
const rows = ['سوپ', 'سالاد', 'برنج'].map(title => `<article data-srm-item data-price="45000" data-title="${title}">
  <button type="button" data-srm-minus>−</button><input data-srm-qty value="0"><button type="button" data-srm-plus>+</button>
</article>`).join('');
const spans = ['discount','payable','count','total','bar-count','bar-total','error','coupon-status','empty','net']
  .map(which=>`<span data-srm-${which}></span>`).join('');
const dom = new JSDOM(`<form class="srm-cart-form">${rows}
  <div data-srm-checkout>${heading}<section data-srm-summary><ul data-srm-lines></ul>${spans}
  <input name="customer" value="آزمایشی"><input name="coupon"><details><summary>Club</summary><input name="club_consent" type="checkbox"><input name="club_phone"></details>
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
dom.window.close();
console.log('Cart focus: review heading, quantity limits, next/previous item, last item, and clear passed.');
