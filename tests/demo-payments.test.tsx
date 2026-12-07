// @vitest-environment jsdom
import {cleanup, fireEvent, render, screen} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import {afterEach, expect, it, vi} from 'vitest';
import DemoPortal from '../src/DemoPortal';

afterEach(cleanup);

it('shows a receipt to the manager and a personal payment to either resident role', async () => {
  const unit={id:'u4',number:'4'};
  const building={id:'b1',code:'DEMO-A',name:'مجتمع آفتاب',address:'تهران',units:[unit]};
  const rpc=vi.fn(async (name:string, args?:{demo_role:string})=>({error:null,data:name==='list_demo_buildings'?[building]:{
    role:args?.demo_role,building,units:[unit],records:[{id:'one',section:'payments',
      title:'دریافت شارژ · واحد 4',detail:'واریز بانکی نمونه',amount:150000,status:'ثبت شده'}]
  }}));
  render(<DemoPortal db={{rpc} as unknown as SupabaseClient} onBack={()=>{}}/>);
  const receipts=await screen.findAllByRole('button',{name:/^دریافت‌ها/});
  fireEvent.click(receipts[0]);
  expect(screen.getByText('دریافت شارژ · واحد 4')).toBeTruthy();

  for(const role of ['resident','owner']){
    fireEvent.change(screen.getByLabelText('نقش نمایشی'),{target:{value:role}});
    const payments=await screen.findAllByRole('button',{name:/^پرداخت‌های من/});
    fireEvent.click(payments[0]);
    expect(screen.getByRole('heading',{name:'پرداخت‌های من'})).toBeTruthy();
    expect(screen.getByText('پرداخت شارژ')).toBeTruthy();
    expect(screen.queryByText(/دریافت شارژ/)).toBeNull();
    expect(rpc).toHaveBeenLastCalledWith('read_demo_building',{b:'b1',demo_role:role,u:'u4'});
  }
});
