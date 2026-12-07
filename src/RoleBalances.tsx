import {useEffect,useMemo,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {amountText} from './billingLabels';
import {fetchPaged} from './fetchPaged';
type Row={unit_id:string;unit_number:string;responsibility:'owner'|'resident';debt:number;credit:number;net_debt:number};
export default function RoleBalances({db,buildingId}:{db:SupabaseClient;buildingId:string}){
 const [rows,setRows]=useState<Row[]>([]),[error,setError]=useState(''),[busy,setBusy]=useState(true),[role,setRole]=useState('all'),[onlyDebt,setOnlyDebt]=useState(true),[search,setSearch]=useState(''),[retry,setRetry]=useState(0);
 useEffect(()=>{let live=true;setRows([]);setError('');setBusy(true);
 fetchPaged<Row>(()=>db.rpc('report_role_balances',{b:buildingId}).order('unit_id').order('responsibility')).then(data=>{
 if(!live)return;const safe=data.map(r=>({...r,debt:Number(r.debt),credit:Number(r.credit),net_debt:Number(r.net_debt)}));
 if(safe.some(r=>![r.debt,r.credit,r.net_debt].every(Number.isSafeInteger)))throw Error('مبلغ خارج از محدوده معتبر است.');
 setRows(safe);
 }).catch(e=>{if(live)setError(e?.message||'دریافت گزارش ناموفق بود.')}).finally(()=>{if(live)setBusy(false)});return()=>{live=false}},[db,buildingId,retry]);
 useEffect(()=>{const refresh=(event:Event)=>{if((event as CustomEvent).detail?.buildingId===buildingId)setRetry(x=>x+1)};window.addEventListener('ideal-finance-changed',refresh);return()=>window.removeEventListener('ideal-finance-changed',refresh)},[buildingId]);
 const scoped=useMemo(()=>rows.filter(r=>role==='all'||r.responsibility===role),[rows,role]);
 const debtors=scoped.filter(r=>r.net_debt>0);
 const total=debtors.reduce((n,r)=>n+r.net_debt,0);
 const normalized=(v:string)=>v.replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c))).trim();
 const visible=scoped.filter(r=>(!onlyDebt||r.net_debt>0)&&normalized(String(r.unit_number)).includes(normalized(search))).sort((a,b)=>b.net_debt-a.net_debt);
 return <section className="panel debtor-panel"><div className="panel-head"><div><h2>واحدهای بدهکار و حساب تفصیلی</h2><p>بدهی خالص هر حساب پس از کسر اعتبار؛ حساب مالک و مستأجر مستقل است.</p></div><button className="outline" type="button" onClick={()=>setRetry(x=>x+1)} disabled={busy}>به‌روزرسانی</button></div>
 {!busy&&!error&&<div className="debtor-summary"><div><small>واحدهای بدهکار</small><strong>{new Intl.NumberFormat('fa-IR').format(new Set(debtors.map(r=>r.unit_id)).size)}</strong></div><div><small>مجموع بدهی خالص</small><strong>{Number.isSafeInteger(total)?amountText(total):'خارج از محدوده'}</strong></div></div>}
 <div className="debtor-filters"><label>نوع حساب<select value={role} onChange={e=>setRole(e.target.value)}><option value="all">همه حساب‌ها</option><option value="owner">مالک</option><option value="resident">مستأجر / ساکن</option></select></label><label>جستجوی واحد<input value={search} onChange={e=>setSearch(e.target.value)} placeholder="شماره واحد"/></label><label className="debtor-toggle"><input type="checkbox" checked={onlyDebt} onChange={e=>setOnlyDebt(e.target.checked)}/> فقط بدهکاران</label></div>
 {busy?<p>در حال دریافت...</p>:error?<p role="alert">{error}</p>:!visible.length?<p className="empty-inline">حساب مطابق فیلتر یافت نشد.</p>:<div className="debtor-list">{visible.map(r=><article className="debtor-row" key={r.unit_id+r.responsibility}><div><b>واحد {r.unit_number}</b><small>{r.responsibility==='owner'?'مالک':'مستأجر'}</small></div><div><small>بدهی {amountText(r.debt)} · اعتبار {amountText(r.credit)}</small><strong className={r.net_debt>0?'debtor-due':''}>{r.net_debt>0?amountText(r.net_debt):'بدون بدهی خالص'}</strong></div></article>)}</div>}
 </section>
}
