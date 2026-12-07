// @vitest-environment jsdom
import {cleanup, fireEvent, render, screen} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {afterEach, expect, it, vi} from 'vitest';
import DemoPortal from '../src/DemoPortal';

afterEach(cleanup);

it('shows only the guest manager and the selected sample building', async () => {
  const unit={id:'u4',number:'4'};
  const building={id:'b1',code:'DEMO-A',name:'مجتمع آفتاب',address:'تهران',units:[unit]};
  const other={...building,id:'b2',name:'مجتمع باران'};
  const rpc=vi.fn(async (name:string, args?:{demo_role:string;b:string})=>({error:null,data:name==='list_demo_buildings'?[building,other]:{
    role:args?.demo_role,building:args?.b==='b2'?other:building,units:[unit],records:[{id:'one',section:'payments',
      title:'دریافت شارژ · واحد 4',detail:'واریز بانکی نمونه',amount:150000,status:'ثبت شده'},
      {id:'news',section:'announcements',title:'جلسه ساختمان',detail:'خبر همین ساختمان',amount:null,status:'منتشر شده'},
      {id:'rule',section:'rules',title:'ساعت سکوت',detail:'مقررات همین ساختمان',amount:null,status:'فعال'}]
  }}));
  render(<DemoPortal db={{rpc} as unknown as SupabaseClient} onBack={()=>{}}/>);
  expect(await screen.findByText('آقای فلاحی، خوش آمدید')).toBeTruthy();
  const receipts=await screen.findAllByRole('button',{name:/^دریافت‌ها/});
  fireEvent.click(receipts[0]);
  expect(screen.getByText('دریافت شارژ · واحد 4')).toBeTruthy();
 
  expect(screen.queryByLabelText('نقش نمایشی')).toBeNull();
  fireEvent.change(screen.getByLabelText('ساختمان'),{target:{value:'b2'}});
  await screen.findByRole('heading',{name:'مجتمع باران'});
  expect(rpc).toHaveBeenLastCalledWith('read_demo_building',{b:'b2',demo_role:'manager',u:null});

  fireEvent.click(screen.getAllByRole('button',{name:'اطلاعیه‌ها'})[0]);
  fireEvent.click(screen.getByRole('button',{name:'اخبار عمومی'}));
  expect(screen.getByRole('heading',{name:'راهنمای اعلان‌های آپارتمان‌یار'})).toBeTruthy();
  expect(screen.queryByText('جلسه ساختمان')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'اخبار ساختمان'}));
  expect(screen.getByText('جلسه ساختمان')).toBeTruthy();
  fireEvent.click(screen.getByRole('button',{name:'قوانین آپارتمان‌نشینی'}));
  expect(screen.getByText('ساعت سکوت')).toBeTruthy();
  expect(screen.getByRole('heading',{name:'استفاده از مشاعات'})).toBeTruthy();
});

it('limits the resident guest to a single building and assigned unit', async () => {
 const buildings=[{id:'a',code:'DEMO-A',name:'مجتمع آفتاب',address:'تهران',units:[{id:'u3',number:'3'}]},{id:'b',code:'DEMO-B',name:'مجتمع باران',address:'اصفهان',units:[{id:'u4',number:'4'}]}];
 const rpc=vi.fn(async (name:string,args?:{b:string;demo_role:string;u:string})=>({error:null,data:name==='list_demo_buildings'?buildings:{
  role:args?.demo_role,building:buildings[0],units:[buildings[0].units[0]],records:[
  {id:'own',section:'invoices',unit_id:'u3',responsibility:'resident',title:'شارژ واحد سه',amount:100,status:'صادر شده'},
  {id:'other',section:'invoices',unit_id:'u4',responsibility:'resident',title:'شارژ واحد دیگر',amount:999,status:'صادر شده'},
  {id:'private',section:'balances',unit_id:'u3',responsibility:'owner',title:'حساب خصوصی مالک',amount:500,status:'فعال'}]
 }}));
 render(<DemoPortal db={{rpc} as unknown as SupabaseClient} onBack={()=>{}} initialRole="resident"/>);
 await screen.findByRole('heading',{name:'مجتمع آفتاب'});
 expect(rpc).toHaveBeenCalledWith('read_demo_building',{b:'a',demo_role:'resident',u:'u3'});
 expect(screen.queryByLabelText('ساختمان')).toBeNull();
 expect(screen.queryByText('مجتمع باران')).toBeNull();
 fireEvent.click(screen.getAllByRole('button',{name:'صورتحساب‌ها'})[0]);
 expect(screen.getByText('شارژ واحد سه')).toBeTruthy();
 expect(screen.queryByText('شارژ واحد دیگر')).toBeNull();
 expect(screen.queryByText('حساب خصوصی مالک')).toBeNull();
});
