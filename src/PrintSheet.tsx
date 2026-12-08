import {useEffect,useRef} from 'react';
import {createPortal} from 'react-dom';
import {Capacitor} from '@capacitor/core';
import type {ReactNode} from 'react';
import {printDocument} from './printDocument';
import './invoice-print.css';

// Mount the selected document outside application tables, dialogs and scroll containers.
let current: symbol|null=null;
export default function PrintSheet({title,children,onDone,onError}:{title:string;children:ReactNode;onDone:()=>void;onError:()=>void}){
 const callbacks=useRef({onDone,onError});
 callbacks.current={onDone,onError};
 const sheet=useRef<HTMLDivElement>(null);
 useEffect(()=>{
  const token=Symbol('print');
  if(current){callbacks.current.onError();return}
  current=token;
  let alive=true,finished=false;
  const native=Capacitor.isNativePlatform();
  const finish=(failed=false)=>{if(!alive||finished)return;finished=true;if(current===token){current=null;document.body.classList.remove('printing-document')}if(failed)callbacks.current.onError();else callbacks.current.onDone()};
  document.body.classList.add('printing-document');
  const after=()=>{if(!native)finish()};
  window.addEventListener('afterprint',after);
  const timer=window.setTimeout(async()=>{
   try{
    // Load the Persian font before opening the system print dialog.
    if(document.fonts?.load)await Promise.race([document.fonts.load('400 11pt Vazirmatn').catch(()=>{}),new Promise<void>(resolve=>window.setTimeout(resolve,1500))]);
    if(!alive||!sheet.current)return;
    await printDocument(title);
    if(native)finish();
   }catch{finish(true)}
  },120);
  return ()=>{alive=false;window.clearTimeout(timer);window.removeEventListener('afterprint',after);if(current===token){current=null;document.body.classList.remove('printing-document')}};
 },[title]);
 return createPortal(<div ref={sheet} className="print-document-root" aria-hidden="true">{children}</div>,document.body);
}
