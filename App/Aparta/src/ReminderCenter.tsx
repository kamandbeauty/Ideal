import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {BellRing,CalendarClock} from 'lucide-react';
type Schedule={id:string;title:string;next_due_on:string};
const fmt=(v:string)=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{dateStyle:'medium',timeZone:'Asia/Tehran'}).format(new Date(v+'T12:00:00Z'));
export default function ReminderCenter({db,buildingId,onOpen}:{db:SupabaseClient;buildingId:string;onOpen:()=>void}){
 const [items,setItems]=useState<Schedule[]>([]),[error,setError]=useState(false);
 useEffect(()=>{let alive=true;async function load(){const next=new Date(Date.now()+7*86400000);const end=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).format(next);const result=await db.from('service_schedules').select('id,title,next_due_on').eq('building_id',buildingId).eq('active',true).lte('next_due_on',end).order('next_due_on').limit(20);if(alive){setError(!!result.error);if(!result.error)setItems(result.data||[])}}void load();const timer=setInterval(()=>{if(document.visibilityState==='visible')void load()},60000);return()=>{alive=false;clearInterval(timer)}},[db,buildingId]);
 if(error)return <div className="panel"><small>دریافت یادآوری سرویس‌ها ممکن نشد.</small></div>;
 if(!items.length)return null;
 return <section className="panel reminder-center"><div className="panel-head"><div><h2><BellRing size={19}/> یادآوری سرویس‌های ساختمان</h2><p>سررسیدهای گذشته و هفت روز آینده</p></div><button className="outline" onClick={onOpen}>بررسی</button></div>{items.slice(0,5).map(item=><div className="finance-row" key={item.id}><div><b>{item.title}</b><p>{fmt(item.next_due_on)}</p></div><CalendarClock size={21}/></div>)}</section>
}
