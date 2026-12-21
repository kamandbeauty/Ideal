import { useEffect, useState, type FormEvent } from 'react';
import { request, type Config } from './api';

const days = ['دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه', 'یکشنبه'];
type Clinic = { id: string; name: string };
type Rule = { id: string; name: string; weekday: string; start_time: string; end_time: string; capacity: string };

export function WeeklyRules({ config }: { config: Config }) {
  const [clinics, setClinics] = useState<Clinic[]>([]);
  const [rules, setRules] = useState<Rule[]>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    let active = true;
    Promise.all([request<Clinic[]>(config, 'doctor/clinics'), request<Rule[]>(config, 'doctor/weekly-rules')])
      .then(([locations, schedule]) => { if (active) { setClinics(locations); setRules(schedule); } })
      .catch((failure: Error) => { if (active) setError(failure.message); });
    return () => { active = false; };
  }, [config, revision]);

  async function save(route: string, fields: object, stopped = false) {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const result = await request<{ generated?: number | null }>(config, route, fields);
      setMessage(stopped ? 'تولید بازه‌های بعدی متوقف شد.' :
        result.generated === null ? 'قاعده ذخیره شد. تولید بازه‌ها در اجرای بعدی دوباره بررسی می‌شود.' : 'برنامه هفتگی ذخیره شد.');
      setRevision((value) => value + 1);
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'برنامه ذخیره نشد.');
    } finally {
      setBusy(false);
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    void save('doctor/weekly-rules', {
      clinic_id: Number(data.get('clinic_id')), weekday: Number(data.get('weekday')),
      start: data.get('start'), end: data.get('end'), capacity: Number(data.get('capacity')),
    });
  }

  return <section className="med-agenda">
    <h2>برنامه هفتگی خودکار</h2>
    <p>ظرفیت تا چهار هفته جلوتر ساخته می‌شود. در روزهای تعطیل رزرو تازه بسته خواهد بود.</p>
    {message && <p role="status">{message}</p>}
    {error && <p role="alert">{error}</p>}
    {!rules && !error && <p role="status">برنامه در حال دریافت است…</p>}
    {rules && clinics.length === 0 && <p>ابتدا مطب را در وردپرس ثبت کنید.</p>}
    {clinics.length > 0 && <form className="med-agenda-tools" onSubmit={submit}>
      <fieldset disabled={busy}>
        <legend>برنامه تکرارشونده جدید</legend>
        <label>مطب<select name="clinic_id" required>{clinics.map(({ id, name }) => <option value={id} key={id}>{name}</option>)}</select></label>
        <label>روز هفته<select name="weekday" defaultValue="6">{days.map((day, index) => <option value={index + 1} key={day}>{day}</option>)}</select></label>
        <label>شروع به وقت تهران<input type="time" name="start" required /></label>
        <label>پایان به وقت تهران<input type="time" name="end" required /></label>
        <label>ظرفیت<input type="number" name="capacity" min="1" max="100" defaultValue="1" required /></label>
        <button>ذخیره برنامه هفتگی</button>
      </fieldset>
    </form>}
    {rules?.length === 0 && <p>برنامه تکرارشونده ثبت نشده است.</p>}
    <div className="med-grid">{rules?.map((rule) => <article className="med-card" key={rule.id}>
      <h3>{rule.name}</h3>
      <p>{days[Number(rule.weekday) - 1]}، {rule.start_time.slice(0, 5)} تا {rule.end_time.slice(0, 5)} · ظرفیت {rule.capacity}</p>
      <button disabled={busy} onClick={() => {
        if (window.confirm('تولید بازه‌های بعدی متوقف شود؟ بازه‌های ساخته‌شده باقی می‌مانند.')) {
          void save('doctor/weekly-rules/' + rule.id + '/stop', {}, true);
        }
      }}>توقف تکرار</button>
    </article>)}</div>
  </section>;
}
