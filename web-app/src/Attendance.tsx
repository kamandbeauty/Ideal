import { useState } from 'react';
import { formatDate, request, type Config } from './api';

type Status = 'pending' | 'checked_in' | 'in_progress' | 'completed' | 'no_show';
type Target = { slot_id: string; starts_at: string; clinic_name: string | null };
type Visitor = { id: string; name: string | null; attendance: Status; guest: boolean };
export const attendanceLabels: Record<Status, string> = {
  pending: 'در انتظار مراجعه',
  checked_in: 'حضور ثبت شده',
  in_progress: 'ویزیت در جریان',
  completed: 'ویزیت پایان یافته',
  no_show: 'عدم مراجعه',
};
const controls: Record<Status, { status: Status; label: string }[]> = {
  pending: [{ status: 'checked_in', label: 'ثبت حضور' }, { status: 'no_show', label: 'ثبت عدم مراجعه' }],
  checked_in: [{ status: 'in_progress', label: 'شروع ویزیت' }],
  in_progress: [{ status: 'completed', label: 'پایان ویزیت' }],
  completed: [],
  no_show: [],
};
const number = new Intl.NumberFormat('fa-IR', { useGrouping: false });

export function Attendance({ config, slotId, doctorId, canBook, canAttend, canPropose, proposalClinic, currentDay, future, online, onChange }: {
  config: Config; slotId: string; doctorId: string; canBook: boolean; canAttend: boolean; canPropose: boolean; proposalClinic: string | null; currentDay: boolean; future: boolean; online: boolean; onChange: () => void;
}) {
  const [open, setOpen] = useState(false);
  const [rows, setRows] = useState<Visitor[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [proposing, setProposing] = useState<string>();
  const [targets, setTargets] = useState<Target[]>([]);
  const [notice, setNotice] = useState('');

  async function showProposal(id: string) {
    setProposing(id === proposing ? undefined : id);
    setNotice('');
    setError('');
    if (id === proposing) return;
    setBusy(true);
    try {
      const query: Record<string, string> = { doctor_id: doctorId };
      if (proposalClinic) query.clinic_id = proposalClinic;
      const available = await request<Target[]>(config, 'doctors', undefined, query);
      setTargets(available.filter((item) => item.slot_id !== slotId));
    } catch {
      setError('زمان‌های آزاد دریافت نشدند.');
    } finally {
      setBusy(false);
    }
  }

  async function propose(id: string, target: string) {
    setBusy(true);
    setError('');
    try {
      await request(config, 'doctor/slots/' + slotId + '/proposal', { appointment_id: Number(id), slot_id: Number(target) });
      setProposing(undefined);
      setNotice('پیشنهاد در پنل بیمار ثبت شد.');
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'ثبت پیشنهاد انجام نشد.');
    } finally {
      setBusy(false);
    }
  }

  const route = 'doctor/slots/' + slotId + '/attendance';

  async function load(change?: { appointment_id: number; status: Status }, cancelId?: string) {
    setBusy(true);
    setError('');
    try {
      if (cancelId) {
        await request(config, 'doctor/slots/' + slotId + '/guests/' + cancelId + '/cancel', {});
        setRows((previous) => previous.filter((row) => row.id !== cancelId));
        onChange();
      }
      if (change) {
        await request(config, route, change);
        setRows((previous) => previous.map((row) =>
          Number(row.id) === change.appointment_id ? { ...row, attendance: change.status } : row));
      }
      setRows(await request<Visitor[]>(config, route));
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'وضعیت مراجعه در دسترس نیست.');
    } finally {
      setBusy(false);
    }
  }

  return <section className="med-attendance">
    <button type="button" disabled={!online || busy} aria-expanded={open} onClick={() => {
      if (open) setRows([]);
      else void load();
      setOpen(!open);
    }}>{open ? 'بستن فهرست مراجعه' : 'فهرست مراجعه'}</button>
    {open && online && <>
      {notice && <p role="status">{notice}</p>}
      {busy && <p role="status">در حال دریافت وضعیت مراجعه…</p>}
      {error && <p role="alert">{error} <button disabled={busy} onClick={() => void load()}>تلاش مجدد</button></p>}
      {!busy && !error && rows.length === 0 && <p>نوبت تأییدشده‌ای ثبت نشده است.</p>}
      <ul>
        {rows.map((visitor) => <li key={visitor.id}>
          <strong>{visitor.name || 'مراجعه‌کننده'} · {number.format(Number(visitor.id))}</strong>
          <p>{attendanceLabels[visitor.attendance]}</p>
          {canPropose && !visitor.guest && future && visitor.attendance === 'pending' &&
            <button type="button" disabled={busy} onClick={() => void showProposal(visitor.id)}>پیشنهاد زمان جدید</button>}
          {proposing === visitor.id && !busy && (targets.length === 0 ? <p>زمان آزاد دیگری وجود ندارد.</p> :
            <form onSubmit={(event) => {
              event.preventDefault();
              const target = new FormData(event.currentTarget).get('target');
              if (target) void propose(visitor.id, String(target));
            }}>
              <label>زمان پیشنهادی<select name="target" required defaultValue="">
                <option value="">انتخاب زمان آزاد</option>
                {targets.map((target) => <option key={target.slot_id} value={target.slot_id}>
                  {formatDate(target.starts_at)}{target.clinic_name && ' · ' + target.clinic_name}
                </option>)}
              </select></label>
              <button>ثبت پیشنهاد</button>
            </form>)}
          {canBook && visitor.guest && future && visitor.attendance === 'pending' && <button disabled={busy} onClick={() => {
            if (window.confirm('نوبت مراجعه‌کننده بدون حساب لغو شود؟')) void load(undefined, visitor.id);
          }}>لغو نوبت مهمان</button>}
          {canAttend && currentDay && <div className="flex flex-wrap gap-2">
            {controls[visitor.attendance].map(({ status, label }) =>
              <button key={status} disabled={busy} onClick={() => {
                if (status === 'no_show' && !window.confirm('عدم مراجعه ثبت شود؟')) return;
                void load({ appointment_id: Number(visitor.id), status });
              }}>{label}</button>)}
          </div>}
        </li>)}
      </ul>
    </>}
  </section>;
}
