import { useEffect, useState } from 'react';
import { request, type Config } from './api';

type Queue = { state: string; ahead?: number };
const labels: Record<string, string> = {
  pending: 'ابتدا حضور خود را به پذیرش اعلام کنید.',
  in_progress: 'ویزیت شما شروع شده است.',
  completed: 'ویزیت شما پایان یافته است.',
  no_show: 'عدم مراجعه ثبت شده است.',
  unavailable: 'صف این نوبت در دسترس نیست.',
};
const number = new Intl.NumberFormat('fa-IR');

export function QueueStatus({ config, id }: { config: Config; id: string }) {
  const [open, setOpen] = useState(false);
  const [status, setStatus] = useState<Queue>();
  const [error, setError] = useState(false);
  useEffect(() => {
    if (!open) return;
    let active = true;
    let timer: ReturnType<typeof setTimeout>;
    async function refresh() {
      try {
        const value = await request<Queue>(config, 'appointments/' + id + '/queue');
        if (active) {
          setStatus(value);
          setError(false);
        }
      } catch {
        if (active) {
          setStatus(undefined);
          setError(true);
        }
      } finally {
        if (active) timer = setTimeout(() => void refresh(), 15000);
      }
    }
    void refresh();
    return () => { active = false; clearTimeout(timer); };
  }, [config, id, open]);

  return <section>
    <button aria-expanded={open} onClick={() => { setOpen(!open); setStatus(undefined); setError(false); }}>
      {open ? 'بستن وضعیت صف' : 'وضعیت صف مراجعه'}
    </button>
    {open && <p role="status">{error ? 'صف در دسترس نیست. دوباره بررسی می‌شود.' : !status ? 'در حال دریافت صف…' :
      status.state === 'checked_in' ? number.format(status.ahead ?? 0) + ' نوبت پیش از شماست.' : labels[status.state]}</p>}
  </section>;
}
