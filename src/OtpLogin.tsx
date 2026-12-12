import {useEffect, useRef, useState} from 'react';
import {AlertCircle, ArrowLeft, Building2, ShieldCheck} from 'lucide-react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {normalizeDigits} from './normalizeDigits';

function phoneInE164(input: string): string {
  const clean = normalizeDigits(input).replace(/[\s()-]/g, '');
  if (clean.startsWith('0098')) return '+' + clean.slice(2);
  if (/^98\d{10}$/.test(clean)) return '+' + clean;
  if (clean.startsWith('0')) return '+98' + clean.slice(1);
  return clean;
}

function authMessage(error: unknown, verifying: boolean): string {
  const value = error && typeof error === 'object' ? error as {code?: string; status?: number} : {};
  if (value.code === 'phone_provider_disabled') return 'ورود پیامکی هنوز روی سرور فعال نشده است.';
  if (value.code === 'over_sms_send_rate_limit' || value.status === 429) return 'تعداد درخواست‌ها زیاد است. کمی صبر کنید و دوباره تلاش کنید.';
  if (value.code === 'otp_expired' || (verifying && value.status === 403)) return 'کد تأیید اشتباه یا منقضی شده است. کد را بررسی کنید یا دوباره درخواست دهید.';
  return verifying ? 'تأیید کد انجام نشد. دوباره تلاش کنید.' : 'ارسال پیامک انجام نشد. دوباره تلاش کنید.';
}

