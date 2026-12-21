import { useEffect, useState } from 'react';
import { formatDate, request, type Config } from './api';

type Slot = { slot_id: string; starts_at: string; display_name: string; clinic_name: string | null };
type Waiting = { mine: (Slot & { state: 'full' | 'closed' | 'available' })[]; full: Slot[] };
const stateLabel = {
  full: 'در انتظار ظرفیت',
  closed: 'رزرو برای این بازه بسته است',
  available: 'ظرفیت آزاد شده است',
};

export function WaitingList({ config, onBook }: { config: Config; onBook: () => void }) {
  const [data, setData] = useState<Waiting>();
  const [error, setError] = useState('');
  const [loadError, setLoadError] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [name, setName] = useState('');
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let active = true;
    let timer: ReturnType<typeof setTimeout>;
    async function refresh() {
      try {
        const result = await request<Waiting>(config, 'waiting');
        if (active) { setData(result); setLoadError(''); }
      } catch (failure) {
        if (active) setLoadError(failure instanceof Error ? failure.message : 'لیست انتظار در دسترس نیست.');
      } finally {
        if (active) timer = setTimeout(() => void refresh(), 20000);
      }
    }
    void refresh();
    return () => { active = false; clearTimeout(timer); };
  }, [config, revision]);

  async function act(action: 'join' | 'leave' | 'book', slot: Slot) {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      if (action === 'book') {
        await request(config, 'appointments', { slot_id: Number(slot.slot_id), start: slot.starts_at });
        onBook();
      } else {
        await request(config, 'waiting/' + action, { slot_id: Number(slot.slot_id) });
        setMessage(action === 'join' ? 'درخواست انتظار ثبت شد.' : 'درخواست انتظار حذف شد.');
      }
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'عملیات انجام نشد.');
    } finally {
      setBusy(false);
      setRevision((value) => value + 1);
    }
  }

  const full = data?.full.filter((item) => item.display_name.includes(name.trim()));
  const details = (slot: Slot) => <>
    <h3>{slot.display_name}</h3>
    <p>{formatDate(slot.starts_at)}{slot.clinic_name && ' · ' + slot.clinic_name}</p>
  </>;

  return <section className="med-agenda">
    <h2>لیست انتظار</h2>
    <p>اگر ظرفیت آزاد شد، می‌توانید آن را از همین صفحه رزرو کنید.</p>
    {(error || loadError) && <p role="alert">{error || loadError}</p>}
    {message && <p role="status">{message}</p>}
    {!data && !loadError && <p role="status">لیست انتظار در حال دریافت است…</p>}
    {data && <>
      <h3>درخواست‌های من</h3>
      {data.mine.length === 0 && <p>درخواستی ثبت نکرده‌اید.</p>}
      <div className="med-grid">{data.mine.map((slot) => <article className="med-card" key={slot.slot_id}>
        {details(slot)}
        <p>{stateLabel[slot.state]}</p>
        <div className="flex flex-wrap gap-2">
          {slot.state === 'available' && <button disabled={busy} onClick={() => void act('book', slot)}>رزرو ظرفیت آزاد</button>}
          <button disabled={busy} onClick={() => void act('leave', slot)}>خروج از لیست انتظار</button>
        </div>
      </article>)}</div>
      <h3>بازه‌های پُر</h3>
      <label>جست‌وجوی پزشک در لیست انتظار<input value={name} onChange={(event) => setName(event.target.value)} /></label>
      {full?.length === 0 && <p>بازه پُری برای ثبت درخواست پیدا نشد.</p>}
      <div className="med-grid">{full?.map((slot) => <article className="med-card" key={slot.slot_id}>
        {details(slot)}
        <button disabled={busy} onClick={() => void act('join', slot)}>ثبت درخواست انتظار</button>
      </article>)}</div>
    </>}
  </section>;
}
