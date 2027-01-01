// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, waitFor} from '@testing-library/dom';

afterEach(()=>{
 vi.restoreAllMocks();
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it.each(['confirmed','offline','mismatch','invalid'] as const)('handles an expense save with %s result without automatic retries',async mode=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',floors:[],units:[],canManage:true,events:[] as Record<string,unknown>[]};
 let reads=0;
 const writes:Record<string,unknown>[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   writes.push(body);
   if(mode==='invalid')return {ok:false,status:400,json:async()=>({message:'مبلغ رد شد'})};
   if(writes.length>1)return {ok:false,status:409,json:async()=>({message:'ثبت تکراری'})};
   building.events.push({...body,amount:mode==='mismatch'?4501:body.amount,at:'2026-12-15T08:00:00Z'});
   throw new TypeError('response lost after save');
  }
  reads++;
  if(mode==='offline'&&reads===2)throw new TypeError('offline');
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت هزینه'}))[0]);
 const form=document.querySelector('form')!;
 fireEvent.input(screen.getByLabelText('عنوان'),{target:{value:'سرویس آسانسور'}});
 fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۴۵۰۰'}});
 fireEvent.submit(form);
 if(mode==='offline'){
  const notice=await screen.findByText(/نتیجهٔ ثبت مشخص نیست/);
  expect(notice.getAttribute('role')).toBe('status');
  expect(screen.getByRole('alert').textContent).toBe('');
  expect((screen.getByLabelText('عنوان') as HTMLInputElement).value).toBe('سرویس آسانسور');
  expect((screen.getByLabelText('مبلغ به تومان') as HTMLInputElement).value).toBe('۴۵۰۰');
  expect(writes).toHaveLength(1);
  expect(document.querySelector('form')).toBe(form);
  fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۴۶۰۰'}});
  fireEvent.submit(form);
  await screen.findByText(/نتیجهٔ ثبت قبلی هنوز مشخص نیست/);
  expect(writes).toHaveLength(1);
  fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۴۵۰۰'}});
  fireEvent.submit(form);
 }
 if(mode==='mismatch')await screen.findByText(/با اطلاعات فعلی فرق دارد/);
 else if(mode==='invalid')await screen.findByText('مبلغ رد شد');
 else{
  await waitFor(()=>expect(screen.getByRole('alert').textContent).toBe('ثبت شد'));
  expect(screen.getByText(/هزینه · سرویس آسانسور/)).toBeTruthy();
 }
 expect(reads).toBe(mode==='offline'?3:mode==='invalid'?1:2);
 expect(writes).toHaveLength(mode==='offline'?2:1);
 expect(building.events).toHaveLength(mode==='invalid'?0:1);
 if(mode==='offline')expect(writes[1].id).toBe(writes[0].id);
});

it.each(['before-click','during-request'] as const)('keeps expense input and waits for a manual retry when internet disconnects %s',async mode=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 let online=true,reads=0;
 vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 const building={id:'b',name:'ساختمان',floors:[],units:[],canManage:true,events:[] as Record<string,unknown>[]};
 const writes:Record<string,unknown>[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   writes.push(body);
   if(mode==='during-request'&&writes.length===1){
    online=false;
    window.dispatchEvent(new Event('offline'));
    throw new TypeError('network unavailable');
   }
   building.events.push({...body,number:building.events.length+1,at:'2026-12-17T08:00:00Z'});
   return {ok:true,json:async()=>({saved:true})};
  }
  reads++;
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت هزینه'}))[0]);
 const form=document.querySelector<HTMLFormElement>('[data-expense-form]')!;
 const title=screen.getByLabelText<HTMLInputElement>('عنوان');
 const amount=screen.getByLabelText<HTMLInputElement>('مبلغ به تومان');
 const submit=form.querySelector<HTMLButtonElement>('button:not([type])')!;
 fireEvent.input(title,{target:{value:'تعمیر پمپ آب'}});
 fireEvent.input(amount,{target:{value:'۲۵۰٬۰۰۰'}});
 if(mode==='before-click'){
  online=false;
  window.dispatchEvent(new Event('offline'));
 }
 fireEvent.click(submit);
 const message=await screen.findByText(mode==='before-click'?/اینترنت قطع است. هزینه هنوز ثبت نشده است/:/ارتباط اینترنت قطع یا ناپایدار است.*هنوز ثبت هزینه تأیید نشده است/);
 expect(message.getAttribute('role')).toBe('status');
 expect(submit.nextElementSibling).toBe(message);
 expect(message.textContent).toContain('لطفاً دوباره سعی کنید');
 expect(screen.getByRole('alert').textContent).toBe('');
 expect(document.querySelector('[data-expense-form]')).toBe(form);
 expect(title.value).toBe('تعمیر پمپ آب');
 expect(amount.value).toBe('۲۵۰٬۰۰۰');
 expect(submit.disabled).toBe(false);
 expect(form.hasAttribute('aria-busy')).toBe(false);
 expect(writes).toHaveLength(mode==='before-click'?0:1);
 expect(reads).toBe(1);
 expect(building.events).toHaveLength(0);
 // Further clicks while offline must not send requests or clear the fields.
 fireEvent.click(submit);
 expect(writes).toHaveLength(mode==='before-click'?0:1);
 expect(reads).toBe(1);
 expect(title.value).toBe('تعمیر پمپ آب');
 expect(amount.value).toBe('۲۵۰٬۰۰۰');
 if(mode==='before-click'){
  // No request was sent, so editing the draft is safe.
  fireEvent.input(amount,{target:{value:'۲۶۰٬۰۰۰'}});
 }
 // Coming online does not trigger a write: only the manager's next click can do so.
 online=true;
 window.dispatchEvent(new Event('online'));
 await new Promise(resolve=>setTimeout(resolve,0));
 expect(writes).toHaveLength(mode==='before-click'?0:1);
 expect(reads).toBe(1);
 expect(document.querySelector('[data-expense-form]')).toBe(form);
 fireEvent.click(submit);
 await waitFor(()=>expect(screen.getByRole('alert').textContent).toBe('ثبت شد'));
 expect(writes).toHaveLength(mode==='before-click'?1:2);
 expect(building.events).toHaveLength(1);
 expect(building.events[0]).toMatchObject({type:'expense',building:'b',title:'تعمیر پمپ آب',amount:mode==='before-click'?260000:250000});
 if(mode==='during-request')expect(writes[1].id).toBe(writes[0].id);
});

