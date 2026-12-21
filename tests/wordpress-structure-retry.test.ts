// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, waitFor} from '@testing-library/dom';

afterEach(()=>{
 vi.restoreAllMocks();
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it.each(['confirmed','lost-read','wrong-target','no-receipt','invalid-response','rejected'] as const)('new unit: %s never repeats an uncertain POST',async mode=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان نمونه',canManage:true,
  floors:[{id:'floor',name:'طبقه اول'}],units:[] as Record<string,unknown>[],events:[],
  structure_receipts:[] as Record<string,unknown>[]};
 let reads=0;
 const writes:Record<string,unknown>[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));writes.push(body);
   if(mode==='rejected')return {ok:false,status:400,json:async()=>({message:'ثبت رد شد'})};
   building.units.push({id:body.id,number:body.title,area:body.area,floor:body.floor,owner_name:body.owner_name});
   if(mode!=='no-receipt')building.structure_receipts.push({id:body.id,type:body.type,target:mode==='wrong-target'?'another':body.id});
   if(mode==='invalid-response')return {ok:true,json:async()=>({saved:false})};
   throw new TypeError('response lost after save');
  }
  reads++;
  if(mode==='lost-read'&&reads===2)throw new TypeError('offline');
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر نمونه'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'واحدها',exact:true}));
 fireEvent.click(screen.getByRole('button',{name:'افزودن واحد'}));
 const title=screen.getByLabelText<HTMLInputElement>('شماره واحد');
 const area=screen.getByLabelText<HTMLInputElement>('متراژ');
 const owner=screen.getByLabelText<HTMLInputElement>('نام مالک');
 const form=area.closest('form')!;
 const submit=screen.getByRole('button',{name:'ذخیره'});
 for(const [field,value] of [[title,'۱۲'],[area,'۹۵'],[owner,'مالک آزمایشی']] as const)fireEvent.input(field,{target:{value}});
 fireEvent.submit(form);
 if(mode==='lost-read'){
  await screen.findByText(/نتیجهٔ ثبت مشخص نیست/);
  expect(form.isConnected).toBe(true);
  expect(title.value).toBe('۱۲');
  expect(area.value).toBe('۹۵');
  expect(owner.value).toBe('مالک آزمایشی');
  expect(writes).toHaveLength(1);
  fireEvent.input(area,{target:{value:'۹۶'}});
  fireEvent.submit(form);
  await screen.findByText(/ابتدا وضعیت ثبت قبلی را بررسی کنید/);
  expect(writes).toHaveLength(1);
  expect(reads).toBe(2);
  fireEvent.input(area,{target:{value:'۹۵'}});
  fireEvent.submit(form);
 }
 if(mode==='wrong-target'||mode==='no-receipt'){
  await screen.findByText(/ثبت هنوز تأیید نشده است/);
  expect(form.isConnected).toBe(true);
  expect(submit.nextElementSibling?.getAttribute('data-form-status')).toBe('error');
  expect(owner.value).toBe('مالک آزمایشی');
  fireEvent.submit(form);
  await screen.findByText(/ثبت هنوز تأیید نشده است/);
  expect(reads).toBe(3);
 }else if(mode==='rejected'){
  await screen.findByText('ثبت رد شد');
  expect(reads).toBe(1);
  expect(form.isConnected).toBe(true);
 }else{
  await waitFor(()=>expect(screen.getByRole('alert').textContent).toBe('ثبت شد'));
  expect(screen.getByRole('alert').getAttribute('data-form-status')).toBe('success');
  expect(form.isConnected).toBe(false);
 }
 expect(writes).toHaveLength(1);
 expect(building.units).toHaveLength(mode==='rejected'?0:1);
});
