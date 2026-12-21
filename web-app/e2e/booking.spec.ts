import { expect, test } from '@playwright/test';

test('patient signs in, books, reschedules and cancels a real appointment', async ({ page }) => {
  const pagePath = process.env.MEDBOOKING_TEST_PAGE;
  const username = process.env.MEDBOOKING_TEST_LOGIN;
  const password = process.env.MEDBOOKING_TEST_PASSWORD;
  if (!pagePath || !username || !password) throw new Error('Missing local WordPress fixture configuration.');

  await page.goto(pagePath);
  await expect(page.getByRole('heading', { name: 'نوبت پزشک را آنلاین رزرو کنید' })).toBeVisible();
  await page.getByRole('link', { name: 'ورود', exact: true }).click();
  const login = await page.request.post(page.url(), {
    form: { log: username, pwd: password, testcookie: '1', redirect_to: new URL(pagePath, page.url()).href },
    maxRedirects: 0,
  });
  expect(login.status()).toBe(302);
  await page.goto(pagePath);

  await expect(page.getByRole('button', { name: 'برنامه پزشک' })).toHaveCount(0);
  const doctor = page.locator('article').filter({ hasText: process.env.MEDBOOKING_TEST_DOCTOR_NAME || 'پزشک آزمایشی مرورگر' }).first();
  await expect(doctor).toBeVisible();
  if (process.env.MEDBOOKING_TEST_SCREENSHOT) {
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    await page.locator('#medbooking-app').screenshot({ path: process.env.MEDBOOKING_TEST_SCREENSHOT });
  }
  await doctor.getByRole('button', { name: 'رزرو بدون پرداخت' }).click();
  await expect(page.getByText('نوبت تأیید شد.', { exact: true })).toBeVisible();
  let appointment = page.locator('article').filter({ hasText: 'تأییدشده' }).first();
  await expect(appointment).toContainText('کد نوبت');
  await appointment.getByRole('button', { name: 'وضعیت صف مراجعه' }).click();
  await expect(appointment.getByText('ابتدا حضور خود را به پذیرش اعلام کنید.')).toBeVisible();

  await appointment.getByRole('button', { name: 'تغییر زمان', exact: true }).click();
  const destination = appointment.getByLabel('زمان جدید');
  const nextSlot = await destination.getByRole('option', { name: /مطب دوم/ }).getAttribute('value');
  if (!nextSlot) throw new Error('Second clinic slot is missing.');
  await destination.selectOption(nextSlot);
  await appointment.getByRole('button', { name: 'ثبت تغییر زمان' }).click();
  await expect(page.getByText('نوبت جابه‌جا شد.', { exact: true })).toBeVisible();
  await expect(page.locator('article').filter({ hasText: 'جابه‌جاشده' })).toBeVisible();
  appointment = page.locator('article').filter({ hasText: 'تأییدشده' });
  await expect(appointment).toContainText('مطب دوم');
  page.once('dialog', (dialog) => dialog.accept());
  await appointment.getByRole('button', { name: 'لغو نوبت' }).click();
  await expect(page.getByText('نوبت لغو شد.', { exact: true })).toBeVisible();
  await page.context().setOffline(true);
  await expect(page.getByText('اتصال اینترنت قطع است.')).toBeVisible();
  await expect(page.locator('article')).toHaveCount(0);
  await page.context().setOffline(false);
  await expect(page.locator('article').first()).toBeVisible();

  await expect(page.locator('article').filter({ hasText: 'لغوشده' }).first()).toBeVisible();
  await page.getByRole('button', { name: 'لیست انتظار', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'درخواست‌های من' })).toBeVisible();
  await expect(page.getByText('درخواستی ثبت نکرده‌اید.')).toBeVisible();
});

