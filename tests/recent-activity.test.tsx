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
    :[{id:'repair',unit_id:'u1',title:'آسانسور',created_at:date}],error:null})};
   return q;
  },storage:{from:()=>({createSignedUrl:signed})}
 } as unknown as SupabaseClient;
 render(<RecentActivity db={db} buildingId="b1" unitId="u1" responsibility="resident"/>);
 await screen.findByText(/درخواست تعمیر: آسانسور/);
 expect(filters).toHaveBeenCalledWith('payment_receipts','building_id','b1');
 expect(filters).toHaveBeenCalledWith('payment_receipts','responsibility','resident');
 expect(filters).toHaveBeenCalledWith('maintenance_requests','unit_id','u1');
 expect(filters).toHaveBeenCalledWith('payment_receipts','status','uploading');
 expect(signed).not.toHaveBeenCalled();
 fireEvent.click(screen.getByRole('button',{name:'نمایش تصویر فیش'}));
 expect((await screen.findByRole('img',{name:'تصویر فیش واریزی'})).getAttribute('src')).toBe('https://files.example/receipt');
 expect(signed).toHaveBeenCalledWith('b/u/receipt.webp',60);
});
