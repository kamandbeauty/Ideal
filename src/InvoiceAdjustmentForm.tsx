import {friendlyError} from './friendlyError';
import {confirmAction} from './confirmAction';
import {useEffect,useRef,useState} from 'react';
import type {FormEvent} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {amountText,todayTehran} from './billingLabels';

type Invoice={id:string;principal:number;discount:number;penalty:number;paid_amount:number;due_on?:string};
type Entry={id:string;before_discount:number;after_discount:number;before_penalty:number;after_penalty:number;reason:string;created_at:string};
const date=(s:string)=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{year:'numeric',month:'long',day:'numeric',hour:'2-digit',minute:'2-digit'}).format(new Date(s));
const errorText=(e:unknown)=>friendlyError(e);
export function calculateDebtPenalty(invoice:{principal:number;discount:number;paid_amount:number;due_on?:string},rate:number,grace:number,cap:number,today:string){
 const [p,d,paid]=[invoice.principal,invoice.discount,invoice.paid_amount].map(Number);const bp=Math.round(rate*100);
 if(![p,d,paid,grace,cap,bp].every(Number.isSafeInteger)||p<0||d<0||d>p||paid<0||grace<0||grace>365||cap<0||cap>1e12||rate<0||rate>100||Math.abs(bp/100-rate)>1e-8||!invoice.due_on)throw Error('نرخ، سقف یا مهلت جریمه معتبر نیست.');
 const days=(Date.parse(today+'T00:00:00Z')-Date.parse(invoice.due_on+'T00:00:00Z'))/86400000;
 if(!Number.isFinite(days)||days<=grace)throw Error('مهلت پرداخت یا دوره ارفاق هنوز تمام نشده است.');
 const unpaid=Math.max(0,p-d-paid);const value=Number((BigInt(unpaid)*BigInt(bp)+5000n)/10000n);return Math.min(value,cap);
}

export default function InvoiceAdjustmentForm({db,buildingId,invoice,onSaved}:{db:SupabaseClient;buildingId:string;invoice:Invoice;onSaved:()=>void}){
 const [history,setHistory]=useState<Entry[]>([]),[busy,setBusy]=useState(false),[error,setError]=useState(''),[success,setSuccess]=useState('');
 const [discountValue,setDiscountValue]=useState(Number(invoice.discount)),[penaltyValue,setPenaltyValue]=useState(Number(invoice.penalty)),[rate,setRate]=useState(2),[grace,setGrace]=useState(0),[cap,setCap]=useState(1000000000000);
 const request=useRef<{signature:string;key:string}|null>(null);
 useEffect(()=>{let live=true;db.from('invoice_adjustments').select('id,before_discount,after_discount,before_penalty,after_penalty,reason,created_at').eq('building_id',buildingId).eq('invoice_id',invoice.id).order('created_at',{ascending:false}).range(0,49).then(({data,error})=>{if(!live)return;if(error)setError(error.message);else setHistory((data||[]) as Entry[])});return()=>{live=false}},[db,buildingId,invoice.id]);
 async function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();const form=e.currentTarget,f=new FormData(form),discount=Number(f.get('discount')),penalty=Number(f.get('penalty')),reason=String(f.get('reason')||'').trim();const total=invoice.principal-discount+penalty;
  if(!Number.isSafeInteger(discount)||discount<0||discount>invoice.principal||!Number.isSafeInteger(penalty)||penalty<0||total>1e12||total<invoice.paid_amount||!reason){setError('مبلغ تخفیف و جریمه را بررسی کنید؛ جمع نهایی نباید کمتر از پرداخت‌های ثبت‌شده باشد.');return}
  const args={b:buildingId,invoice_id:invoice.id,new_discount:discount,new_penalty:penalty,reason};const signature=JSON.stringify(args);if(request.current?.signature!==signature)request.current={signature,key:crypto.randomUUID()};
  if(!await confirmAction('اصلاح تخفیف و جریمه با سابقهٔ حسابداری ثبت شود؟'))return;setBusy(true);setError('');setSuccess('');try{const {error}=await db.rpc('adjust_invoice',{...args,request_id:request.current.key});if(error)throw error;request.current=null;setSuccess('اصلاح صورتحساب ثبت شد.');form.reset();onSaved()}catch(e){setError(errorText(e))}finally{setBusy(false)}
 }
 return <section className="billing-item"><h3>تعدیل صورتحساب</h3><p>تخفیف و جریمه با مبلغ جدید ثبت می‌شوند و تغییر قبلی در سوابق می‌ماند.</p><form className="finance-form" onSubmit={submit}><div className="form-grid"><label>تخفیف (تومان)<input name="discount" type="number" min="0" max={invoice.principal} step="1" value={discountValue} onChange={e=>setDiscountValue(Number(e.target.value))} required/></label><label>جریمه (تومان)<input name="penalty" type="number" min="0" max="1000000000000" step="1" value={penaltyValue} onChange={e=>setPenaltyValue(Number(e.target.value))} required/></label></div><details><summary>محاسبه جریمه درصدی بدهی</summary><p>جریمه بر مانده اصل شارژ پس از تخفیف و پرداخت ثبت‌شده محاسبه می‌شود؛ جریمه قبلی به پایه اضافه نمی‌شود. نتیجه جایگزین مبلغ جریمه است، نه جریمه جدید روی جریمه قبلی.</p><div className="form-grid"><label>نرخ جریمه (درصد)<input type="number" min="0" max="100" step="0.01" value={rate} onChange={e=>setRate(Number(e.target.value))}/></label><label>مهلت ارفاق (روز)<input type="number" min="0" max="365" value={grace} onChange={e=>setGrace(Number(e.target.value))}/></label><label>سقف (تومان)<input type="number" min="0" max="1000000000000" step="1" value={cap} onChange={e=>setCap(Number(e.target.value))}/></label></div><button type="button" className="outline" onClick={()=>{try{setPenaltyValue(calculateDebtPenalty({...invoice,discount:discountValue},rate,grace,cap,todayTehran()));setError('')}catch(e){setError(errorText(e))}}}>محاسبه و درج مبلغ جریمه</button></details><label>علت اصلاح<input name="reason" maxLength={500} required/></label><button className="primary" disabled={busy}>ثبت اصلاح صورتحساب</button></form>{error&&<p role="alert">{error}</p>}{success&&<p role="status">{success}</p>}{history.length>0&&<details><summary>سوابق تعدیل ({history.length})</summary>{history.map(x=><article className="finance-row" key={x.id}><div><b>{date(x.created_at)}</b><p>{x.reason}</p></div><small>تخفیف {amountText(x.before_discount)} ← {amountText(x.after_discount)} · جریمه {amountText(x.before_penalty)} ← {amountText(x.after_penalty)}</small></article>)}</details>}</section>;
}
