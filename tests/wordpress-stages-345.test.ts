// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen,waitFor} from '@testing-library/dom';

const at='2026-12-01T10:00:00Z';
const makeBuilding=(id:string)=>({id,name:'ساختمان '+id,canManage:true,floors:[{id:'floor',name:'اول'}],
 units:[{id:'one',number:'1',floor:'floor',area:70,occupants:2},{id:'two',number:'2',floor:'floor',area:80,occupants:0},{id:'three',number:'3',floor:'floor',area:90}],
 events:[{id:'invoice',type:'invoice',number:1,unit:'one',role:'owner',amount:1000,title:'شارژ',at},{id:'receipt',type:'payment',target:'invoice',amount:300,number:2,at},{id:'expense',type:'expense',amount:100,title:'نظافت',at}]});
const click=(label:string)=>fireEvent.click(screen.getAllByRole('button',{name:label,exact:true})[0]);
const choose=(page:string)=>fireEvent.click(document.querySelector('[data-page="'+page+'"]')!);

it('lets the authenticated manager create or cancel from the building chooser, preserving explicit selection',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const buildings=[makeBuilding('A'),makeBuilding('B')];
 const api=vi.fn(async()=>({ok:true,json:async()=>buildings}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان جدید');
  expect(screen.getByLabelText('نام ساختمان')).toBeTruthy();
  fireEvent.change(screen.getByLabelText('نام ساختمان'),{target:{value:'نام آزمایشی'}});
  click('انصراف و بازگشت به ساختمان‌ها');
  await screen.findByRole('button',{name:'ساختمان B'});
  expect(screen.queryByLabelText('نام ساختمان')).toBeNull();
  expect(api.mock.calls.every((args:any[])=>args[1]?.method==='GET')).toBe(true);
  click('ساختمان A');
  expect(await screen.findByRole('heading',{name:'خانه'})).toBeTruthy();
  expect(screen.queryByText('ساختمان B')).toBeNull();
 }finally{vi.unstubAllGlobals()}
});

it('links occupancy counts to the same manager unit filter and Persian chart to its matching month; shows invoice totals',async()=>{
 vi.resetModules();vi.setSystemTime(new Date('2026-12-20T12:00:00Z'));document.body.innerHTML='<div id="ideal-app"></div>';
 const building=makeBuilding('A'),api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  const vacancy=screen.getByRole('button',{name:/واحد خالی/});
  expect(vacancy.textContent).toContain('۱');
  fireEvent.click(vacancy);
  expect((document.querySelector('[data-directory-occupancy]') as HTMLSelectElement).value).toBe('vacant');
  const visible=()=>document.querySelectorAll('[data-directory-list]>details:not([hidden])');
  expect(visible()).toHaveLength(1);
  expect(visible()[0].textContent).toContain('80 متر مربع');
  fireEvent.change(document.querySelector('[data-directory-occupancy]')!,{target:{value:'unknown'}});
  expect(visible()).toHaveLength(1);
  expect(visible()[0].textContent).toContain('تعیین نشده');
  choose('home');
  for(const [span,count] of [['1',1],['3',3],['12',12],['6',6],['all',1]] as const){
   fireEvent.change(document.querySelector('[data-chart-span]')!,{target:{value:span}});
   expect(document.querySelectorAll('.ideal-emerald-months details')).toHaveLength(count);
  }
  const month=document.querySelector('[data-page="dashboard_month"][data-target="1405/09"]')!;
  expect(month).toBeTruthy();
  (month.closest('details') as HTMLDetailsElement).open=true;
  fireEvent.click(month);
  expect(screen.getByRole('heading',{name:'گردش ماه شمسی'})).toBeTruthy();
  const totals=document.querySelector('[aria-label="خلاصه ماه شمسی"]')!;
  expect(totals.textContent).toContain('۳۰۰ تومان');
  expect(totals.textContent).toContain('۱۰۰ تومان');
  expect(totals.textContent).toContain('۲۰۰ تومان');
  click('بازگشت به داشبورد');
  expect((document.querySelector('[data-chart-span]') as HTMLSelectElement).value).toBe('all');
  choose('list');
  const invoices=document.querySelector('[aria-label="خلاصه صورتحساب‌ها"]')!;
  expect(invoices.textContent).toContain('۷۰۰ تومان');
  expect(invoices.textContent).toContain('۳۰۰ تومان');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.useRealTimers();vi.unstubAllGlobals()}
});

