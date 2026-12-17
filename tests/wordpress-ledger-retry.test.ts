// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, waitFor} from '@testing-library/dom';

afterEach(()=>{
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
  await screen.findByText(/نتیجهٔ ثبت مشخص نیست/);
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

it.each(['confirmed','offline','wrong-method','wrong-unit','wrong-photo'] as const)('reconciles an invoice-free POS receipt by the original request (%s)',async mode=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',floors:[],units:[{id:'one',number:'۱'},{id:'two',number:'۲'}],canManage:true,events:[] as Record<string,unknown>[]};
 const writes:Record<string,unknown>[]=[];
 let reads=0;
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   writes.push(body);
   if(writes.length>1)return {ok:false,status:409,json:async()=>({message:'ثبت تکراری'})};
   building.events.push({...body,at:'2026-12-16T08:00:00Z',number:1,...(mode==='wrong-method'?{method:'bank'}:mode==='wrong-unit'?{unit:'two'}:mode==='wrong-photo'?{has_image:true}:{})});
   throw new TypeError('response lost after save');
  }
  reads++;
  if(mode==='offline'&&reads===2)throw new TypeError('still offline');
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت'}))[0]);
 const form=document.querySelector('[data-unit-receipt]')!;
 const method=screen.getByLabelText('روش دریافت');
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'one'}});
 fireEvent.change(method,{target:{value:'pos'}});
 fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۲۰٬۰۰۰'}});
 fireEvent.submit(form);
 if(mode==='offline'){
  await screen.findByText(/نتیجهٔ ثبت مشخص نیست/);
  fireEvent.change(method,{target:{value:'cash'}});
  fireEvent.submit(form);
  await screen.findByText(/نتیجهٔ ثبت قبلی هنوز مشخص نیست/);
  expect(writes).toHaveLength(1);
  fireEvent.change(method,{target:{value:'pos'}});
  fireEvent.submit(form);
 }
 if(mode.startsWith('wrong')){
  await screen.findByText(/با اطلاعات فعلی فرق دارد/);
  expect(document.querySelector('[data-unit-receipt]')).toBe(form);
 }else{
  await screen.findByRole('heading',{name:'گردش صندوق'});
  expect(screen.getByText(/^دریافت از واحد · کارت‌خوان ·/)).toBeTruthy();
 }
 expect(writes[0]).toMatchObject({type:'advance_deposit',unit:'one',fund:'default',method:'pos',amount:20000,reference:''});
 expect(writes[0]).not.toHaveProperty('target');
 expect(building.events).toHaveLength(1);
 expect(reads).toBe(mode==='offline'?3:2);
 expect(writes).toHaveLength(mode==='offline'?2:1);
 if(mode==='offline')expect(writes[1].id).toBe(writes[0].id);
});

it('keeps receipt data and announces offline and slow submission beside its button',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',floors:[],units:[{id:'one',number:'۱'}],canManage:true,events:[] as Record<string,unknown>[]};
 let online=false;
 const connection=vi.spyOn(window.navigator,'onLine','get').mockImplementation(()=>online);
 let finish:((response:unknown)=>void)|undefined;
 const api=vi.fn(async(_url:string,options:RequestInit)=>options.method==='POST'
  ? new Promise(resolve=>{finish=resolve;})
  : {ok:true,json:async()=>structuredClone([building])});
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت'}))[0]);
  const form=document.querySelector('[data-unit-receipt]') as HTMLFormElement;
  const submit=form.querySelector('button')!;
  const amount=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
  fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'one'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'bank'}});
  fireEvent.input(amount,{target:{value:'۵۰۰۰۰'}});
  fireEvent.submit(form);
  expect(form.nextElementSibling?.textContent).toMatch(/اینترنت قطع است/);
  expect(amount.value).toBe('۵۰۰۰۰');
  expect(api).toHaveBeenCalledTimes(1);
  online=true;
  window.dispatchEvent(new Event('online'));
  expect(api).toHaveBeenCalledTimes(1);
  fireEvent.submit(form);
  expect(submit.disabled).toBe(true);
  expect(form.getAttribute('aria-busy')).toBe('true');
  expect(form.nextElementSibling?.textContent).toMatch(/در حال ثبت دریافت/);
  fireEvent.submit(form);
  await waitFor(()=>expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','POST']));
  finish!({ok:false,status:400,json:async()=>({message:'ثبت دریافت رد شد.'})});
  await screen.findByText('ثبت دریافت رد شد.');
  expect(form.nextElementSibling?.textContent).toBe('ثبت دریافت رد شد.');
  expect(amount.value).toBe('۵۰۰۰۰');
  expect(form.getAttribute('aria-busy')).toBeNull();
  expect(submit.disabled).toBe(false);
 }finally{connection.mockRestore();}
});

it.each(['expense','invoice'] as const)('keeps the %s draft offline and only confirms after a successful manual save',async type=>{
 const expense=type==='expense';
 const label=expense?'ثبت هزینه':'صدور شارژ';
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',floors:[],units:[{id:'one',number:'۱'}],canManage:true,events:[] as Record<string,unknown>[]};
 let online=false;
 const connection=vi.spyOn(window.navigator,'onLine','get').mockImplementation(()=>online);
 let confirm:((response:unknown)=>void)|undefined;
 let written:Record<string,unknown>|undefined;
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method!=='POST')return {ok:true,json:async()=>structuredClone([building])};
  written=JSON.parse(String(options.body));
  return new Promise(resolve=>{confirm=resolve;});
 });
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const menu=await screen.findByRole('button',{name:/منوی امکانات/});
  fireEvent.click(menu);
  const nav=screen.getByRole('navigation',{name:'منوی آپارتانو'});
  const open=nav.querySelector<HTMLButtonElement>('[data-page="'+type+'"]');
  expect(open).not.toBeNull();
  fireEvent.click(open!);
  const title=screen.getByLabelText<HTMLInputElement>('عنوان');
  const amount=screen.getByLabelText<HTMLInputElement>('مبلغ به تومان');
  const form=title.form!;
  const submit=form.querySelector('button')!;
  fireEvent.input(title,{target:{value:'سرویس آسانسور'}});
  fireEvent.input(amount,{target:{value:'۴۵۰۰'}});
  fireEvent.submit(form);
  const status=form.nextElementSibling;
  expect(status?.textContent).toMatch(/اینترنت قطع است/);
  expect(form.getAttribute('aria-busy')).toBeNull();
  expect(submit.disabled).toBe(false);
  expect(amount.value).toBe('۴۵۰۰');
  expect(title.value).toBe('سرویس آسانسور');
  expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET']);
  online=true;
  window.dispatchEvent(new Event('online'));
  expect(api).toHaveBeenCalledTimes(1);
  fireEvent.submit(form);
  fireEvent.submit(form);
  expect(status?.textContent).toMatch('در حال '+label+'…');
  expect(submit.disabled).toBe(true);
  expect(screen.queryByText('ثبت شد',{exact:true})).toBeNull();
  await waitFor(()=>expect(written).toMatchObject({amount:4500,type,title:'سرویس آسانسور',...(expense?{}:{unit:'one',role:'resident'})}));
  expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','POST']);
  building.events.push({...written,number:1,at:'2026-12-16T08:00:00Z'});
  confirm!({ok:true,json:async()=>({saved:true})});
  await waitFor(()=>expect(screen.getByRole('alert').textContent).toBe('ثبت شد'));
  expect(form.isConnected).toBe(false);
  expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','POST','GET']);
 }finally{connection.mockRestore();}
});
