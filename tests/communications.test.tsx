// @vitest-environment jsdom
import React from 'react';
import {afterEach,expect,it,vi} from 'vitest';
import {cleanup,fireEvent,render,screen,waitFor} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import Communications from '../src/Communications';
afterEach(()=>{cleanup();vi.restoreAllMocks()});
it('resident opens a private conversation and sends text via server RPC',async()=>{
 const rpc=vi.fn(async(name:string)=>({data:name==='open_resident_conversation'?'conversation':null,error:null}));
 const db={rpc,from:(table:string)=>{const r=table==='messages'?[{id:'m',body:'سلام',sender_id:'user',created_at:'2026-05-01T12:00:00Z'}]:[];const q={select:()=>q,eq:()=>q,order:()=>q,range:async()=>({data:r,error:null})};return q}} as unknown as SupabaseClient;
 render(<Communications db={db} buildingId="b" unitId="u" manager={false} userId="user"/>);await screen.findByText('اطلاعیه‌ای وجود ندارد.');fireEvent.click(screen.getByRole('button',{name:'گفتگو'}));fireEvent.change(screen.getByLabelText('متن پیام'),{target:{value:'سلام'}});fireEvent.click(screen.getByRole('button',{name:'ارسال پیام'}));await waitFor(()=>expect(rpc).toHaveBeenCalledWith('send_conversation_message',{b:'b',c:'conversation',body:'سلام'}));expect(rpc).toHaveBeenCalledWith('open_resident_conversation',{b:'b',u:'u'});
});

it('separates public news, building news, and apartment rules',async()=>{
 const time='2026-05-01T12:00:00Z';
 const rpc=vi.fn(async()=>({data:[{id:'global',title:'اطلاعیه سراسری نمونه',body:'متن سراسری',published_at:time}],error:null}));
 const db={rpc,from:(table:string)=>{
  const rows=table==='announcements'?[{id:'local',title:'خبر آسانسور',body:'متن ساختمان',unit_id:null,created_at:time}]:[];
  const result={data:rows,error:null};
  const resultPromise=Promise.resolve(result);
  const query={select:()=>query,eq:()=>query,order:()=>query,range:()=>resultPromise,then:resultPromise.then.bind(resultPromise)};
  return query;
 }} as unknown as SupabaseClient;
 render(<Communications db={db} buildingId="b" unitId="u" manager={false} userId="user"/>);
 await screen.findByText('خبر آسانسور');
 expect(screen.getByRole('button',{name:'اخبار ساختمان'}).getAttribute('aria-pressed')).toBe('true');
 fireEvent.click(screen.getByRole('button',{name:'اخبار عمومی'}));
 await screen.findByText('اطلاعیه سراسری نمونه');
 expect(rpc).toHaveBeenCalledWith('current_app_announcements');
 expect(screen.queryByText('خبر آسانسور')).toBeNull();
 fireEvent.click(screen.getByRole('button',{name:'قوانین آپارتمان‌نشینی'}));
 expect(screen.getByRole('heading',{name:'استفاده از مشاعات'})).toBeTruthy();
 expect(screen.getByRole('heading',{name:'مقررات اختصاصی ساختمان'})).toBeTruthy();
 expect(screen.queryByText('اطلاعیه سراسری نمونه')).toBeNull();
});
