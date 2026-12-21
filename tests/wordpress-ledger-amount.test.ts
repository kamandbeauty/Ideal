// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, waitFor} from '@testing-library/dom';

afterEach(()=>{
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it('rejects ambiguous amounts before saving and accepts grouped Persian digits',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const writes:Record<string,unknown>[]=[];
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[],canManage:true,events:[]};
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST')writes.push(JSON.parse(String(options.body)));
  return {ok:true,json:async()=>structuredClone([building])};
 }));
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت هزینه'}))[0]);
 const field=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
 const title=screen.getByLabelText('عنوان') as HTMLInputElement;
 fireEvent.input(title,{target:{value:'سرویس آسانسور'}});
 for(const value of ['1e3','1,2','۵۰۰٫۵','۰','۱۰۰۰۰۰۰۰۰۰۰۰۱','']){
  fireEvent.input(field,{target:{value}});
  fireEvent.submit(field.form!);
  expect(field.getAttribute('aria-invalid')).toBe('true');
  expect(document.activeElement).toBe(field);
  expect(field.value).toBe(value);
  expect(title.value).toBe('سرویس آسانسور');
  expect(writes).toHaveLength(0);
 }
 fireEvent.input(field,{target:{value:'۴٬۵۰۰'}});
 expect(field.hasAttribute('aria-invalid')).toBe(false);
 fireEvent.submit(field.form!);
 await waitFor(()=>expect(writes).toHaveLength(1));
 expect(writes[0]).toMatchObject({type:'expense',amount:4500,title:'سرویس آسانسور'});
});

it('shows the selected invoice balance and leaves excess receipts unsaved',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const writes:Record<string,unknown>[]=[];
 const at='2026-12-15T08:00:00Z';
 const invoice=(id:string,number:number,amount:number)=>({id,number,amount,at,type:'invoice',title:'شارژ',unit:'u',role:'resident'});
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱'}],canManage:true,events:[
  invoice('small',1,1000),invoice('large',2,2500),{id:'p',at,number:3,type:'payment',target:'small',amount:200}
 ]};
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST')writes.push(JSON.parse(String(options.body)));
  return {ok:true,json:async()=>structuredClone([building])};
 }));
 await import('../wordpress/ideal-core/ideal.js');
 await screen.findByRole('heading',{name:'آخرین صورتحساب‌ها'});
 const card=document.querySelector<HTMLDetailsElement>('details:has([data-page="invoice_payment"][data-target="small"])')!;
 card.open=true;
 fireEvent.click(card.querySelector('[data-page="invoice_payment"]')!);
 const field=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
 const picker=screen.getByLabelText('فاکتور');
 fireEvent.change(picker,{target:{value:'small'}});
 fireEvent.input(field,{target:{value:'۱۲۰۰'}});
 fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'cash'}});
 fireEvent.submit(field.form!);
 expect(field.getAttribute('aria-invalid')).toBe('true');
 expect(screen.getByText(/بیشتر از مانده.*۸۰۰/)).toBeTruthy();
 expect(document.activeElement).toBe(field);
 expect(writes).toHaveLength(0);
 fireEvent.change(picker,{target:{value:'large'}});
 expect(field.hasAttribute('aria-invalid')).toBe(false);
 expect(field.value).toBe('۱۲۰۰');
 fireEvent.submit(field.form!);
 await waitFor(()=>expect(writes).toHaveLength(1));
 expect(writes[0]).toMatchObject({type:'payment',amount:1200,target:'large',method:'cash'});
});


