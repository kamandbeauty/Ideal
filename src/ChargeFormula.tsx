import {useState} from 'react';
import {amountText,categories} from './billingLabels';
import type {BillingUnit} from './billingLabels';
import type {Item} from './DetailedChargeForm';
export type Formula={fixed:number;area:number;people:number;parking:number;storage:number};
export function formulaCharges(units:BillingUnit[],f:Formula){
 if(!Object.values(f).every(n=>Number.isSafeInteger(n)&&n>=0&&n<=1e12)||!units.length)throw Error('ضرایب صحیح و نامنفی وارد کنید.');
 const rows=units.map(u=>{
  const metrics=[Number(u.area??0),Number(u.occupants??0),Number(u.parking??0),Number(u.storage??0)];
  if(metrics.some(n=>!Number.isFinite(n)||n<0))throw Error('مشخصات واحد معتبر نیست.');
  const raw=f.fixed+f.area*metrics[0]+f.people*metrics[1]+f.parking*metrics[2]+f.storage*metrics[3];
  const amount=Math.round(raw);
  if(!Number.isSafeInteger(amount)||amount<0||amount>1e12)throw Error('مبلغ محاسبه شده خارج از محدوده است.');
  return {id:u.id,amount};
 });
 const total=rows.reduce((n,r)=>n+r.amount,0);if(!Number.isSafeInteger(total)||total<=0||total>1e12)throw Error('مجموع شارژ معتبر نیست.');
 return rows;
}
export default function ChargeFormula({units,busy,onAdd}:{units:BillingUnit[];busy:boolean;onAdd:(items:Item[])=>void}){
 const [title,setTitle]=useState(''),[category,setCategory]=useState('monthly'),[role,setRole]=useState<'resident'|'owner'>('resident'),[f,setF]=useState<Formula>({fixed:0,area:0,people:0,parking:0,storage:0}),[preview,setPreview]=useState<Item[]|null>(null),[error,setError]=useState('');
 function calculate(){setPreview(null);setError('');try{if(!title.trim())throw Error('عنوان شارژ لازم است.');const charges=formulaCharges(units,f).filter(r=>r.amount>0);const note='فرمول: ثابت '+f.fixed+' + متراژ × '+f.area+' + نفرات × '+f.people+' + پارکینگ × '+f.parking+' + انباری × '+f.storage;const groups=new Map<number,string[]>();for(const r of charges)groups.set(r.amount,[...(groups.get(r.amount)||[]),r.id]);const items=Array.from(groups,([amount,ids])=>({title:title.trim(),category,note,responsibility:role,method:'equal',amount:amount*ids.length,units:ids.sort()}));if(items.length>50)throw Error('بیش از ۵۰ سهم متفاوت؛ واحدها را در چند دوره جداگانه ثبت کنید.');setPreview(items)}catch(e){setError(e instanceof Error?e.message:'محاسبه انجام نشد.')}}
 return <details className="panel utility-charge"><summary>محاسبه شارژ با فرمول اختصاصی</summary><p>سهم واحد = مبلغ ثابت + متراژ × نرخ هر متر + نفرات × نرخ هر نفر + پارکینگ × نرخ هر پارکینگ + انباری × نرخ هر انباری. همه نرخ‌ها به تومان است. مبالغ نهایی هر واحد به نزدیک‌ترین تومان گرد می‌شود.</p><div className="form-grid"><label>عنوان<input value={title} maxLength={120} onChange={e=>{setTitle(e.target.value);setPreview(null)}}/></label><label>دسته<select value={category} onChange={e=>{setCategory(e.target.value);setPreview(null)}}>{Object.entries(categories).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label><label>مسئول پرداخت<select value={role} onChange={e=>{setRole(e.target.value as typeof role);setPreview(null)}}><option value="resident">ساکن</option><option value="owner">مالک</option></select></label>{([['fixed','مبلغ ثابت هر واحد'],['area','نرخ هر متر مربع'],['people','نرخ هر نفر'],['parking','نرخ هر پارکینگ'],['storage','نرخ هر انباری']] as const).map(([k,label])=><label key={k}>{label}<input type="number" min="0" max="1000000000000" step="1" value={f[k]} onChange={e=>{setF(p=>({...p,[k]:Number(e.target.value)}));setPreview(null)}}/></label>)}</div><button type="button" className="outline" disabled={busy||!units.length} onClick={calculate}>محاسبه فرمول</button>{error&&<p role="alert">{error}</p>}{preview&&<><div className="table-scroll"><table><thead><tr><th>واحد</th><th>سهم</th></tr></thead><tbody>{preview.flatMap(r=>(r.units||[]).map(id=><tr key={id}><td>{units.find(u=>u.id===id)?.number}</td><td>{amountText(r.amount/(r.units?.length||1))}</td></tr>))}</tbody></table></div><p>جمع: {amountText(preview.reduce((n,r)=>n+r.amount,0))}</p><button className="primary" type="button" disabled={busy} onClick={()=>{onAdd(preview);setPreview(null)}}>افزودن به شارژ تفصیلی</button></>}</details>
}