it('shows a live progress message on a slow receipt, confirms in green, then follows the normal route',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 let online=true,reads=0;
 vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 const building={id:'b',name:'ساختمان',floors:[],units:[{id:'u',number:'12',area:70}],canManage:true,
  events:[{id:'i',type:'invoice',unit:'u',role:'resident',title:'شارژ',number:1,amount:120000,at:'2026-12-17T08:00:00Z'}] as Record<string,unknown>[]};
 const writes:Record<string,unknown>[]=[];
 let finish:()=>void=()=>{};
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));writes.push(body);
   await new Promise<void>(resolve=>{finish=resolve;});
   building.events.push({...body,number:building.events.length+1,at:'2026-12-17T08:00:00Z'});
   return {ok:true,json:async()=>({saved:true})};
  }
  reads++;
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت'}))[0]);
 const form=document.querySelector<HTMLFormElement>('form')!;
 const submit=form.querySelector<HTMLButtonElement>('button:not([type])')!;
 const description=screen.getByLabelText<HTMLInputElement>('توضیحات (اختیاری)');
 const amount=screen.getByLabelText<HTMLInputElement>('مبلغ به تومان');
 fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'cash'}});
 fireEvent.input(description,{target:{value:'بابت آذر'}});
 fireEvent.input(amount,{target:{value:'۳۰٬۰۰۰'}});
 online=false;
 fireEvent.click(submit);
 expect(submit.nextElementSibling?.textContent).toContain('اینترنت قطع است');
 expect(description.value).toBe('بابت آذر');
 expect(amount.value).toBe('۳۰٬۰۰۰');
 expect(writes).toHaveLength(0);
 online=true;window.dispatchEvent(new Event('online'));
 expect(writes).toHaveLength(0);
 fireEvent.click(submit);
 await waitFor(()=>expect(writes).toHaveLength(1));
 expect(submit.disabled).toBe(true);
 expect(submit.nextElementSibling?.getAttribute('data-form-status')).toBe('loading');
 expect(submit.nextElementSibling?.textContent).toContain('در حال ثبت اطلاعات');
 expect(document.querySelector('form')).toBe(form);
 fireEvent.submit(form);
 expect(writes).toHaveLength(1);
 expect(reads).toBe(1);
 finish();
 const green=await screen.findByText(/اطلاعات شما ثبت شد. در حال آماده‌سازی/);
 expect(green.getAttribute('data-form-status')).toBe('success');
 expect(submit.nextElementSibling).toBe(green);
 expect(document.querySelector('form')).toBe(form);
 await screen.findByText('ثبت شد');
 expect(screen.getByRole('alert').getAttribute('data-form-status')).toBe('success');
 expect(screen.getByRole('heading',{name:'صورتحساب‌ها'})).toBeTruthy();
 expect(writes).toHaveLength(1);
 expect(reads).toBe(2);
});

it('keeps the confirmed expense form when its following read fails and continues without a second write',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 let online=true;
 vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 const building={id:'b',name:'ساختمان',floors:[],units:[],canManage:true,events:[] as Record<string,unknown>[]};
 const writes:Record<string,unknown>[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));writes.push(body);
   building.events.push({...body,number:building.events.length+1,at:'2026-12-17T08:00:00Z'});
   online=false;
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت هزینه'}))[0]);
 const form=document.querySelector<HTMLFormElement>('[data-expense-form]')!;
 const title=screen.getByLabelText<HTMLInputElement>('عنوان');
 const amount=screen.getByLabelText<HTMLInputElement>('مبلغ به تومان');
 fireEvent.input(title,{target:{value:'پمپ'}});
 fireEvent.input(amount,{target:{value:'۵۰۰۰'}});
 fireEvent.click(form.querySelector('button')!);
 const next=await screen.findByRole('button',{name:'ادامه'});
 expect(next.nextElementSibling?.getAttribute('data-form-status')).toBe('success');
 expect(next.nextElementSibling?.textContent).toContain('اطلاعات شما ثبت شد. اینترنت قطع');
 expect(title.value).toBe('پمپ');
 expect(amount.value).toBe('۵۰۰۰');
 expect(title.disabled).toBe(true);
 expect(writes).toHaveLength(1);
 fireEvent.click(next);
 expect(writes).toHaveLength(1);
 online=true;window.dispatchEvent(new Event('online'));
 expect(writes).toHaveLength(1);
 fireEvent.click(next);
 await screen.findByText('ثبت شد');
 expect(writes).toHaveLength(1);
 expect(building.events).toHaveLength(1);
 expect(screen.getByRole('heading',{name:'گردش صندوق'})).toBeTruthy();
});
