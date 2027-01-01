// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen} from '@testing-library/dom';

afterEach(()=>{
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

it('does not stay in a revoked building or keep manager UI after read-only refresh',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const at='2026-12-16T08:00:00Z';
 const make=(id:string,name:string,title:string)=>({
  id,name,canManage:true,units:[],floors:[],events:[],
  notifications:[{id,title,at,read:false,page:'home'}],
 });
 const a=make('a','ساختمان الف','اعلان مدیر ساختمان الف');
 const b=make('b','ساختمان ب','اعلان ساختمان ب');
 let data=[a,b],status=200;
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({
  ok:status===200,status,json:async()=>status===200?structuredClone(data):{message:'session expired'},
 }));
 vi.stubGlobal('idealConfig',{url:'/test',manager:true,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:a.name}));
 const open=()=>fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
 const refresh=async()=>fireEvent.click(await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'}));
 open();
 await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
 expect(await screen.findByText('اعلان مدیر ساختمان الف')).toBeTruthy();
 data=[{...a,canManage:false,notifications:[],units:[]},b];
 await refresh();
 expect(await screen.findByText(/نقش شما در این ساختمان تغییر کرده/)).toBeTruthy();
 expect(screen.queryByText('اعلان مدیر ساختمان الف')).toBeNull();
 expect(screen.queryByRole('button',{name:'ثبت دریافت',exact:true})).toBeNull();
 open();
 await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
 data=[b];
 await refresh();
 expect(await screen.findByText(/دسترسی به ساختمان قبلی دیگر برقرار نیست/)).toBeTruthy();
 expect(screen.queryByText('اعلان ساختمان ب')).toBeNull();
 expect(screen.queryByText('ساختمان الف')).toBeNull();
 fireEvent.click(screen.getByRole('button',{name:b.name}));
 open();
 await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
 expect(await screen.findByText('اعلان ساختمان ب')).toBeTruthy();
 status=401;
 await refresh();
 expect(await screen.findByText(/دسترسی به حساب تأیید نشد/)).toBeTruthy();
 expect(screen.queryByText('اعلان ساختمان ب')).toBeNull();
 expect(screen.getByLabelText('شماره موبایل')).toBeTruthy();
 fireEvent.click(screen.getByRole('button',{name:'ورود مهمان'}));
 expect(await screen.findByText('مجتمع آفتاب',{exact:true})).toBeTruthy();
 expect(api).toHaveBeenCalledTimes(7);
 expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
});

it.each(['revoked','role','expired','no-buildings'] as const)('leaves stale views after the confirmed receipt changes workspace (%s)',async mode=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const make=(id:string,name:string)=>({
  id,name,canManage:true,units:[{id:id+'-1',number:'۱'}],floors:[],events:[],
 });
 const first=make('a','ساختمان قدیمی');
 const second=make('b','ساختمان دوم');
 let saved=false;
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   saved=true;
   return {ok:true,status:200,json:async()=>({saved:true})};
  }
  if(saved&&mode==='expired')return {ok:false,status:401,json:async()=>({message:'session expired'})};
  return {ok:true,status:200,json:async()=>!saved?[first,second]:
   mode==='revoked'?[second]:mode==='role'?[{...first,canManage:false},second]:[]};
 });
 vi.stubGlobal('idealConfig',{url:'/test',manager:true,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:first.name}));
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت از واحد'}))[0]);
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'a-1'}});
 fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'pos'}});
 fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۲۰٬۰۰۰'}});
 fireEvent.submit(document.querySelector('[data-unit-receipt]')!);
 expect(await screen.findByText(/^ثبت شد\./)).toBeTruthy();
 expect(screen.queryByRole('heading',{name:'گردش صندوق'})).toBeNull();
 expect(screen.queryByRole('button',{name:'ثبت دریافت',exact:true})).toBeNull();
 if(mode==='revoked'){
  const selection=screen.getByRole('button',{name:second.name});
  expect(screen.queryByText(first.name)).toBeNull();
  fireEvent.click(selection);
  expect(await screen.findByText(second.name,{exact:true})).toBeTruthy();
 }else if(mode==='role'){
  expect(screen.getByText(first.name,{exact:true})).toBeTruthy();
 }else if(mode==='expired'){
  expect(screen.getByLabelText('شماره موبایل')).toBeTruthy();
  expect(screen.queryByText(first.name)).toBeNull();
 }
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','POST','GET']);
 expect(JSON.parse(String(api.mock.calls[1][1].body))).toMatchObject({type:'advance_deposit',building:'a',unit:'a-1',method:'pos',amount:20000});
});

