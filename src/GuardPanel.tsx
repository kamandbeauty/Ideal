import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {fetchPaged} from './fetchPaged';
import {friendlyError} from './friendlyError';
type Booking={booking_id:string;space_name:string;unit_number:string;starts_at:string;ends_at:string};
const date=(v:string)=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Tehran'}).format(new Date(v));
export default function GuardPanel({db,buildingId}:{db:SupabaseClient;buildingId:string}){
 const [rows,setRows]=useState<Booking[]>([]),[rev,setRev]=useState(0),[busy,setBusy]=useState(true),[error,setError]=useState('');
 useEffect(()=>{let active=true;setRows([]);setError('');setBusy(true);fetchPaged<Booking>(()=>db.rpc('guard_bookings',{b:buildingId}).order('starts_at').order('booking_id')).then(r=>{if(active)setRows(r)}).catch(e=>{if(active)setError(friendlyError(e))}).finally(()=>{if(active)setBusy(false)});return()=>{active=false}},[db,buildingId,rev]);
 return <section className="panel"><div className="panel-head"><div><h2>پنل نگهبانی</h2><p>رزروهای تأییدشده مشاعات در هفت روز آینده، بدون اطلاعات مالی و شماره تماس اهالی</p></div><button className="outline" type="button" disabled={busy} onClick={()=>setRev(x=>x+1)}>به‌روزرسانی</button></div>{busy?<p>در حال دریافت...</p>:error?<p role="alert">{error}</p>:rows.length?rows.map(r=><article className="billing-item" key={r.booking_id}><b>{r.space_name} · واحد {r.unit_number}</b><p>{date(r.starts_at)} تا {date(r.ends_at)}</p></article>):<p>رزرو تأییدشده‌ای وجود ندارد.</p>}</section>
}
