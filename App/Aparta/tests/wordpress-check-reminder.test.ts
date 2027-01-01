// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen,waitFor} from '@testing-library/dom';

const keyA='a'.repeat(32),keyB='b'.repeat(32),keyC='c'.repeat(32);
const storageKey=(key:string)=>'apartano:check-reminder:v1:'+key;
const at='2026-12-19T20:31:00Z'; // 00:01 Tehran, December 20.
const makeCheck=(id:string,due:string)=>({id,type:'check_create',direction:'issued',reference:id,bank:'بانک',party:'طرف حساب',amount:1000,due,at});
const events=[
 makeCheck('today','2026-12-20'),makeCheck('late','2026-12-19'),makeCheck('future','2026-12-21'),
 makeCheck('cleared','2026-12-19'),{id:'p',type:'expense',check_id:'cleared',amount:1000,at},
 makeCheck('returned','2026-12-20'),{id:'r',type:'check_return',check_id:'returned',at},
 makeCheck('invalid','2026-02-31')
];
const building=(id:string,key:string,canManage=true)=>({id,name:'ساختمان '+id,units:[],floors:[],canManage,check_reminder_key:key,events});
const click=(label:string)=>fireEvent.click(screen.getAllByRole('button',{name:label,exact:true})[0]);
const reminder=()=>screen.queryByRole('region',{name:'یادآوری سررسید چک'});

it('reminds managers about pending due and overdue checks only; dismisses today by Tehran date, re-enables from checks and isolates buildings and accounts',async()=>{
 vi.resetModules();
 vi.setSystemTime(new Date(at));
 window.localStorage.clear();
 document.body.innerHTML='<div id="ideal-app"></div>';
 let items=[building('A',keyA),building('B',keyB)];
 const api=vi.fn(async()=>({ok:true,json:async()=>items}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان A');
  expect(reminder()?.textContent).toContain('۱ چک سررسید امروز و ۱ چک سررسید گذشته');
  click('امروز یادآوری نکن');
  expect(reminder()).toBeNull();
  expect(window.localStorage.getItem(storageKey(keyA))).toBe('2026-12-20');
  click('تعویض ساختمان');click('ساختمان B');
  expect(reminder()).not.toBeNull();
  click('تعویض ساختمان');click('ساختمان A');
  expect(reminder()).toBeNull();
  // Midnight in Tehran, not midnight UTC.
  vi.setSystemTime(new Date('2026-12-20T20:31:00Z'));
  click('تعویض ساختمان');click('ساختمان B');click('تعویض ساختمان');click('ساختمان A');
  expect(reminder()?.textContent).toContain('۱ چک سررسید امروز و ۲ چک سررسید گذشته');
  click('دیگر نپرس');
  expect(window.localStorage.getItem(storageKey(keyA))).toBe('never');
  expect(reminder()).toBeNull();

  // Reload in another account with the same building: preference is not shared.
  vi.resetModules();items=[building('A',keyC)];
  document.body.innerHTML='<div id="ideal-app"></div>';
  await import('../wordpress/ideal-core/ideal.js');
  await waitFor(()=>expect(reminder()).not.toBeNull());

  // Reload original manager: opt-out survives; checks page can opt back in.
  vi.resetModules();items=[building('A',keyA)];
  document.body.innerHTML='<div id="ideal-app"></div>';
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  expect(reminder()).toBeNull();
  fireEvent.click(document.querySelector('[data-page="checks"]')!);
  click('فعال‌کردن یادآوری چک');
  expect(window.localStorage.getItem(storageKey(keyA))).toBeNull();
  fireEvent.click(document.querySelector('[data-page="home"]')!);
  expect(reminder()).not.toBeNull();
  expect(api.mock.calls.every((args:any[])=>args[1]?.method==='GET')).toBe(true);
 }finally{vi.useRealTimers();vi.unstubAllGlobals();window.localStorage.clear()}
});

it('hides check reminders for non-managers and demo never writes or persists reminder preferences',async()=>{
 vi.resetModules();vi.setSystemTime(new Date(at));window.localStorage.clear();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A',keyA,false)]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  expect(reminder()).toBeNull();
  expect(document.querySelector('[data-page="checks"]')).toBeNull();
  click('ورود مهمان');click('مجتمع آفتاب');
  expect(reminder()).not.toBeNull();
  click('دیگر نپرس');
  expect(reminder()).toBeNull();
  expect(window.localStorage.length).toBe(0);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.useRealTimers();vi.unstubAllGlobals();window.localStorage.clear()}
});
