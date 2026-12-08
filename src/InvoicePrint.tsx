import PrintSheet from './PrintSheet';
import {useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import type {ChargeLine} from './billingLabels';
import {categories,responsibilities} from './billingLabels';
import {DocumentHeader,DocumentEnd,PrintFormatSelect,defaultPrintProfile,loadPrintProfile,documentLink,type PrintFormat,type PrintProfile} from './PrintProfile';
import './invoice-print.css';

export type PrintableInvoice={id:string;building_id:string;invoice_number:string;period_title:string;principal:number;discount:number;penalty:number;previous_debt:number;paid_amount:number;issued_on:string;due_on:string;status:string;responsibility:'owner'|'resident'};
const fa=(v:number|string)=>new Intl.NumberFormat('fa-IR').format(Number(v));
const amount=(v:number)=>`${fa(v)} تومان`;
const day=(v:string)=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'long',day:'numeric',timeZone:'Asia/Tehran'}).format(new Date(v.length===10?v+'T12:00:00':v));
const status:Record<string,string>={draft:'پیش‌نویس',issued:'صادر شده',partially_paid:'پرداخت جزئی',paid:'پرداخت شده',overdue:'سررسید گذشته',cancelled:'لغو شده'};

export default function InvoicePrint({db,invoice,buildingName,unitNumber}:{db:SupabaseClient;invoice:PrintableInvoice;buildingName:string;unitNumber:string}){
 const [format,setFormat]=useState<PrintFormat>('a4'),[profile,setProfile]=useState<PrintProfile>(defaultPrintProfile),[notes,setNotes]=useState<string|undefined>();
 const [preview,setPreview]=useState(false),[qrUrl,setQrUrl]=useState<string|undefined>();
 const [rentCredits,setRentCredits]=useState<{kind:string;amount:number;applied:number}[]>([]);
 const [lines,setLines]=useState<ChargeLine[]>([]);const [printing,setPrinting]=useState(false);const [busy,setBusy]=useState(false);const [error,setError]=useState('');

 async function prepare(openPreview=false){
  setBusy(true);setError('');setPreview(false);
  try{
   const [result,rental,identity,note]=await Promise.all([db.rpc('invoice_charge_lines',{b:invoice.building_id,invoice:invoice.id}),db.rpc('invoice_rental_credits',{b:invoice.building_id,invoice:invoice.id}),loadPrintProfile(db,invoice.building_id),db.from('invoice_print_notes').select('notes').eq('building_id',invoice.building_id).eq('invoice_id',invoice.id).maybeSingle()]);const {data,error}=result;
   if(note.error)throw note.error;setProfile(identity);setNotes(note.data?.notes);
   if(error||rental.error)throw error||rental.error;setRentCredits(rental.data||[]);
   if(!Array.isArray(data)||data.some(x=>!Number.isSafeInteger(Number(x.amount))||!Number.isSafeInteger(Number(x.total))))throw new Error('ریز اقلام صورتحساب معتبر نیست.');
   setQrUrl(identity.show_qr?documentLink(invoice.building_id,invoice.id):undefined);setLines(data as ChargeLine[]);if(openPreview)setPreview(true);else setPrinting(true);
  }catch(e){setError(e&&typeof e==='object'&&'message' in e?String(e.message):'آماده‌سازی نسخه چاپی ممکن نشد.');}
  finally{setBusy(false)}
 }
 const remaining=Math.max(0,Number(invoice.principal)-Number(invoice.discount)+Number(invoice.penalty)-Number(invoice.paid_amount));
 const sheet=<article className="invoice-print-sheet" dir="rtl" aria-label="صورتحساب قابل چاپ">
   <DocumentHeader buildingName={buildingName} title="فاکتور شارژ ماهانه" number={invoice.invoice_number} profile={profile}/>
   <section className="invoice-print-meta"><div><small>ساختمان</small><b>{buildingName||'—'}</b></div><div><small>واحد</small><b>{unitNumber||'—'}</b></div><div><small>حساب</small><b>{invoice.responsibility==='owner'?'مالک':'ساکن'}</b></div><div><small>دوره</small><b>{invoice.period_title}</b></div><div><small>تاریخ صدور</small><b>{day(invoice.issued_on)}</b></div><div><small>سررسید</small><b>{day(invoice.due_on)}</b></div></section>
   
   {lines.length>0&&<section className="invoice-print-lines"><h2>ریز اقلام و سهم واحد</h2><table className="invoice-print-table"><thead><tr><th>عنوان هزینه</th><th>نوع هزینه</th><th>مسئولیت</th><th>سهم این واحد</th></tr></thead><tbody>{lines.map((line,index)=><tr key={index}><td>{line.title}{line.note&&<small className="invoice-print-note">{line.note}</small>}</td><td>{categories[line.category]||line.category}</td><td>{responsibilities[line.responsibility]||line.responsibility}</td><td>{amount(Number(line.amount))}</td></tr>)}</tbody></table></section>}
   <section className="invoice-print-lines"><h2>خلاصه مالی و تعدیلات</h2><table className="invoice-print-table"><thead><tr><th>شرح</th><th>مبلغ</th></tr></thead><tbody>
    <tr><td>مبلغ شارژ</td><td>{amount(Number(invoice.principal))}</td></tr>
    <tr><td>تخفیف</td><td>− {amount(Number(invoice.discount))}</td></tr>
    <tr><td>جریمه</td><td>{amount(Number(invoice.penalty))}</td></tr>
    <tr><td>پرداخت و اعتبار تخصیص‌یافته</td><td>− {amount(Number(invoice.paid_amount))}</td></tr>
    {Number(invoice.previous_debt)>0&&<tr><td>بدهی قبلی هنگام صدور (اطلاع‌رسانی)</td><td>{amount(Number(invoice.previous_debt))}</td></tr>}
   </tbody></table></section>
   {rentCredits.length>0&&<section><h2>اعتبار اجاره واگذارکننده</h2><table className="invoice-print-table"><thead><tr><th>نوع اجاره</th><th>کل اعتبار</th><th>کسر از این فاکتور</th></tr></thead><tbody>{rentCredits.map((r,i)=><tr key={i}><td>{r.kind==='parking'?'پارکینگ':'انباری'}</td><td>{amount(Number(r.amount))}</td><td>{amount(Number(r.applied))}</td></tr>)}</tbody></table><p>اعتبار کسرشده در پرداخت و اعتبار تخصیص‌یافته منظور شده و دوباره کسر نمی‌شود؛ مازاد اعتبار در حساب مالک حفظ می‌شود.</p></section>}<section className="invoice-print-total"><div><small>مانده این صورتحساب</small><strong>{amount(remaining)}</strong></div><span>{status[invoice.status]||invoice.status}</span></section><DocumentEnd profile={profile} notes={notes} url={qrUrl}/><footer className="invoice-print-footer"><span>این صورتحساب توسط سامانهٔ آپارتمان‌یار صادر شده است.</span><span>مبالغ به تومان</span></footer>
  </article>;
 return <>
 <PrintFormatSelect value={format} onChange={setFormat} disabled={busy||printing}/><button type="button" className="outline invoice-print-button" disabled={busy||printing} onClick={()=>void prepare(true)}>پیش‌نمایش فاکتور</button><button type="button" className="outline invoice-print-button" disabled={busy||printing} onClick={()=>void prepare(false)}>{busy?'آماده‌سازی...':'چاپ / ذخیره PDF'}</button>
 {error&&<small className="invoice-print-error" role="alert">{error}</small>}
 {preview&&<section className="invoice-preview-wrap"><div className="dialog-actions"><button type="button" className="primary" disabled={printing||busy} onClick={()=>void prepare(false)}>چاپ همین قالب</button><button type="button" className="outline" onClick={()=>setPreview(false)}>بستن پیش‌نمایش</button></div><div className={'invoice-preview print-'+format}>{sheet}</div></section>}
 {printing&&<PrintSheet format={format} title={"صورتحساب "+invoice.invoice_number} onDone={()=>setPrinting(false)} onError={()=>{setPrinting(false);setError("چاپ در این دستگاه ممکن نشد.")}}>{sheet}</PrintSheet>}
 </>;
}
