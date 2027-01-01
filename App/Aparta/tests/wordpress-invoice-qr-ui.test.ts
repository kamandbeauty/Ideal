// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, waitFor} from '@testing-library/dom';

afterEach(() => {
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it('rejects a QR from a different building and opens only the selected building invoice without writing', async () => {
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const makeBuilding=(id:string,title:string)=>({
  id,name:'ساختمان '+id,canManage:true,floors:[{id:'floor',name:'طبقه فعلی'}],
  units:[{id:'u-'+id,number:'9',block:'بلوک فعلی',floor:'floor',area:80,people:[]}],
  events:[{id:'invoice-'+id,unit:'u-'+id,role:'resident',type:'invoice',title,print_unit:{number:'1',block:'الف',floor:'طبقه قبلی'},number:42,amount:125000,at:'2026-12-12T10:00:00Z'}],
 });
 const workspace=[makeBuilding('a','شارژ آزمایشی الف'),makeBuilding('b','شارژ آزمایشی ب')];
 let rejectRead=false;
 const api=vi.fn(async(_url:string,_options:RequestInit)=>{
  if(rejectRead) throw new Error('offline');
  return {ok:true,json:async()=>structuredClone(workspace)};
 });
 vi.stubGlobal('idealConfig',{url:'/workspace',name:'مدیر آزمایشی'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'ساختمان a'}));
 expect(screen.queryByText('ساختمان b')).toBeNull();
 const buttons=await screen.findAllByRole('button',{name:'صورتحساب‌ها'});
 fireEvent.click(buttons[0]);
 const input=screen.getByLabelText('متن کد QR') as HTMLInputElement;
 const check=(value:string)=>{
  fireEvent.input(input,{target:{value}});
  fireEvent.submit(input.form!);
 };
 check('not a QR');
 expect(input.getAttribute('aria-invalid')).toBe('true');
 expect(document.activeElement).toBe(input);
 expect(api).toHaveBeenCalledTimes(1);
 check('APARTANO:invoice-b');
 await screen.findByText('صورتحساب در دسترس ساختمان انتخابی پیدا نشد.');
 expect(screen.queryByRole('button',{name:'باز کردن صورتحساب'})).toBeNull();
 rejectRead=true;
 check('APARTANO:invoice-a');
 await screen.findByText(/دسترسی به صورتحساب بررسی نشد/);
 rejectRead=false;
 check('APARTANO:invoice-a');
 await screen.findByText('صورتحساب پیدا شد');
 const open=screen.getByRole('button',{name:'باز کردن صورتحساب'});
 fireEvent.click(open);
 await waitFor(()=>expect(screen.getByRole('button',{name:'قالب A4'})).toBeTruthy());
 const invoiceHeading=screen.getByRole('heading',{name:/شارژ آزمایشی الف/});
 expect(invoiceHeading.textContent).toContain('واحد ۱ · بلوک الف · طبقه قبلی');
 expect(invoiceHeading.textContent).not.toContain('طبقه فعلی');
 expect(screen.queryByText(/شارژ آزمایشی ب/)).toBeNull();
 expect(api).toHaveBeenCalledTimes(4);
 for(const [url,options] of api.mock.calls){
  expect(url).toBe('/workspace');
  expect(options.method??'GET').toBe('GET');
  expect(options.body).toBeUndefined();
 }
});
