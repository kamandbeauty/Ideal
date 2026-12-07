import {ActivityCard} from './ReferenceUI';
import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {confirmAction} from './confirmAction';
import {friendlyError} from './friendlyError';
import {persianDate} from './HomeGreeting';
import './home.css';

type Activity={id:string;unit_id:string|null;created_at:string;title:string;kind:'repair'|'receipt';object_path?:string;amount?:number;status?:string;payment_id?:string|null;responsibility?:'owner'|'resident';reference?:string;note?:string};
type Props={db:SupabaseClient;buildingId:string;unitId?:string;responsibility?:'owner'|'resident';units?:{id:string;number:string}[];manager?:boolean};

export default function RecentActivity({db,buildingId,unitId,responsibility,units,manager=false}:Props){
 const [rows,setRows]=useState<Activity[]|null>(null);
 const [failed,setFailed]=useState(false);
 const [revision,setRevision]=useState(0);
 useEffect(()=>{
  let active=true;
  async function load(){
   try{
    let repairs=db.from('maintenance_requests').select('id,unit_id,title,created_at').eq('building_id',buildingId).order('created_at',{ascending:false}).order('id',{ascending:false});
    let receipts=db.from('payment_receipts').select('id,unit_id,amount,object_path,created_at,status,payment_id,responsibility,reference,note').eq('building_id',buildingId).neq('status','uploading').order('created_at',{ascending:false}).order('id',{ascending:false});
    if(unitId)repairs=repairs.eq('unit_id',unitId);
    if(unitId&&responsibility)receipts=receipts.eq('unit_id',unitId).eq('responsibility',responsibility);
    const [rep,rec]=await Promise.all([repairs.range(0,7),receipts.range(0,7)]);
    if(rep.error||rec.error)throw rep.error||rec.error;
    if(!active)return;
    const merged:Activity[]=[...(rep.data||[]).map(row=>({...row,kind:'repair' as const})),
     ...(rec.data||[]).map(row=>({...row,title:'اعلام پرداخت شارژ',kind:'receipt' as const}))];
    setRows(merged.sort((a,b)=>Date.parse(b.created_at)-Date.parse(a.created_at)).slice(0,8));
    setFailed(false);
   }catch{if(active)setFailed(true);}
  }
  void load();
  const timer=window.setInterval(()=>{if(document.visibilityState==='visible')void load()},60000);
  return()=>{active=false;window.clearInterval(timer)};
 },[db,buildingId,unitId,responsibility,revision]);
 return <section className="panel home-activity"><div className="panel-head"><h2>آخرین تغییرات</h2><button type="button" className="outline" onClick={()=>setRevision(n=>n+1)}>به‌روزرسانی</button></div>
  {failed&&<p role="alert">دریافت آخرین تغییرات ممکن نشد.</p>}
  {!failed&&rows===null&&<p>در حال دریافت فعالیت‌ها…</p>}
  {rows?.length===0&&<p>هنوز فعالیتی ثبت نشده است.</p>}
  {rows?.map(event=>{
   const unit=units?.find(u=>u.id===event.unit_id)?.number;
   const subject=unit?`واحد ${unit}`:unitId?'واحد شما':'ساختمان';
   return <ActivityCard key={event.kind+event.id} kind={event.kind} title={subject+' · '+(event.kind==='repair'?'درخواست تعمیر: '+event.title:event.title)} detail={persianDate(new Date(event.created_at))+(event.amount!=null?' · '+event.amount.toLocaleString('fa-IR')+' تومان':'')}>{event.kind==='receipt'&&<div className="activity-receipt-details"><p>{event.responsibility==='owner'?'حساب مالک':event.responsibility==='resident'?'حساب مستأجر':''}{event.reference?' · شماره پیگیری: '+event.reference:''}</p>{event.note&&<p>{event.note}</p>}{event.payment_id?<span className="receipt-approved">تأیید و ثبت مالی شده</span>:event.status==='rejected'?<span className="receipt-rejected">رد شده</span>:event.status==='submitted'||event.status==='reviewed'?<span className="receipt-pending">در انتظار ثبت مالی</span>:null}</div>}{event.object_path&&<ReceiptPreview db={db} path={event.object_path}/>}
   {manager&&event.kind==='receipt'&&!event.payment_id&&['submitted','reviewed'].includes(event.status||'')&&<ReceiptApproval db={db} buildingId={buildingId} event={event} onApproved={(id)=>{setRows(current=>current?.map(r=>r.id===event.id&&r.kind==='receipt'?{...r,payment_id:id,status:'reviewed'}:r)||null);setRevision(n=>n+1);window.dispatchEvent(new CustomEvent('ideal-finance-changed',{detail:{buildingId}}));}}/>}</ActivityCard>
  })}
 </section>;
}

