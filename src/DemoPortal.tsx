import HomeGreeting from './HomeGreeting';
import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {ArrowRight,Building2,FlaskConical,ReceiptText,Wallet,UsersRound,ChartPie} from 'lucide-react';
import ApartmentRules from './ApartmentRules';
import BoardTabs from './BoardTabs';
import './demo.css';
type Role='manager'|'owner'|'resident';
type Catalog={id:string;code:string;name:string;units:{id:string;number:string}[]};
type Unit={id:string;number:string;floor:number;area:number;occupants:number;parking:number;owner_label:string;tenant_label:string};
type RecordRow={id:string;section:string;title:string;detail:string;amount:number|null;status:string;unit_id:string|null;responsibility:string|null};
type Snapshot={building:{id:string;code:string;name:string;address:string;opening_cash:number|null};units:Unit[];records:RecordRow[];role:Role};
const sections=[['invoices','صورتحساب'],['balances','حساب تفصیلی'],['payments','دریافت‌ها'],['receipts','رسیدها'],['funds','صندوق‌ها'],['expenses','هزینه‌ها'],['charges','اعلام شارژ'],['transfers','انتقال صندوق'],['checks','چک‌ها'],['reports','گزارش‌ها'],['polls','نظرخواهی'],['messages','گفتگو'],['spaces','مشاعات'],['reservations','رزرو'],['repairs','تعمیرات'],['assets','دارایی‌ها'],['services','سرویس دوره‌ای'],['contractors','پیمانکاران'],['staff','اعضا']] as const;
const fa=(value:number|string)=>Number(value).toLocaleString('fa-IR');
const money=(value:number)=>fa(value)+' تومان';
export default function GuestPortal({db,onBack}:{db:SupabaseClient;onBack:()=>void}){
 const [catalog,setCatalog]=useState<Catalog[]>([]),[building,setBuilding]=useState(''),[snapshot,setData]=useState<Snapshot|null>(null),[tab,setTab]=useState('overview'),[error,setError]=useState(''),[busy,setBusy]=useState(false),[retry,setRetry]=useState(0);
 useEffect(()=>{let active=true;setBusy(true);Promise.resolve(db.rpc('list_demo_buildings')).then(({data,error})=>{if(!active)return;if(error){setError('دریافت ساختمان‌های نمونه ممکن نشد.');return}const list=(data||[]) as Catalog[];setCatalog(list);setBuilding(previous=>list.some(b=>b.id===previous)?previous:list[0]?.id||'')}).finally(()=>{if(active)setBusy(false)});return()=>{active=false}},[db,retry]);

 useEffect(()=>{setTab('overview');setData(null)},[building,catalog]);
 useEffect(()=>{let active=true;setData(null);setError('');if(!building)return;setBusy(true);Promise.resolve(db.rpc('read_demo_building',{b:building,demo_role:'manager',u:null})).then(({data,error})=>{if(!active)return;if(error){setError('بارگذاری اطلاعات ساختمان‌های مهمان ممکن نشد.');return}setData(data as Snapshot)}).finally(()=>{if(active)setBusy(false)});return()=>{active=false}},[db,building,retry]);
 const data=snapshot?.building.id===building&&snapshot.role==='manager'?snapshot:null;
 const rows=data?.records||[];
 const visible=sections.filter(([id])=>rows.some(r=>r.section===id))
  ;
 const balance=rows.filter(r=>r.section==='balances').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const paid=rows.filter(r=>r.section==='payments').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const expenses=rows.filter(r=>r.section==='expenses').reduce((sum,r)=>sum+Number(r.amount||0),0);
 return <main className="demo-app" dir="rtl">
  <header className="demo-header"><div><span className="demo-logo"><Building2/></span><div><b>آپارتمان‌یار</b><small>حساب مهمان</small></div></div><button className="outline" onClick={onBack}><ArrowRight size={16}/> خروج از حساب مهمان</button></header>
  <div className="demo-note"><FlaskConical size={20}/><p>دسترسی مهمان برای مشاهدهٔ اطلاعات دو ساختمان نمونه است.</p></div>
  <section className="panel demo-selectors"><label>ساختمان<select value={building} onChange={e=>setBuilding(e.target.value)}>{catalog.map(b=><option key={b.id} value={b.id}>{b.name.replace(/\s*\(دمو\)$/,'')}</option>)}</select></label></section>
  {error&&<div role="alert" className="notice error">{error}<button className="outline" onClick={()=>setRetry(x=>x+1)}>تلاش مجدد</button></div>}{busy&&!data&&<p className="demo-loading">دریافت اطلاعات نمونه از سرور...</p>}
  {data&&<><HomeGreeting name="آقای فلاحی"/><section className="demo-hero"><small>ساختمان انتخاب‌شده · {data.building.code}</small><h1>{data.building.name.replace(/\s*\(دمو\)$/,'')}</h1><p>{data.building.address} · مدیر ساختمان</p></section><BoardTabs active={tab} onSelect={setTab}/><nav className="demo-tabs" aria-label="بخش‌های نمایشی"><button className={tab==='overview'?'selected':''} onClick={()=>setTab('overview')}>خانه</button><button className={tab==='units'?'selected':''} onClick={()=>setTab('units')}>واحدها</button>{visible.map(([id,label])=><button key={id} className={tab===id?'selected':''} onClick={()=>setTab(id)}>{label}</button>)}</nav>
  {tab==='overview'?<><div className="demo-metrics"><div className="panel"><Wallet/><small>مانده صندوق نمایشی</small><b>{money(Number(data.building.opening_cash||0)+paid-expenses)}</b></div><div className="panel"><ReceiptText/><small>مانده حساب‌ها</small><b>{money(balance)}</b></div><div className="panel"><UsersRound/><small>تعداد واحدها</small><b>{fa(data.units.length)}</b></div><div className="panel"><ChartPie/><small>دریافت‌های ثبت‌شده</small><b>{money(paid)}</b></div></div><section className="panel home-activity"><h2>آخرین تغییرات</h2>{rows.filter(r=>['repairs','receipts'].includes(r.section)).slice(0,6).map(r=><article className="home-event" key={r.id}><strong>{r.title}</strong><p>{r.detail} · {r.status}</p></article>)}</section><section className="panel demo-quick"><h2>بخش‌های ساختمان</h2>{visible.map(([id,label])=><button key={id} className="outline" onClick={()=>setTab(id)}>{label} <span>{fa(rows.filter(r=>r.section===id).length)}</span></button>)}</section></>:tab==='units'?<section className="demo-units">{data.units.map(u=><article className="panel" key={u.id}><h2>واحد {fa(u.number)}</h2><p>طبقه {fa(u.floor)} · {fa(u.area)} متر · {fa(u.occupants)} نفر · پارکینگ {fa(u.parking)}</p><p>{u.owner_label} · {u.tenant_label}</p></article>)}</section>:tab==='general'?<section className="panel"><h2>اخبار عمومی</h2><article className="communication-entry"><b>راهنمای اعلان‌های آپارتمان‌یار</b><p>برای دریافت اعلان‌های ساختمان، تنظیمات اعلان را از حساب خود بررسی کنید.</p><small>خبر نمونه</small></article></section>:<>{tab==='rules'&&<><h2>قوانین آپارتمان‌نشینی</h2><ApartmentRules/></>}<section className={tab==='rules'?'panel demo-records demo-building-rules':'panel demo-records'}><h2>{tab==='rules'?'مقررات اختصاصی ساختمان':tab==='notices'?'اخبار ساختمان':visible.find(([id])=>id===tab)?.[1]}</h2>{rows.filter(r=>r.section===(tab==='notices'?'announcements':tab)).map(r=><article key={r.id} className="demo-record"><div><b>{r.title}</b><p>{r.detail}</p></div><div><span className="demo-status">{r.status}</span>{r.amount!==null&&<strong>{money(Number(r.amount))}</strong>}</div></article>)}</section></>}</>}
 </main>
}
