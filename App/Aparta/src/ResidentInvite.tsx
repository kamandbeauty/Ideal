import {confirmAction} from './confirmAction';
import {useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';

export default function ResidentInvite({db,residentId}:{db:SupabaseClient;residentId:string}){
 const [url,setUrl]=useState('');const [busy,setBusy]=useState(false);const [message,setMessage]=useState('');
 async function change(action:'issue'|'revoke'){
  if(!await confirmAction(action==='issue'?'لینک دعوت هفت‌روزه ساخته شود؟ لینک دعوت قبلی باطل می‌شود.':'دعوت‌های استفاده‌نشدهٔ این شخص باطل شوند؟'))return;
  setBusy(true);setMessage('');setUrl('');
  try{
   const {data,error}=await db.rpc(action==='issue'?'issue_resident_invite':'revoke_resident_invites',{resident_id:residentId});if(error)throw error;
   if(action==='issue')setUrl(`${window.location.origin}/resident#invite=${data}`);else setMessage('دعوت‌های استفاده‌نشده باطل شدند.');
  }catch(e){setMessage(e&&typeof e==='object'&&'message' in e?String(e.message):'ساخت لینک دعوت انجام نشد.')}finally{setBusy(false)}
 }
 async function copy(){try{await navigator.clipboard.writeText(url);setMessage('لینک دعوت کپی شد.')}catch{setMessage('لینک را از کادر انتخاب و کپی کنید.')}}
 return <span className="resident-invite"><button type="button" className="link" disabled={busy} onClick={()=>void change('issue')}>ساخت لینک دعوت</button>{' '}<button type="button" className="link" disabled={busy} onClick={()=>void change('revoke')}>لغو دعوت</button>{message&&<small role="status">{message}</small>}{url&&<span><small>لینک ۷ روز معتبر است؛ فقط برای همان شماره‌ای بفرستید که در مشخصات شخص ثبت شده است. پس از ورود OTP با همان شماره، واحد خودکار متصل می‌شود.</small><input aria-label="لینک دعوت ساکن" dir="ltr" readOnly value={url} onFocus={e=>e.currentTarget.select()}/><button type="button" className="link" onClick={()=>void copy()}>کپی لینک</button></span>}</span>;
}
