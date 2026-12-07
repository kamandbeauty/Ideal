import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {persianDate} from './HomeGreeting';
import './home.css';

type Activity={id:string;unit_id:string|null;created_at:string;title:string;kind:'repair'|'receipt';object_path?:string;amount?:number};
type Props={db:SupabaseClient;buildingId:string;unitId?:string;responsibility?:'owner'|'resident';units?:{id:string;number:string}[]};

export default function RecentActivity({db,buildingId,unitId,responsibility,units}:Props){
 const [rows,setRows]=useState<Activity[]|null>(null);
 const [failed,setFailed]=useState(false);
 const [revision,setRevision]=useState(0);
 useEffect(()=>{
  let active=true;
  async function load(){
   try{
    let repairs=db.from('maintenance_requests').select('id,unit_id,title,created_at').eq('building_id',buildingId).order('created_at',{ascending:false}).order('id',{ascending:false});
    let receipts=db.from('payment_receipts').select('id,unit_id,amount,object_path,created_at').eq('building_id',buildingId).neq('status','uploading').order('created_at',{ascending:false}).order('id',{ascending:false});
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
   return <article className="home-event" key={event.kind+event.id}><div>
    <strong>{subject} · {event.kind==='repair'? 'درخواست تعمیر: '+event.title:event.title}</strong>
    <p>{persianDate(new Date(event.created_at))}{event.amount!=null?' · '+event.amount.toLocaleString('fa-IR')+' تومان':''}</p>
   </div>{event.object_path&&<ReceiptPreview db={db} path={event.object_path}/>}</article>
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
