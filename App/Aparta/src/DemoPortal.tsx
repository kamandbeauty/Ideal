import GuestEditor,{type EditSpec} from './GuestEditor';
import HomeGreeting from './HomeGreeting';
import FinancialPrint from './FinancialPrint';
import {BuildingCard,MetricStrip,QuickActions,ResidentBottom,ChargeCard,DetailCard,RepairRow,NoticeCard,type ResidentPage} from './ReferenceUI';
import {Fragment,useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {Building2,ReceiptText,Wallet,UsersRound,Home,Wrench,LogOut,Bell,ArrowRight,ChevronLeft} from 'lucide-react';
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
 const [catalog,setCatalog]=useState<Catalog[]>([]),[building,setBuilding]=useState(''),[snapshot,setData]=useState<Snapshot|null>(null);
 const [tab,setTab]=useState('overview'),[retry,setRetry]=useState(0);
 const [catalogBusy,setCatalogBusy]=useState(true),[snapshotBusy,setSnapshotBusy]=useState(false);
 const [catalogError,setCatalogError]=useState(''),[snapshotError,setSnapshotError]=useState('');

 useEffect(()=>{
  let active=true;
  setCatalogBusy(true);
  setCatalogError('');
  Promise.resolve(db.rpc('list_demo_buildings')).then(({data,error})=>{
   if(error||!Array.isArray(data))throw error||new Error('Invalid building catalog');
   if(!active)return;
   const list=data as Catalog[];
   setCatalog(list);
   setBuilding(previous=>role!=='resident'&&list.some(b=>b.id===previous)?previous:list[0]?.id||'');
  }).catch(()=>{if(active)setCatalogError('دریافت فهرست ساختمان‌ها ممکن نشد.')})
   .finally(()=>{if(active)setCatalogBusy(false)});
  return()=>{active=false};
 },[db,retry,role]);

 const residentBuilding=catalog[0];
 const residentUnit=residentBuilding?.units?.find(u=>u.number==='3')||residentBuilding?.units?.[0];
 useEffect(()=>{setTab('overview')},[building,role]);
 useEffect(()=>{
  let active=true;
  setData(null);
  setSnapshotError('');
  if(!role||!building||role==='resident'&&(!residentUnit||building!==residentBuilding?.id)){
   setSnapshotBusy(false);
   return;
  }
  setSnapshotBusy(true);
  Promise.resolve(db.rpc('read_demo_building',{b:building,demo_role:role,u:role==='resident'?residentUnit?.id:null}))
   .then(({data,error})=>{
    if(error||data?.building?.id!==building||data?.role!==role||!Array.isArray(data.units)||!Array.isArray(data.records)){
     throw error||new Error('Invalid building snapshot');
    }
    if(active)setData(data as Snapshot);
   }).catch(()=>{if(active)setSnapshotError('بارگذاری اطلاعات ساختمان‌های مهمان ممکن نشد.')})
   .finally(()=>{if(active)setSnapshotBusy(false)});
  return()=>{active=false};
 },[db,building,retry,role,residentUnit?.id,residentBuilding?.id]);

 const error=catalogError||snapshotError;
 const busy=catalogBusy||snapshotBusy;
 const [drafts,setDrafts]=useState<Record<string,Snapshot>>({});
 const [edit,setEdit]=useState<EditSpec|null>(null);
 const [managerName,setManagerName]=useState('آقای فلاحی');
 const [feedback,setFeedback]=useState('');
 useEffect(()=>{setEdit(null);setFeedback('')},[building,tab,role]);
 const data=snapshot?.building.id===building&&snapshot.role===role?(role==='manager'?drafts[building]??snapshot:snapshot):null;
 function commit(next:Snapshot){
  setDrafts(previous=>({...previous,[building]:next}));
  setFeedback('تغییرات در این جلسه ذخیره شد.');
 }
 function editUnit(u:Unit){
  if(!data)return;
  setEdit({title:'ویرایش واحد '+fa(u.number),fields:[
   ['owner_label','نام مالک'],['tenant_label','نام ساکن'],['floor','طبقه','number'],['area','متراژ','number'],
   ['occupants','تعداد ساکنان','number'],['parking','تعداد پارکینگ','number']
  ],values:{owner_label:guestText(u.owner_label),tenant_label:guestText(u.tenant_label),floor:String(u.floor??0),
   area:String(u.area??0),occupants:String(u.occupants??0),parking:String(u.parking??0)},
   save:v=>commit({...data,units:data.units.map(x=>x.id===u.id?{...x,owner_label:v.owner_label,tenant_label:v.tenant_label,
    floor:Number(v.floor),area:Number(v.area),occupants:Number(v.occupants),parking:Number(v.parking)}:x)})});
 }
 function editRecord(r:RecordRow,create=false){
  if(!data)return;
  const states:Record<string,string[]>={repairs:['در حال بررسی','در حال انجام','تکمیل شده'],receipts:['در انتظار بررسی','تأیید شده','رد شده'],
   reservations:['در انتظار بررسی','تأیید شده','رد شده'],checks:['در جریان','وصول شده','برگشتی'],services:['برنامه‌ریزی شده','انجام شده'],
   announcements:['پیش‌نویس','منتشر شده'],polls:['فعال','پایان یافته','نتایج منتشر شده']};
  const fields:EditSpec['fields']=[['title','عنوان','text',true],['detail','شرح','long']];
  if(states[r.section])fields.push(['status','وضعیت',Array.from(new Set([r.status,...states[r.section]].filter(Boolean))),true]);
  if(r.amount!=null&&Number(r.amount)>=0)fields.push(['amount','مبلغ به تومان','number',true]);
  setEdit({title:create?'ثبت مورد جدید':'ویرایش '+guestText(r.title),fields,values:{title:guestText(r.title),detail:guestText(r.detail),status:r.status,amount:String(r.amount??0)},
   save:v=>commit({...data,records:create?[{...r,title:v.title,detail:v.detail,status:v.status??r.status},...data.records]:data.records.map(x=>x===r?{...x,title:v.title,detail:v.detail,status:v.status??x.status,amount:v.amount==null?x.amount:Number(v.amount)}:x)})});
 }
 const editButton=(r:RecordRow)=>role==='manager'&&<button type="button" className="outline" onClick={()=>editRecord(r)}>ویرایش و اقدام</button>;
 const rows=(data?.records||[]).filter(r=>role!=='resident'||(r.unit_id?r.unit_id===residentUnit?.id:['announcements','rules','polls','spaces'].includes(r.section))).filter(r=>role!=='resident'||!r.responsibility||r.responsibility==='resident');
 const visible=sections.filter(([id])=>role==='manager'||rows.some(r=>r.section===id)||(['invoices','payments','receipts','repairs','spaces','reservations','polls','messages'].includes(id)))
  .map(([id,label])=>[id,role==='resident'&&id==='payments'?'پرداخت‌های من':role==='resident'&&id==='receipts'?'اعلام‌های واریزی':label] as const);
 const balance=rows.filter(r=>r.section==='balances').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const paid=rows.filter(r=>r.section==='payments').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const expenses=rows.filter(r=>r.section==='expenses').reduce((sum,r)=>sum+Number(r.amount||0),0);
 const guestPage:ResidentPage|'payments'=tab==='overview'?'home':tab==='invoices'?'invoices':tab==='payments'||tab==='receipts'?'payments':['repairs','spaces','reservations'].includes(tab)?'facilities':tab==='profile'?'profile':'communications';
 const selectResidentPage=(p:ResidentPage)=>setTab(({home:'overview',invoices:'invoices',facilities:'repairs',communications:'notices',profile:'profile'})[p]);
 const [repairFilter,setRepairFilter]=useState<'all'|'active'|'completed'>('all');
 useEffect(()=>setRepairFilter('all'),[building,role]);
 useEffect(()=>{if(window.scrollY>0)window.scrollTo(0,0)},[tab,building]);
 const isComplete=(status:string)=>/تکمیل|انجام شد|completed/i.test(status);
 const repairRows=rows.filter(r=>r.section==='repairs');
 const matchingRepairs=repairRows.filter(r=>repairFilter==='all'||(repairFilter==='completed'?isComplete(r.status):!isComplete(r.status)));
 const invoiceRows=rows.filter(r=>r.section==='invoices');
 const activityRows=rows.filter(r=>['repairs','receipts','announcements'].includes(r.section)).slice(0,6);
 const sectionRows=rows.filter(r=>r.section===tab);
 const unitLabel=(record:RecordRow)=>{
  const unit=data?.units.find(u=>u.id===record.unit_id);
  return unit?'واحد '+fa(unit.number):undefined;
 };
 const showRecord=(record:RecordRow,isInvoice=false)=>{
  const unit=unitLabel(record);
  const status=guestText(record.status);
  const amount=record.amount!=null?money(Number(record.amount)):undefined;
  const Icon=record.section==='announcements'?Bell:record.section==='repairs'?Wrench:amount?ReceiptText:undefined;
  return <DetailCard key={record.id} title={guestText(record.title)} meta={amount||unit}
   Icon={isInvoice?ReceiptText:Icon} badge={status&&<span className="demo-status">{status}</span>}>
   <dl className="ref-detail-fields">
    {record.detail&&<div className="ref-detail-long"><dt>شرح</dt><dd>{guestText(record.detail)}</dd></div>}
    {unit&&<div><dt>واحد</dt><dd>{unit}</dd></div>}
    {status&&<div><dt>وضعیت</dt><dd>{status}</dd></div>}
    {amount&&<div><dt>مبلغ</dt><dd>{amount}</dd></div>}
    {['owner','resident'].includes(record.responsibility||'')&&
     <div><dt>حساب</dt><dd>{record.responsibility==='owner'?'مالک':'ساکن'}</dd></div>}
   </dl>
   {editButton(record)}
   {isInvoice&&<div className="guest-print-actions">
    <FinancialPrint title="صورتحساب شارژ" buildingName={guestText(data?.building.name)}>
     <p>حساب مهمان — فاقد اعتبار مالی</p>
     <section className="invoice-print-meta">
      {unit&&<div><small>واحد</small><b>{unit}</b></div>}
      <div><small>عنوان</small><b>{guestText(record.title)}</b></div>
      <div><small>وضعیت</small><b>{status}</b></div>
     </section>
     <p>{guestText(record.detail)}</p>
     <section className="invoice-print-total"><div><small>مبلغ ثبت‌شده</small><strong>{amount}</strong></div></section>
    </FinancialPrint>
   </div>}
  </DetailCard>;
 };
 const outstanding=invoiceRows.filter(r=>r.status!=='پرداخت شده').length;
 const titles:Record<string,string>={invoices:'شارژ ساختمان',payments:role==='resident'?'پرداخت‌های من':'دریافت‌های ثبت‌شده',receipts:'اعلام واریزی',repairs:'درخواست تعمیرات',notices:'اطلاعیه‌ها',general:'اخبار عمومی',rules:'قوانین آپارتمان‌نشینی',profile:'پروفایل'};
 const managerSections=['funds','balances','payments','receipts','expenses','charges','transfers','checks','reports','invoices'];
 const isResident=role==='resident';
 const page=tab==='overview'?'dashboard':tab==='units'?'units':tab==='receipts'?'receipts':tab==='staff'?'staff':managerSections.includes(tab)?'finance':['repairs','spaces','reservations','assets','services','contractors'].includes(tab)?'facilities':'communications';
 if(!role)return <main className="role-screen" dir="rtl"><div className="role-inner"><div className="role-brand"><span><Building2 size={34}/></span><b>آپارتمان‌یار</b><small>ورود مهمان</small></div><h1>نقش خود را انتخاب کنید</h1><div className="role-options"><button type="button" onClick={()=>setRole('manager')}><span className="role-tile-icon"><UsersRound size={28}/></span><span className="role-tile-title">مدیر ساختمان</span></button><button type="button" onClick={()=>setRole('resident')}><span className="role-tile-icon"><Home size={28}/></span><span className="role-tile-title">از اهالی ساختمان</span></button></div><button className="outline" onClick={onBack}>بازگشت</button></div></main>;
 return <main className="demo-app guest-shared resident-app" dir="rtl">
  <header className="resident-header"><div className="resident-brand"><span><Building2 size={23}/></span><div><b>آپارتمان‌یار</b><small>{isResident?'پنل اختصاصی ساکنین':'مدیریت ساختمان'}</small></div></div><div className="resident-header-actions"><button onClick={onBack}><LogOut size={18}/> خروج</button></div></header>
  <div className="guest-content">
  <div className="guest-toolbar">
   <p className="guest-access-note">{isResident?'حساب مهمان · فقط مشاهده اطلاعات':'مدیر مهمان · تغییرات فقط تا خروج یا بازخوانی صفحه می‌ماند'}</p>
   {!isResident&&<label className="guest-building-picker">ساختمان
    <select value={building} onChange={e=>setBuilding(e.target.value)}>
     {catalog.map(b=><option key={b.id} value={b.id}>{guestText(drafts[b.id]?.building.name??b.name)}</option>)}
    </select>
   </label>}
  </div>
  {edit&&!isResident&&<GuestEditor edit={edit} close={()=>setEdit(null)}/>}
  {feedback&&<p role="status">{feedback}</p>}
  {error&&<div role="alert" className="notice error">{error}<button className="outline" onClick={()=>setRetry(x=>x+1)}>تلاش مجدد</button></div>}{busy&&!data&&<p className="demo-loading">در حال دریافت اطلاعات ساختمان...</p>}
  {!busy&&!error&&(!catalog.length||(isResident&&!residentUnit))&&<p className="resident-empty">ساختمانی برای حساب مهمان در دسترس نیست.</p>}
  {data&&<Fragment key={data.building.id+tab}>{tab==='overview'&&<><HomeGreeting name={isResident?'آقای احمدی':managerName}/><BuildingCard name={guestText(data.building.name)} onClick={isResident?undefined:()=>setTab('units')} detail={isResident?'واحد '+fa(residentUnit?.number||0)+' · ساکن':fa(data.units.length)+' واحد · مدیر ساختمان'}/></>}{tab!=='overview'&&<div className="ref-page-head"><button type="button" aria-label="بازگشت به خانه" onClick={()=>setTab('overview')}><ArrowRight size={20}/></button><h1>{titles[tab]||visible.find(([id])=>id===tab)?.[1]||'اطلاعات ساختمان'}</h1></div>}{['notices','general','rules','messages','polls'].includes(tab)&&<BoardTabs active={tab} onSelect={setTab}/>}<nav className={tab==='overview'?'demo-tabs guest-desktop-tabs guest-home-tabs':'demo-tabs guest-desktop-tabs'} aria-label="بخش‌های ساختمان"><button className={tab==='overview'?'selected':''} aria-current={tab==='overview'?'page':undefined} onClick={()=>setTab('overview')}>خانه</button>{!isResident&&<button className={tab==='units'?'selected':''} aria-current={tab==='units'?'page':undefined} onClick={()=>setTab('units')}>واحدها</button>}{visible.map(([id,label])=><button key={id} className={tab===id?'selected':''} aria-current={tab===id?'page':undefined} onClick={()=>setTab(id)}>{label}</button>)}</nav>
  {!isResident&&['notices','rules','repairs','messages','spaces','contractors','assets','services'].includes(tab)&&
   <div className="guest-actions"><button className="primary" onClick={()=>editRecord({id:crypto.randomUUID(),title:'',detail:'',section:tab==='notices'?'announcements':tab,
    status:tab==='repairs'?'در حال بررسی':tab==='notices'?'منتشر شده':tab==='services'?'برنامه‌ریزی شده':'ثبت شده',amount:null,unit_id:null,responsibility:null},true)}>ثبت مورد جدید</button></div>}
  {tab==='overview'?<>{isResident?<MetricStrip items={[{label:'مجموع بدهی',value:money(Math.max(0,balance)),Icon:Wallet,tone:'rose',onClick:()=>setTab('invoices')},{label:'درخواست‌ها',value:fa(repairRows.filter(r=>!isComplete(r.status)).length)+' فعال',Icon:Wrench,onClick:()=>setTab('repairs')},{label:'اطلاعیه‌ها',value:fa(rows.filter(r=>r.section==='announcements').length)+' مورد',Icon:Bell,tone:'rose',onClick:()=>setTab('notices')}]}/>:<FinanceSummary transactions={rows.filter(r=>r.section==='expenses').map(r=>({id:r.id,amount:Number(r.amount||0),transaction_type:'expense'}))} cash={Number(data.building.opening_cash||0)+paid-expenses} debts={Object.fromEntries(data.units.map(u=>[u.id,rows.filter(r=>r.section==='balances'&&r.unit_id===u.id).reduce((n,r)=>n+Number(r.amount||0),0)]))} latest="شارژ ماه جاری" canManage onNavigate={v=>setTab(({ledger:'funds',payments:'payments',expenses:'expenses',periods:'charges',reports:'reports',invoices:'invoices',roleBalances:'balances'})[v])}/>}
  {!isResident&&<div className="guest-actions">
   <button className="outline" onClick={()=>setTab('profile')}>حساب کاربری</button>
   <button className="outline" onClick={()=>setEdit({title:'ویرایش ساختمان',fields:[['name','نام ساختمان','text',true],['address','نشانی','long']],
    values:{name:guestText(data.building.name),address:guestText(data.building.address)},save:v=>commit({...data,building:{...data.building,name:v.name,address:v.address}})})}>ویرایش ساختمان</button>
  </div>}
  <QuickActions items={[
   {label:'اعلام‌های واریزی',Icon:Wallet,onClick:()=>setTab('receipts')},
   {label:'درخواست تعمیرات',Icon:Wrench,onClick:()=>{setRepairFilter('all');setTab('repairs')}},
   {label:'اطلاعیه‌ها',Icon:Bell,onClick:()=>setTab('notices')},
   {label:isResident?'صورتحساب‌ها':'واحدها و ساکنین',Icon:isResident?ReceiptText:UsersRound,onClick:()=>setTab(isResident?'invoices':'units')}
  ]}/>
  {isResident&&<div className="resident-metrics ref-secondary-metrics">
   <div><span>اعتبار شما</span><b>{money(Math.max(0,-balance))}</b></div>
   <div><span>آخرین شارژ صادرشده</span><b>{money(Number(invoiceRows[0]?.amount||0))}</b></div>
  </div>}
  <div className="guest-dashboard">
   <section className="panel home-activity">
    <h2>آخرین تغییرات</h2>
    {activityRows.length?activityRows.map(r=>showRecord(r)):<p className="resident-empty">هنوز تغییری ثبت نشده است.</p>}
   </section>
   <section className="panel demo-quick">
    <h2>بخش‌های ساختمان</h2>
    {visible.map(([id,label])=><button type="button" key={id} className="outline" onClick={()=>setTab(id)}>
     {label}<ChevronLeft size={16} aria-hidden="true"/>
    </button>)}
   </section>
  </div>
  </>:tab==='units'&&!isResident?<section className="guest-record-list">
   {data.units.map(u=><DetailCard key={u.id} title={'واحد '+fa(u.number)} Icon={Home}
    meta={u.floor!=null?'طبقه '+fa(u.floor):undefined}>
    <dl className="ref-detail-fields">
     {u.area!=null&&<div><dt>مساحت</dt><dd>{fa(u.area)} متر مربع</dd></div>}
     {u.occupants!=null&&<div><dt>تعداد ساکنان</dt><dd>{fa(u.occupants)} نفر</dd></div>}
     {u.parking!=null&&<div><dt>تعداد پارکینگ</dt><dd>{fa(u.parking)}</dd></div>}
     {u.owner_label&&<div><dt>مالک</dt><dd>{guestText(u.owner_label)}</dd></div>}
     {u.tenant_label&&<div><dt>ساکن</dt><dd>{guestText(u.tenant_label)}</dd></div>}
    </dl>
   <button className="outline" onClick={()=>editUnit(u)}>ویرایش واحد</button>
   </DetailCard>)}
  </section>:tab==='profile'?<section className="ref-profile-card">
   <h2>حساب کاربری</h2><p>{isResident?'آقای احمدی':managerName}</p>
   <p>{guestText(data.building.name)}{isResident?' · واحد '+fa(residentUnit?.number||0):''}</p>
   {!isResident&&<button className="primary" onClick={()=>setEdit({title:'ویرایش پروفایل',fields:[['name','نام و نام خانوادگی','text',true]],values:{name:managerName},save:v=>setManagerName(v.name)})}>ویرایش پروفایل</button>}
   <button className="outline" onClick={()=>setTab('payments')}>تاریخچه پرداخت‌ها</button>
   <button className="outline" onClick={()=>setTab('receipts')}>اعلام واریزی‌ها</button>
   <button className="outline" onClick={onBack}>خروج از حساب</button>
  </section>:tab==='general'?<section className="ref-notice-list">
   <NoticeCard title="راهنمای اعلان‌های آپارتمان‌یار" body="برای دریافت اعلان‌های ساختمان، تنظیمات اعلان را از حساب خود بررسی کنید." kind="news"/>
  </section>:tab==='invoices'?<section className="guest-record-list">
   {isResident&&<>
    <ChargeCard balance={balance} detail={fa(outstanding)+' صورتحساب پرداخت‌نشده'} reportLabel="مشاهدهٔ اعلام‌های واریزی" onReport={()=>setTab('receipts')}/>
    <div className="ref-charge-summary">
     <div><span>مجموع صورتحساب‌ها</span><b>{money(invoiceRows.reduce((n,r)=>n+Number(r.amount||0),0))}</b></div>
     <div><span>مجموع پرداخت‌های ثبت‌شده</span><b>{money(paid)}</b></div>
    </div>
   </>}
   {invoiceRows.length?invoiceRows.map(r=>showRecord(r,true)):<p className="resident-empty">صورتحسابی ثبت نشده است.</p>}
  </section>:tab==='repairs'?<section className="guest-record-list">
   <div className="ref-repair-tabs" aria-label="فیلتر درخواست‌ها">
    {([['all','همه'],['active','در حال انجام'],['completed','تکمیل شده']] as const).map(([id,label])=>
     <button type="button" key={id} aria-pressed={repairFilter===id} onClick={()=>setRepairFilter(id)}>{label}</button>)}
   </div>
   {matchingRepairs.length?matchingRepairs.map(r=><RepairRow key={r.id} title={guestText(r.title)}
    description={guestText(r.detail)} status={guestText(r.status)} complete={isComplete(r.status)} meta={unitLabel(r)}>{editButton(r)}</RepairRow>):
    <p className="resident-empty">{repairRows.length?'درخواستی با این وضعیت پیدا نشد.':'درخواستی برای تعمیر ثبت نشده است.'}</p>}
  </section>:tab==='notices'||tab==='rules'?<>
   {tab==='rules'&&<ApartmentRules/>}
   <section className="ref-notice-list">
    {rows.filter(r=>r.section===(tab==='notices'?'announcements':'rules')).map(r=>
     isResident?<NoticeCard key={r.id} title={guestText(r.title)} body={guestText(r.detail)} kind={tab==='rules'?'rules':'notice'}/>:showRecord(r))}
    {tab==='notices'&&!rows.some(r=>r.section==='announcements')&&<p className="resident-empty">اطلاعیه‌ای منتشر نشده است.</p>}
   </section>
  </>:<section className="guest-record-list">
   {sectionRows.length?sectionRows.map(r=>showRecord(r)):<p className="resident-empty">هنوز موردی در این بخش ثبت نشده است.</p>}
  </section>}</Fragment>}
 </div>
 {data&&(isResident?<ResidentBottom page={guestPage} onSelect={selectResidentPage}/>:<MobileNavigation onProfile={()=>setTab('profile')} profileActive={tab==='profile'} page={page} canManage canFinance appAdmin={false} onPage={p=>{setTab(({dashboard:'overview',units:'units',finance:'balances',receipts:'receipts',staff:'staff',communications:'notices',facilities:'repairs'})[p])}} onInvoices={()=>setTab('invoices')} invoicesActive={tab==='invoices'} onResident={()=>{setRole('resident');setBuilding(catalog[0]?.id||'');setData(null);setTab('overview')}} onAdmin={()=>{}} onLogout={onBack}/>)}
 </main>
}
