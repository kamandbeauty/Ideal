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
