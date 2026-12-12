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

it('opens distinct guest forms, posts cash and completes a repair without server writes',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test'});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const click=(name:string)=>fireEvent.click(screen.getAllByRole('button',{name})[0]);
  const fill=(label:string,value:string)=>fireEvent.change(screen.getByLabelText(label),{target:{value}});
  const submit=()=>fireEvent.submit(document.querySelector('form')!);
  await screen.findByText('ورود مهمان');
  click('ورود مهمان');
  click('صدور شارژ');
  fill('حساب','owner');
  fill('عنوان','بیمه سالانه');
  fill('مبلغ به تومان','۵۰۰۰۰');
  submit();
  expect(screen.getByText(/بیمه سالانه · مالک · بدهکار/)).toBeTruthy();
  click('ثبت هزینه');
  expect(screen.queryByLabelText('حساب')).toBeNull();
  fill('عنوان','نظافت');
  fill('مبلغ به تومان','۲۵۰۰۰');
  submit();
  expect(screen.getByText('۶۵۰٬۰۰۰ تومان')).toBeTruthy();
  click('درخواست تعمیر');
  expect(screen.queryByLabelText('مبلغ به تومان')).toBeNull();
  fill('عنوان','آسانسور');
  submit();
  fireEvent.click(screen.getByText(/آسانسور/));
  click('تکمیل درخواست');
  expect(screen.getByText(/انجام شد/,{selector:'details'})).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('shows members their statements without manager actions',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test',manager:false,name:'ساکن'});
 vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[{
  id:'b',name:'ساختمان',units:[{id:'u',number:'1',area:70,people:[]}],
  events:[{id:'i',unit:'u',role:'resident',type:'invoice',title:'شارژ واحد',number:1,amount:500,at:'2026-12-12T10:00:00Z'}]
 }]})));
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText(/شارژ واحد/);
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  expect(screen.queryByRole('button',{name:/صندوق/})).toBeNull();
  expect(screen.getByRole('button',{name:'چاپ و PDF',hidden:true})).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('opens unit setup after creating a building from an empty workspace',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const building={id:'',name:'ساختمان جدید من',floors:[],units:[],events:[],canManage:true};
 const requests=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   building.id=JSON.parse(String(options.body)).id;
   return {ok:true,json:async()=>({id:building.id,saved:true})};
  }
  return {ok:true,json:async()=>building.id?[building]:[]};
 });
 vi.stubGlobal('fetch',requests);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان جدید'}));
  fireEvent.change(screen.getByLabelText('نام ساختمان'),{target:{value:building.name}});
  fireEvent.submit(document.querySelector('form')!);
  await screen.findByRole('button',{name:'افزودن طبقه'});
  expect(JSON.parse(String(requests.mock.calls[1][1].body))).toMatchObject({type:'building_create',title:building.name});
 }finally{vi.unstubAllGlobals()}
});

it('requests a Bale code without showing a password field',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{requestCode:'/request_code',verifyCode:'/verify_code'});
 const send=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true}));
 vi.stubGlobal('fetch',send);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const phone=screen.getByLabelText('شماره موبایل');
  expect(document.querySelector('input[type=password]')).toBeNull();
  fireEvent.change(phone,{target:{value:'۰۹۱۲۱۲۳۴۵۶۷'}});
  fireEvent.submit(phone.closest('form')!);
  await screen.findByLabelText('کد ۶ رقمی بله');
  expect(JSON.parse(String(send.mock.calls[0][1].body))).toEqual({phone:'09121234567',invite:'',name:''});
 }finally{vi.unstubAllGlobals()}
});

it('starts manager registration with a name and a Bale challenge',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{requestCode:'/request_code',verifyCode:'/verify_code'});
 const send=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true}));
 vi.stubGlobal('fetch',send);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(screen.getByRole('button',{name:'ثبت‌نام مدیر ساختمان'}));
  const phone=screen.getByLabelText('شماره موبایل');
  fireEvent.change(phone,{target:{value:'۰۹۱۲۱۲۳۴۵۶۷'}});
  fireEvent.change(screen.getByLabelText('نام و نام خانوادگی'),{target:{value:'مدیر نمونه'}});
  fireEvent.submit(phone.closest('form')!);
  await screen.findByLabelText('کد ۶ رقمی بله');
  expect(JSON.parse(String(send.mock.calls[0][1].body))).toEqual({phone:'09121234567',invite:'',name:'مدیر نمونه',signup:true});
 }finally{vi.unstubAllGlobals()}
});