it('records unit credit without invoice, bank tracking code or photo',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const posts:Record<string,unknown>[]=[];
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱'}],canManage:true,events:[] as any[]};
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const data=JSON.parse(String(options.body));posts.push(data);
   building.events.push({...data,at:'2026-12-16T08:00:00Z',number:1});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>structuredClone([building])};
 }));
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت از واحد'}))[0]);
 const field=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
 expect(screen.queryByLabelText('فاکتور')).toBeNull();
 expect(screen.getByLabelText('روش دریافت').querySelectorAll('option')).toHaveLength(4);
 expect(screen.getByLabelText('کد رهگیری (اختیاری)').hasAttribute('required')).toBe(false);
 expect(screen.getByLabelText(/تصویر/).hasAttribute('required')).toBe(false);
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'u'}});
 for (const method of ['bank','cash','pos']){
  if(posts.length){
   fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت از واحد'}))[0]);
   fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'u'}});
  }
  const amount=screen.getByLabelText('مبلغ به تومان') as HTMLInputElement;
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:method}});
  fireEvent.input(amount,{target:{value:'۴٬۵۰۰'}});
  fireEvent.submit(amount.form!);
  await screen.findByRole('button',{name:'دریافت‌های واحدها'});
  const post=posts.at(-1)!;
  expect(post).toMatchObject({type:'advance_deposit',unit:'u',role:'resident',fund:'default',method,amount:4500,reference:''});
  expect(post).not.toHaveProperty('target');
  expect(post).not.toHaveProperty('image');
 }
 expect(posts).toHaveLength(3);
});

it.each([true,false])('lists standalone receipt methods and only offers creation to managers (%s)',async canManage=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const deposit={type:'advance_deposit',unit:'u',role:'resident',amount:2500,at,fund:'default'};
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱'}],canManage,events:[
  {...deposit,id:'legacy',number:1},
  {...deposit,id:'pos',number:2,method:'pos',has_image:true},
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone([building])}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 await screen.findByRole('heading',{name:'آخرین صورتحساب‌ها'});
 const nav=document.querySelector('[data-page="receipt_history"]');
 if(!canManage){
  expect(nav).toBeNull();
  expect(screen.queryByRole('button',{name:'ثبت دریافت از واحد'})).toBeNull();
  expect(api).toHaveBeenCalledTimes(1);
  return;
 }
 fireEvent.click(nav!);
 const row=screen.getByText(/^دریافت از واحد · کارت‌خوان ·/);
 expect(row.tagName).toBe('SUMMARY');
 expect(screen.getByText(/^پیش‌پرداخت ·/).tagName).toBe('SUMMARY');
 fireEvent.click(screen.getByRole('button',{name:'ثبت دریافت از واحد'}));
 expect(screen.getByLabelText('شماره واحد')).toBeTruthy();
 expect(screen.queryByLabelText('فاکتور')).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
});