test('verified doctor manages the agenda and proposes a new time', async ({ page, browser }) => {
  const pagePath = process.env.MEDBOOKING_TEST_PAGE;
  const username = process.env.MEDBOOKING_TEST_DOCTOR_LOGIN;
  const password = process.env.MEDBOOKING_TEST_DOCTOR_PASSWORD;
  if (!pagePath || !username || !password) throw new Error('Missing local doctor fixture configuration.');

  await page.goto(pagePath);
  await page.getByRole('link', { name: 'ورود', exact: true }).click();
  const login = await page.request.post(page.url(), {
    form: { log: username, pwd: password, testcookie: '1', redirect_to: new URL(pagePath, page.url()).href },
    maxRedirects: 0,
  });
  expect(login.status()).toBe(302);
  await page.goto(pagePath);
  await page.getByRole('button', { name: 'برنامه پزشک' }).click();
  await expect(page.getByRole('heading', { name: 'مطب اول', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'مطب دوم', exact: true })).toBeVisible();
  if (process.env.MEDBOOKING_TEST_AGENDA_SCREENSHOT) {
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    await page.locator('#medbooking-app').screenshot({ path: process.env.MEDBOOKING_TEST_AGENDA_SCREENSHOT });
  }
  await page.getByRole('button', { name: 'روز بعد' }).click();
  await expect(page.getByText('برای این روز ظرفیتی تعریف نشده است.')).toBeVisible();
  await page.getByRole('button', { name: 'افزودن ظرفیت' }).click();
  await page.getByRole('combobox', { name: 'مطب', exact: true }).selectOption({ label: 'مطب دوم' });
  await page.getByLabel('شروع به وقت تهران').fill('12:00');
  await page.getByLabel('پایان به وقت تهران').fill('12:30');
  await page.getByLabel('ظرفیت', { exact: true }).fill('3');
  await page.getByRole('combobox', { name: 'تعداد هفته‌ها' }).selectOption('3');
  await page.getByRole('checkbox').nth(1).check();
  await page.getByRole('button', { name: 'ثبت ظرفیت' }).click();
  await expect(page.getByRole('heading', { name: 'مطب دوم', exact: true })).toBeVisible();
  await expect(page.getByText('۲ بازه ذخیره شد.')).toBeVisible();
  await expect(page.getByText('۰ رزرو تأییدشده از ۳ ظرفیت')).toBeVisible();
  const patientId = process.env.MEDBOOKING_TEST_PATIENT_ID;
  if (!patientId) throw new Error('Missing local patient ID for manual booking.');
  await page.getByRole('button', { name: 'ثبت نوبت دستی' }).click();
  await page.getByLabel('شناسه حساب وردپرس بیمار').fill(patientId);
  await page.getByRole('combobox', { name: 'روش دریافت درخواست' }).selectOption('walk_in');
  await page.getByRole('button', { name: 'ذخیره', exact: true }).click();
  await expect(page.getByText('۱ رزرو تأییدشده از ۳ ظرفیت')).toBeVisible();
  await page.getByRole('button', { name: 'ویرایش ظرفیت' }).click();
  await page.getByLabel(/ظرفیت جدید/).fill('0');
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: 'ذخیره', exact: true }).click();
  await expect(page.getByText('۱ رزرو تأییدشده · رزرو جدید بسته است')).toBeVisible();
  await page.getByRole('button', { name: 'امروز', exact: true }).click();
  const today = page.locator('article').filter({ has: page.getByRole('heading', { name: 'مطب اول', exact: true }) });
  await today.getByRole('button', { name: 'ثبت نوبت دستی' }).click();
  await today.getByLabel('شناسه حساب وردپرس بیمار').fill(patientId);
  await today.getByRole('button', { name: 'ذخیره', exact: true }).click();
  await today.getByRole('button', { name: 'فهرست مراجعه' }).click();
  await today.getByRole('button', { name: 'ثبت حضور', exact: true }).click();
  await today.getByRole('button', { name: 'شروع ویزیت' }).click();
  await today.getByRole('button', { name: 'پایان ویزیت' }).click();
  await expect(today.getByText('ویزیت پایان یافته')).toBeVisible();
  await page.getByRole('button', { name: 'روز بعد', exact: true }).click();
  const tomorrow = page.locator('article').filter({ has: page.getByRole('heading', { name: 'مطب دوم', exact: true }) });
  await tomorrow.getByRole('button', { name: 'ویرایش ظرفیت' }).click();
  await tomorrow.getByLabel(/ظرفیت جدید/).fill('3');
  await tomorrow.getByRole('button', { name: 'ذخیره', exact: true }).click();
  await tomorrow.getByRole('button', { name: 'ثبت نوبت دستی' }).click();
  await tomorrow.getByRole('combobox', { name: 'نوع مراجعه‌کننده' }).selectOption('guest');
  await tomorrow.getByLabel('نام مراجعه‌کننده').fill('مهمان آزمایشی');
  await tomorrow.getByRole('button', { name: 'ذخیره', exact: true }).click();
  await expect(tomorrow.getByText('۲ رزرو تأییدشده از ۳ ظرفیت')).toBeVisible();
  await tomorrow.getByRole('button', { name: 'فهرست مراجعه' }).click();
  await expect(tomorrow.getByText(/مهمان آزمایشی/)).toBeVisible();
  page.once('dialog', (dialog) => dialog.accept());
  await tomorrow.getByRole('button', { name: 'لغو نوبت مهمان' }).click();
  await expect(tomorrow.getByText('۱ رزرو تأییدشده از ۳ ظرفیت')).toBeVisible();

  await page.getByRole('button', { name: 'مدیریت منشی‌ها' }).click();
  await page.getByRole('combobox', { name: 'مطب', exact: true }).selectOption({ label: 'مطب اول' });
  await page.getByLabel('شناسه حساب وردپرس منشی').fill(patientId);
  await page.getByRole('button', { name: 'ارسال دعوت' }).click();
  await expect(page.getByText('دعوت ارسال شد.')).toBeVisible();
  await expect(page.getByText(/در انتظار پذیرش/)).toBeVisible();
  await page.getByRole('button', { name: 'بازگشت به برنامه' }).click();
  await tomorrow.getByRole('button', { name: 'فهرست مراجعه' }).click();
  await tomorrow.getByRole('button', { name: 'پیشنهاد زمان جدید' }).click();
  await tomorrow.getByRole('combobox', { name: 'زمان پیشنهادی' }).selectOption({ index: 1 });
  await tomorrow.getByRole('button', { name: 'ثبت پیشنهاد' }).click();
  await expect(tomorrow.getByText('پیشنهاد در پنل بیمار ثبت شد.')).toBeVisible();
  const patient = await browser.newPage({ baseURL: process.env.MEDBOOKING_TEST_URL });
  try {
    await patient.goto(pagePath);
    await patient.getByRole('link', { name: 'ورود', exact: true }).click();
    const login = await patient.request.post(patient.url(), {
      form: {
        log: process.env.MEDBOOKING_TEST_LOGIN ?? '', pwd: process.env.MEDBOOKING_TEST_PASSWORD ?? '',
        testcookie: '1', redirect_to: new URL(pagePath, patient.url()).href,
      },
      maxRedirects: 0,
    });
    expect(login.status()).toBe(302);
    await patient.goto(pagePath);
    await patient.getByRole('button', { name: 'نوبت‌های من' }).click();
    await expect(patient.getByRole('heading', { name: 'پیشنهاد تغییر زمان از مطب' })).toBeVisible();
    await patient.getByRole('button', { name: 'پذیرش زمان پیشنهادی' }).click();
    await expect(patient.getByText('زمان پیشنهادی تأیید شد.')).toBeVisible();
    await patient.getByRole('button', { name: 'دعوت‌های همکاری' }).click();
    await patient.getByRole('button', { name: 'پذیرش دعوت' }).click();
    await expect(patient.getByText(/دعوت پذیرفته شد/)).toBeVisible();
    await patient.getByRole('button', { name: 'برنامه مطب' }).click();
    await expect(patient.getByRole('heading', { name: 'مطب اول', exact: true })).toBeVisible();
    await expect(patient.getByRole('heading', { name: 'مطب دوم', exact: true })).toHaveCount(0);

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'ثبت تعطیلی این روز', exact: true }).click();
    await expect(tomorrow.getByText(/تعطیل، رزرو جدید بسته است/)).toBeVisible();
    await page.getByRole('button', { name: 'برداشتن تعطیلی این روز' }).click();
    await expect(tomorrow.getByText(/تعطیل، رزرو جدید بسته است/)).toHaveCount(0);
    await page.getByText('تعطیلی چندروزه', { exact: true }).click();
    const day = await page.getByLabel('روز برنامه').inputValue();
    const end = new Date(day + 'T12:00:00Z');
    end.setUTCDate(end.getUTCDate() + 1);
    await page.getByLabel('تا تاریخ', { exact: true }).fill(end.toISOString().slice(0, 10));
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'ذخیره تعطیلی چندروزه' }).click();
    await expect(tomorrow.getByText(/تعطیل، رزرو جدید بسته است/)).toBeVisible();

    await page.getByRole('button', { name: 'برنامه هفتگی خودکار', exact: true }).click();
    await page.getByLabel('شروع به وقت تهران').fill('06:20');
    await page.getByLabel('پایان به وقت تهران').fill('06:40');
    await page.getByRole('button', { name: 'ذخیره برنامه هفتگی' }).click();
    await expect(page.getByText('برنامه هفتگی ذخیره شد.')).toBeVisible();
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'توقف تکرار' }).click();
    await expect(page.getByText('تولید بازه‌های بعدی متوقف شد.')).toBeVisible();

  } finally {
    await patient.close();
  }



});
