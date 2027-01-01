import {createPortal} from 'react-dom';
import {useEffect,useState,useRef} from 'react';
import type {Session,SupabaseClient} from '@supabase/supabase-js';
import {UserRound} from 'lucide-react';

export default function ProfileSettings({db,session,triggerRef}:{triggerRef?:React.Ref<HTMLButtonElement>;db:SupabaseClient;session:Session}){
 const dirty=useRef(false);
 const initial=String(session.user.user_metadata?.full_name||'');
 const [open,setOpen]=useState(false);const [name,setName]=useState(initial);const [savedName,setSavedName]=useState(initial);const [busy,setBusy]=useState(false);const [error,setError]=useState('');const [success,setSuccess]=useState('');
 useEffect(()=>{
  let active=true;
  const legacy=String(session.user.user_metadata?.full_name||'');
  setName(legacy);setSavedName(legacy);setOpen(false);setError('');setSuccess('');
  void (async()=>{
   try{
    const {data,error}=await db.from('profiles').select('full_name').eq('id',session.user.id).maybeSingle();
    if(!active||error)return;
    const value=data?.full_name?.trim()||legacy;
    if(!dirty.current)setName(value);setSavedName(value);
   }catch{}
  })();
  return()=>{active=false};
 },[db,session.user.id,session.user.user_metadata?.full_name]);
 useEffect(()=>{if(!open)return;const close=(e:KeyboardEvent)=>{if(e.key==='Escape')setOpen(false)};window.addEventListener('keydown',close);return()=>window.removeEventListener('keydown',close)},[open]);
 async function save(e:React.FormEvent){e.preventDefault();const value=name.trim();if(!value||value.length>120){setError('نام باید بین ۱ تا ۱۲۰ نویسه باشد.');return}setBusy(true);setError('');setSuccess('');try{const profile=await db.from('profiles').upsert({id:session.user.id,full_name:value});if(profile.error)throw profile.error;setSavedName(value);setName(value);window.dispatchEvent(new Event('profile-name-changed'));setSuccess('پروفایل ذخیره شد.')}catch(e){setError(e instanceof Error?e.message:'ذخیره پروفایل انجام نشد.')}finally{setBusy(false)}}
 return <><button ref={triggerRef} type="button" className="top-user profile-trigger" onClick={()=>{dirty.current=false;setName(savedName);setError('');setSuccess('');setOpen(true)}} aria-label="ویرایش پروفایل"><div className="user-avatar">{(savedName||'ک').slice(0,1)}</div><div><b>{savedName||'پروفایل کاربری'}</b><small dir="ltr">{session.user.phone||session.user.email}</small></div><UserRound size={16}/></button>{open&&createPortal(<div dir="rtl" className="overlay profile-overlay" onClick={()=>setOpen(false)}><section className="dialog profile-dialog" role="dialog" aria-modal="true" aria-labelledby="profile-title" onClick={e=>e.stopPropagation()}><div className="dialog-head"><div><h2 id="profile-title">پروفایل کاربری</h2><p>نام نمایشی شما برای اعضای ساختمان نشان داده می‌شود.</p></div><button type="button" onClick={()=>setOpen(false)} aria-label="بستن">×</button></div><form onSubmit={save}><label>نام و نام خانوادگی<input className="field" value={name} onChange={e=>{dirty.current=true;setName(e.target.value)}} maxLength={120} required autoFocus/></label><label>شماره تأییدشده<input className="field" value={session.user.phone||''} dir="ltr" readOnly/><small>این شماره برای ورود به حساب تأیید شده است.</small></label>{error&&<p className="notice error" role="alert">{error}</p>}{success&&<p className="notice success" role="status">{success}</p>}<div className="dialog-actions"><button type="button" className="outline" onClick={()=>setOpen(false)}>بستن</button><button className="primary" disabled={busy}>{busy?'در حال ذخیره...':'ذخیره پروفایل'}</button></div></form></section></div>,document.body)}</>;
}