it('renames the selected building through one confirmed write without changing units, and blocks read-only managers',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building=makeBuilding('A');
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   expect(body).toMatchObject({type:'building_save',building:'A',target:'A',previous_title:'ساختمان A',title:'نام جدید'});
   building.name=body.title;return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[building]};
 });
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');click('ویرایش نام ساختمان');
  fireEvent.change(screen.getByLabelText('نام ساختمان'),{target:{value:'نام جدید'}});
  fireEvent.submit(document.querySelector('form')!);
  await waitFor(()=>expect(screen.getByText('نام جدید',{exact:true})).toBeTruthy());
  await screen.findByRole('button',{name:'ویرایش نام ساختمان'});
  expect(document.querySelectorAll('[data-directory-list]>details')).toHaveLength(3);
  expect(api.mock.calls.filter(args=>args[1].method==='POST')).toHaveLength(1);
  vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
  vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[{...building,plan:{read_only:true,status:'expired',name:'اشتراک',units:3,rate:0,total:0,balance:0,otp:0,reminder:0,period:'ماه'}}]})));
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');expect(screen.getByRole<HTMLButtonElement>('button',{name:'ویرایش نام ساختمان'}).disabled).toBe(true);
 }finally{vi.unstubAllGlobals()}
});


it('previews bulk units locally, rejects duplicates, retains the draft offline and posts only the confirmed rows',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building=makeBuilding('A');
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   expect(body).toMatchObject({type:'units_bulk',building:'A',floor:'floor',rows:[{number:'4',area:100,occupants:0,block:'B'}]});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[building]};
 });
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 const online=vi.spyOn(window.navigator,'onLine','get').mockReturnValue(true);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');click('ورود گروهی واحدها');
  const input=screen.getByLabelText('یا کپی ستون‌ها از Excel'),confirm=screen.getByRole<HTMLButtonElement>('button',{name:'تأیید ثبت گروهی واحدها'});
  expect(confirm.disabled).toBe(true);
  fireEvent.change(input,{target:{value:'۰۰۱\t100\t0'}});
  click('پیش‌نمایش واحدها');
  expect(document.querySelector('[data-unit-import-status]')?.textContent).toContain('تکراری');
  expect(confirm.disabled).toBe(true);
  fireEvent.change(input,{target:{value:'۴\t100\t0\tB'}});
  online.mockReturnValue(false);
  click('پیش‌نمایش واحدها');
  expect(confirm.disabled).toBe(false);
  expect(document.querySelector('[data-unit-import-result]')?.textContent).toContain('۱ واحد آماده ثبت');
  fireEvent.click(confirm);
  expect((input as HTMLTextAreaElement).value).toBe('۴\t100\t0\tB');
  expect(api).toHaveBeenCalledTimes(1);
  online.mockReturnValue(true);
  fireEvent.change(input,{target:{value:'۴\t100\t0\tB\n۴\t101\t0\tB'}});
  expect(confirm.disabled).toBe(true);
  click('پیش‌نمایش واحدها');
  expect(confirm.disabled).toBe(true);
  fireEvent.change(input,{target:{value:'۴\t100\t0\tB'}});
  click('پیش‌نمایش واحدها');
  fireEvent.click(confirm);
  await screen.findByRole('button',{name:'ورود گروهی واحدها'});
  expect(api.mock.calls.filter(args=>args[1].method==='POST')).toHaveLength(1);
 }finally{online.mockRestore();vi.unstubAllGlobals()}
});

