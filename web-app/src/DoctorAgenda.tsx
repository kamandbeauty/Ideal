import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Attendance } from './Attendance';
import { WeeklyRules } from './WeeklyRules';
import { SecretaryAccess } from './SecretaryAccess';
import { formatDate, request, type Config } from './api';

type AgendaSlot = {
  id: string;
  doctor_id: string;
  clinic_id: string | null;
  starts_at: string;
  ends_at: string;
  clinic_name: string | null;
  capacity: string;
  booked: string;
  closed: string;
  can_edit: string;
  has_history: string;
  can_book: string;
  can_attend: string;
};

const dateInput = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tehran' });
const persianDay = new Intl.DateTimeFormat('fa-IR-u-ca-persian', { dateStyle: 'full', timeZone: 'Asia/Tehran' });
const clock = new Intl.DateTimeFormat('fa-IR', { timeStyle: 'short', timeZone: 'Asia/Tehran' });
const number = new Intl.NumberFormat('fa-IR');
const localSlotIsFuture = (value: string) => new Date(value.replace(' ', 'T') + 'Z').getTime() > Date.now();

function SlotActions({ slot, config, online, refresh }: {
  slot: AgendaSlot; config: Config; online: boolean; refresh: () => void;
}) {
  const [guest, setGuest] = useState(false);
  const guestKey = useRef<string | undefined>(undefined);
  const [form, setForm] = useState<'capacity' | 'book' | 'time'>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const localTime = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Tehran' });
  const localDate = (value: string) => new Date(value.replace(' ', 'T') + 'Z');
  const future = new Date(slot.starts_at.replace(' ', 'T') + 'Z').getTime() > Date.now();

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    const editing = form === 'capacity';
    const capacity = Number(fields.get('capacity'));
    if (editing && capacity === 0 && !window.confirm('رزرو جدید برای این بازه بسته شود؟ نوبت‌های قبلی حفظ می‌شوند.')) return;
    setBusy(true);
    setError('');
    setSuccess('');
    try {
      const bookingGuest = form === 'book' && guest;
      if (bookingGuest) guestKey.current ??= crypto.randomUUID();
      const body = form === 'time'
        ? { start: String(fields.get('start')), end: String(fields.get('end')) }
        : editing ? { capacity } : bookingGuest
          ? { name: String(fields.get('guest_name')).trim(), key: guestKey.current, channel: fields.get('channel') }
          : { patient_id: Number(fields.get('patient_id')), channel: fields.get('channel') };
      const result = await request<{ id?: number }>(config, 'doctor/slots/' + slot.id + '/' + (bookingGuest ? 'guests' : form), body);
      guestKey.current = undefined;
      setSuccess(form === 'time' ? 'زمان بازه به‌روز شد.' : editing ? 'ظرفیت به‌روز شد.' : 'نوبت ثبت شد. کد نوبت ' + number.format(result.id ?? 0));
      setForm(undefined);
      refresh();
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'ذخیره انجام نشد.');
    } finally {
      setBusy(false);
    }
  }

  if (!future) return null;
  return <>
    <div className="flex flex-wrap gap-2">
      {Number(slot.can_edit) === 1 && <button disabled={!online || busy} onClick={() => setForm(form === 'capacity' ? undefined : 'capacity')}>ویرایش ظرفیت</button>}
      {Number(slot.can_edit) === 1 && Number(slot.has_history) === 0 && <button disabled={!online || busy}
        onClick={() => setForm(form === 'time' ? undefined : 'time')}>ویرایش ساعت بازه</button>}
      {Number(slot.can_book) === 1 && Number(slot.closed) !== 1 && Number(slot.capacity) > Number(slot.booked) && <button disabled={!online || busy}
        onClick={() => setForm(form === 'book' ? undefined : 'book')}>ثبت نوبت دستی</button>}
    </div>
    {form && <form onSubmit={(event) => void submit(event)}>
      <fieldset disabled={busy || !online}>
        <legend>{form === 'capacity' ? 'ویرایش ظرفیت بازه' : form === 'time' ? 'تغییر ساعت بازه' : 'ثبت نوبت دستی'}</legend>
        {form === 'capacity' ? <label>ظرفیت جدید
          <input type="number" name="capacity" min="0" max="100" defaultValue={slot.capacity} required />
          <span>صفر یعنی توقف رزرو جدید.</span>
        </label> : form === 'time' ? <>
          <label>شروع جدید به وقت تهران<input type="datetime-local" name="start" required
            defaultValue={dateInput.format(localDate(slot.starts_at)) + 'T' + localTime.format(localDate(slot.starts_at))} /></label>
          <label>پایان جدید به وقت تهران<input type="datetime-local" name="end" required
            defaultValue={dateInput.format(localDate(slot.ends_at)) + 'T' + localTime.format(localDate(slot.ends_at))} /></label>
        </> : <>
          <label>نوع مراجعه‌کننده<select value={guest ? 'guest' : 'account'} onChange={(event) => setGuest(event.target.value === 'guest')}>
            <option value="account">دارای حساب</option><option value="guest">بدون حساب</option>
          </select></label>
          {guest
            ? <label>نام مراجعه‌کننده<input name="guest_name" minLength={2} maxLength={120} required /></label>
            : <label>شناسه حساب وردپرس بیمار<input type="number" min="1" max={Number.MAX_SAFE_INTEGER} name="patient_id" required /></label>}
          <label>روش دریافت درخواست<select name="channel"><option value="phone">تلفنی</option><option value="walk_in">حضوری</option></select></label>
        </>}
        <button>ذخیره</button>
      </fieldset>
    </form>}
    {error && <p role="alert">{error}</p>}
    {success && <p role="status">{success}</p>}
  </>;
}

