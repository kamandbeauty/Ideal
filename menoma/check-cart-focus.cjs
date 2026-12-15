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
  ${heading}<section data-srm-summary><ul data-srm-lines></ul>${spans}
  <input name="coupon"><input name="club_consent" type="checkbox"><input name="club_phone">
  <input data-srm-quote><input data-srm-discount-quote><button type="button" data-srm-apply></button>
  <button type="button" data-srm-clear></button><button data-srm-submit></button></section>
  <div data-srm-bar><button type="button" data-srm-review></button></div></form>`, {runScripts:'outside-only'});
dom.window.eval(fs.readFileSync(path.join(root,'assets','cart.js'),'utf8'));
const doc = dom.window.document;
const query = sel => doc.querySelector(sel);
const all = sel => Array.from(doc.querySelectorAll(sel));
const plus = all('[data-srm-plus]');
function activate(control) { control.focus(); control.click(); }
plus.forEach(button => button.click());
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
dom.window.close();
console.log('Cart focus: next item, previous item, last item, and clear passed.');