it('shows manager-only contact edits and applies a unit charge suggestion only on explicit click',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building=makeBuilding('A');
 Object.assign(building.units[0],{default_charge:175000,owner_name:'مالک جدید',contact_history:[{at,changes:{owner_name:{before:'مالک قبلی',after:'مالک جدید'}}}]});
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');
  const first=document.querySelector('[data-directory-list]>details') as HTMLDetailsElement;
  first.open=true;
  const history=first.querySelector('details') as HTMLDetailsElement;
  history.open=true;
  expect(history.textContent).toContain('مالک قبلی');
  expect(history.textContent).toContain('مالک جدید');
  fireEvent.click(first.querySelector('[data-page="tenancies"]')!);
  click('ثبت تغییر مالک یا مستأجر');
  expect((screen.getByLabelText('واحد') as HTMLSelectElement).value).toBe('one');
  expect(screen.getByRole('dialog')).toBeTruthy();
  click('بستن پنجره');
  expect(screen.queryByRole('dialog')).toBeNull();
  choose('invoice');
  const amount=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
  expect(amount.value).toBe('');
  click('استفاده از مبلغ پیشنهادی');
  expect(amount.value).toBe('175000');
  fireEvent.change(screen.getByLabelText('واحد'),{target:{value:'two'}});
  expect(screen.queryByRole('button',{name:'استفاده از مبلغ پیشنهادی'})).toBeNull();
  expect(amount.value).toBe('');
  fireEvent.change(amount,{target:{value:'190000'}});
  fireEvent.change(screen.getByLabelText('واحد'),{target:{value:'one'}});
  expect(amount.value).toBe('190000');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('offers directory exports only to managers and keeps the selected count aligned with all directory filters',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building=makeBuilding('A');
 Object.assign(building.units[0],{block:'A',owner_name:'مالک موردنظر'});
 Object.assign(building.units[1],{block:'B'});
 Object.assign(building.units[2],{block:'A'});
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');
  const xlsx=screen.getByRole<HTMLButtonElement>('button',{name:'Excel فهرست واحدها'});
  const pdf=screen.getByRole<HTMLButtonElement>('button',{name:'PDF فهرست واحدها'});
  expect((document.querySelector('[data-directory-contacts]') as HTMLInputElement).checked).toBe(false);
  expect((document.querySelector('[data-directory-charge]') as HTMLInputElement).checked).toBe(false);
  fireEvent.change(document.querySelector('[data-directory-block]')!,{target:{value:'A'}});
  fireEvent.change(document.querySelector('[data-directory-occupancy]')!,{target:{value:'occupied'}});
  expect(document.querySelectorAll('[data-directory-list]>details:not([hidden])')).toHaveLength(1);
  expect(document.querySelector('[data-directory-count]')?.textContent).toContain('۱ واحد');
  expect(xlsx.disabled).toBe(false);
  expect(pdf.disabled).toBe(false);
  fireEvent.input(document.querySelector('[data-directory-query]')!,{target:{value:'بدون نتیجه'}});
  expect(xlsx.disabled).toBe(true);
  expect(pdf.disabled).toBe(true);
  fireEvent.input(document.querySelector('[data-directory-query]')!,{target:{value:'مالک موردنظر'}});
  expect(xlsx.disabled).toBe(false);
  expect(api).toHaveBeenCalledTimes(1);
  vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
  vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[{...building,canManage:false,units:[{id:'one',number:'1',area:70,roles:['owner'],people:[]}]}]})));
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('units');
  expect(document.querySelector('[data-unit-directory-export]')).toBeNull();
  expect(screen.queryByRole('button',{name:'Excel فهرست واحدها'})).toBeNull();
 }finally{vi.unstubAllGlobals()}
});

it('validates all eight guest charge formulas, vacancy and grouped amounts',async()=>{
 const {readFileSync}=await import('node:fs');
 const {runInNewContext}=await import('node:vm');
 const src=readFileSync('wordpress/ideal-core/ideal.js','utf8');
 const assert=(await import('node:assert')).strict;
 const code=src.slice(src.indexOf('const chargeMethods='),src.indexOf('function displayChargeQuote('));
const {chargeKeys,chargeValue,guestChargeQuote}=runInNewContext(code+';({chargeKeys,chargeValue,guestChargeQuote})',{digits:(s:string)=>s.replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16)).replace(/[,٬]/g,'')});
const b={units:[{id:'one',area:70,occupants:2},{id:'empty',area:80,occupants:0}]};
const rates:Record<string,number>={fixed:500,people:100,area:10,product:3};
const expected={fixed:500,people:200,area:700,people_area:900,fixed_people:700,fixed_area:1200,fixed_people_area:1400,people_times_area:420};
for(const [method,total] of Object.entries(expected)){
 const input={charge_method:method,vacancy:'exclude',rates:Object.fromEntries(chargeKeys[method].map((k:string)=>[k,rates[k]]))};
 const quote=guestChargeQuote(b,input);
 assert.equal(quote.rows[0].amount,total);assert.equal(quote.rows[1].amount,0);
 assert.throws(()=>guestChargeQuote({units:[{area:20}]},input));
}
assert.equal(guestChargeQuote({units:[{}]},{rates:{fixed:12},vacancy:'include'}).rows[0].amount,12);
for(const value of ['','1e3','1,2','1.2','-1','1,234٬000','1000000000001'])assert.ok(Number.isNaN(chargeValue(value)));
assert.equal(chargeValue('۱۲٬۳۴۵'),12345);assert.equal(chargeValue('۰'),0);
});

