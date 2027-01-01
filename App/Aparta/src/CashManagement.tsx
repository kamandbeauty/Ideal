import {DetailCard} from './ReferenceUI';
import {friendlyError} from './friendlyError';
import {confirmAction} from './confirmAction';
import {useCallback,useEffect,useRef,useState} from 'react';
import type {FormEvent} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import JalaliDateField from './JalaliDateField';
import {todayTehran} from './billingLabels';

type Account={id:string;name:string};
type Unit={id:string;number:string};
type Transfer={id:string;source_account_id:string;destination_account_id:string;amount:number;transferred_on:string;note:string;created_at:string};
type Check={id:string;direction:'received'|'issued';number:string;bank_name:string;amount:number;due_on:string;account_id:string;unit_id:string|null;responsibility:'owner'|'resident';counterparty:string;note:string;status:'pending'|'cleared'|'returned'|'cancelled';cleared_on:string|null;settled_payment_id:string|null;settled_expense_id:string|null;created_at:string};
const status:Record<Check['status'],string>={pending:'در انتظار وصول/پرداخت',cleared:'وصول یا پرداخت شد',returned:'برگشت خورده',cancelled:'لغو شده'};
const fa=(v:number|string)=>new Intl.NumberFormat('fa-IR').format(Number(v));
const date=(v:string)=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'long',day:'numeric',timeZone:'Asia/Tehran'}).format(new Date(v.length===10?v+'T12:00:00':v));
const errText=(e:unknown)=>friendlyError(e);

