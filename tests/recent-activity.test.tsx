// @vitest-environment jsdom
import {cleanup,fireEvent,render,screen} from '@testing-library/react';
import {afterEach,expect,it,vi} from 'vitest';
import type {SupabaseClient} from '@supabase/supabase-js';
import RecentActivity from '../src/RecentActivity';
afterEach(cleanup);

it('loads the resident unit and responsibility and opens a signed receipt on request',async()=>{
 const filters=vi.fn();
 const signed=vi.fn(async()=>({data:{signedUrl:'https://files.example/receipt'},error:null}));
 const db={
  from:(name:string)=>{
   const date='2026-12-01T10:00:00Z';
   const q={select:()=>q,eq:(key:string,value:string)=>{filters(name,key,value);return q;},
    neq:(key:string,value:string)=>{filters(name,key,value);return q;},order:()=>q,range:async()=>({data:name==='payment_receipts'
    ?[{id:'receipt',unit_id:'u1',amount:1500,object_path:'b/u/receipt.webp',created_at:date}]
    :[{id:'repair',unit_id:'u1',title:'آسانسور',description:'توقف بین طبقات',status:'review',created_at:date}],error:null})};
   return q;
  },storage:{from:()=>({createSignedUrl:signed})}
 } as unknown as SupabaseClient;
 render(<RecentActivity db={db} buildingId="b1" unitId="u1" responsibility="resident"/>);
 const repair=await screen.findByText(/درخواست تعمیر: آسانسور/);
 fireEvent.click(repair.closest('summary')!);
 expect(repair.closest('details')?.open).toBe(true);
 expect(repair.closest('details')?.textContent).toContain('توقف بین طبقات');
 expect(filters).toHaveBeenCalledWith('payment_receipts','building_id','b1');
 expect(filters).toHaveBeenCalledWith('payment_receipts','responsibility','resident');
 expect(filters).toHaveBeenCalledWith('maintenance_requests','unit_id','u1');
 expect(filters).toHaveBeenCalledWith('payment_receipts','status','uploading');
 expect(signed).not.toHaveBeenCalled();
 fireEvent.click(screen.getByText(/اعلام پرداخت شارژ/).closest('summary')!);
 fireEvent.click(screen.getByRole('button',{name:'نمایش تصویر فیش'}));
 expect((await screen.findByRole('img',{name:'تصویر فیش واریزی'})).getAttribute('src')).toBe('https://files.example/receipt');
 expect(signed).toHaveBeenCalledWith('b/u/receipt.webp',60);
});

it('allows a manager to approve an unposted receipt inline and refresh finance',async()=>{
 let posted=false;
 const rpc=vi.fn(async()=>{posted=true;return {data:'payment-1',error:null}});
 const db={
  rpc,
  from:(name:string)=>{
   if(name==='accounts'){const aq={select:()=>aq,eq:()=>aq,order:async()=>({data:[{id:'bank',name:'صندوق بانک'}],error:null})};return aq;}
   const q={select:()=>q,eq:()=>q,neq:()=>q,order:()=>q,range:async()=>({data:name==='payment_receipts'?[{id:'receipt',unit_id:'u1',amount:1500,object_path:'b/u/receipt.webp',created_at:'2026-12-01T10:00:00Z',status:posted?'reviewed':'submitted',payment_id:posted?'payment-1':null,responsibility:'resident'}]:[],error:null})};return q;
  }
 } as unknown as SupabaseClient;
 const confirm=vi.spyOn(window,'confirm').mockReturnValue(true);
 const listener=vi.fn();window.addEventListener('ideal-finance-changed',listener);
 try{
  render(<RecentActivity db={db} buildingId="b1" units={[{id:'u1',number:'۵'}]} manager/>);
  const receipt=await screen.findByText(/اعلام پرداخت شارژ/);
  fireEvent.click(receipt.closest('summary')!);
  fireEvent.click(screen.getByRole('button',{name:'تأیید و ثبت دریافت'}));
  await screen.findByRole('option',{name:'صندوق بانک'});
  fireEvent.change(screen.getByLabelText('صندوق دریافت'),{target:{value:'bank'}});
  fireEvent.click(screen.getByRole('button',{name:'تأیید نهایی واریز'}));
  expect(await screen.findByText('تأیید و ثبت مالی شده')).toBeTruthy();
  expect(rpc).toHaveBeenCalledTimes(1);expect(rpc).toHaveBeenCalledWith('post_receipt_payment',{b:'b1',rid:'receipt',a:'bank'});
  expect(listener).toHaveBeenCalledTimes(1);
  expect(screen.queryByRole('button',{name:'تأیید و ثبت دریافت'})).toBeNull();
 }finally{confirm.mockRestore();window.removeEventListener('ideal-finance-changed',listener)}
});