it.each([true,false])('opens scoped Persian calendar entries and omits invalid dates, manager=%s',async manager=>{
 vi.resetModules();vi.setSystemTime(new Date('2026-12-20T12:00:00Z'));
 document.body.innerHTML='<div id="ideal-app"></div>';
 const base=makeBuilding('agenda');
 const building={...base,canManage:manager,units:manager?base.units:[{...base.units[0],roles:['owner'],people:[]}],events:[...base.events,
  {id:'check',type:'check_create',due:'2026-12-01',title:'QA pending check',amount:100,at},
  {id:'bad',type:'announcement',on:'2026-12-32',title:'QA invalid'}]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  choose('agenda');
  const openDay=()=>fireEvent.click(document.querySelector('.ideal-agenda [data-page="agenda_day"]')!);
  openDay();
  const day=document.querySelector('.ideal-agenda details[open]')!;
  expect(day.textContent).not.toContain('QA invalid');
  expect(Boolean(day.querySelector('[data-page="checks"]'))).toBe(manager);
  expect(Boolean(day.querySelector('[data-page="cash_documents"]'))).toBe(manager);
  choose('agenda_next');expect(document.querySelector('.ideal-agenda details')).toBeNull();
  choose('agenda_today');openDay();
  fireEvent.click(document.querySelector('.ideal-agenda details[open] [data-page="list"]')!);
  expect(document.querySelector('.ideal-agenda')).toBeNull();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.useRealTimers();vi.unstubAllGlobals()}
});

it('refreshes only the current dashboard, preserves its data offline and clears revoked access',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const initial=makeBuilding('private');
 const updated={...initial,events:[{...initial.events[0],amount:2000}]};
 const api=vi.fn().mockResolvedValueOnce({ok:true,json:async()=>[initial]})
  .mockResolvedValueOnce({ok:true,json:async()=>[updated]})
  .mockResolvedValueOnce({ok:false,status:401,json:async()=>({message:'expired'})});
 vi.stubGlobal('idealConfig',{url:'/test',requestCode:'/otp',manager:false});vi.stubGlobal('fetch',api);
 const online=vi.spyOn(navigator,'onLine','get');
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  online.mockReturnValue(false);
  choose('dashboard_refresh');
  expect(document.querySelector('[data-dashboard-refresh-status]')?.textContent).toContain('اینترنت قطع است');
  expect(api).toHaveBeenCalledTimes(1);
  online.mockReturnValue(true);
  choose('dashboard_refresh');
  await screen.findByText('اطلاعات داشبورد به‌روز شد.');
  expect(document.querySelector('.ideal-emerald-kpis')?.textContent).toContain('۲٬۰۰۰ تومان');
  choose('dashboard_refresh');
  await screen.findByLabelText('شماره موبایل');
  expect(document.querySelector('.ideal-emerald-dashboard')).toBeNull();
  expect(screen.queryByText('ساختمان private')).toBeNull();
  expect(api.mock.calls.every(args=>args[1].method==='GET')).toBe(true);
 }finally{online.mockRestore();vi.unstubAllGlobals()}
});

it('saves the automatic in-app reminder schedule in place and hides editing from expired managers',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building={...makeBuilding('A'),reminder_days:0,notifications:[],sms_outbox:[],structure_receipts:[] as Record<string,unknown>[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   expect(body).toMatchObject({type:'reminder_settings',building:'A',days:'14'});
   building.reminder_days=14;building.structure_receipts.push({id:body.id,type:body.type,target:body.id});
   throw new TypeError('response lost');
  }
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  choose('notifications');
  const trigger=await screen.findByRole('button',{name:'تنظیم یادآوری خودکار بدهی'});
  const header=document.querySelector('.ideal-workspace-header'),list=document.querySelector('[data-notice-list]');
  fireEvent.click(trigger);
  const field=screen.getByLabelText<HTMLSelectElement>('یادآوری خودکار بدهی');
  expect(field.value).toBe('0');
  fireEvent.change(field,{target:{value:'14'}});
  fireEvent.submit(field.closest('form')!);
  await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
  expect(document.querySelector('[data-reminder-summary]')?.textContent).toContain('۱۴ روز');
  expect(document.querySelector('.ideal-workspace-header')).toBe(header);
  expect(document.querySelector('[data-notice-list]')).toBe(list);
  expect(api.mock.calls.filter(args=>args[1].method==='POST')).toHaveLength(1);
  fireEvent.click(screen.getByRole('button',{name:'تنظیم یادآوری خودکار بدهی'}));
  expect(screen.getByLabelText<HTMLSelectElement>('یادآوری خودکار بدهی').value).toBe('14');
  fireEvent.click(screen.getByRole('button',{name:'بستن پنجره'}));
  vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
  vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[{...building,plan:{read_only:true,status:'expired',name:'آزمایشی',units:3,rate:0,total:0,period:'ماه',balance:0,otp:0,reminder:0}}]})));
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('heading',{name:'خانه'});
  choose('notifications');await screen.findByText(/یادآوری خودکار بدهی: ۱۴ روز/);
  expect(screen.queryByRole('button',{name:'تنظیم یادآوری خودکار بدهی'})).toBeNull();
 }finally{vi.unstubAllGlobals()}
});
