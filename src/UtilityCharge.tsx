import {useState} from 'react';
import {allocateCharge,meterWeight,readingThousandths} from './chargeAllocation';
import {amountText,categories} from './billingLabels';
import type {BillingUnit} from './billingLabels';
import type {Item} from './DetailedChargeForm';

type Mode='meter'|'equal'|'floor';
type Reading={previous:string;current:string;weight:string};
export default function UtilityCharge({units,onAdd,busy}:{units:BillingUnit[];onAdd:(items:Item[])=>void;busy:boolean}){
 const [mode,setMode]=useState<Mode>('meter'),[category,setCategory]=useState('water'),[title,setTitle]=useState(''),[amount,setAmount]=useState(''),[responsibility,setResponsibility]=useState<'resident'|'owner'>('resident');
 const [readings,setReadings]=useState<Record<string,Reading>>({}),[preview,setPreview]=useState<Item[]|null>(null),[error,setError]=useState('');
 const get=(id:string)=>readings[id]||{previous:'',current:'',weight:'1'};
 function update(id:string,key:keyof Reading,value:string){setReadings(p=>({...p,[id]:{...get(id),[key]:value}}));setPreview(null)}
 function calculate(){
  setError('');setPreview(null);
  try{
   if(!title.trim())throw Error('عنوان قبض را وارد کنید.');
   const shares=allocateCharge(Number(amount),units.map(u=>({id:u.id,weight:mode==='meter'?meterWeight(get(u.id).previous,get(u.id).current):mode==='floor'?readingThousandths(get(u.id).weight):1})));
   const items:Item[]=shares.filter(r=>r.amount>0).map(r=>({title:title.trim(),category,responsibility,method:'equal',amount:r.amount,units:[r.id],note:mode==='meter'?'کنتور قبلی: '+get(r.id).previous+'؛ جدید: '+get(r.id).current:mode==='floor'?'ضریب طبقه: '+get(r.id).weight:'تقسیم مساوی'}));
   setPreview(items);
  }catch(e){setError(e instanceof Error?e.message:'محاسبه ممکن نیست.')}
 }
 return <details className="panel utility-charge"><summary>محاسبه و تقسیم قبوض مشترک</summary><p>سهم واحدها را محاسبه و به پیش‌نویس شارژ اضافه کنید. ثبت نهایی طبق روال صدور صورتحساب انجام می‌شود.</p><div className="form-grid"><label>عنوان قبض<input value={title} maxLength={120} onChange={e=>{setTitle(e.target.value);setPreview(null)}}/></label><label>نوع هزینه<select value={category} onChange={e=>{setCategory(e.target.value);setPreview(null)}}>{['water','electricity','gas','other'].map(c=><option key={c} value={c}>{categories[c]}</option>)}</select></label><label>مبلغ کل (تومان)<input type="number" min="1" max="1000000000000" step="1" value={amount} onChange={e=>{setAmount(e.target.value);setPreview(null)}}/></label><label>مسئول پرداخت<select value={responsibility} onChange={e=>{setResponsibility(e.target.value as typeof responsibility);setPreview(null)}}><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>روش تقسیم<select value={mode} onChange={e=>{setMode(e.target.value as Mode);setPreview(null)}}><option value="meter">مصرف کنتور فرعی</option><option value="equal">مساوی</option><option value="floor">ضریب طبقه / واحد</option></select></label></div>
 {mode!=='equal'&&<div className="table-scroll"><table><thead><tr><th>واحد</th>{mode==='meter'?<><th>قرائت قبلی</th><th>قرائت جدید</th></>:<th>ضریب</th>}</tr></thead><tbody>{units.map(u=><tr key={u.id}><td>{u.number}</td>{mode==='meter'?<><td><input aria-label={'قرائت قبلی واحد '+u.number} inputMode="decimal" value={get(u.id).previous} onChange={e=>update(u.id,'previous',e.target.value)}/></td><td><input aria-label={'قرائت جدید واحد '+u.number} inputMode="decimal" value={get(u.id).current} onChange={e=>update(u.id,'current',e.target.value)}/></td></>:<td><input aria-label={'ضریب واحد '+u.number} inputMode="decimal" value={get(u.id).weight} onChange={e=>update(u.id,'weight',e.target.value)}/></td>}</tr>)}</tbody></table></div>}
 <button type="button" className="outline" disabled={busy||!units.length} onClick={calculate}>محاسبه سهم واحدها</button>{error&&<p role="alert">{error}</p>}{preview&&<><div className="table-scroll"><table><thead><tr><th>واحد</th><th>سهم قبض</th></tr></thead><tbody>{preview.map(r=><tr key={r.units![0]}><td>{units.find(u=>u.id===r.units![0])?.number}</td><td>{amountText(r.amount)}</td></tr>)}</tbody></table></div><p>مجموع: {amountText(preview.reduce((s,r)=>s+r.amount,0))}</p><button type="button" className="primary" disabled={busy} onClick={()=>{onAdd(preview);setPreview(null)}}>افزودن سهم‌ها به شارژ تفصیلی</button></>}
 </details>
}
