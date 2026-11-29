import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {BellRing,BellOff} from 'lucide-react';
import {Capacitor} from '@capacitor/core';
import {isAppleMobile,isInstalledWebApp} from './pwa';
const keyName='ideal-push-device';
function key(){let id=localStorage.getItem(keyName);if(!id){id=crypto.randomUUID();localStorage.setItem(keyName,id)}return id}
function decode(value:string){const s=value.replace(/-/g,'+').replace(/_/g,'/');return Uint8Array.from(atob(s+'='.repeat((4-s.length%4)%4)),c=>c.charCodeAt(0))}
export async function unregisterBrowserPush(db:SupabaseClient){
 const id=localStorage.getItem(keyName);
 try{if('serviceWorker'in navigator){const reg=await navigator.serviceWorker.getRegistration();const subscription=await reg?.pushManager?.getSubscription();await subscription?.unsubscribe()}}finally{if(id){const {error}=await db.rpc('unregister_push_device',{p_device_key:id});if(error)throw error;}localStorage.removeItem(keyName);}
}
export default function PushSettings({db}:{db:SupabaseClient}){
 const [active,setActive]=useState(false),[busy,setBusy]=useState(false),[message,setMessage]=useState(''),[inbox,setInbox]=useState<{id:string;body:string;read_at:string|null;created_at:string}[]>([]);
 const supported=!Capacitor.isNativePlatform()&&'Notification'in window&&'serviceWorker'in navigator&&'PushManager'in window;
 useEffect(()=>{let alive=true;const refresh=()=>db.from('notification_events').select('id,body,read_at,created_at').order('created_at',{ascending:false}).range(0,29).then(({data})=>{if(alive)setInbox(data||[])});void refresh();const timer=setInterval(()=>{if(document.visibilityState==='visible')void refresh()},60000);if(supported)navigator.serviceWorker.getRegistration().then(r=>r?.pushManager.getSubscription()).then(s=>{if(alive)setActive(!!s&&Notification.permission==='granted')});return()=>{alive=false;clearInterval(timer)}},[db,supported]);
 async function enable(){setBusy(true);setMessage('');try{
  if(isAppleMobile()&&!isInstalledWebApp()){setMessage('ابتدا وب‌اپ را از Safari به صفحه اصلی آیفون اضافه کنید.');return}
  const permission=await Notification.requestPermission();if(permission!=='granted'){setMessage('اجازه اعلان در تنظیمات دستگاه داده نشده است.');return}
  const result=await db.rpc('get_push_public_key');if(result.error||!result.data)throw Error('سرویس اعلان هنوز تنظیم نشده است.');
  const registration=await navigator.serviceWorker.getRegistration();if(!registration?.active)throw Error('ابتدا برنامه را یک بار بازخوانی کنید.');
  let subscription=await registration.pushManager.getSubscription();if(!subscription)subscription=await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:decode(result.data)});
  const saved=await db.rpc('register_push_device',{p_device_key:key(),p_platform:'web',p_endpoint:subscription.endpoint,p_subscription:subscription.toJSON()});if(saved.error)throw Error('ثبت اعلان این دستگاه انجام نشد.');
  setActive(true);setMessage('اعلان این دستگاه فعال شد.');
 }catch(e){setMessage(e instanceof Error?e.message:'فعال‌سازی اعلان انجام نشد.')}finally{setBusy(false)}}
 async function disable(){setBusy(true);try{await unregisterBrowserPush(db);setActive(false);setMessage('اعلان دستگاه خاموش شد.')}catch{setMessage('تغییر تنظیمات اعلان انجام نشد.')}finally{setBusy(false)}}
 async function read(){const res=await db.rpc('mark_notification_read',{p_id:null});if(!res.error)setInbox(previous=>previous.map(x=>({...x,read_at:new Date().toISOString()})))}
 return <section className="panel notification-card"><div className="panel-head"><div><h2><BellRing size={19}/> مرکز اعلان‌ها</h2><p>پیام‌ها، شارژ، رزرو و یادآوری سرویس</p></div>{inbox.some(n=>!n.read_at)&&<button className="outline" onClick={()=>void read()}>خواندن همه</button>}</div>
 {supported?<button className={active?'outline':'primary'} disabled={busy} onClick={()=>void(active?disable():enable())}>{active?<BellOff size={17}/>:<BellRing size={17}/>} {active?'خاموش کردن اعلان دستگاه':'فعال کردن پوش نوتیفیکیشن'}</button>:<p>اعلان دستگاه در مرورگر یا نسخه بومی دارای پشتیبانی فعال می‌شود.</p>}{message&&<p role="status">{message}</p>}
 <div className="notification-list">{inbox.length?inbox.map(n=><div className={n.read_at?'notification-read':'notification-unread'} key={n.id}><span>{n.body}</span><small>{new Date(n.created_at).toLocaleString('fa-IR')}</small></div>):<p className="muted">اعلان جدیدی ندارید.</p>}</div></section>
}