it.each([401,403])('provides sign-in instead of a retry loop for an expired initial GET (%s)',async status=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({
  ok:false,status,json:async()=>{
   if(status===403)throw new SyntaxError('HTML response');
   return {message:'session expired'};
  },
 }));
 vi.stubGlobal('idealConfig',{url:'/test',manager:true,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 expect(await screen.findByText(/دسترسی به حساب تأیید نشد/)).toBeTruthy();
 expect(screen.getByLabelText('شماره موبایل')).toBeTruthy();
 expect(screen.queryByRole('button',{name:'تلاش مجدد'})).toBeNull();
 fireEvent.click(screen.getByRole('button',{name:'ورود مهمان'}));
 expect(await screen.findByText('مجتمع آفتاب',{exact:true})).toBeTruthy();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET']);
});

it('offers a retry for an unavailable workspace without treating network errors as logout',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'a',name:'ساختمان بازخوانی',canManage:true,units:[],floors:[],events:[]};
 const api=vi.fn(async(_url:string,_options:RequestInit)=>{
  if(api.mock.calls.length===1)throw new TypeError('network offline');
  return {ok:true,status:200,json:async()=>[building]};
 });
 vi.stubGlobal('idealConfig',{url:'/test',manager:true,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 const retry=await screen.findByRole('button',{name:'تلاش مجدد'});
 expect(screen.queryByLabelText('شماره موبایل')).toBeNull();
 fireEvent.click(retry);
 expect(await screen.findByText(building.name,{exact:true})).toBeTruthy();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','GET']);
});

it('resets the workspace after resident access changes to guard-only access',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const resident={
  id:'a',name:'ساختمان نمونه',canManage:false,units:[{id:'one',number:'۱'}],floors:[],events:[],
  notifications:[{id:'a',title:'اعلان ساکن',at:'2026-12-16T08:00:00Z',read:false,page:'home'}],
 };
 const guard={...resident,units:[],notifications:[],staff:{roles:['guard']}};
 let data=resident;
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,status:200,json:async()=>structuredClone([data])}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:/مرکز اعلان‌ها/}));
 expect(await screen.findByText('اعلان ساکن')).toBeTruthy();
 const refresh=await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
 data=guard;
 fireEvent.click(refresh);
 expect(await screen.findByText(/نقش شما در این ساختمان تغییر کرده/)).toBeTruthy();
 expect(screen.queryByText('اعلان ساکن')).toBeNull();
 expect(screen.queryByRole('button',{name:/مرکز اعلان‌ها/})).toBeNull();
 expect(screen.getByRole('button',{name:'میانبر کارها'})).toBeTruthy();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','GET','GET']);
});

it('compares member unit assignments without treating unit order as a role change',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const one={id:'one',number:'۱',roles:['owner','resident']};
 const two={id:'two',number:'۲',roles:['owner']};
 const template={
  id:'a',name:'ساختمان نمونه',canManage:false,units:[one,two],floors:[],events:[],
  notifications:[{id:'a',title:'اعلان نمونه',at:'2026-12-16T08:00:00Z',read:false,page:'home'}],
 };
 let data=template;
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,status:200,json:async()=>structuredClone([data])}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,requestCode:'/test-login'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:/مرکز اعلان‌ها/}));
 const refreshName={name:'بازخوانی اعلان‌ها'};
 const refresh=await screen.findByRole('button',refreshName);
 data={...template,units:[two,{...one,roles:['resident','owner']}]};
 fireEvent.click(refresh);
 await vi.waitFor(()=>expect(screen.getByRole('button',refreshName)).not.toBe(refresh));
 expect(screen.queryByText(/نقش شما در این ساختمان تغییر کرده/)).toBeNull();
 data={...template,units:[{...one,roles:['resident']}],notifications:[]};
 fireEvent.click(screen.getByRole('button',refreshName));
 expect(await screen.findByText(/نقش شما در این ساختمان تغییر کرده/)).toBeTruthy();
 expect(screen.queryByRole('button',refreshName)).toBeNull();
 expect(screen.queryByText('اعلان نمونه')).toBeNull();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','GET','GET','GET']);
});
