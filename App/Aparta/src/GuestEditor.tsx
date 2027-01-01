import {useEffect,useRef,useState} from 'react';
import {normalizeDigits} from './normalizeDigits';

type Values=Record<string,string>;
type Field=[string,string,('number'|'text'|'long'|string[])?,boolean?];
export type EditSpec={title:string;fields:Field[];values:Values;save:(values:Values)=>void};
export default function GuestEditor({edit,close}:{edit:EditSpec;close:()=>void}){
 const ref=useRef<HTMLDialogElement>(null);
 const [error,setError]=useState('');
 useEffect(()=>{
  const dialog=ref.current!;
  if(dialog.showModal)dialog.showModal();else dialog.setAttribute('open','');
  return ()=>dialog.close?.();
 },[]);
 return <dialog ref={ref} dir="rtl" className="guest-editor" aria-labelledby="guest-edit-title" onCancel={close}>
  <form className="finance-form" onSubmit={event=>{
   event.preventDefault();
   const form=new FormData(event.currentTarget),values:Values={};
   for(const [key,label,type,required] of edit.fields){
    let value=String(form.get(key)??'').trim();
    if(required&&!value)return setError('لطفاً '+label+' را وارد کنید.');
    if(type==='number'){
     value=normalizeDigits(value).replace(/[٬,]/g,'');
     if(!/^\d+$/.test(value)||!Number.isSafeInteger(Number(value)))return setError(label+' باید عدد صحیح و غیرمنفی باشد.');
    }
    values[key]=value;
   }
   edit.save(values);close();
  }}>
   <h2 id="guest-edit-title">{edit.title}</h2>
   <small>فقط در این جلسهٔ مهمان ذخیره می‌شود.</small>
   {edit.fields.map(([name,label,type,required])=>{
    const props={name,required,defaultValue:edit.values[name]||'',className:'field'};
    return <label key={name}>{label}{Array.isArray(type)?<select {...props}>{type.map(option=><option key={option}>{option}</option>)}</select>:type==='long'?<textarea {...props} rows={4} maxLength={1500}/>:<input {...props} inputMode={type==='number'?'numeric':'text'} maxLength={150}/>}</label>;
   })}
   {error&&<p role="alert">{error}</p>}
   <div className="dialog-actions"><button className="primary">ذخیره تغییرات</button><button type="button" className="outline" onClick={close}>انصراف</button></div>
  </form>
 </dialog>;
}
