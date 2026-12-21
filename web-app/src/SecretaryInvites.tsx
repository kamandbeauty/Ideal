import { secretaryPermissionLabel, type SecretaryPermissions } from './secretaryPermissions';
import { useEffect, useState } from 'react';
import { formatDate, request, type Config } from './api';

type Invite = SecretaryPermissions & { invite_id: string; doctor: string; clinic: string; expires_at: string };

export function SecretaryInvites({ config, onAccept }: { config: Config; onAccept: () => void }) {
  const [invites, setInvites] = useState<Invite[]>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    let active = true;
    request<Invite[]>(config, 'secretary/invites').then(
      (rows) => { if (active) setInvites(rows); },
      (failure: Error) => { if (active) setError(failure.message); },
    );
    return () => { active = false; };
  }, [config, retry]);

  async function respond(invite: Invite, decision: 'accept' | 'decline') {
    setBusy(true);
    setError('');
    try {
      await request(config, 'secretary/invites/' + invite.invite_id, { decision });
      setInvites((rows) => rows?.filter((row) => row.invite_id !== invite.invite_id));
      if (decision === 'accept') {
        setNotice('دعوت پذیرفته شد. برنامه مطب در منو در دسترس است.');
        onAccept();
      } else {
        setNotice('دعوت رد شد.');
      }
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'پاسخ دعوت ذخیره نشد.');
    } finally {
      setBusy(false);
    }
  }

  return <section className="med-agenda">
    <h2>دعوت‌های همکاری</h2>
    {notice && <p role="status">{notice}</p>}
    {error && <p role="alert">{error} <button disabled={busy} onClick={() => {
      setError(''); setRetry((value) => value + 1);
    }}>بارگذاری دوباره</button></p>}
    {!invites && !error && <p role="status">در حال دریافت دعوت‌ها…</p>}
    {invites?.length === 0 && <p>دعوت فعالی ندارید.</p>}
    <div className="med-grid">{invites?.map((invite) => <article className="med-card" key={invite.invite_id}>
      <h3>{invite.clinic}</h3>
      <p>{invite.doctor} · {secretaryPermissionLabel(invite)}</p>
      <p>مهلت پاسخ تا {formatDate(invite.expires_at)}</p>
      <div className="flex flex-wrap gap-2">
        <button disabled={busy} onClick={() => void respond(invite, 'accept')}>پذیرش دعوت</button>
        <button disabled={busy} onClick={() => void respond(invite, 'decline')}>رد دعوت</button>
      </div>
    </article>)}</div>
  </section>;
}
