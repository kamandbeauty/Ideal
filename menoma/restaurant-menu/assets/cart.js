(() => {
  'use strict';
  const fmt = new Intl.NumberFormat('fa-IR');
  const quantityError = 'تعداد هر غذا باید عددی صحیح بین ۰ و ۲۰ باشد.';
  const validQuantity = input => !input.validity.badInput && (input.value === '' || /^[0-9]{1,2}$/.test(input.value) && Number(input.value) <= 20);
  const clamp = value => Math.max(0, Math.min(20, Math.trunc(Number(value) || 0)));
  function mount(form, formIndex) {
    const get = selector => form.querySelector(selector);
    const items = [...form.querySelectorAll('[data-srm-item]')].map(el => ({el, input: el.querySelector('[data-srm-qty]'), plus: el.querySelector('[data-srm-plus]'), minus: el.querySelector('[data-srm-minus]'), price: Number(el.dataset.price), title: el.dataset.title}));
    const lines = get('[data-srm-lines]'), submit = get('[data-srm-submit]'), quote = get('[data-srm-quote]');
    const cartError = get('[data-srm-error]');
    if (!cartError.id) {
      let id = 'srm-quantity-error-' + formIndex, suffix = 0;
      while (document.getElementById(id)) id = 'srm-quantity-error-' + formIndex + '-' + (++suffix);
      cartError.id = id;
    }
    function describeQuantity(input, valid) {
      const current = input.getAttribute('aria-describedby') || '';
      const ids = current.trim().split(/\s+/).filter(id => id && id !== cartError.id);
      if (!valid) ids.push(cartError.id);
      const next = ids.join(' ');
      if (next !== current) {
        if (next) input.setAttribute('aria-describedby',next);
        else input.removeAttribute('aria-describedby');
      }
    }
    let submitting = false, restoredAfterSubmit = false, applied = null, previewing = null;
    const checkoutStatus = document.createElement('p');
    checkoutStatus.setAttribute('role','status');
    checkoutStatus.setAttribute('data-srm-checkout-status','');
    submit.after(checkoutStatus);
    const isOffline = () => navigator.onLine === false;
    const showCheckoutStatus = () => {
      if (submitting) return;
      const message = isOffline()
        ? 'اینترنت قطع است. سبد حفظ شده؛ بعد از وصل اینترنت، خودتان ثبت سفارش را بزنید.'
        : restoredAfterSubmit ? 'اگر شمارهٔ سفارش را در صفحهٔ رسید دیدید، سفارش ثبت شده است. این صفحه سفارش را دوباره نمی‌فرستد.'
        : previewing ? 'در حال بررسی کد تخفیف؛ لطفاً منتظر نتیجه بمانید.'
        : !cartError.textContent && subtotal > 0 && couponKey() && !validCoupon() ? 'برای ثبت سفارش، کد تخفیف را اعمال کنید یا پاک کنید.' : '';
      if (checkoutStatus.textContent !== message) checkoutStatus.textContent = message;
    };
    const coupon = get('[name="coupon"]'), apply = get('[data-srm-apply]'), discountQuote = get('[data-srm-discount-quote]');
    const couponStatus = get('[data-srm-coupon-status]'), consent = get('[name="club_consent"]'), phone = get('[name="club_phone"]');
    let subtotal = 0;
    const couponOffline = 'اینترنت قطع است. بعد از اتصال، کد را دوباره بررسی کنید.';
    const cancelPreview = message => {
      if (!previewing) return false;
      const obsolete = previewing;
      previewing = null;
      obsolete.abort();
      couponStatus.textContent = message;
      return true;
    };
    function couponKey() { return coupon.value.trim().toUpperCase(); }
    function validCoupon() { return applied && applied.code === couponKey() && applied.subtotal === subtotal; }
    function syncClub() { phone.required = consent.checked; phone.disabled = !consent.checked; }
    consent.addEventListener('change', syncClub); syncClub();
    const customer = get('[name="customer"]'), table = get('[name="table"]');
    for (const [field, next] of [[customer, table], [table, submit], [phone, submit]]) {
      field?.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        if (!event.repeat && field.validity.valid && next && !next.disabled) next.focus();
      });
    }
    phone.addEventListener('invalid', () => {
      const club = phone.closest('details');
      if (club) club.open = true;
    });
    apply.hidden = false;
    coupon.addEventListener('input', () => {
      cancelPreview('');
      applied = null; couponStatus.textContent = ''; render();
    });
    coupon.addEventListener('keydown', event => {
      if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
      event.preventDefault();
      if (!event.repeat && !submitting && !validCoupon()) apply.click();
    });
    apply.addEventListener('click', async () => {
      if (previewing || !couponKey() || apply.disabled) return;
      if (isOffline()) { couponStatus.textContent = couponOffline; return; }
      const code = couponKey(), amount = subtotal;
      const pending = new AbortController();
      previewing = pending; applied = null; couponStatus.textContent = 'در حال بررسی کد…'; render();
      const timeout = setTimeout(() => {
        if (previewing !== pending) return;
        previewing = null;
        pending.abort();
        couponStatus.textContent = 'بررسی کد طول کشید. دوباره امتحان کنید یا کد را پاک کنید.';
        render();
      }, 8000);
      pending.signal.addEventListener('abort', () => clearTimeout(timeout), {once:true});
      try {
        const body = new URLSearchParams({action:'srm_coupon_preview',restaurant:get('[name="restaurant"]').value,srm_nonce:get('[name="srm_nonce"]').value,coupon:code,subtotal:String(amount)});
        const result = await fetch(form.dataset.couponUrl,{method:'POST',body,credentials:'same-origin',cache:'no-store',signal:pending.signal});
        const json = await result.json();
        if (previewing !== pending) return;
        if (code !== couponKey() || amount !== subtotal) { couponStatus.textContent = 'سبد یا کد تغییر کرد؛ دوباره اعمال کنید.'; return; }
        if (!result.ok || !json.success || !Number.isSafeInteger(json.data.discount) || json.data.discount < 0 || json.data.discount > amount) { couponStatus.textContent = json.data?.message || 'بررسی کد ناموفق بود.'; return; }
        applied = {code,subtotal:amount,discount:json.data.discount}; couponStatus.textContent = 'کد تخفیف اعمال شد.';
      } catch (_) {
        if (previewing === pending) couponStatus.textContent = 'ارتباط برقرار نشد؛ دوباره تلاش کنید.';
      } finally {
        clearTimeout(timeout);
        if (previewing === pending) { previewing = null; render(); }
      }
    });
    const set = (selector, value) => { get(selector).textContent = fmt.format(value); };
    function render() {
      let units = 0, total = 0, invalidQuantity = false;
      lines.replaceChildren();
      items.forEach(item => {
        const valid = validQuantity(item.input);
        invalidQuantity ||= !valid;
        item.input.setCustomValidity(valid ? '' : quantityError);
        if (valid) item.input.removeAttribute('aria-invalid');
        else item.input.setAttribute('aria-invalid','true');
        describeQuantity(item.input, valid);
        const qty = valid ? clamp(item.input.value) : 0;
        units += qty; total += qty * item.price;
        item.minus.disabled = qty === 0;
        item.el.classList.toggle('srm-selected', qty > 0);
        if (!qty) return;
        const li = document.createElement('li'), name = document.createElement('span'), price = document.createElement('span'), remove = document.createElement('button');
        name.textContent = `${item.title} × ${fmt.format(qty)}`;
        price.textContent = `${fmt.format(qty * item.price)} تومان`;
        remove.type = 'button'; remove.textContent = 'حذف'; remove.className = 'srm-remove'; remove.setAttribute('aria-label', `حذف ${item.title}`);
        remove.addEventListener('click', () => {
          const index = [...lines.querySelectorAll('.srm-remove')].indexOf(remove);
          item.input.value = '0'; render();
          const remaining = lines.querySelectorAll('.srm-remove');
          (remaining[Math.min(index, remaining.length - 1)] || get('[data-srm-summary-heading]')).focus();
        });
        li.append(name, price, remove); lines.append(li);
      });
      items.forEach(item => { item.plus.disabled = !validQuantity(item.input) || clamp(item.input.value) >= 20 || units >= 100; });
      if (previewing && (total !== subtotal || invalidQuantity || !units || units > 100)) {
        cancelPreview('سبد تغییر کرد؛ کد را دوباره اعمال کنید.');
      }
      subtotal = total;
      if (applied && !validCoupon()) { applied = null; couponStatus.textContent = 'سبد تغییر کرد؛ کد را دوباره اعمال کنید.'; }
      const needsQuantityReview = invalidQuantity || units > 100;
      const discount = validCoupon() ? applied.discount : 0;
      get('[data-srm-summary-totals]').hidden = needsQuantityReview;
      get('[data-srm-net]').hidden = needsQuantityReview || !validCoupon();
      set('[data-srm-discount]', discount); set('[data-srm-payable]', total - discount);
      discountQuote.value = String(discount);
      apply.disabled = previewing || !couponKey() || invalidQuantity || !units || units > 100;
      set('[data-srm-count]', units); set('[data-srm-total]', total);
      set('[data-srm-bar-count]', units); set('[data-srm-bar-total]', total - discount);
      const empty = units === 0 && !invalidQuantity;
      get('[data-srm-empty]').hidden = !empty;
      get('[data-srm-clear]').hidden = empty;
      get('[data-srm-bar]').hidden = empty;
      get('[data-srm-bar-summary]').hidden = needsQuantityReview;
      get('[data-srm-bar-warning]').hidden = !needsQuantityReview;
      const message = invalidQuantity ? quantityError : units > 100 ? 'حداکثر ۱۰۰ عدد غذا در هر سفارش مجاز است.' : '';
      if (cartError.textContent !== message) cartError.textContent = message;
      submit.disabled = submitting || previewing || invalidQuantity || units === 0 || units > 100 || (!!couponKey() && !validCoupon());
      quote.value = String(total);
      showCheckoutStatus();
      return units;
    }
    items.forEach(item => {
      item.plus.hidden = item.minus.hidden = false;
      const step = (control, delta) => {
        const wasFocused = document.activeElement === control;
        item.input.value = String(clamp(clamp(item.input.value) + delta));
        render();
        if (wasFocused && control.disabled) {
          const alternative = delta < 0 ? item.plus : item.minus;
          (alternative.disabled ? item.input : alternative).focus({preventScroll:true});
        }
      };
      item.plus.addEventListener('click', () => step(item.plus, 1));
      item.minus.addEventListener('click', () => step(item.minus, -1));
      item.input.addEventListener('input', () => { render(); });
      item.input.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        if (!event.repeat && validQuantity(item.input) && !get('[data-srm-bar]').hidden) reviewCart();
      });
      item.input.addEventListener('change', () => { if (validQuantity(item.input)) item.input.value = String(clamp(item.input.value)); render(); });
    });
    get('[data-srm-summary]').hidden = false;
    get('[data-srm-clear]').addEventListener('click', () => {
      items.forEach(item => { item.input.value = '0'; }); render();
      get('[data-srm-summary-heading]').focus();
    });
    function reviewCart() {
      // Start at the summary so users can review the order before opening a mobile keyboard.
      const heading = get('[data-srm-summary-heading]');
      heading.focus({preventScroll:true});
      heading.scrollIntoView({block:'start', behavior:'auto'});
    }
    get('[data-srm-review]').addEventListener('click', reviewCart);
    form.addEventListener('submit', event => {
      if (submitting) { event.preventDefault(); return; }
      if (isOffline()) { event.preventDefault(); showCheckoutStatus(); return; }
      const units = render();
      if (!units || units > 100 || previewing || (couponKey() && !validCoupon()) || !form.checkValidity()) { event.preventDefault(); return; }
      submitting = true;
      restoredAfterSubmit = false;
      checkoutStatus.textContent = 'در حال ارسال سفارش…';
      // Submit only selected items, avoiding PHP max_input_vars for long menus.
      items.forEach(item => { item.input.disabled = clamp(item.input.value) === 0; });
      quote.disabled = false; discountQuote.disabled = false;
      submit.disabled = true;
    });
    window.addEventListener('offline', () => {
      showCheckoutStatus();
      if (cancelPreview(couponOffline)) render();
    });
    window.addEventListener('online', showCheckoutStatus);
    window.addEventListener('pageshow', () => { restoredAfterSubmit ||= submitting; submitting = false; items.forEach(item => { item.input.disabled = false; }); quote.disabled = true; discountQuote.disabled = true; syncClub(); showCheckoutStatus(); render(); });
    showCheckoutStatus();
    render();
  }
  document.querySelectorAll('.srm-cart-form').forEach(mount);
})();