function ReceiptPreview({db,path}:{db:SupabaseClient;path:string}){
 const [receipt,setReceipt]=useState<{url:string;expires:number}|null>(null);
 const [error,setError]=useState(false);
 const [busy,setBusy]=useState(false);
 async function open(){
  if(receipt&&receipt.expires>Date.now()){setReceipt(null);return;}
  setBusy(true);setError(false);
  try{
   const {data,error}=await db.storage.from('apartment-yar-receipts').createSignedUrl(path,60);
   if(error||!data?.signedUrl)throw error;
   setReceipt({url:data.signedUrl,expires:Date.now()+55000});
  }catch{setError(true);}
  finally{setBusy(false);}
 }
 return <div><button className="outline" type="button" disabled={busy} onClick={()=>void open()}>{receipt?'بستن تصویر فیش':'نمایش تصویر فیش'}</button>
  {error&&<p role="alert">تصویر فیش در دسترس نیست.</p>}{receipt&&<img className="home-receipt" src={receipt.url} alt="تصویر فیش واریزی" onError={()=>{setReceipt(null);setError(true)}}/>}
 </div>;
}

function ReceiptApproval({db,buildingId,event,onApproved}:{db:SupabaseClient;buildingId:string;event:Activity;onApproved:(id:string)=>void}){
 const [accounts,setAccounts]=useState<{id:string;name:string}[]>([]);
 const [account,setAccount]=useState(''),[open,setOpen]=useState(false),[busy,setBusy]=useState(false),[loading,setLoading]=useState(false),[error,setError]=useState('');
 useEffect(()=>{if(!open)return;let active=true;setLoading(true);setError('');void (async()=>{try{const {data,error}=await db.from('accounts').select('id,name').eq('building_id',buildingId).order('name');if(error)throw error;if(active){setAccounts(data||[]);setAccount(data?.length===1?data[0].id:'')}}catch(e){if(active)setError(friendlyError(e))}finally{if(active)setLoading(false)}})();return()=>{active=false}},[db,buildingId,open]);
 async function approve(e:React.FormEvent<HTMLFormElement>){e.preventDefault();if(!account||busy)return;setBusy(true);setError('');try{
 if(!await confirmAction('آیا مبلغ واریزی را در حساب بانکی بررسی کرده‌اید و مطمئن هستید قبلاً ثبت نشده است؟ با تأیید شما دریافت و سند مالی ثبت می‌شود.'))return;
 const {data,error}=await db.rpc('post_receipt_payment',{b:buildingId,rid:event.id,a:account});if(error)throw error;if(!data)throw Error('شناسه دریافت در پاسخ سرور وجود ندارد؛ وضعیت رسید را به‌روزرسانی کنید.');onApproved(String(data));
 }catch(e){setError(friendlyError(e))}finally{setBusy(false)}}
 return <div className="activity-approval">{!open?<button className="primary" type="button" onClick={()=>setOpen(true)}>تأیید و ثبت دریافت</button>:<form className="finance-form" onSubmit={approve}><label>صندوق دریافت<select required value={account} onChange={e=>setAccount(e.target.value)} disabled={busy||loading}><option value="">انتخاب صندوق</option>{accounts.map(a=><option key={a.id} value={a.id}>{a.name}</option>)}</select></label>{loading&&<p>در حال دریافت صندوق‌ها…</p>}{!loading&&!accounts.length&&!error&&<p>ابتدا صندوق ساختمان را تعریف کنید.</p>}{error&&<p role="alert">{error}</p>}<div className="activity-approval-buttons"><button className="primary" disabled={busy||loading||!account}>{busy?'در حال ثبت…':'تأیید نهایی واریز'}</button><button className="outline" type="button" disabled={busy} onClick={()=>setOpen(false)}>انصراف</button></div></form>}</div>
}
