import {useState} from 'react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {DocumentHeader,DocumentEnd,PrintFormatSelect,loadPrintProfile,defaultPrintProfile,documentLink,type PrintFormat,type PrintProfile} from './PrintProfile';
import type {ReactNode} from 'react';
import PrintSheet from './PrintSheet';
import './invoice-print.css';
export default function FinancialPrint({title,number,buildingName,children,db,buildingId,tradeId}:{title:string;number?:string;buildingName:string;children:ReactNode;db?:SupabaseClient;buildingId?:string;tradeId?:string}){
 const [format,setFormat]=useState<PrintFormat>('a4'),[profile,setProfile]=useState<PrintProfile>(defaultPrintProfile),[loading,setLoading]=useState(false);
 const [active,setActive]=useState(false),[error,setError]=useState('');

 async function start(){setLoading(true);setError('');try{setProfile(db&&buildingId?await loadPrintProfile(db,buildingId):{...defaultPrintProfile,show_stamp:false,show_signature:false,show_qr:false});setActive(true)}catch{setError('تنظیمات چاپ دریافت نشد.')}finally{setLoading(false)}}
 return <><PrintFormatSelect value={format} onChange={setFormat} disabled={loading||active}/><button type="button" className="outline" disabled={active||loading} onClick={()=>void start()}>چاپ / ذخیره PDF</button>{error&&<small role="alert">{error}</small>}{active&&<PrintSheet format={format} title={title} onDone={()=>setActive(false)} onError={()=>{setActive(false);setError("چاپ انجام نشد.")}}><article className="invoice-print-sheet" dir="rtl"><DocumentHeader title={title} number={number} buildingName={buildingName} profile={profile}/>{children}<DocumentEnd profile={profile} url={profile.show_qr&&buildingId&&tradeId?documentLink(buildingId,tradeId,'trade'):undefined}/><footer className="invoice-print-footer"><span>سند داخلی ساختمان؛ مبالغ به تومان</span><span>آپارتمان‌یار</span></footer></article></PrintSheet>}</>
}