export default function CashManagement({db,buildingId,accounts,units,canManage,onSaved}:{db:SupabaseClient;buildingId:string;accounts:Account[];units:Unit[];canManage:boolean;onSaved:()=>void}){
 const [tab,setTab]=useState<'transfers'|'checks'>('transfers');
 const [transfers,setTransfers]=useState<Transfer[]>([]);const [checks,setChecks]=useState<Check[]>([]);
 const [busy,setBusy]=useState(false);const [error,setError]=useState('');const [message,setMessage]=useState('');
 const [direction,setDirection]=useState<'received'|'issued'>('received');
 const transferRequest=useRef<{signature:string;key:string}|null>(null);const checkRequest=useRef<{signature:string;key:string}|null>(null);
 const load=useCallback(async()=>{
  setBusy(true);setError('');
  try{
   const [t,c]=await Promise.all([
    db.from('account_transfers').select('*').eq('building_id',buildingId).order('transferred_on',{ascending:false}).range(0,499),
    db.from('checks').select('*').eq('building_id',buildingId).order('due_on',{ascending:false}).range(0,499)
   ]);
   if(t.error||c.error)throw t.error||c.error;
   setTransfers((t.data||[]) as Transfer[]);setChecks((c.data||[]) as Check[]);return true;
  }catch(e){setError('دریافت گردش صندوق ممکن نیست: '+errText(e));return false}
  finally{setBusy(false)}
 },[db,buildingId]);
 useEffect(()=>{void load()},[load]);
 async function finish(fn:()=>Promise<void>,success:string){setError('');setMessage('');setBusy(true);try{await fn();onSaved();const ok=await load();setMessage(ok?success:'عملیات ثبت شد؛ به‌روزرسانی فهرست ناموفق بود.');}catch(e){setError(errText(e))}finally{setBusy(false)}}
 async function createTransfer(e:FormEvent<HTMLFormElement>){
  e.preventDefault();const f=new FormData(e.currentTarget);
  const values={b:buildingId,source_account:f.get('source'),destination_account:f.get('destination'),amount:Number(f.get('amount')),transferred_on:f.get('transferred_on'),note:String(f.get('note')||'').trim()};
  if(values.source_account===values.destination_account){setError('صندوق مبدأ و مقصد باید متفاوت باشند.');return}
  if(!Number.isSafeInteger(values.amount)||values.amount<1||values.amount>1e12){setError('مبلغ انتقال باید عدد صحیح و در محدوده مجاز باشد.');return}
  const signature=JSON.stringify(values);if(transferRequest.current?.signature!==signature)transferRequest.current={signature,key:crypto.randomUUID()};
  if(!await confirmAction(`انتقال ${fa(values.amount)} تومان بین صندوق‌ها ثبت شود؟`))return;
  await finish(async()=>{const {error}=await db.rpc('create_account_transfer',{...values,request_id:transferRequest.current!.key});if(error)throw error;transferRequest.current=null},'انتقال صندوق ثبت شد.');
 }
 async function createCheck(e:FormEvent<HTMLFormElement>){
  e.preventDefault();const f=new FormData(e.currentTarget);
  const values={b:buildingId,direction,check_number:String(f.get('number')||'').trim(),bank_name:String(f.get('bank')||'').trim(),amount:Number(f.get('amount')),due_on:f.get('due_on'),account_id:f.get('account'),unit_id:direction==='received'?f.get('unit'):null,responsibility:direction==='received'?f.get('responsibility'):'resident',counterparty:direction==='issued'?String(f.get('counterparty')||'').trim():String(f.get('counterparty')||'').trim(),note:String(f.get('note')||'').trim()};
  if(!Number.isSafeInteger(values.amount)||values.amount<1||values.amount>1e12){setError('مبلغ چک باید عدد صحیح و در محدوده مجاز باشد.');return}
  const signature=JSON.stringify(values);if(checkRequest.current?.signature!==signature)checkRequest.current={signature,key:crypto.randomUUID()};
  if(!await confirmAction(`چک ${direction==='received'?'دریافتی':'پرداختی'} به مبلغ ${fa(values.amount)} تومان ثبت شود؟`))return;
  await finish(async()=>{const {error}=await db.rpc('create_managed_check',{...values,request_id:checkRequest.current!.key});if(error)throw error;checkRequest.current=null},'چک ثبت شد. تا زمان ثبت وصول یا پرداخت، موجودی صندوق تغییر نمی‌کند.');
 }
 async function settle(item:Check,next:'cleared'|'returned'|'cancelled'){
  const label=next==='cleared'?'وصول/پرداخت':'تغییر وضعیت';if(!await confirmAction(`${label} چک شماره ${item.number} ثبت شود؟${next==='cleared'?' سند حسابداری مربوط هم ثبت می‌شود.':''}`))return;
  await finish(async()=>{const {error}=await db.rpc('settle_managed_check',{b:buildingId,check_id:item.id,new_status:next,cleared_on:next==='cleared'?todayTehran():null});if(error)throw error},next==='cleared'?'وصول/پرداخت چک در حسابداری ثبت شد.':`وضعیت چک «${status[next]}» شد.`);
 }
 const accountName=(id:string)=>accounts.find(a=>a.id===id)?.name||'صندوق حذف‌شده';
 return <section className="cash-management">
  <div className="finance-tabs"><button className={tab==='transfers'?'selected':''} onClick={()=>setTab('transfers')}>انتقال بین صندوق‌ها</button><button className={tab==='checks'?'selected':''} onClick={()=>setTab('checks')}>مدیریت چک‌ها</button></div>
  <p className="finance-hint">انتقال‌ها به‌صورت دو سند مرتبط ثبت می‌شوند. چک تا زمان وصول یا پرداخت روی موجودی صندوق اثر نمی‌گذارد.</p>
  {error&&<div className="notice error" role="alert">{error}</div>}{message&&<div className="notice success" role="status">{message}</div>}{busy&&<p className="finance-loading">در حال دریافت یا ثبت اطلاعات...</p>}
  {tab==='transfers'&&<div className="finance-columns">
   <div className="panel"><h2>انتقال‌های ثبت‌شده</h2>{!transfers.length?<p className="empty-inline">انتقالی ثبت نشده است.</p>:transfers.map(t=><DetailCard key={t.id} title={'از '+accountName(t.source_account_id)+' به '+accountName(t.destination_account_id)}
 meta={date(t.transferred_on)} badge={fa(t.amount)+' تومان'}>
 <p>تاریخ انتقال: {date(t.transferred_on)}</p>{t.note&&<p>{t.note}</p>}
 </DetailCard>)}</div>
   {canManage&&<form className="panel finance-form" onSubmit={createTransfer}><h2>ثبت انتقال</h2><label>از صندوق<select name="source" defaultValue="" required><option value="" disabled>انتخاب کنید</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.name}</option>)}</select></label><label>به صندوق<select name="destination" defaultValue="" required><option value="" disabled>انتخاب کنید</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.name}</option>)}</select></label><label>مبلغ (تومان)<input name="amount" type="number" min="1" max="1000000000000" step="1" required/></label><JalaliDateField name="transferred_on" label="تاریخ انتقال" defaultValue={todayTehran()} max={todayTehran()} min="1900-01-01" required/><label>شرح (اختیاری)<textarea name="note" maxLength={1000}/></label><button className="primary" disabled={busy||accounts.length<2}>ثبت انتقال</button>{accounts.length<2&&<small>برای انتقال، دست‌کم دو صندوق ثبت کنید.</small>}</form>}
  </div>}
  {tab==='checks'&&<div className="finance-columns">
   <div className="panel"><h2>دفتر چک‌ها</h2>{!checks.length?<p className="empty-inline">چکی ثبت نشده است.</p>:checks.map(c=><DetailCard key={c.id} title={(c.direction==='received'?'چک دریافتی':'چک پرداختی')+' شماره '+c.number}
 meta={c.bank_name+' · سررسید '+date(c.due_on)} badge={status[c.status]}>
 <p>مبلغ: {fa(c.amount)} تومان</p><p>{c.direction==='received'?`واحد ${units.find(u=>u.id===c.unit_id)?.number||'—'} · ${c.responsibility==='owner'?'حساب مالک':'حساب ساکن'}`:`گیرنده: ${c.counterparty}`} · صندوق: {accountName(c.account_id)}</p>{c.note&&<small>{c.note}</small>}{c.cleared_on&&<small>تاریخ وصول/پرداخت: {date(c.cleared_on)}</small>}{c.status==='cleared'&&(c.settled_payment_id||c.settled_expense_id)&&<small>سند حسابداری ثبت شده است.</small>}{canManage&&c.status==='pending'&&<div className="flex flex-wrap gap-2"><button className="primary" disabled={busy} onClick={()=>void settle(c,'cleared')}>{c.direction==='received'?'ثبت وصول و دریافت':'ثبت پرداخت چک'}</button><button className="outline" disabled={busy} onClick={()=>void settle(c,'returned')}>برگشت چک</button><button className="outline" disabled={busy} onClick={()=>void settle(c,'cancelled')}>لغو</button></div>}</DetailCard>)}</div>
   {canManage&&<form className="panel finance-form" onSubmit={createCheck}><h2>ثبت چک</h2><label>نوع چک<select value={direction} onChange={e=>setDirection(e.target.value as typeof direction)}><option value="received">دریافتی از مالک/ساکن</option><option value="issued">پرداختی به طرف حساب</option></select></label><label>شماره چک<input name="number" maxLength={60} required/></label><label>بانک<input name="bank" maxLength={120} required/></label><label>مبلغ (تومان)<input name="amount" type="number" min="1" max="1000000000000" step="1" required/></label><JalaliDateField name="due_on" label="تاریخ سررسید" defaultValue={todayTehran()} required/>{direction==='received'?<><label>واحد<select name="unit" defaultValue="" required><option value="" disabled>انتخاب واحد</option>{units.map(u=><option key={u.id} value={u.id}>واحد {u.number}</option>)}</select></label><label>حساب مربوط<select name="responsibility"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>نام پرداخت‌کننده (اختیاری)<input name="counterparty" maxLength={120}/></label></>:<label>گیرندهٔ چک<input name="counterparty" maxLength={120} required/></label>}<label>صندوق<select name="account" defaultValue="" required><option value="" disabled>انتخاب صندوق</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.name}</option>)}</select></label><label>شرح (اختیاری)<textarea name="note" maxLength={1000}/></label><button className="primary" disabled={busy||!accounts.length}>ثبت چک</button></form>}
  </div>}
 </section>;
}
