import HomeGreeting from './HomeGreeting';
import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {Building2,ReceiptText,Wallet,UsersRound,Home,History,Wrench,MessageCircle,LogOut} from 'lucide-react';
import ApartmentRules from './ApartmentRules';
import BoardTabs from './BoardTabs';
import './demo.css';
import './resident.css';
import MobileNavigation from './MobileNavigation';
import FinanceSummary from './FinanceSummary';
type Role='manager'|'owner'|'resident';
type Catalog={id:string;code:string;name:string;units:{id:string;number:string}[]};
type Unit={id:string;number:string;floor:number;area:number;occupants:number;parking:number;owner_label:string;tenant_label:string};
type RecordRow={id:string;section:string;title:string;detail:string;amount:number|null;status:string;unit_id:string|null;responsibility:string|null};
type Snapshot={building:{id:string;code:string;name:string;address:string;opening_cash:number|null};units:Unit[];records:RecordRow[];role:Role};
const sections=[['invoices','صورتحساب'],['balances','حساب تفصیلی'],['payments','دریافت‌ها'],['receipts','رسیدها'],['funds','صندوق‌ها'],['expenses','هزینه‌ها'],['charges','اعلام شارژ'],['transfers','انتقال صندوق'],['checks','چک‌ها'],['reports','گزارش‌ها'],['polls','نظرخواهی'],['messages','گفتگو'],['spaces','مشاعات'],['reservations','رزرو'],['repairs','تعمیرات'],['assets','دارایی‌ها'],['services','سرویس دوره‌ای'],['contractors','پیمانکاران'],['staff','اعضا']] as const;
const fa=(value:number|string)=>Number(value).toLocaleString('fa-IR');
const money=(value:number)=>fa(value)+' تومان';
// Display-only labels: guest data remains isolated and read-only.
const guestText=(value:string|undefined|null)=>String(value??'')
 .replace(/شماره پیگیری ساختگی؛ بدون اطلاعات بانکی واقعی/g,'اعلام واریز شارژ')
 .replace(/چک دریافتنی ساختگی برای تمرین/g,'چک دریافتنی')
 .replace(/حساب نمایشی، بدون شماره تماس واقعی/g,'مدیریت ساختمان')
 .replace(/حساب نمایشی، دسترسی مالی/g,'دسترسی مالی')
 .replace(/اطلاعات کاملاً ساختگی/g,'خدمات سرویس و نگهداری')
 .replace(/حساب بانکی غیرواقعی/g,'حساب بانکی ساختمان')
 .replace(/نشانی ساختگی · /g,'')
 .replace(/متن ساختگی:\s*/g,'')
 .replace(/درخواست تعمیر آزمایشی/g,'درخواست تعمیر')
 .replace(/\s*\(\s*دمو\s*\)/g,'')
 .replace(/\s+(?:دمو|نمایشی|نمونه)(?=\s|$|[،؛·])/g,'')
 .trim();
