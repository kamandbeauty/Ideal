import {useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import JalaliDateField from './JalaliDateField';
import {fetchPaged} from './fetchPaged';
import {friendlyError} from './friendlyError';
import {todayTehran} from './billingLabels';
import {allocateCharge,meterWeight,readingThousandths} from './chargeAllocation';
import {amountText,categories} from './billingLabels';
import type {BillingUnit} from './billingLabels';
import type {Item} from './DetailedChargeForm';

type Mode='meter'|'equal'|'floor'|'area'|'people';
type Reading={previous:string;current:string;weight:string};
export default function UtilityCharge({units,onAdd,busy,db,buildingId}:{units:BillingUnit[];onAdd:(items:Item[])=>void;busy:boolean;db?:SupabaseClient;buildingId?:string}){
 const [mode,setMode]=useState<Mode>('equal'),[category,setCategory]=useState('water'),[title,setTitle]=useState(''),[amount,setAmount]=useState(''),[responsibility,setResponsibility]=useState<'resident'|'owner'>('resident');
 const [readings,setReadings]=useState<Record<string,Reading>>({}),[preview,setPreview]=useState<Item[]|null>(null),[error,setError]=useState('');
 const [startDate,setStartDate]=useState(''),[endDate,setEndDate]=useState(todayTehran),[loadingSaved,setLoadingSaved]=useState(false);
 const get=(id:string)=>readings[id]||{previous:'',current:'',weight:'1'};
 function update(id:string,key:keyof Reading,value:string){setReadings(p=>({...p,[id]:{...get(id),[key]:value}}));setPreview(null)}
 async function loadSaved(){
  if(!db||!buildingId||loadingSaved)return;
  setError('');setPreview(null);
  if(!startDate||!endDate||startDate>=endDate||endDate>todayTehran()||!['water','electricity','gas'].includes(category)){setError('نوع کنتور و دو تاریخ معتبر انتخاب کنید.');return}
  setLoadingSaved(true);
  try{
   type M={id:string;unit_id:string;installed_on:string;initial_milli:number|string};
   type R={meter_id:string;read_on:string;reading_milli:number|string};
   const [meters,history]=await Promise.all([
    fetchPaged<M>(()=>db.from('utility_meters').select('id,unit_id,installed_on,initial_milli').eq('building_id',buildingId).eq('utility',category).eq('scope','unit').eq('active',true).order('id')),
    fetchPaged<R>(()=>db.from('utility_readings').select('meter_id,read_on,reading_milli').eq('building_id',buildingId).in('read_on',[startDate,endDate]).order('id'))
   ]);
   const result:Record<string,Reading>={};
   const missing:string[]=[];
   for(const u of units){
    const m=meters.find(x=>x.unit_id===u.id);
    const at=(d:string)=>m?.installed_on===d?m.initial_milli:history.find(r=>r.meter_id===m?.id&&r.read_on===d)?.reading_milli;
    const a=at(startDate),b=at(endDate);
    if(!m||a==null||b==null){missing.push(u.number);continue}
    const previous=String(Number(a)/1000),current=String(Number(b)/1000);
    meterWeight(previous,current);
    result[u.id]={previous,current,weight:'1'};
   }
   if(missing.length)throw Error('قرائت دقیق هر دو تاریخ برای کنتور فعال واحدهای '+missing.join('، ')+' موجود نیست. قرائت‌ها را ثبت کنید یا محاسبه دستی انجام دهید.');
   setReadings(result);
  }catch(e){setError(friendlyError(e))}finally{setLoadingSaved(false)}
 }
 function calculate(){
  setError('');setPreview(null);
  try{
   if(!title.trim())throw Error('عنوان قبض را وارد کنید.');
   const shares=allocateCharge(Number(amount),units.map(u=>({id:u.id,weight:mode==='meter'?meterWeight(get(u.id).previous,get(u.id).current):mode==='floor'?readingThousandths(get(u.id).weight):mode==='area'?readingThousandths(String(u.area??0)):mode==='people'?readingThousandths(String(u.occupants??0)):1})));
   const items:Item[]=shares.filter(r=>r.amount>0).map(r=>({title:title.trim(),category,responsibility,method:'equal',amount:r.amount,units:[r.id],note:mode==='meter'?'کنتور قبلی: '+get(r.id).previous+'؛ جدید: '+get(r.id).current:mode==='floor'?'ضریب طبقه: '+get(r.id).weight:mode==='area'?'تقسیم بر اساس متراژ':mode==='people'?'تقسیم بر اساس تعداد نفرات':'تقسیم مساوی'}));
   setPreview(items);
  }catch(e){setError(e instanceof Error?e.message:'محاسبه ممکن نیست.')}
 }
 return <details className="panel utility-charge"><summary>محاسبه و تقسیم قبوض مشترک</summary><p>برای قبض عمومی، مبلغ کل را بر اساس معیار انتخابی تقسیم کنید. برای کنتورهای اختصاصی، مصرف هر واحد مبنای تقسیم است. سهم‌ها به پیش‌نویس شارژ اضافه می‌شوند. ثبت نهایی طبق روال صدور صورتحساب انجام می‌شود.</p><div className="form-grid"><label>عنوان قبض<input value={title} maxLength={120} onChange={e=>{setTitle(e.target.value);setPreview(null)}}/></label><label>نوع هزینه<select value={category} disabled={loadingSaved} onChange={e=>{setCategory(e.target.value);setReadings({});setPreview(null)}}>{['water','electricity','gas','other'].map(c=><option key={c} value={c}>{categories[c]}</option>)}</select></label><label>مبلغ کل (تومان)<input type="number" min="1" max="1000000000000" step="1" value={amount} onChange={e=>{setAmount(e.target.value);setPreview(null)}}/></label><label>مسئول پرداخت<select value={responsibility} onChange={e=>{setResponsibility(e.target.value as typeof responsibility);setPreview(null)}}><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>روش تقسیم<select value={mode} disabled={loadingSaved} onChange={e=>{setMode(e.target.value as Mode);setPreview(null)}}><optgroup label="قبض عمومی ساختمان"><option value="equal">مساوی</option><option value="area">متراژ</option><option value="people">تعداد نفرات</option><option value="floor">ضریب طبقه / واحد</option></optgroup><optgroup label="کنتور اختصاصی"><option value="meter">مصرف کنتور فرعی واحدها</option></optgroup></select></label></div>
 {mode==='meter'&&db&&buildingId&&<div className="utility-saved"><p>قرائت‌های ثبت‌شده را برای دو تاریخ یکسان دریافت کنید. در صورت تعویض کنتور در بازه، محاسبه دستی لازم است.</p><fieldset className="form-grid" disabled={loadingSaved}><JalaliDateField label="ابتدای دوره مصرف" value={startDate} onChange={v=>{setStartDate(v);setReadings({});setPreview(null)}}/><JalaliDateField label="انتهای دوره مصرف" value={endDate} onChange={v=>{setEndDate(v);setReadings({});setPreview(null)}}/></fieldset><button type="button" className="outline" disabled={busy||loadingSaved||!units.length} onClick={()=>void loadSaved()}>{loadingSaved?'در حال دریافت...':'دریافت قرائت‌های ثبت‌شده'}</button></div>}
 {(mode==='meter'||mode==='floor')&&<div className="table-scroll"><table><thead><tr><th>واحد</th>{mode==='meter'?<><th>قرائت قبلی</th><th>قرائت جدید</th></>:<th>ضریب</th>}</tr></thead><tbody>{units.map(u=><tr key={u.id}><td>{u.number}</td>{mode==='meter'?<><td><input aria-label={'قرائت قبلی واحد '+u.number} inputMode="decimal" value={get(u.id).previous} onChange={e=>update(u.id,'previous',e.target.value)}/></td><td><input aria-label={'قرائت جدید واحد '+u.number} inputMode="decimal" value={get(u.id).current} onChange={e=>update(u.id,'current',e.target.value)}/></td></>:<td><input aria-label={'ضریب واحد '+u.number} inputMode="decimal" value={get(u.id).weight} onChange={e=>update(u.id,'weight',e.target.value)}/></td>}</tr>)}</tbody></table></div>}
 <button type="button" className="outline" disabled={busy||loadingSaved||!units.length} onClick={calculate}>محاسبه سهم واحدها</button>{error&&<p role="alert">{error}</p>}{preview&&<><div className="table-scroll"><table><thead><tr><th>واحد</th><th>سهم قبض</th></tr></thead><tbody>{preview.map(r=><tr key={r.units![0]}><td>{units.find(u=>u.id===r.units![0])?.number}</td><td>{amountText(r.amount)}</td></tr>)}</tbody></table></div><p>مجموع: {amountText(preview.reduce((s,r)=>s+r.amount,0))}</p><button type="button" className="primary" disabled={busy} onClick={()=>{onAdd(preview);setPreview(null)}}>افزودن سهم‌ها به شارژ تفصیلی</button></>}
 </details>
}
