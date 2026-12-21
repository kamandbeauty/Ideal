import { useCallback, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import '@fontsource/vazirmatn/400.css';
import '@fontsource/vazirmatn/700.css';
import { formatDate, request, type Config } from './api';
import { attendanceLabels } from './Attendance';
import { WaitingList } from './WaitingList';
import { QueueStatus } from './QueueStatus';
import { SecretaryInvites } from './SecretaryInvites';
import { DoctorAgenda } from './DoctorAgenda';
import './style.css';

type Location = { doctor_id: string; clinic_name: string | null; clinic_address: string | null };
type Slot = Location & { slot_id: string; display_name: string; starts_at: string };
type Appointment = Location & { id: string; latest_event: string | null; proposed_slot_id: string | null; proposed_start: string | null; proposed_clinic: string | null; status: string; display_name: string; starts_at: string };
const number = new Intl.NumberFormat('fa-IR', { useGrouping: false });

function Clinic({ clinic_name, clinic_address }: Location) {
  return clinic_name ? <p>{clinic_name}{clinic_address && ' · ' + clinic_address}</p> : null;
}

function App({ config }: { config: Config }) {
  const [slots, setSlots] = useState<Slot[]>([]);
  const [appointments, setAppointments] = useState<Appointment[]>([]);
  const [acceptedInvite, setAcceptedInvite] = useState(false);
  const [view, setView] = useState<'slots' | 'appointments' | 'doctor' | 'invites' | 'waiting'>('slots');
  const [moving, setMoving] = useState<{ id: string; slot: string }>();
  const [name, setName] = useState('');
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [online, setOnline] = useState(navigator.onLine);

  const refresh = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const tasks = [request<Slot[]>(config, 'doctors').then(setSlots)];
      if (config.nonce) tasks.push(request<Appointment[]>(config, 'appointments').then(setAppointments));
      await Promise.all(tasks);
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'بارگذاری انجام نشد.');
    } finally {
      setLoading(false);
    }
  }, [config]);

  useEffect(() => {
    void refresh();
    const update = () => {
      setOnline(navigator.onLine);
      if (navigator.onLine) void refresh();
      else setAppointments([]);
    };
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    return () => {
      window.removeEventListener('online', update);
      window.removeEventListener('offline', update);
    };
  }, [refresh]);

  async function change(route: string, data: object, success: string) {
    setError('');
    setMessage('');
    setBusy(true);
    try {
      await request(config, route, data);
      setMessage(success);
      setMoving(undefined);
      setView('appointments');
      await refresh();
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'درخواست انجام نشد.');
    } finally {
      setBusy(false);
    }
  }

  const agendaTitle = config.doctorManage ? 'برنامه پزشک' : 'برنامه مطب';

  return <section className="med-shell">
    <header className="med-hero">
      <strong>مدبوکینگ</strong>
      <h1>{view === 'doctor' ? agendaTitle : 'نوبت پزشک را آنلاین رزرو کنید'}</h1>
      {view === 'slots' && <label>نام پزشک
        <input value={name} onChange={(event) => setName(event.target.value)} placeholder="جستجو در نوبت‌های موجود" />
      </label>}
    </header>
    <nav aria-label="منوی نوبت‌دهی" className="flex flex-wrap gap-2">
      <button aria-pressed={view === 'slots'} onClick={() => setView('slots')}>نوبت‌های آزاد</button>
      {config.nonce
        ? <button aria-pressed={view === 'appointments'} onClick={() => setView('appointments')}>نوبت‌های من</button>
        : <a className="med-action" href={config.login}>ورود</a>}
      {config.nonce && <button aria-pressed={view === 'waiting'} onClick={() => setView('waiting')}>لیست انتظار</button>}
      {config.nonce && <button aria-pressed={view === 'invites'} onClick={() => setView('invites')}>دعوت‌های همکاری</button>}
      {(config.doctorAgenda || acceptedInvite) && <button aria-pressed={view === 'doctor'} onClick={() => setView('doctor')}>{agendaTitle}</button>}
    </nav>
    {online && view === 'waiting' && <WaitingList config={config} onBook={() => {
      setMessage('نوبت تأیید شد.');
      setView('appointments');
      void refresh();
    }} />}
    {online && view === 'invites' && <SecretaryInvites config={config} onAccept={() => setAcceptedInvite(true)} />}
    {online && view === 'doctor' && <DoctorAgenda config={config} online={online} />}
    {!online && <p role="status">اتصال اینترنت قطع است.</p>}
    {view !== 'doctor' && error && <div role="alert">{error} <button disabled={!online || loading} onClick={() => void refresh()}>تلاش مجدد</button></div>}
    {view !== 'doctor' && message && <p role="status">{message}</p>}
    {view !== 'doctor' && loading && <p role="status">در حال بارگذاری…</p>}
    {view === 'slots' && <div className="med-grid">
      {slots.filter((slot) => slot.display_name.includes(name.trim())).map((slot) =>
        <article className="med-card" key={slot.slot_id}>
          <div><h2>{slot.display_name}</h2><p>{formatDate(slot.starts_at)}</p><Clinic {...slot} /></div>
          {config.nonce
            ? <button disabled={busy || !online} onClick={() => void change('appointments', { slot_id: Number(slot.slot_id), start: slot.starts_at }, 'نوبت تأیید شد.')}>رزرو بدون پرداخت</button>
            : <a className="med-action" href={config.login}>ورود برای رزرو</a>}
        </article>)}
      {!loading && !error && !slots.some((slot) => slot.display_name.includes(name.trim())) && <p>نوبت آزادی پیدا نشد.</p>}
    </div>}
    {online && view === 'appointments' && <div className="med-grid">
      {appointments.map((appointment) => {
        const event = appointment.latest_event;
        const hasAttendance = event !== null && Object.hasOwn(attendanceLabels, event) && event !== 'pending';
        return <article className="med-card" key={appointment.id}>
          <div>
            <h2>{appointment.display_name}</h2><p>{formatDate(appointment.starts_at)}</p><Clinic {...appointment} />
            <p>کد نوبت {number.format(Number(appointment.id))} · {appointment.status === 'confirmed' ? 'تأییدشده' : appointment.status === 'rescheduled' ? 'جابه‌جاشده' : 'لغوشده'}</p>
          </div>
          {appointment.status === 'confirmed' && new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tehran' }).format(
            new Date(appointment.starts_at.replace(' ', 'T') + 'Z')
          ) === new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tehran' }).format(new Date()) &&
            <QueueStatus config={config} id={appointment.id} />}
          {appointment.status === 'confirmed' && hasAttendance && <p>{attendanceLabels[event as keyof typeof attendanceLabels]}</p>}
          {appointment.status === 'confirmed' && !hasAttendance && appointment.proposed_slot_id && appointment.proposed_start &&
            new Date(appointment.starts_at.replace(' ', 'T') + 'Z').getTime() > Date.now() &&
            <section>
              <h3>پیشنهاد تغییر زمان از مطب</h3>
              <p>{formatDate(appointment.proposed_start)}{appointment.proposed_clinic && ' · ' + appointment.proposed_clinic}</p>
              <div className="flex flex-wrap gap-2">
                {(['accept', 'decline'] as const).map((decision) =>
                  <button key={decision} disabled={!online || busy} onClick={() => void change(
                    'appointments/' + appointment.id + '/proposal',
                    { slot_id: Number(appointment.proposed_slot_id), start: appointment.proposed_start, decision },
                    decision === 'accept' ? 'زمان پیشنهادی تأیید شد.' : 'پیشنهاد رد شد. زمان قبلی معتبر است.',
                  )}>{decision === 'accept' ? 'پذیرش زمان پیشنهادی' : 'رد پیشنهاد'}</button>
                )}
              </div>
            </section>}
          {appointment.status === 'confirmed' && !hasAttendance && new Date(appointment.starts_at.replace(' ', 'T') + 'Z').getTime() > Date.now() &&
            <>
              <div className="flex flex-wrap gap-2">
                <button disabled={busy || !online} onClick={() => {
                  if (window.confirm('این نوبت لغو شود؟')) void change('appointments/' + appointment.id + '/cancel', {}, 'نوبت لغو شد.');
                }}>لغو نوبت</button>
                <button disabled={busy || !online} aria-expanded={moving?.id === appointment.id}
                  onClick={() => setMoving(moving?.id === appointment.id ? undefined : { id: appointment.id, slot: '' })}>تغییر زمان</button>
              </div>
              {moving?.id === appointment.id && <form onSubmit={(event) => {
                event.preventDefault();
                const target = slots.find((slot) => slot.slot_id === moving.slot);
                if (target) void change('appointments/' + appointment.id + '/reschedule',
                  { slot_id: Number(target.slot_id), start: target.starts_at }, 'نوبت جابه‌جا شد.');
              }}>
                <label>زمان جدید
                  <select value={moving.slot} onChange={(event) => setMoving({ id: appointment.id, slot: event.target.value })}>
                    <option value="">انتخاب زمان آزاد</option>
                    {slots.filter((slot) => slot.doctor_id === appointment.doctor_id && slot.starts_at !== appointment.starts_at)
                      .map((slot) => <option key={slot.slot_id} value={slot.slot_id}>
                        {formatDate(slot.starts_at)}{slot.clinic_name && ' · ' + slot.clinic_name}
                      </option>)}
                  </select>
                </label>
                <button disabled={!moving.slot || busy || !online}>ثبت تغییر زمان</button>
              </form>}
            </>}
        </article>;
      })}
      {!loading && !error && appointments.length === 0 && <p>هنوز نوبتی ثبت نکرده‌اید.</p>}
    </div>}
  </section>;
}

const element = document.getElementById('medbooking-app');
if (element?.dataset.config) {
  const config: Config = JSON.parse(element.dataset.config);
  createRoot(element).render(<App config={config} />);
  if (config.worker && "serviceWorker" in navigator) {
    void navigator.serviceWorker.register(config.worker).catch((error: unknown) => {
      console.warn("MedBooking service worker registration failed", error);
    });
  }
}
