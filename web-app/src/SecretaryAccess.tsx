import { secretaryPermissionLabel, type SecretaryPermissions } from './secretaryPermissions';
import { useEffect, useState, type FormEvent } from 'react';
import { request, type Config } from './api';

type Access = SecretaryPermissions & { user_id: string; display_name: string | null; state: 'active' | 'pending' };
type Clinic = { id: string; name: string };

export function SecretaryAccess({ config, online }: { config: Config; online: boolean }) {
  const [clinics, setClinics] = useState<Clinic[]>();
  const [clinic, setClinic] = useState('');
  const [result, setResult] = useState<{ clinic: string; rows: Access[] }>();
  const [retry, setRetry] = useState(0);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const route = 'doctor/clinics/' + clinic + '/secretaries';

  useEffect(() => {
    if (!online) return;
    let active = true;
    request<Clinic[]>(config, 'doctor/clinics').then(
      (items) => { if (active) setClinics(items); },
      (failure: Error) => { if (active) setError(failure.message); },
    );
    return () => { active = false; };
  }, [config, online]);

  useEffect(() => {
    if (!clinic || !online) return;
    let active = true;
    setError('');
    request<Access[]>(config, route).then(
      (rows) => { if (active) setResult({ clinic, rows }); },
      (failure: Error) => { if (active) setError(failure.message); },
    );
    return () => { active = false; };
  }, [config, clinic, route, online, retry]);

  async function save(userId: number, access: string) {
    setPending(true);
    setError('');
    setMessage('');
    try {
      await request(config, route, { user_id: userId, access });
      setMessage(access === 'revoke' ? 'دسترسی لغو شد.' : access === 'cancel_invite' ? 'دعوت لغو شد.' : 'دعوت ارسال شد.');
      setRetry((value) => value + 1);
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'ذخیره انجام نشد.');
    } finally {
      setPending(false);
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const fields = new FormData(event.currentTarget);
    void save(Number(fields.get('user_id')), String(fields.get('access')));
  }

  const rows = online && result?.clinic === clinic ? result.rows : [];
  return <section className="med-agenda" aria-label="دسترسی منشی‌ها">
    <h2>دسترسی منشی‌ها</h2>
    {clinics?.length === 0 && <p>برای تعریف دسترسی، ابتدا مطب را در وردپرس ثبت کنید.</p>}
    {clinics && clinics.length > 0 && <label>مطب
      <select value={clinic} disabled={pending || !online} onChange={(event) => {
        setClinic(event.target.value);
        setMessage('');
      }}>
        <option value="">انتخاب مطب</option>
        {clinics.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
      </select>
    </label>}
    {error && <p role="alert">{error}</p>}
    {message && <p role="status">{message}</p>}
    {clinic && online && <>
      <form className="med-agenda-tools" onSubmit={submit}>
        <fieldset disabled={pending}>
          <legend>دعوت منشی یا پیشنهاد تغییر دسترسی</legend>
          <label>شناسه حساب وردپرس منشی<input name="user_id" type="number" min="1" max={Number.MAX_SAFE_INTEGER} required /></label>
          <label>مجوز<select name="access"><option value="view">مشاهده برنامه</option>
            <option value="book_only">مشاهده و ثبت نوبت</option>
            <option value="attendance">مشاهده و ثبت حضور</option>
            <option value="booking">مشاهده، ثبت نوبت و حضور</option></select></label>
          <button>ارسال دعوت</button>
        </fieldset>
      </form>
      {result?.clinic === clinic && rows.length === 0 && <p>برای این مطب دسترسی منشی ثبت نشده است.</p>}
      <ul>{rows.map((row) => <li key={row.user_id + row.state}>
        <p>{row.display_name || row.user_id}{row.state === 'pending' && ' · در انتظار پذیرش'} · {secretaryPermissionLabel(row)}</p>
        <button disabled={pending} onClick={() => {
          if (row.state === 'pending') void save(Number(row.user_id), 'cancel_invite');
          else if (window.confirm('دسترسی این حساب به مطب لغو شود؟')) void save(Number(row.user_id), 'revoke');
        }}>{row.state === 'pending' ? 'لغو دعوت' : 'لغو دسترسی'}</button>
      </li>)}</ul>
    </>}
  </section>;
}
