import {useEffect,useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {friendlyError} from './friendlyError';
import {qrcodegen} from './vendor/qrcodegen';
export type PrintFormat='a4'|'thermal80'|'thermal58';
export type PrintProfile={address:string;phone:string;manager_name:string;notes:string;stamp:string|null;signature:string|null;logo:string|null;building_photo:string|null;show_stamp:boolean;show_signature:boolean;show_qr:boolean};
export const defaultPrintProfile:PrintProfile={address:'',phone:'',manager_name:'',notes:'',stamp:null,signature:null,logo:null,building_photo:null,show_stamp:true,show_signature:true,show_qr:true};
export async function loadPrintProfile(db:SupabaseClient,b:string):Promise<PrintProfile>{
 const [p,building]=await Promise.all([db.from('building_print_profiles').select('address,phone,manager_name,notes,stamp,signature,logo,building_photo,show_stamp,show_signature,show_qr').eq('building_id',b).maybeSingle(),db.from('buildings').select('address').eq('id',b).maybeSingle()]);
 if(p.error)throw p.error;if(building.error)throw building.error;
 return {...defaultPrintProfile,address:building.data?.address||'',...p.data};
}
export function documentLink(b:string,id:string,kind:'charge'|'trade'='charge'){
 const configured=import.meta.env.VITE_PUBLIC_APP_URL as string|undefined;
 const base=configured|| (location.protocol==='https:'&&location.hostname!=='localhost'?location.origin:'https://ideal-apartment-yar-pwa.spicypine18.chatgpt.site');
 const url=new URL('/',base);if(url.protocol!=='https:')throw Error('نشانی وب‌اپ باید HTTPS باشد.');
 url.searchParams.set('document',kind);url.searchParams.set('building',b);url.searchParams.set('id',id);return url.href;
}
export function DocumentQR({url}:{url:string}){
 const qr=qrcodegen.QrCode.encodeText(url,qrcodegen.QrCode.Ecc.MEDIUM);
 const size=qr.size+8;let path='';
 for(let y=0;y<qr.size;y++)for(let x=0;x<qr.size;x++)if(qr.getModule(x,y))path+='M'+(x+4)+','+(y+4)+'h1v1h-1z';
 return <svg className="print-qr" viewBox={'0 0 '+size+' '+size} xmlns="http://www.w3.org/2000/svg" shapeRendering="crispEdges" aria-label="کد مشاهده سند"><rect width={size} height={size} fill="white"/><path d={path} fill="black"/></svg>;
}
export function PrintFormatSelect({value,onChange,disabled}:{value:PrintFormat;onChange:(v:PrintFormat)=>void;disabled?:boolean}){
 return <label className="print-format-select">نوع چاپگر<select value={value} disabled={disabled} onChange={e=>onChange(e.target.value as PrintFormat)}><option value="a4">معمولی ـ A4 رسمی</option><option value="thermal80">حرارتی ۸۰ میلی‌متر</option><option value="thermal58">حرارتی ۵۸ میلی‌متر</option></select></label>;
}
export function DocumentHeader({buildingName,title,number,profile}:{buildingName:string;title:string;number?:string;profile:PrintProfile}){
 return <><header className="invoice-print-header"><div className="invoice-print-brand">{profile.logo?<img className="print-logo" src={profile.logo} alt="نشان ساختمان"/>:<span>آ</span>}<div><small>مدیریت ساختمان</small><b>{buildingName||'آپارتمان‌یار'}</b><div className="print-contact">{profile.address&&<div>{profile.address}</div>}{profile.phone&&<div>تلفن: <bdi>{profile.phone}</bdi></div>}</div></div></div><div className="print-header-decoration" aria-hidden="true">{profile.building_photo&&<img src={profile.building_photo} alt=""/>}</div></header><div className="invoice-print-title"><h1>{title}</h1>{number&&<bdi>شماره سند: {number}</bdi>}</div></>;
}
export function DocumentEnd({profile,notes,url}:{profile:PrintProfile;notes?:string;url?:string}){
 return <><div className="print-authentication">{profile.show_qr&&url&&<div className="print-qr-block"><DocumentQR url={url}/><small>مشاهده سند با ورود مجاز</small></div>}{profile.show_signature&&<div className="print-signature">{profile.signature&&<img src={profile.signature} alt="امضای مدیر"/>}<b>امضای مدیر ساختمان</b><small>{profile.manager_name}</small></div>}{profile.show_stamp&&<div className="print-stamp">{profile.stamp&&<img src={profile.stamp} alt="مهر ساختمان"/>}<small>مهر ساختمان</small></div>}</div>{(notes??profile.notes)&&<section className="print-manager-notes"><h2>توضیحات مدیریت</h2><p>{notes??profile.notes}</p></section>}</>;
}
async function imageData(file:File){
 if(!['image/png','image/jpeg','image/webp'].includes(file.type)||file.size>10*1024*1024||file.size===0)throw Error('تصویر PNG، JPG یا WebP حداکثر ۱۰ مگابایت انتخاب کنید.');
 const bitmap=await createImageBitmap(file);try{const scale=Math.min(1,600/Math.max(bitmap.width,bitmap.height));const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(bitmap.width*scale));canvas.height=Math.max(1,Math.round(bitmap.height*scale));const ctx=canvas.getContext('2d');if(!ctx)throw Error('امکان پردازش تصویر نیست.');ctx.drawImage(bitmap,0,0,canvas.width,canvas.height);const data=canvas.toDataURL('image/webp',0.85);if(data.length>350000||!/^data:image\/(png|jpeg|webp);base64,/.test(data))throw Error('تصویر بیش از حد بزرگ است.');return data}finally{bitmap.close()}
}
export default function PrintProfileSettings({db,buildingId,buildingName}:{db:SupabaseClient;buildingId:string;buildingName:string}){
 const [p,setP]=useState<PrintProfile>(defaultPrintProfile),[loading,setLoading]=useState(true),[saving,setSaving]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState('');
 useEffect(()=>{let active=true;setLoading(true);loadPrintProfile(db,buildingId).then(v=>{if(active)setP(v)}).catch(e=>{if(active)setError(friendlyError(e))}).finally(()=>{if(active)setLoading(false)});return()=>{active=false}},[db,buildingId]);
 const patch=(v:Partial<PrintProfile>)=>setP(old=>({...old,...v}));
 async function save(){setSaving(true);setError('');setNotice('');try{const {error}=await db.from('building_print_profiles').upsert({building_id:buildingId,...p});if(error)throw error;setNotice('تنظیمات چاپ ساختمان ذخیره شد.')}catch(e){setError(friendlyError(e))}finally{setSaving(false)}}
 return <section className="panel"><h2>تنظیمات فاکتور و چاپ</h2><p>این اطلاعات برای همین ساختمان است و در اسناد چاپی استفاده می‌شود. از بارگذاری امضا و مهر بدون اجازه صاحب آن خودداری کنید.</p>{error&&<p role="alert">{error}</p>}{notice&&<p role="status">{notice}</p>}<fieldset disabled={loading||saving} className="finance-form"><label>آدرس ساختمان<textarea maxLength={500} value={p.address} onChange={e=>patch({address:e.target.value})}/></label><label>تلفن تماس مدیریت<input maxLength={80} value={p.phone} onChange={e=>patch({phone:e.target.value})}/></label><label>نام مدیر<input maxLength={120} value={p.manager_name} onChange={e=>patch({manager_name:e.target.value})}/></label><label>توضیحات پیش‌فرض فاکتورها<textarea maxLength={2000} value={p.notes} onChange={e=>patch({notes:e.target.value})}/></label>{(['logo','building_photo','stamp','signature'] as const).map(k=><div key={k}><label>{({logo:'نشان ساختمان',building_photo:'تصویر ساختمان (اختیاری)',stamp:'تصویر مهر',signature:'تصویر امضا'})[k]}<input type="file" accept="image/png,image/jpeg,image/webp" onChange={async e=>{const file=e.target.files?.[0];e.target.value='';if(!file)return;setSaving(true);try{patch({[k]:await imageData(file)});setError('')}catch(e){setError(friendlyError(e))}finally{setSaving(false)}}}/></label>{p[k]&&<><img src={p[k]!} alt={k} style={{maxWidth:150,maxHeight:100,objectFit:'contain'}}/><button type="button" className="outline" onClick={()=>patch({[k]:null})}>حذف تصویر</button></>}</div>)}{(['show_stamp','show_signature','show_qr'] as const).map(k=><label key={k}><input type="checkbox" checked={p[k]} onChange={e=>patch({[k]:e.target.checked})}/>{({show_stamp:'نمایش مهر',show_signature:'نمایش امضا',show_qr:'نمایش QR صورتحساب'})[k]}</label>)}<button type="button" className="primary" onClick={()=>void save()}>ذخیره تنظیمات چاپ</button></fieldset><h3>پیش‌نمایش هویت سند</h3><div className="print-profile-preview"><DocumentHeader buildingName={buildingName} title="صورتحساب شارژ" profile={p}/><DocumentEnd profile={p}/></div></section>
}
