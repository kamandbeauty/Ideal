import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import InvoicePrint,{type PrintableInvoice} from './InvoicePrint';
import InvoiceLines from './InvoiceLines';
import FinancialPrint from './FinancialPrint';
import {amountText} from './billingLabels';
import {toJalali} from './JalaliDateField';
export type DocumentTarget={kind:'charge'|'trade';building:string;id:string};
const uuid=/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
export function getDocumentTarget(search=location.search):DocumentTarget|null{
 const p=new URLSearchParams(search),kind=p.get('document'),building=p.get('building'),id=p.get('id');
 return (kind==='charge'||kind==='trade')&&building&&id&&uuid.test(building)&&uuid.test(id)?{kind,building,id}:null;
}
type Trade={id:string;kind:'purchase'|'sale';document_no:string;counterparty:string;issued_on:string;total:number;discount:number;notes:string;lines:{title:string;quantity:number;unit_price:number}[]};
type Loaded={buildingName:string;invoice?:PrintableInvoice;unitNumber?:string;trade?:Trade};
export default function DocumentViewer({db,target,onClose,onLogout}:{db:SupabaseClient;target:DocumentTarget;onClose:()=>void;onLogout:()=>void}){
 const [result,setResult]=useState<Loaded|null>(null),[loading,setLoading]=useState(true),[error,setError]=useState('');
 useEffect(()=>{let active=true;setLoading(true);setError('');setResult(null);void(async()=>{try{
 const {data:building,error:be}=await db.from('buildings').select('name').eq('id',target.building).maybeSingle();
 if(be||!building)throw Error('Document unavailable');
 if(target.kind==='trade'){
  const {data,error}=await db.from('trade_invoices').select('id,kind,document_no,counterparty,issued_on,total,discount,notes,lines').eq('building_id',target.building).eq('id',target.id).maybeSingle();
  if(error||!data)throw Error('Document unavailable');
  if(active)setResult({buildingName:building.name,trade:data as Trade});
 }else{
  const {data,error}=await db.from('invoices').select('id,building_id,unit_id,period_id,invoice_number,principal,discount,penalty,previous_debt,paid_amount,issued_on,due_on,status,responsibility').eq('building_id',target.building).eq('id',target.id).not('status','in','(draft,cancelled)').maybeSingle();
  if(error||!data)throw Error('Document unavailable');
  const [unit,period]=await Promise.all([db.from('units').select('number').eq('building_id',target.building).eq('id',data.unit_id).maybeSingle(),db.from('charge_periods').select('title').eq('building_id',target.building).eq('id',data.period_id).maybeSingle()]);
  if(unit.error||!unit.data)throw Error('Document unavailable');
  let title=period.data?.title;
  if(!title){const resident=await db.rpc('resident_invoices',{b:target.building,u:data.unit_id});if(resident.error)throw resident.error;title=resident.data?.find((i:{id:string})=>i.id===target.id)?.period_title;}
  if(!title)throw Error('Document unavailable');
  if(active)setResult({buildingName:building.name,unitNumber:unit.data.number,invoice:{...data,period_title:title} as PrintableInvoice});
 }
 }catch{if(active)setError('سند پیدا نشد یا حساب شما مجوز مشاهده آن را ندارد.')}finally{if(active)setLoading(false)}})();return()=>{active=false}},[db,target.building,target.id,target.kind]);
 const i=result?.invoice,t=result?.trade;
 return <main className="document-viewer panel" dir="rtl"><div className="panel-head"><h2>مشاهده سند مالی</h2><button className="outline" type="button" onClick={onClose}>بازگشت به برنامه</button></div>{loading?<p>در حال بررسی دسترسی...</p>:error?<><p role="alert">{error}</p><button className="outline" onClick={onLogout}>ورود با حساب دیگر</button></>:result&&<><h3>{result.buildingName}</h3>{i&&<><p>واحد {result.unitNumber} · {i.responsibility==='owner'?'مالک':'ساکن'}</p><p>{i.period_title} · {i.invoice_number}</p><p>سررسید: {toJalali(i.due_on)}</p><p>مانده صورتحساب: {amountText(Math.max(0,Number(i.principal)-Number(i.discount)+Number(i.penalty)-Number(i.paid_amount)))}</p><InvoiceLines db={db} buildingId={target.building} invoiceId={i.id}/><InvoicePrint db={db} invoice={i} buildingName={result.buildingName} unitNumber={result.unitNumber||''}/></>}{t&&<><h3>{t.kind==='purchase'?'فاکتور خرید':'فاکتور فروش'} · {t.document_no}</h3><p>{t.counterparty} · {toJalali(t.issued_on)}</p><div className="table-scroll"><table><thead><tr><th>شرح</th><th>تعداد</th><th>فی</th></tr></thead><tbody>{t.lines.map((l,n)=><tr key={n}><td>{l.title}</td><td>{l.quantity}</td><td>{amountText(l.unit_price)}</td></tr>)}</tbody></table></div><p>مبلغ نهایی: {amountText(t.total)}</p><FinancialPrint title={t.kind==='purchase'?'فاکتور خرید':'فاکتور فروش'} number={t.document_no} buildingName={result.buildingName} db={db} buildingId={target.building} tradeId={t.id}><p>{t.counterparty} · {toJalali(t.issued_on)}</p><table className="invoice-print-table"><thead><tr><th>شرح</th><th>تعداد</th><th>فی</th><th>جمع</th></tr></thead><tbody>{t.lines.map((l,n)=><tr key={n}><td>{l.title}</td><td>{l.quantity}</td><td>{amountText(l.unit_price)}</td><td>{amountText(l.quantity*l.unit_price)}</td></tr>)}</tbody></table><p>تخفیف: {amountText(t.discount)}</p><section className="invoice-print-total"><strong>{amountText(t.total)}</strong></section><p>{t.notes}</p></FinancialPrint></>}</>}</main>
}
