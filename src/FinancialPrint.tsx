import {useState} from 'react';
import type {ReactNode} from 'react';
import PrintSheet from './PrintSheet';
import './invoice-print.css';
export default function FinancialPrint({title,number,buildingName,children}:{title:string;number?:string;buildingName:string;children:ReactNode}){
 const [active,setActive]=useState(false),[error,setError]=useState('');

 return <><button type="button" className="outline" disabled={active} onClick={()=>{setError('');setActive(true)}}>چاپ / ذخیره PDF</button>{error&&<small role="alert">{error}</small>}{active&&<PrintSheet title={title} onDone={()=>setActive(false)} onError={()=>{setActive(false);setError("چاپ انجام نشد.")}}><article className="invoice-print-sheet" dir="rtl"><header className="invoice-print-header"><div className="invoice-print-brand"><span>آ</span><div><b>آپارتمان‌یار</b><small>{buildingName}</small></div></div><div className="invoice-print-title"><h1>{title}</h1>{number&&<b>{number}</b>}</div></header>{children}<footer className="invoice-print-footer"><span>سند داخلی ساختمان؛ مبالغ به تومان</span><span>آپارتمان‌یار</span></footer></article></PrintSheet>}</>
}
