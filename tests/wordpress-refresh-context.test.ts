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