export default function GuestPortal({db,onBack,initialRole='manager',chooseRole=false}:{db:SupabaseClient;onBack:()=>void;initialRole?:'manager'|'resident';chooseRole?:boolean}){
 const [role,setRole]=useState<'manager'|'resident'|null>(chooseRole?null:initialRole);
 const [catalog,setCatalog]=useState<Catalog[]>([]),[building,setBuilding]=useState(''),[snapshot,setData]=useState<Snapshot|null>(null),[tab,setTab]=useState('overview'),[error,setError]=useState(''),[busy,setBusy]=useState(false),[retry,setRetry]=useState(0);
 useEffect(()=>{let active=true;setBusy(true);Promise.resolve(db.rpc('list_demo_buildings')).then(({data,error})=>{if(!active)return;if(error){setError('دریافت فهرست ساختمان‌ها ممکن نشد.');return}const list=(data||[]) as Catalog[];setCatalog(list);setBuilding(previous=>role==='resident'?list[0]?.id||'':list.some(b=>b.id===previous)?previous:list[0]?.id||'')}).finally(()=>{if(active)setBusy(false)});return()=>{active=false}},[db,retry,role]);

 const residentBuilding=catalog[0];
 const residentUnit=residentBuilding?.units?.find(u=>u.number==='3')||residentBuilding?.units?.[0];
 useEffect(()=>{setTab('overview');setData(null)},[building,role]);
 useEffect(()=>{let active=true;setData(null);setError('');if(!role||!building||role==='resident'&&(!residentUnit||building!==residentBuilding?.id))return;setBusy(true);Promise.resolve(db.rpc('read_demo_building',{b:building,demo_role:role,u:role==='resident'?residentUnit!.id:null})).then(({data,error})=>{if(!active)return;if(error){setError('بارگذاری اطلاعات ساختمان‌های مهمان ممکن نشد.');return}setData(data as Snapshot)}).finally(()=>{if(active)setBusy(false)});return()=>{active=false}},[db,building,retry,role,residentUnit?.id,residentBuilding?.id]);
 const data=snapshot?.building.id===building&&snapshot.role===role?snapshot:null;
 const rows=(data?.records||[]).filter(r=>role!=='resident'||(r.unit_id?r.unit_id===residentUnit?.id:['announcements','rules','polls','spaces'].includes(r.section))).filter(r=>role!=='resident'||!r.responsibility||r.responsibility==='resident');
 const visible=sections.filter(([id])=>rows.some(r=>r.section===id)||(role==='resident'&&['invoices','payments','receipts','repairs','spaces','reservations','polls','messages'].includes(id)))
  ;
 const balance=rows.filter(r=>r.section==='balances').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const paid=rows.filter(r=>r.section==='payments').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const expenses=rows.filter(r=>r.section==='expenses').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const residentNav=[['overview','خانه',Home],['invoices','صورتحساب‌ها',ReceiptText],['payments','پرداخت‌ها',History],['repairs','تعمیرات',Wrench],['notices','اطلاعیه‌ها',MessageCircle]] as const;
 const managerSections=['funds','balances','payments','receipts','expenses','charges','transfers','checks','reports','invoices'];
 const isResident=role==='resident';
 const page=tab==='overview'?'dashboard':tab==='units'?'units':tab==='receipts'?'receipts':tab==='staff'?'staff':managerSections.includes(tab)?'finance':['repairs','spaces','reservations','assets','services','contractors'].includes(tab)?'facilities':'communications';
 if(!role)return <main className="role-screen" dir="rtl"><div className="role-inner"><div className="role-brand"><span><Building2 size={34}/></span><b>آپارتمان‌یار</b><small>ورود مهمان</small></div><h1>نقش خود را انتخاب کنید</h1><div className="role-options"><button type="button" onClick={()=>setRole('manager')}><span className="role-tile-icon"><UsersRound size={28}/></span><span className="role-tile-title">مدیر ساختمان</span></button><button type="button" onClick={()=>setRole('resident')}><span className="role-tile-icon"><Home size={28}/></span><span className="role-tile-title">از اهالی ساختمان</span></button></div><button className="outline" onClick={onBack}>بازگشت</button></div></main>;
 return <main className="demo-app guest-shared resident-app" dir="rtl">
  <header className="resident-header"><div className="resident-brand"><span><Building2 size={23}/></span><div><b>آپارتمان‌یار</b><small>{isResident?'پنل اختصاصی ساکنین':'مدیریت ساختمان'}</small></div></div><div className="resident-header-actions"><button onClick={onBack}><LogOut size={18}/> خروج</button></div></header>
  <div className="guest-content"><p className="guest-access-note">حساب مهمان · فقط مشاهده اطلاعات</p>
  {!isResident&&<section className="panel demo-selectors"><label>ساختمان<select value={building} onChange={e=>setBuilding(e.target.value)}>{catalog.map(b=><option key={b.id} value={b.id}>{guestText(b.name)}</option>)}</select></label></section>}
  {error&&<div role="alert" className="notice error">{error}<button className="outline" onClick={()=>setRetry(x=>x+1)}>تلاش مجدد</button></div>}{busy&&!data&&<p className="demo-loading">در حال دریافت اطلاعات ساختمان...</p>}
  {data&&<>{tab==='overview'&&<><HomeGreeting name={isResident?'آقای احمدی':'آقای فلاحی'}/><section className="resident-hero"><div><span>{isResident?'ساختمان شما':'ساختمان انتخاب‌شده'}</span><h2>{guestText(data.building.name)}</h2><p>{isResident?'واحد '+fa(residentUnit?.number||0)+' · ساکن':guestText(data.building.address)+' · مدیر ساختمان'}</p></div><div className="resident-hero-icon"><Building2 size={38}/></div></section></>}{['overview','notices','general','rules','messages','polls'].includes(tab)&&<BoardTabs active={tab} onSelect={setTab}/>}<nav className={tab==='overview'?'demo-tabs guest-desktop-tabs guest-home-tabs':'demo-tabs guest-desktop-tabs'} aria-label="بخش‌های ساختمان"><button className={tab==='overview'?'selected':''} onClick={()=>setTab('overview')}>خانه</button>{!isResident&&<button className={tab==='units'?'selected':''} onClick={()=>setTab('units')}>واحدها</button>}{visible.map(([id,label])=><button key={id} className={tab===id?'selected':''} onClick={()=>setTab(id)}>{label}</button>)}</nav>
  {tab==='overview'?<>{isResident?<div className="resident-metrics"><div className="resident-debt"><span>مجموع بدهی</span><b>{money(balance)}</b><small>مانده صورتحساب‌های پرداخت‌نشده</small></div><div><span>اعتبار شما</span><b>{money(0)}</b><small>پیش‌پرداخت تخصیص‌نیافته</small></div><div><span>آخرین شارژ صادرشده</span><b>{money(Number(rows.find(r=>r.section==='invoices')?.amount||0))}</b><small>شارژ ماه جاری</small></div></div>:<FinanceSummary transactions={rows.filter(r=>r.section==='expenses').map(r=>({id:r.id,amount:Number(r.amount||0),transaction_type:'expense'}))} cash={Number(data.building.opening_cash||0)+paid-expenses} debts={Object.fromEntries(data.units.map(u=>[u.id,rows.filter(r=>r.section==='balances'&&r.unit_id===u.id).reduce((n,r)=>n+Number(r.amount||0),0)]))} latest="شارژ ماه جاری" canManage onNavigate={v=>setTab(({ledger:'funds',payments:'payments',expenses:'expenses',periods:'charges',reports:'reports',invoices:'invoices',roleBalances:'balances'})[v])}/>}
  <section className="resident-quick"><h2>دسترسی سریع</h2><div className="resident-quick-grid">{(isResident?residentNav.filter(([id])=>id!=='overview'):[['invoices','صورتحساب',ReceiptText],['receipts','اعلام واریزی',Wallet],['repairs','تعمیرات',Wrench],['notices','اطلاعیه‌ها',MessageCircle]] as const).map(([id,label,Icon])=><button type="button" key={id} onClick={()=>setTab(id)}><span><Icon size={22}/></span>{label}</button>)}</div></section><section className="panel home-activity"><h2>آخرین تغییرات</h2>{rows.filter(r=>['repairs','receipts'].includes(r.section)).slice(0,6).map(r=><article className="home-event" key={r.id}><strong>{guestText(r.title)}</strong><p>{guestText(r.detail)} · {guestText(r.status)}</p></article>)}</section><section className="panel demo-quick"><h2>بخش‌های ساختمان</h2>{visible.map(([id,label])=><button key={id} className="outline" onClick={()=>setTab(id)}>{label} <span>{fa(rows.filter(r=>r.section===id).length)}</span></button>)}</section></>:tab==='units'&&!isResident?<section className="demo-units">{data.units.map(u=><article className="panel" key={u.id}><h2>واحد {fa(u.number)}</h2><p>طبقه {fa(u.floor)} · {fa(u.area)} متر · {fa(u.occupants)} نفر · پارکینگ {fa(u.parking)}</p><p>{guestText(u.owner_label)} · {guestText(u.tenant_label)}</p></article>)}</section>:tab==='general'?<section className="panel"><h2>اخبار عمومی</h2><article className="communication-entry"><b>راهنمای اعلان‌های آپارتمان‌یار</b><p>برای دریافت اعلان‌های ساختمان، تنظیمات اعلان را از حساب خود بررسی کنید.</p><small>راهنمای برنامه</small></article></section>:<>{tab==='rules'&&<><h2>قوانین آپارتمان‌نشینی</h2><ApartmentRules/></>}<section className={tab==='rules'?'panel demo-records demo-building-rules':'panel demo-records'}>{isResident&&tab==='invoices'&&<div className="resident-charge-hero"><span>مانده خالص حساب شما</span><strong>{money(balance)}</strong><button className="resident-print" onClick={()=>setTab('payments')}>اعلام واریزی و ارسال فیش</button></div>}<h2>{tab==='rules'?'مقررات اختصاصی ساختمان':tab==='notices'?'اخبار ساختمان':visible.find(([id])=>id===tab)?.[1]}</h2>{rows.filter(r=>r.section===(tab==='notices'?'announcements':tab)).map(r=><article key={r.id} className="demo-record"><div><b>{guestText(r.title)}</b><p>{guestText(r.detail)}</p></div><div><span className="demo-status">{guestText(r.status)}</span>{r.amount!==null&&<strong>{money(Number(r.amount))}</strong>}</div></article>)}</section></>}</>}
 </div>
 {data&&(isResident?<nav className="resident-bottom">{residentNav.map(([id,label,Icon])=><button key={id} className={tab===id?'current':''} onClick={()=>setTab(id)}><Icon size={22}/>{label}</button>)}</nav>:<MobileNavigation page={page} canManage canFinance appAdmin={false} onPage={p=>{setTab(({dashboard:'overview',units:'units',finance:'balances',receipts:'receipts',staff:'staff',communications:'notices',facilities:'repairs'})[p])}} onInvoices={()=>setTab('invoices')} invoicesActive={tab==='invoices'} onResident={()=>{setRole('resident');setBuilding(catalog[0]?.id||'');setData(null);setTab('overview')}} onAdmin={()=>{}} onLogout={onBack}/>)}
 </main>
}
