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
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت'}))[0]);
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
