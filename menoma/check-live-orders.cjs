const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

async function check() {
  const dom = new JSDOM(`<div data-srm-live data-url="/ajax" data-restaurant="1" data-nonce="sample" data-ids="[1]">
   <button data-srm-refresh>به‌روزرسانی</button><button data-srm-sound>صدا</button>
   <label hidden data-srm-order-filter-label>وضعیت <select data-srm-order-filter><option value="">همه</option><option value="new">تازه</option><option value="ready">آماده</option></select></label>
   <p hidden data-srm-filter-empty></p>
   <p role="status" data-srm-live-status></p><div data-srm-orders>
     <article data-srm-order-id="1" data-srm-order-state="new"><select><option value="new">تازه</option><option value="ready">آماده</option></select></article>
   </div></div>`, {runScripts:'outside-only',pretendToBeVisual:true});
  const w = dom.window, d = w.document;
  try {
    let now = '2026-12-17T02:41:00Z';
    const RealDate = w.Date;
    w.Date = class extends RealDate { constructor(...args){ super(...(args.length ? args : [now])); } };
    let repeat, fetches = 0, ids = [2,1], confirm = false, finishTimer, timedOut = false;
    w.setTimeout = (fn, delay) => { assert.equal(delay, 8000); finishTimer = fn; return 13; };
    w.clearTimeout = id => { assert.equal(id, 13); finishTimer = null; };
    w.setInterval = fn => { repeat = fn; };
    w.confirm = () => confirm;
    w.fetch = async () => ({status:200, ok:true, json:async () => {
      fetches++;
      return {success:true,data:{ids,html:ids.map(id=>'<article data-srm-order-id="'+id+'" data-srm-order-state="'+(id%2?'new':'ready')+'">سفارش '+id+'</article>').join('')}};
    }});
    w.eval(fs.readFileSync(path.join(__dirname,'restaurant-menu','assets','live-orders.js'),'utf8'));
    const list = d.querySelector('[data-srm-orders]'), status = d.querySelector('[data-srm-live-status]');
    const refresh = d.querySelector('[data-srm-refresh]'), edit = list.querySelector('select');
    const showAll = d.querySelector('[data-srm-show-all]');
    assert.equal(showAll.hidden,true);
    const synced = d.querySelector('[data-srm-last-sync]');
    assert.equal(synced.parentElement.hidden,true);
    const tick = () => new Promise(resolve => setImmediate(resolve));
    edit.focus();
    await repeat();
    assert.match(status.textContent,/۱ سفارش جدید در انتظار نمایش/);
    assert.equal(synced.parentElement.hidden,true,'Do not timestamp a response that has not been applied');
    assert.equal(d.activeElement, edit);
    edit.value = 'ready';
    edit.dispatchEvent(new w.Event('change',{bubbles:true}));
    ids = [3,2,1];
    await repeat();
    await repeat();
    assert.match(status.textContent,/۲ سفارش جدید در انتظار نمایش/);
    assert.equal(edit.value,'ready');
    assert.equal(list.firstElementChild.firstElementChild,edit);
    const filter = d.querySelector('[data-srm-order-filter]'), empty=d.querySelector('[data-srm-filter-empty]');
    assert.equal(filter.closest('label').hidden,false);
    filter.value = 'ready';
    filter.dispatchEvent(new w.Event('change',{bubbles:true}));
    assert.equal(empty.hidden,false);
    assert.equal(edit.value,'ready','Filtering must not alter an unsaved status');
    filter.value = 'new';
    filter.dispatchEvent(new w.Event('change',{bubbles:true}));
    assert.equal(empty.hidden,true);
    refresh.focus();
    refresh.click();
    await tick();
    assert.equal(fetches,3,'Declining refresh must keep the draft and avoid a request');
    confirm = true;
    const healthy = w.fetch;
    w.fetch = async () => { throw new Error('test network failure'); };
    refresh.click();
    await tick();
    assert.match(status.textContent,/تغییرات فرم حفظ شد/);
    assert.equal(list.querySelector('select'),edit);
    assert.equal(edit.value,'ready');
    w.fetch = healthy;
    await repeat();
    assert.equal(fetches,4);
    assert.equal(list.querySelector('select'),edit,'Automatic poll must not discard a draft after manual refresh fails');
    let completeRequest;
    w.fetch = (...args) => new Promise(resolve => { completeRequest = () => resolve(healthy(...args)); });
    refresh.click();
    edit.value = 'new';
    edit.dispatchEvent(new w.Event('change',{bubbles:true}));
    completeRequest();
    await tick();
    assert.equal(fetches,5);
    assert.equal(list.querySelector('select'),edit,'Manual refresh may not discard an edit made while waiting');
    assert.equal(edit.value,'new');
    w.fetch = healthy;
    refresh.click();
    await tick();
    assert.equal(fetches,6);
    assert.equal(status.textContent,'۲ سفارش جدید');
    assert.equal(synced.parentElement.hidden,false);
    assert.equal(synced.dateTime,'2026-12-17T02:41:00.000Z');
    assert.match(synced.textContent,/۰۶:۱۱/);
    assert.equal(list.querySelector('select'),null);
    assert.match(list.textContent,/سفارش 3/);
    const visibleOrders = () => [...list.children].filter(row=>!row.hidden).map(row=>row.textContent);
    assert.deepEqual(visibleOrders(),['سفارش 3','سفارش 1']);
    const stableRow = list.firstElementChild;
    await repeat();
    assert.equal(list.firstElementChild,stableRow,'An identical server snapshot must not replace the rendered rows');
    assert.equal(status.textContent,'سفارش‌ها به‌روز هستند.');
    assert.equal(finishTimer,null,'Successful requests clear the timer');
    w.fetch = (url, init) => new Promise((resolve,reject) => {
      init.signal.addEventListener('abort',() => {
        timedOut = true;
        reject(new Error('timeout'));
      },{once:true});
    });
    const stalled = repeat();
    assert.equal(typeof finishTimer,'function');
    finishTimer();
    await stalled;
    assert.equal(timedOut,true);
    assert.match(status.textContent,/دوباره تلاش/);
    assert.equal(finishTimer,null);
    assert.match(list.textContent,/سفارش 3/,'A timeout must not erase the existing list');
    w.fetch = healthy;
    ids = [4,3,2,1];
    await repeat();
    assert.equal(status.textContent,'۱ سفارش جدید');
    assert.match(list.textContent,/سفارش 4/);
    assert.notEqual(list.firstElementChild,stableRow,'Changed response must still render normally');
    assert.deepEqual(visibleOrders(),['سفارش 3','سفارش 1'],'Polling preserves the status selection');
    const hint = d.querySelector('[data-srm-filter-hint]');
    assert.match(hint.textContent,/۲ سفارش جدید خارج از فیلتر/);
    await repeat();
    assert.match(hint.textContent,/۲ سفارش جدید خارج از فیلتر/,'The hint should survive another poll until the manager sees the orders');
    assert.equal(showAll.hidden,false);
    const readsBeforeShowing = fetches;
    const renderedOrders = [...list.children];
    showAll.focus();
    showAll.click();
    assert.equal(filter.value,'');
    assert.equal(d.activeElement,filter,'Focus returns to the filter when the shortcut disappears');
    assert.equal(showAll.hidden,true);
    assert.equal(fetches,readsBeforeShowing,'Showing all orders should not request or submit anything');
    assert.deepEqual([...list.children],renderedOrders,'The same rendered rows stay in place');
    assert.deepEqual(visibleOrders(),['سفارش 4','سفارش 3','سفارش 2','سفارش 1']);
    assert.equal(hint.textContent,'');
    now = '2026-12-17T02:43:00Z';
    let online = false;
    Object.defineProperty(w.navigator,'onLine',{configurable:true,get:()=>online});
    const beforeOffline = fetches;
    const beforeOfflineRow = list.firstElementChild;
    w.dispatchEvent(new w.Event('offline'));
    assert.match(status.textContent,/اینترنت قطع است/);
    await repeat();
    refresh.click();
    await tick();
    assert.equal(fetches,beforeOffline,'No poll or manual request while the browser is offline');
    assert.equal(list.firstElementChild,beforeOfflineRow);
    assert.equal(synced.dateTime,'2026-12-17T02:41:00.000Z');
    ids = [5,4,3,2,1];
    online = true;
    w.dispatchEvent(new w.Event('online'));
    await tick();
    assert.equal(fetches,beforeOffline+1);
    assert.match(status.textContent,/۱ سفارش جدید/);
    assert.match(list.firstElementChild.textContent,/سفارش 5/);
    assert.equal(synced.dateTime,'2026-12-17T02:43:00.000Z');
    let audioFailures = false, sounds = 0;
    w.AudioContext = class {
      state = 'running';
      currentTime = 0;
      async resume() {}
      createOscillator() {
        if (audioFailures) throw new Error('sound service no longer works');
        return {frequency:{},connect(){},start(){sounds++;},stop(){},disconnect(){}};
      }
      createGain() { return {gain:{},connect(){},disconnect(){}}; }
    };
    const sound = d.querySelector('[data-srm-sound]');
    const soundStatus = d.querySelector('[data-srm-sound-status]');
    sound.click();
    await tick();
    assert.equal(sounds,1);
    assert.equal(sound.textContent,'خاموش کردن هشدار صوتی');
    audioFailures = true;
    ids = [6,5,4,3,2,1];
    await repeat();
    assert.match(list.firstElementChild.textContent,/سفارش 6/,'Failed audio should not prevent rendering the new order');
    assert.match(status.textContent,/۱ سفارش جدید/);
    assert.match(soundStatus.textContent,/پخش هشدار صوتی ممکن نشد/);
    assert.equal(sound.textContent,'فعال کردن هشدار صوتی');
    audioFailures = false;
    sound.click();
    await tick();
    assert.equal(sounds,2);
    assert.equal(soundStatus.textContent,'');
    const reload = d.querySelector('[data-srm-reload-panel]');
    assert.equal(reload.hidden,true);
    let expiredRequests = 0;
    w.fetch = async () => ({status:400,ok:false,text:async()=>{expiredRequests++;return expiredRequests===1?'general error':'0';}});
    await repeat();
    assert.equal(reload.hidden,true,'An ordinary bad request still allows retry');
    refresh.focus();
    await repeat();
    assert.equal(reload.hidden,false);
    assert.equal(d.activeElement,reload);
    assert.equal(refresh.disabled,true);
    assert.match(status.textContent,/دسترسی به سفارش‌ها تأیید نشد/);
    await repeat();
    w.dispatchEvent(new w.Event('online'));
    await tick();
    assert.equal(expiredRequests,2,'A stopped session does not resume automatically on reconnect');
  } finally { w.close(); }
}

check().then(()=>console.log('Live order polling keeps unsaved changes and counts unseen orders, and recovers after a timed-out request.')).catch(error=>{console.error(error);process.exitCode=1;});
