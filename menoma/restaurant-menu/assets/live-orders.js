(() => {
  'use strict';
  document.querySelectorAll('[data-srm-live]').forEach(root => {
    const list = root.querySelector('[data-srm-orders]');
    const status = root.querySelector('[data-srm-live-status]');
    const sound = root.querySelector('[data-srm-sound]');
    const filter = root.querySelector('[data-srm-order-filter]');
    const empty = root.querySelector('[data-srm-filter-empty]');
    const filteredHint = document.createElement('p');
    filteredHint.setAttribute('role','status');
    filteredHint.setAttribute('data-srm-filter-hint','');
    const showAll = document.createElement('button');
    showAll.type = 'button';
    showAll.hidden = true;
    showAll.setAttribute('data-srm-show-all','');
    showAll.textContent = 'نمایش همهٔ سفارش‌ها';
    const syncLine = document.createElement('p');
    const syncTime = document.createElement('time');
    syncLine.hidden = true;
    syncTime.setAttribute('data-srm-last-sync','');
    syncLine.append('آخرین همگام‌سازی فهرست (تهران): ', syncTime);
    const timeLabel = new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
      timeZone:'Asia/Tehran', month:'long', day:'numeric', hour:'2-digit', minute:'2-digit', hourCycle:'h23'
    });
    status.after(syncLine, filteredHint, showAll);
    const hiddenNew = new Set();
    const fmt = new Intl.NumberFormat('fa-IR');
    const applyFilter = () => {
      if (!filter || !empty) return;
      let shown = 0;
      for (const order of list.querySelectorAll('[data-srm-order-state]')) {
        order.hidden = Boolean(filter.value) && order.dataset.srmOrderState !== filter.value;
        if (!order.hidden) {
          shown++;
          hiddenNew.delete(order.dataset.srmOrderId);
        }
      }
      empty.hidden = !filter.value || shown > 0;
      const hint = hiddenNew.size ? `${fmt.format(hiddenNew.size)} سفارش جدید خارج از فیلتر فعلی است.` : '';
      if (filteredHint.textContent !== hint) filteredHint.textContent = hint;
      if (!hiddenNew.size && document.activeElement === showAll) filter.focus();
      showAll.hidden = !hiddenNew.size;
    };
    if (filter) {
      filter.closest('[data-srm-order-filter-label]').hidden = false;
      filter.addEventListener('change', applyFilter);
      showAll.addEventListener('click', () => {
        if (showAll.hidden) return;
        filter.value = '';
        filter.focus();
        applyFilter();
      });
      applyFilter();
    }
    let known = new Set(JSON.parse(root.dataset.ids)), shown = new Set(known);
    let audio = null, enabled = false, inFlight = null, stopped = false;
    const announce = text => { if (status.textContent !== text) status.textContent = text; };
    const soundStatus = document.createElement('p');
    soundStatus.setAttribute('role','status');
    soundStatus.setAttribute('data-srm-sound-status','');
    sound.after(soundStatus);
    const setSoundEnabled = value => {
      enabled = value;
      sound.textContent = enabled ? 'خاموش کردن هشدار صوتی' : 'فعال کردن هشدار صوتی';
    };
    const soundFailed = () => {
      setSoundEnabled(false);
      soundStatus.textContent = 'پخش هشدار صوتی ممکن نشد. برای تلاش دوباره، هشدار صوتی را فعال کنید.';
    };
    const beep = () => {
      if (!audio || audio.state !== 'running') throw new Error('audio not running');
      const oscillator = audio.createOscillator(), gain = audio.createGain();
      oscillator.frequency.value = 660; gain.gain.value = 0.1;
      oscillator.connect(gain); gain.connect(audio.destination);
      oscillator.onended = () => { oscillator.disconnect(); gain.disconnect(); };
      oscillator.start(); oscillator.stop(audio.currentTime + 0.25);
    };
    sound.addEventListener('click', async () => {
      soundStatus.textContent = '';
      if (enabled) { setSoundEnabled(false); return; }
      sound.disabled = true;
      try {
        const Audio = window.AudioContext || window.webkitAudioContext;
        if (!audio || audio.state === 'closed') audio = new Audio();
        await audio.resume();
        beep();
        setSoundEnabled(true);
      } catch (_) {
        soundFailed();
      } finally {
        sound.disabled = false;
      }
    });
    let editing = false, editRevision = 0, lastHtml = null;
    list.addEventListener('change', () => { editing = true; editRevision++; });
    const offline = () => navigator.onLine === false;
    const announceOffline = () => {
      if (!stopped) announce('اینترنت قطع است. سفارش‌های فعلی باقی می‌مانند و پس از اتصال دوباره بررسی می‌شوند.');
    };
    const refreshButton = root.querySelector('[data-srm-refresh]');
    const announceLoading = () => {
      refreshButton.setAttribute('aria-disabled','true');
      announce('در حال دریافت سفارش‌ها…');
    };
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.hidden = true;
    reload.textContent = 'باز کردن دوبارهٔ پنل';
    reload.setAttribute('data-srm-reload-panel','');
    syncLine.after(reload);
    reload.addEventListener('click', () => {
      if (!stopped || (editing && !window.confirm('تغییر وضعیت ذخیره‌نشده کنار گذاشته شود؟'))) return;
      window.location.reload();
    });
    function stopForAccess(){
      stopped = true;
      reload.hidden = false;
      if (document.activeElement === refreshButton) reload.focus();
      refreshButton.disabled = true;
      announce('دسترسی به سفارش‌ها تأیید نشد. پنل را دوباره باز کنید.');
    }
    async function refresh(force = false) {
      if (inFlight || stopped || (!force && document.hidden)) return;
      if (offline()) { announceOffline(); return; }
      const requestedRevision = editRevision;
      const controller = new AbortController();
      const request = {controller, interrupted:false, resume:false};
      inFlight = request;
      if (force) announceLoading();
      const timeout = setTimeout(() => controller.abort(), 8000);
      try {
        const body = new URLSearchParams({action:'srm_live_orders', restaurant:root.dataset.restaurant, nonce:root.dataset.nonce});
        const response = await fetch(root.dataset.url, {method:'POST', credentials:'same-origin', cache:'no-store', body, signal:controller.signal});
        // WordPress admin-ajax returns HTTP 400 with body '0' if the
        // authenticated action is not registered for the current session.
        if (controller.signal.aborted) throw new Error('aborted');
        const invalidSession = response.status === 403 || response.status === 401 ||
            (response.status === 400 && (await response.text()).trim() === '0');
        if (controller.signal.aborted) throw new Error('aborted');
        if (invalidSession) {
          stopForAccess();
          return;
        }
        if (!response.ok) throw new Error('request');
        const result = await response.json();
        if (controller.signal.aborted) throw new Error('aborted');
        if (offline()) { announceOffline(); return; }
        if (!result.success || !Array.isArray(result.data.ids) || typeof result.data.html !== 'string') throw new Error('response');
        const fresh = result.data.ids.filter(id => !known.has(id));
        known = new Set(result.data.ids);
        if (fresh.length && enabled) {
          try { beep(); } catch (_) { soundFailed(); }
        }
        const pending = result.data.ids.filter(id => !shown.has(id));
        // A confirmed refresh only authorizes discarding the draft as it was
        // when requested, and only once replacement data is ready to display.
        const discardConfirmedDraft = force && editRevision === requestedRevision;
        if ((!editing || discardConfirmedDraft) && !list.contains(document.activeElement)) {
          // Replace on changed content, or to explicitly reset a confirmed
          // draft. Otherwise preserve the current elements and their UI state.
          if (editing || result.data.html !== lastHtml) {
            list.innerHTML = result.data.html;
            lastHtml = result.data.html;
          }
          editing = false;
          const available = new Set(result.data.ids.map(String));
          hiddenNew.forEach(id => { if (!available.has(id)) hiddenNew.delete(id); });
          if (filter?.value) pending.forEach(id => hiddenNew.add(String(id)));
          applyFilter();
          shown = new Set(known);
          const syncedAt = new Date();
          const label = timeLabel.format(syncedAt);
          syncTime.dateTime = syncedAt.toISOString();
          if (syncTime.textContent !== label) syncTime.textContent = label;
          syncLine.hidden = false;
          announce(pending.length ? `${fmt.format(pending.length)} سفارش جدید` : 'سفارش‌ها به‌روز هستند.');
        } else {
          announce(pending.length ? `${fmt.format(pending.length)} سفارش جدید در انتظار نمایش است؛ تغییرات فرم شما دست‌نخورده است.` :
            'برای حفظ تغییرات فرم، نمایش سفارش‌ها موقتاً ثابت مانده است.');
        }
      } catch (_) {
        if (request.interrupted || offline()) { announceOffline(); return; }
        const failed = controller.signal.aborted ? 'پاسخ به‌موقع نرسید.' : 'دریافت سفارش‌ها ناموفق بود.';
        announce(editing ? failed+' تغییرات فرم حفظ شد؛ برای بازخوانی دوباره «به‌روزرسانی» را بزنید.' : failed+' دوباره تلاش می‌کنیم.');
      } finally {
        clearTimeout(timeout);
        inFlight = null;
        refreshButton.removeAttribute('aria-disabled');
        // A reconnect is a normal background read, not approval to lose a draft.
        if (request.resume) void refresh();
      }
    }
    refreshButton.addEventListener('click', () => {
      if (stopped) return;
      if (offline()) { announceOffline(); return; }
      if (inFlight) { announceLoading(); return; }
      if (editing && !window.confirm('تغییر وضعیت ذخیره‌نشده کنار گذاشته شود؟')) return;
      void refresh(true);
    });
    window.addEventListener('offline', () => {
      if (inFlight) {
        inFlight.interrupted = true;
        inFlight.resume = false;
        inFlight.controller.abort();
      }
      announceOffline();
    });
    window.addEventListener('online', () => {
      if (inFlight?.interrupted) {
        inFlight.resume = true;
      } else {
        void refresh();
      }
    });
    if (offline()) announceOffline();
    setInterval(() => refresh(), 12000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  });
})();
