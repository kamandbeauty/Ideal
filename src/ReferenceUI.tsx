import type {ReactNode} from 'react';
import {Building2,ChevronDown,ChevronLeft,Wallet,Wrench,Bell,ReceiptText,UsersRound,UserRound,Home,CalendarDays,CheckCircle2,Clock3,Coins,Megaphone,BookOpen} from 'lucide-react';
import type {LucideIcon} from 'lucide-react';
import './reference-ui.css';

export const residentMenu = [
 {id:'home',label:'خانه',Icon:Home},
 {id:'communications',label:'اطلاعیه‌ها',Icon:Bell},
 {id:'invoices',label:'شارژ',Icon:Wallet},
 {id:'facilities',label:'تعمیرات',Icon:Wrench},
 {id:'profile',label:'پروفایل',Icon:UserRound}
] as const;
export type ResidentPage=typeof residentMenu[number]['id'];
export const persianNumber=(n:number)=>new Intl.NumberFormat('fa-IR').format(n);
export const toman=(n:number)=>persianNumber(n)+' تومان';

export function BuildingCard({name,detail,onClick}:{name:string;detail:string;onClick?:()=>void}){
 const body=<><div className="ref-building-copy"><span>ساختمان شما</span><h2>{name}</h2><p>{detail}</p></div><div className="ref-building-art" aria-hidden="true"/>{onClick&&<ChevronDown className="ref-building-chevron" size={18}/>}</>;
 return onClick?<button type="button" className="ref-building" onClick={onClick}>{body}</button>:<section className="ref-building">{body}</section>;
}
type Metric={label:string;value:ReactNode;detail?:string;Icon:LucideIcon;tone?:'mint'|'rose'|'neutral';onClick?:()=>void};
export function MetricStrip({items}:{items:Metric[]}){
 return <div className="ref-metrics">{items.map(({label,value,detail,Icon,tone='mint',onClick})=>{
 const body=<><span className="ref-metric-icon"><Icon size={19}/></span><span className="ref-metric-label">{label}</span><strong>{value}</strong>{detail&&<small>{detail}</small>}</>;
 return onClick?<button type="button" key={label} className={'ref-metric '+tone} onClick={onClick}>{body}</button>:<div key={label} className={'ref-metric '+tone}>{body}</div>;
 })}</div>;
}
export type QuickAction={label:string;Icon:LucideIcon;onClick:()=>void};
export function QuickActions({items}:{items:QuickAction[]}){
 return <section className="ref-quick"><h2>دسترسی سریع</h2><div className="ref-quick-grid">{items.map(({label,Icon,onClick})=><button type="button" key={label} onClick={onClick}><span><Icon size={23}/></span>{label}</button>)}</div></section>;
}
export function ResidentBottom({page,onSelect}:{page:ResidentPage|'payments';onSelect:(page:ResidentPage)=>void}){
 return <nav className="ref-bottom" aria-label="منوی اصلی ساکنین">{residentMenu.map(({id,label,Icon})=>{const current=id===page||id==='invoices'&&page==='payments';return <button key={id} type="button" aria-current={current?'page':undefined} className={current?'current':''} onClick={()=>onSelect(id)}><Icon size={23} strokeWidth={current?2.4:1.75}/><span>{label}</span></button>})}</nav>;
}
export function ChargeCard({balance,detail,onReport,reportLabel='اعلام واریزی و ارسال فیش'}:{balance:number;detail?:string;onReport:()=>void;reportLabel?:string}){
 return <section className="ref-charge-card"><div className="ref-charge-copy"><span>مجموع بدهی شما</span><strong>{toman(Math.max(0,balance))}</strong>{detail&&<small>{detail}</small>}</div><div className="ref-coins" aria-hidden="true"><Coins size={48} strokeWidth={1.2}/></div><button type="button" onClick={onReport}><ReceiptText size={19}/> {reportLabel}</button></section>;
}
export function InvoiceRow({title,amount,detail,paid,status,onClick}:{title:string;amount:number;detail?:string;paid:boolean;status:string;onClick?:()=>void}){
 const body=<><span className={'ref-invoice-icon '+(paid?'paid':'due')}>{paid?<CheckCircle2 size={22}/>:<Clock3 size={22}/>}</span><span className="ref-row-copy"><b>{title}</b><strong>{toman(amount)}</strong>{detail&&<small>{detail}</small>}</span><span className={'ref-pill '+(paid?'paid':'due')}>{status}</span>{onClick&&<ChevronLeft className="ref-row-chevron" size={16}/>}</>;
 return onClick?<button type="button" className="ref-invoice-row" onClick={onClick}>{body}</button>:<article className="ref-invoice-row">{body}</article>;
}
type DetailCardProps={
 title:string; meta?:string; badge?:ReactNode; Icon?:LucideIcon;
 heading?:boolean; children:ReactNode;
};

export function DetailCard({title,meta,badge,Icon,heading=false,children}:DetailCardProps){
 return <details className="ref-disclosure">
  <summary className="ref-disclosure-summary">
   {Icon&&<span className="ref-disclosure-icon"><Icon size={20} aria-hidden="true"/></span>}
   <span className="ref-disclosure-copy">
    <strong role={heading?'heading':undefined} aria-level={heading?3:undefined}>{title}</strong>
    {meta&&<small>{meta}</small>}
   </span>
   {badge&&<span className="ref-disclosure-badge">{badge}</span>}
   <ChevronDown className="ref-disclosure-chevron" size={18} aria-hidden="true"/>
  </summary>
  <div className="ref-disclosure-body">{children}</div>
 </details>;
}

export function NoticeCard({title,body,date,kind='notice'}:{title:string;body:string;date?:string;kind?:'notice'|'rules'|'news'}){
 const Icon=kind==='rules'?BookOpen:kind==='news'?UsersRound:Megaphone;
 const label=kind==='rules'?'قوانین ساختمان':kind==='news'?'خبر عمومی':'اطلاعیه ساختمان';
 return <DetailCard title={title} heading Icon={Icon} meta={date||label}>
  <p>{body}</p>
 </DetailCard>;
}

export function RepairRow({title,description,date,status,complete=false,response,meta,children}:{
 title:string;description:string;date?:string;status:string;complete?:boolean;
 response?:string;meta?:string;children?:ReactNode;
}){
 return <DetailCard title={title} Icon={Wrench} meta={meta||date}
  badge={<span className={'ref-pill '+(complete?'paid':'pending')}>{status}</span>}>
  <dl className="ref-detail-fields">
   <div className="ref-detail-long"><dt>شرح درخواست</dt><dd>{description||'شرحی ثبت نشده است.'}</dd></div>
   <div><dt>وضعیت</dt><dd>{status}</dd></div>
   {date&&<div><dt>تاریخ ثبت</dt><dd>{date}</dd></div>}
   {meta&&<div><dt>محل درخواست</dt><dd>{meta}</dd></div>}
   {response&&<div className="ref-detail-long"><dt>پاسخ مدیر</dt><dd>{response}</dd></div>}
  </dl>
  {children}
 </DetailCard>;
}
