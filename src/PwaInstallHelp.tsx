import {useState} from 'react';
import {Share,SquarePlus,Smartphone,ChevronDown} from 'lucide-react';
import {Capacitor} from '@capacitor/core';
import {isAppleMobile,isInstalledWebApp} from './pwa';
export default function PwaInstallHelp(){
 const [open,setOpen]=useState(false);
 if(Capacitor.isNativePlatform()||!isAppleMobile()||isInstalledWebApp())return null;
 return <section className="pwa-install-help" aria-label="نصب وب‌اپ روی آیفون">
  <button className="pwa-install-trigger" type="button" aria-expanded={open} onClick={()=>setOpen(v=>!v)}><Smartphone size={20}/><span><b>نصب روی آیفون</b><small>دسترسی مستقیم از صفحه اصلی گوشی</small></span><ChevronDown size={18} className={open?'pwa-install-open':''}/></button>
  {open&&<div className="pwa-install-steps">
    <p><Share size={19}/><span><strong>۱.</strong> در مرورگر Safari دکمه Share (اشتراک‌گذاری) را بزنید.</span></p>
    <p><SquarePlus size={19}/><span><strong>۲.</strong> گزینه Add to Home Screen را انتخاب کنید.</span></p>
    <p><Smartphone size={19}/><span><strong>۳.</strong> در صورت نمایش، Open as Web App را روشن کنید و Add را بزنید.</span></p>
    <small>پس از نصب، برنامه با آیکون اختصاصی باز می‌شود و با همان حساب ساختمان وارد می‌شوید.</small>
  </div>}
 </section>;
}