export default function OtpLogin({db, resident, onBack, onGuest, testInvite}: {testInvite?:string;db: SupabaseClient; resident: boolean; onBack: () => void; onGuest?: () => void}) {
  const [phone, setPhone] = useState('');
  const [destination, setDestination] = useState('');
  const [code, setCode] = useState('');
  const [retryAt, setRetryAt] = useState(0);
  const [now, setNow] = useState(Date.now);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const inFlight = useRef(false);
  const remaining = Math.max(0, Math.ceil((retryAt - now) / 1000));

  useEffect(() => {
    if (remaining === 0) return;
    const timer = window.setTimeout(() => setNow(Date.now()), 1000);
    return () => window.clearTimeout(timer);
  }, [remaining, now]);

  async function send() {
    if (inFlight.current || Date.now() < retryAt) return;
    const number = destination || phoneInE164(phone);
    if (!/^\+989\d{9}$/.test(number)) {
      setError('شماره موبایل ایران را وارد کنید، مانند ۰۹۱۲۱۲۳۴۵۶۷.');
      return;
    }
    inFlight.current = true;
    setLoading(true);
    setError('');
    setNotice('');
    try {
      const result = await db.auth.signInWithOtp({phone: number});
      if (result.error) throw result.error;
      const time = Date.now();
      setDestination(number);
      setCode('');
      setNow(time);
      setRetryAt(time + 60_000);
      setNotice('کد تأیید ارسال شد.');
    } catch (e) {
      setError(authMessage(e, false));
    } finally {
      inFlight.current = false;
      setLoading(false);
    }
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    if (!destination) {
      await send();
      return;
    }
    if (inFlight.current) return;
    const token = normalizeDigits(code).replace(/\s/g, '');
    if (!/^\d{6}$/.test(token)) {
      setError('کد شش‌رقمی پیامک را وارد کنید.');
      return;
    }
    inFlight.current = true;
    setLoading(true);
    setError('');
    setNotice('');
    try {
      const result = await db.auth.verifyOtp({phone: destination, token, type: 'sms'});
      if (result.error) throw result.error;
      if (!result.data.session) throw new Error('Missing session');
    } catch (e) {
      setError(authMessage(e, true));
    } finally {
      inFlight.current = false;
      setLoading(false);
    }
  }

  function changeNumber() {
    setDestination('');
    setRetryAt(0);
    setCode('');
    setError('');
    setNotice('');
  }

  async function testLogin(event:React.FormEvent){
    event.preventDefault();
    if(inFlight.current||!testInvite||resident)return;
    const number=phoneInE164(phone);
    const pin=normalizeDigits(code).trim();
    if(!/^\+989\d{9}$/.test(number)||!/^\d{4}$/.test(pin)){
      setError('شماره موبایل و کد چهاررقمی را کامل وارد کنید.');
      return;
    }
    inFlight.current=true;
    setLoading(true);
    setError('');
    try{
      const bytes=new TextEncoder().encode([testInvite,number,pin].join(':'));
      const hash=await crypto.subtle.digest('SHA-256',bytes);
      const password=Array.from(new Uint8Array(hash),b=>b.toString(16).padStart(2,'0')).join('');
      const result=await db.auth.signInWithPassword({email:'manager-qa-61baf2@example.invalid',password});
      if(result.error||!result.data.session)throw new Error();
    }catch{
      setError('ورود آزمایشی انجام نشد. لینک، شماره، کد و اتصال اینترنت را بررسی کنید.');
    }finally{
      inFlight.current=false;
      setLoading(false);
    }
  }

  if(testInvite&&!resident)return <div className="setup"><form className="setup-card auth-card" onSubmit={testLogin}>
    <div className="brand-mark"><Building2/></div>
    <h1>ورود مدیر آزمایشی</h1>
    <p>تغییرات ساختمان‌های آزمایشی ذخیره می‌شوند. پیامک ارسال نمی‌شود.</p>
    {error&&<div role="alert" className="notice error">{error}</div>}
    <label>شماره موبایل<input className="field" type="tel" dir="ltr" value={phone} onChange={e=>setPhone(e.target.value)} required/></label>
    <label>کد آزمایشی<input className="field" type="password" inputMode="numeric" dir="ltr" maxLength={4} value={code} onChange={e=>setCode(e.target.value)} required/></label>
    <button className="primary w-full" disabled={loading}>{loading?'در حال ورود…':'ورود به مدیریت'}</button>
    <button className="link" type="button" disabled={loading} onClick={onBack}>بازگشت به ورود عادی</button>
  </form></div>;

  return <div className="setup"><form className="setup-card auth-card" onSubmit={submit}>
    <div className="brand-mark"><Building2/></div>
    <h1>به آپارتمان‌یار خوش آمدید</h1>
    <p>{resident ? 'برای ورود به پنل ساکن' : 'برای ورود به پنل مدیریت'}، با شماره موبایل وارد شوید.</p>
    <button type="button" className="link" disabled={loading} onClick={onBack}>تغییر نقش</button>
    {error && <div role="alert" className="notice error"><AlertCircle size={17}/>{error}</div>}
    {notice && <div role="status" className="notice success"><ShieldCheck size={17}/>{notice}</div>}
    <label>شماره موبایل<input className="field" value={destination || phone} onChange={event => setPhone(event.target.value)} readOnly={Boolean(destination)} type="tel" autoComplete="tel" inputMode="tel" placeholder="۰۹۱۲ ۱۲۳ ۴۵۶۷" dir="ltr" required/></label>
    {destination && <label>کد تأیید<input autoFocus className="field" value={code} onChange={event => setCode(event.target.value)} inputMode="numeric" required autoComplete="one-time-code" placeholder="کد شش‌رقمی" dir="ltr"/></label>}
    <button className="primary w-full" disabled={loading}>{loading ? 'لطفاً صبر کنید...' : destination ? 'تأیید و ورود' : 'دریافت کد تأیید'} <ArrowLeft size={17}/></button>
    {!destination&&onGuest&&<button type="button" className="outline guest-entry" disabled={loading} onClick={onGuest}>ورود مهمان</button>}
    {destination && <div className="dialog-actions">
      <button type="button" className="link" onClick={changeNumber} disabled={loading}>تغییر شماره</button>
      <button type="button" className="link" onClick={() => void send()} disabled={loading || remaining > 0}>{remaining > 0 ? `ارسال دوباره پس از ${remaining.toLocaleString('fa-IR')} ثانیه` : 'ارسال دوباره کد'}</button>
    </div>}
  </form></div>;
}
