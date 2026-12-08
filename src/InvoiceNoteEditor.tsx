import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {friendlyError} from './friendlyError';
export default function InvoiceNoteEditor({db,buildingId,invoiceId}:{db:SupabaseClient;buildingId:string;invoiceId:string}){
 const [notes,setNotes]=useState(''),[custom,setCustom]=useState(false),[busy,setBusy]=useState(true),[error,setError]=useState(''),[notice,setNotice]=useState('');
 useEffect(()=>{let alive=true;db.from('invoice_print_notes').select('notes').eq('building_id',buildingId).eq('invoice_id',invoiceId).maybeSingle().then(({data,error})=>{if(!alive)return;if(error)setError(friendlyError(error));else{setCustom(!!data);setNotes(data?.notes||'')}setBusy(false)});return()=>{alive=false}},[db,buildingId,invoiceId]);
 async function save(){setBusy(true);setError('');setNotice('');try{const r=custom?await db.from('invoice_print_notes').upsert({building_id:buildingId,invoice_id:invoiceId,notes}):await db.from('invoice_print_notes').delete().eq('building_id',buildingId).eq('invoice_id',invoiceId);if(r.error)throw r.error;setNotice('توضیحات چاپی ذخیره شد.')}catch(e){setError(friendlyError(e))}finally{setBusy(false)}}
 return <details className="billing-item"><summary>ویرایش توضیحات چاپی این فاکتور</summary><label><input type="checkbox" checked={custom} disabled={busy} onChange={e=>setCustom(e.target.checked)}/> توضیحات اختصاصی به جای متن پیش‌فرض ساختمان</label>{custom&&<textarea value={notes} onChange={e=>setNotes(e.target.value)} maxLength={2000} disabled={busy}/>}<button type="button" className="outline" onClick={()=>void save()} disabled={busy}>ذخیره توضیحات</button>{error&&<p role="alert">{error}</p>}{notice&&<p role="status">{notice}</p>}</details>
}