export function DoctorAgenda({ config, online }: { config: Config; online: boolean }) {
  const [managing, setManaging] = useState(false);
  const [weekly, setWeekly] = useState(false);
  const [day, setDay] = useState(() => dateInput.format(new Date()));
  const [result, setResult] = useState<{ day: string; slots?: AgendaSlot[]; error?: string }>();
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    if (!day || !online) return;
    let active = true;
    setResult((previous) => previous?.day === day ? previous : undefined);
    request<AgendaSlot[]>(config, 'doctor/agenda', undefined, { date: day }).then(
      (slots) => { if (active) setResult({ day, slots }); },
      (failure: unknown) => {
        if (active) setResult({ day, error: failure instanceof Error ? failure.message : 'برنامه در دسترس نیست.' });
      },
    );
    return () => { active = false; };
  }, [config, day, online, retry]);

  const [adding, setAdding] = useState(false);
  const [repeat, setRepeat] = useState(1);
  const [excluded, setExcluded] = useState<string[]>([]);
  const [saved, setSaved] = useState(0);
  const [clinics, setClinics] = useState<{ id: string; name: string }[]>();
  const [saveError, setSaveError] = useState('');
  const [saving, setSaving] = useState(false);

  async function toggleForm() {
    setAdding(!adding);
    setSaveError('');
    if (adding || clinics) return;
    try {
      setClinics(await request(config, 'doctor/clinics'));
    } catch (failure) {
      setSaveError(failure instanceof Error ? failure.message : 'فهرست مطب‌ها در دسترس نیست.');
    }
  }

  async function addSlot(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    setSaving(true);
    setSaveError('');
    try {
      const result = await request<{ count: number }>(config, 'doctor/slots', {
        clinic_id: Number(fields.get('clinic_id')),
        start: day + 'T' + fields.get('start'),
        end: day + 'T' + fields.get('end'),
        capacity: Number(fields.get('capacity')),
        weeks: repeat,
        excluded_dates: excluded,
      });
      setSaved(result.count);
      setRepeat(1);
      setExcluded([]);
      setAdding(false);
      setRetry((value) => value + 1);
    } catch (failure) {
      setSaveError(failure instanceof Error ? failure.message : 'ظرفیت ذخیره نشد.');
    } finally {
      setSaving(false);
    }
  }

  function weekDate(week: number) {
    const date = new Date(day + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + 7 * week);
    return date;
  }

  const [closures, setClosures] = useState<string[]>();
  const [closureEnd, setClosureEnd] = useState('');
  const [closureError, setClosureError] = useState('');
  const [closing, setClosing] = useState(false);
  const [closureVersion, setClosureVersion] = useState(0);
  useEffect(() => {
    if (!config.doctorManage || !online) return;
    let active = true;
    request<string[]>(config, 'doctor/closures').then(
      (days) => { if (active) setClosures(days); },
      () => { if (active) { setClosures(undefined); setClosureError('تقویم تعطیلی دریافت نشد.'); } },
    );
    return () => { active = false; };
  }, [config, online, closureVersion]);

  async function toggleClosure() {
    const closed = !closures?.includes(day);
    if (closed && !window.confirm('رزرو جدید در همه مطب‌ها برای این تاریخ بسته شود؟ نوبت‌های قبلی حفظ می‌شوند.')) return;
    setClosing(true);
    setClosureError('');
    try {
      await request(config, 'doctor/closures', { date: day, closed });
      setClosures((previous) => closed ? [...(previous ?? []), day] : previous?.filter((item) => item !== day));
      setRetry((value) => value + 1);
    } catch (failure) {
      setClosureError(failure instanceof Error ? failure.message : 'تغییر تقویم ذخیره نشد.');
    } finally {
      setClosing(false);
    }
  }

  async function saveClosureRange(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const closed = new FormData(event.currentTarget).get('closed') === 'yes';
    if (!window.confirm(closed ? 'رزرو جدید در تمام مطب‌های این پزشک برای بازه انتخابی بسته شود؟'
      : 'تعطیلی‌های این بازه برداشته شود؟')) return;
    setClosing(true);
    setClosureError('');
    try {
      await request(config, 'doctor/closures', { date: day, until: closureEnd, closed });
      setClosureVersion((value) => value + 1);
      setRetry((value) => value + 1);
      setClosureEnd('');
    } catch (failure) {
      setClosureError(failure instanceof Error ? failure.message : 'تغییر تقویم ذخیره نشد.');
    } finally {
      setClosing(false);
    }
  }

  const current = result?.day === day && online ? result : undefined;
  function navigate(count: number) {
    const date = new Date(day + 'T12:00:00Z');
    date.setUTCDate(date.getUTCDate() + count);
    setDay(dateInput.format(date));
    setExcluded([]);
  }

  return <section className="med-agenda">
    {config.doctorManage && <div className="med-agenda-tools"><button aria-pressed={managing}
      onClick={() => setManaging(!managing)}>{managing ? 'بازگشت به برنامه' : 'مدیریت منشی‌ها'}</button></div>}
    {config.doctorManage && !managing && <div className="med-agenda-tools"><button aria-pressed={weekly}
      onClick={() => setWeekly(!weekly)}>{weekly ? 'بازگشت به برنامه روزانه' : 'برنامه هفتگی خودکار'}</button></div>}
    {managing ? <SecretaryAccess config={config} online={online} /> : weekly ? <WeeklyRules config={config} /> : <>
    <label>روز برنامه
      <input type="date" value={day} min="1001-01-01" max="9998-12-31" onChange={(event) => { if (!event.target.value || event.target.validity.valid) { setDay(event.target.value); setExcluded([]); } }} />
    </label>
    {day && <div className="med-agenda-tools flex flex-wrap gap-2">
      <button disabled={day <= '1001-01-01'} onClick={() => navigate(-1)}>روز قبل</button>
      <button onClick={() => { setDay(dateInput.format(new Date())); setExcluded([]); }}>امروز</button>
      <button disabled={day >= '9998-12-31'} onClick={() => navigate(1)}>روز بعد</button>
      <p>{persianDay.format(new Date(day + 'T12:00:00Z'))}</p>
    </div>}
    {config.doctorManage && day && day >= dateInput.format(new Date()) && <div className="med-agenda-tools">
      {closures && <button disabled={!online || closing} onClick={() => void toggleClosure()}>
        {closures.includes(day) ? 'برداشتن تعطیلی این روز' : 'ثبت تعطیلی این روز'}
      </button>}
      <details>
        <summary>تعطیلی چندروزه</summary>
        <form className="med-agenda-tools" onSubmit={(event) => void saveClosureRange(event)}>
          <fieldset disabled={closing || !online}>
            <legend>از تاریخ انتخاب‌شده در برنامه</legend>
            <label>تا تاریخ<input type="date" value={closureEnd} min={day} max="9998-12-31" required
              onChange={(event) => setClosureEnd(event.target.value)} /></label>
            <label>عملیات<select name="closed"><option value="yes">ثبت تعطیلی</option><option value="no">برداشتن تعطیلی</option></select></label>
            <button>ذخیره تعطیلی چندروزه</button>
          </fieldset>
        </form>
      </details>
      {closureError && <p role="alert">{closureError} <button disabled={!online || closing} onClick={() => {
        setClosureError(''); setClosureVersion((value) => value + 1);
      }}>تلاش مجدد</button></p>}
    </div>}
    {config.doctorManage && day && <button type="button" disabled={!online || saving}
      aria-expanded={adding} onClick={() => void toggleForm()}>{adding ? 'بستن فرم ظرفیت' : 'افزودن ظرفیت'}</button>}
    {saved > 0 && <p role="status">{number.format(saved)} بازه ذخیره شد.</p>}
    {adding && saveError && <p role="alert">{saveError}</p>}
    {adding && clinics?.length === 0 && <p>ابتدا مطب را در پیشخوان وردپرس تعریف کنید.</p>}
    {adding && day && clinics && clinics.length > 0 && <form className="med-agenda-tools" onSubmit={(event) => void addSlot(event)}>
      <fieldset disabled={saving || !online}>
        <legend>ظرفیت جدید برای روز انتخاب‌شده</legend>
        <label>مطب<select name="clinic_id" required>
          {clinics.map((clinic) => <option value={clinic.id} key={clinic.id}>{clinic.name}</option>)}
        </select></label>
        <label>شروع به وقت تهران<input type="time" name="start" required /></label>
        <label>پایان به وقت تهران<input type="time" name="end" required /></label>
        <label>ظرفیت<input type="number" name="capacity" min="1" max="100" defaultValue="1" required /></label>
        <label>تعداد هفته‌ها<select value={repeat} onChange={(event) => {
          setRepeat(Number(event.target.value));
          setExcluded([]);
        }}>
          {Array.from({ length: 12 }, (_, index) => index + 1).map((count) =>
            <option key={count} value={count}>{number.format(count)} هفته</option>)}
        </select></label>
        {repeat > 1 && <div><p>تاریخ‌های تعطیل را انتخاب کنید.</p>
          {Array.from({ length: repeat }, (_, index) => {
            const date = weekDate(index);
            const key = dateInput.format(date);
            return <label className="med-week-option" key={key}><input type="checkbox"
              checked={excluded.includes(key)} onChange={(event) => {
                setExcluded(event.target.checked ? [...excluded, key] : excluded.filter((value) => value !== key));
              }} />{persianDay.format(date)}</label>;
          })}
        </div>}
        <button>ثبت ظرفیت</button>
      </fieldset>
    </form>}
    {day && online && !current && <p role="status">برنامه در حال بارگذاری…</p>}
    {current?.error && <p role="alert">{current.error} <button onClick={() => setRetry(retry + 1)}>تلاش مجدد</button></p>}
    {current?.slots?.length === 0 && <p>برای این روز ظرفیتی تعریف نشده است.</p>}
    <div className="med-grid">
      {current?.slots?.map((slot) => <article key={slot.id} className="med-card">
        <h2>{slot.clinic_name || 'مطب مشخص نشده'}</h2>
        <p>{formatDate(slot.starts_at)} تا {clock.format(new Date(slot.ends_at.replace(' ', 'T') + 'Z'))}</p>
        <p>{number.format(Number(slot.booked))} رزرو تأییدشده{Number(slot.closed) === 1 ? ' · تعطیل، رزرو جدید بسته است' : Number(slot.capacity) === 0 ? ' · رزرو جدید بسته است' : ' از ' + number.format(Number(slot.capacity)) + ' ظرفیت'}</p>
        {(Number(slot.can_attend) === 1 || Number(slot.can_book) === 1) && <Attendance
          config={config} slotId={slot.id} doctorId={slot.doctor_id} canBook={Number(slot.can_book) === 1} canAttend={Number(slot.can_attend) === 1} canPropose={Number(slot.can_edit) === 1 || Number(slot.can_book) === 1}
          proposalClinic={Number(slot.can_edit) === 1 ? null : slot.clinic_id} currentDay={day === dateInput.format(new Date())}
          future={localSlotIsFuture(slot.starts_at)} online={online} onChange={() => setRetry((value) => value + 1)} />}
        <SlotActions slot={slot} config={config} online={online} refresh={() => setRetry((value) => value + 1)} />
      </article>)}
    </div>
    </>}
  </section>;
}
