const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

async function check() {
  const dom = new JSDOM(`<div data-srm-live data-url="/ajax" data-restaurant="1" data-nonce="sample" data-ids="[1]">
   <button data-srm-refresh>به‌روزرسانی</button><button data-srm-sound>صدا</button>
   <p role="status" data-srm-live-status></p><div data-srm-orders>
     <select><option value="new">تازه</option><option value="ready">آماده</option></select>
   </div></div>`, {runScripts:'outside-only',pretendToBeVisual:true});
  const w = dom.window, d = w.document;
  try {
    let repeat, fetches = 0, ids = [2,1], confirm = false;
    w.setInterval = fn => { repeat = fn; };
    w.confirm = () => confirm;
    w.fetch = async () => ({status:200, ok:true, json:async () => {
      fetches++;
      return {success:true,data:{ids,html:ids.map(id=>'<p>سفارش '+id+'</p>').join('')}};
    }});
    w.eval(fs.readFileSync(path.join(__dirname,'restaurant-menu','assets','live-orders.js'),'utf8'));
    const list = d.querySelector('[data-srm-orders]'), status = d.querySelector('[role=status]');
    const refresh = d.querySelector('[data-srm-refresh]'), edit = list.querySelector('select');
    const tick = () => new Promise(resolve => setImmediate(resolve));
    edit.focus();
    await repeat();
    assert.match(status.textContent,/۱ سفارش جدید در انتظار نمایش/);
    assert.equal(d.activeElement, edit);
    edit.value = 'ready';
    edit.dispatchEvent(new w.Event('change',{bubbles:true}));
    ids = [3,2,1];
    await repeat();
    await repeat();
    assert.match(status.textContent,/۲ سفارش جدید در انتظار نمایش/);
    assert.equal(edit.value,'ready');
    assert.equal(list.firstElementChild,edit);
    refresh.focus();
    refresh.click();
    await tick();
    assert.equal(fetches,3,'Declining refresh must keep the draft and avoid a request');
    confirm = true;
    refresh.click();
    await tick();
    assert.equal(fetches,4);
    assert.equal(status.textContent,'۲ سفارش جدید');
    assert.equal(list.querySelector('select'),null);
    assert.match(list.textContent,/سفارش 3/);
    await repeat();
    assert.equal(status.textContent,'سفارش‌ها به‌روز هستند.');
  } finally { w.close(); }
}

check().then(()=>console.log('Live order polling keeps unsaved changes and counts unseen orders correctly.')).catch(error=>{console.error(error);process.exitCode=1;});
