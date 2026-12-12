// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen,waitFor} from '@testing-library/dom';
it('keeps test payments isolated, validates receipts and resets on exit',async()=>{
 document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test'});
 vi.stubGlobal('fetch',api);
 try{
 await import('../wordpress/ideal-core/ideal.js');
 const click=(name:string)=>fireEvent.click(screen.getAllByRole('button',{name})[0]);
 await screen.findByText('ورود مهمان');
 click('ورود مهمان');
 click('ثبت دریافت');
 const submit=(value:string,ref:string)=>{
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value}});
  fireEvent.change(screen.getByLabelText('کد رهگیری بانکی'),{target:{value:ref}});
  fireEvent.submit(document.querySelector('form')!);
 };
 submit('900000','A1');
 expect(screen.getByRole('alert').textContent).toContain('بیشتر');
 submit('۱۰۰۰۰','A1');
 expect(screen.getByText(/پرداخت جزئی/)).toBeTruthy();
 click('ثبت دریافت');
 submit('1000','A1');
 expect(screen.getByRole('alert').textContent).toContain('تکراری');
 fireEvent.change(screen.getByLabelText('ساختمان'),{target:{value:'1'}});
 expect(screen.queryByText(/پرداخت جزئی/)).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
 click('خروج از مهمان');
 await waitFor(()=>expect(screen.getByText('ورود مهمان')).toBeTruthy());
 click('ورود مهمان');
 expect(screen.queryByText(/پرداخت جزئی/)).toBeNull();
 }finally{vi.unstubAllGlobals()}
});