it('filters standalone receipts by method without changing the balance, entries or network state',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const deposit={type:'advance_deposit',unit:'u',role:'resident',amount:2500,at,fund:'default'};
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱'}],canManage:true,events:[
  {...deposit,id:'legacy',number:1},
  {...deposit,id:'pos',number:2,method:'pos',has_image:true},
  {type:'fund_create',id:'bank-fund',title:'حساب بانک',kind:'bank',amount:0,at},
  {...deposit,id:'bank',number:3,method:'bank',fund:'bank-fund'},
  {type:'fund_transfer',id:'transfer',from:'bank-fund',to:'default',amount:200,at},
  {type:'financial_reverse',source_type:'advance_deposit',id:'reverse',number:5,reverses:'pos',amount:2500,cash_delta:-2500,fund:'default',unit:'u',role:'resident',reason:'اصلاح ثبت',at},
  {type:'expense',id:'expense',number:4,amount:500,title:'سرویس آسانسور',fund:'default',at},
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone([building])}));
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 await screen.findByRole('heading',{name:'آخرین صورتحساب‌ها'});
 fireEvent.click(document.querySelector('[data-page="receipt_history"]')!);
 const filter=screen.getByLabelText('فیلتر دریافت از واحد');
 const balance=document.querySelector('[data-ledger-balance]')!.textContent;
 const rows=document.querySelector('[data-ledger-rows]')!;
 const visible=()=>Array.from(rows.children).filter(row=>!row.hasAttribute('hidden')).map(row=>row.querySelector('summary')!.textContent);
 const all=visible();
 expect(all).toHaveLength(7);
 expect(all).toContainEqual(expect.stringContaining('سند معکوس'));
 filter.focus();
 fireEvent.change(filter,{target:{value:'unit'}});
 expect(visible()).toEqual([expect.stringContaining('بانکی'),expect.stringContaining('کارت‌خوان')]);
 fireEvent.change(filter,{target:{value:'pos'}});
 expect(visible()).toEqual([expect.stringMatching(/کارت‌خوان.*برگشت‌خورده/)]);
 fireEvent.change(filter,{target:{value:'bank'}});
 expect(visible()).toEqual([expect.stringContaining('بانکی')]);
 expect(visible()[0]).not.toContain('برگشت‌خورده');
 fireEvent.change(filter,{target:{value:'cash'}});
 expect(visible()).toEqual([]);
 expect(document.querySelector('[data-ledger-empty]')?.hasAttribute('hidden')).toBe(false);
 fireEvent.change(filter,{target:{value:''}});
 expect(visible()).toEqual(all);
 expect(document.querySelector('[data-ledger-empty]')?.hasAttribute('hidden')).toBe(true);
 const fundFilter=screen.getByLabelText('فیلتر صندوق');
 const fundBalance=document.querySelector('[data-ledger-fund-balance]')!;
 expect(fundBalance.hasAttribute('hidden')).toBe(true);
 fireEvent.change(fundFilter,{target:{value:'bank-fund'}});
 expect(fundBalance.textContent).toBe('ماندهٔ حساب بانک (همهٔ تراکنش‌ها): ۲٬۳۰۰ تومان');
 expect(visible()).toEqual([expect.stringContaining('انتقال'),expect.stringContaining('بانکی'),expect.stringContaining('مانده اولیه')]);
 fireEvent.change(filter,{target:{value:'pos'}});
 expect(visible()).toEqual([]);
 expect(fundBalance.textContent).toBe('ماندهٔ حساب بانک (همهٔ تراکنش‌ها): ۲٬۳۰۰ تومان');
 expect(screen.getByText('تراکنشی مطابق این فیلترها نیست.').hasAttribute('hidden')).toBe(false);
 const unitFilter=screen.getByLabelText('شماره واحد دریافت') as HTMLSelectElement;
 const monthFilter=screen.getByLabelText('ماه شمسی دریافت') as HTMLSelectElement;
 fireEvent.change(unitFilter,{target:{value:'u'}});
 fireEvent.change(monthFilter,{target:{value:'1405/09'}});
 const reset=screen.getByRole('button',{name:'پاک کردن فیلترهای گردش صندوق'});
 const download=screen.getByRole('button',{name:'اکسل گردش نمایش‌داده‌شده'}) as HTMLButtonElement;
 expect(download.disabled).toBe(true);
 reset.focus();
 fireEvent.click(reset);
 for(const select of [filter,fundFilter,unitFilter,monthFilter])expect((select as HTMLSelectElement).value).toBe('');
 expect(reset.hasAttribute('hidden')).toBe(true);
 expect(fundBalance.hasAttribute('hidden')).toBe(true);
 expect(document.activeElement).toBe(filter);
 expect(download.disabled).toBe(false);
 expect(visible()).toEqual(all);
 fireEvent.change(filter,{target:{value:'pos'}});
 fireEvent.change(fundFilter,{target:{value:'default'}});
 expect(fundBalance.textContent).toBe('ماندهٔ صندوق اصلی (همهٔ تراکنش‌ها): ۲٬۲۰۰ تومان');
 expect(visible()).toEqual([expect.stringMatching(/کارت‌خوان.*برگشت‌خورده/)]);
 fireEvent.change(filter,{target:{value:''}});
 expect(visible()).toContainEqual(expect.stringContaining('انتقال'));
 expect(visible()).not.toContainEqual(expect.stringContaining('بانکی'));
 fireEvent.change(fundFilter,{target:{value:''}});
 expect(fundBalance.hasAttribute('hidden')).toBe(true);
 expect(fundBalance.textContent).toBe('');
 expect(visible()).toEqual(all);
 expect(document.querySelector('[data-ledger-balance]')!.textContent).toBe(balance);
 expect(document.activeElement).toBe(filter);
 expect(api).toHaveBeenCalledTimes(1);
});
