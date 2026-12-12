import {useEffect,useRef,useState} from 'react';
import {createPortal} from 'react-dom';
import {Capacitor} from '@capacitor/core';
import type {ReactNode} from 'react';
import type {PrintFormat} from './PrintProfile';
import {makeDocumentPdf,paperSizes} from './documentPdf';
import {printDocument} from './printDocument';
import './invoice-print.css';

let current:symbol|null=null;

export default function PrintSheet({title,children,format,onClose}:{
 title:string;children:ReactNode;format:PrintFormat;onClose:()=>void;
}){
 const source=useRef<HTMLDivElement>(null),preview=useRef<HTMLElement>(null),pageStyle=useRef<HTMLStyleElement>(null);
 const controller=useRef<AbortController|null>(null),release=useRef<()=>void>(()=>{});
 const [ready,setReady]=useState(false),[busy,setBusy]=useState(false),[error,setError]=useState('');
 const [pdfUrl,setPdfUrl]=useState('');
 const paper=paperSizes[format],native=Capacitor.isNativePlatform();
 const filename=(title.replace(/[\\/:*?"<>|\x00-\x1f]/g,'-').trim().slice(0,100)||'apartment-yar')+'.pdf';

 useEffect(()=>{
  const abort=new AbortController();
  controller.current=abort;
  const images=Array.from(source.current?.querySelectorAll('img')||[]);
  const assets=Promise.allSettled([
   document.fonts?.load('400 11pt "Vazirmatn Variable"'),
   document.fonts?.load('700 11pt "Vazirmatn Variable"'),
   ...images.map(img=>img.decode?.()),
  ]);
  const timeout=window.setTimeout(()=>{if(!abort.signal.aborted)setReady(true)},3500);
  void assets.then(()=>{window.clearTimeout(timeout);if(!abort.signal.aborted)setReady(true)});
  preview.current?.focus({preventScroll:true});
  preview.current?.scrollIntoView?.({block:'nearest'});
  return ()=>{abort.abort();window.clearTimeout(timeout);release.current()};
 },[]);
 useEffect(()=>()=>{if(pdfUrl)URL.revokeObjectURL(pdfUrl)},[pdfUrl]);

 function print(){
  if(!ready||busy)return;
  setError('');
  if(current){setError('یک سند دیگر در حال چاپ است.');return}
  const token=Symbol(),root=source.current?.parentElement,style=pageStyle.current;
  if(!root||!style)return;
  let watchdog:number|undefined;
  current=token;
  document.body.classList.add('printing-document');
  root.classList.add('print-document-active');
  style.media='print';
  const clear=()=>{
   window.clearTimeout(watchdog);
   window.removeEventListener('afterprint',clear);
   style.media='not all';root.classList.remove('print-document-active');
   if(current===token){current=null;document.body.classList.remove('printing-document')}
  };
  release.current=clear;
  if(!native){window.addEventListener('afterprint',clear,{once:true});watchdog=window.setTimeout(clear,15000)}
  // Opening the print dialog must happen in the user's click handler.
  void printDocument(title,format).then(()=>{if(native)clear()})
   .catch(()=>{clear();setError('چاپ باز نشد. می‌توانید فایل PDF را دریافت کنید.')});
 }

 async function buildPdf(){
  const sheet=source.current?.querySelector<HTMLElement>('.invoice-print-sheet');
  const signal=controller.current?.signal;
  if(!sheet||!signal||!ready||busy)return;
  setBusy(true);setError('');
  try{
   const blob=await makeDocumentPdf(sheet,format,title,signal);
   if(!signal.aborted)setPdfUrl(URL.createObjectURL(blob));
  }catch{if(!signal.aborted)setError('ساخت فایل PDF ممکن نشد. دوباره تلاش کنید.')}
  finally{if(!signal.aborted)setBusy(false)}
 }

 return <section className="invoice-preview-wrap" ref={preview} tabIndex={-1} aria-label="پیش‌نمایش سند">
  <div className="document-actions">
   <button type="button" className="outline" disabled={!ready||busy} onClick={print}>چاپ همین سند</button>
   {!pdfUrl?<button type="button" className="primary" disabled={!ready||busy} onClick={()=>void buildPdf()}>{busy?'در حال ساخت PDF…':'ساخت فایل PDF'}</button>:
    <a className="primary" href={pdfUrl} download={filename}>دانلود PDF</a>}
   <button type="button" className="outline" onClick={onClose}>بستن پیش‌نمایش</button>
  </div>
  {error&&<p className="invoice-print-error" role="alert">{error}</p>}
  <div className={'invoice-preview print-'+format}>{children}</div>
  {createPortal(<div className={'print-document-root print-'+format} aria-hidden="true">
   <style ref={pageStyle} media="not all">{`@page{size:${format==='a4'?'A4':paper.width+'mm '+paper.height+'mm'};margin:${paper.margin}mm}`}</style>
   <div ref={source} className={'invoice-preview invoice-export print-'+format} style={{width:(paper.width-2*paper.margin)+'mm'}}>{children}</div>
  </div>,document.body)}
 </section>;
}
