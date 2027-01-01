// @vitest-environment jsdom
import React from 'react';
import {afterEach,expect,it,vi} from 'vitest';
import {cleanup,fireEvent,render,screen,waitFor} from '@testing-library/react';
import type {SupabaseClient} from '@supabase/supabase-js';
import BuildingPolls from '../src/BuildingPolls';

afterEach(()=>{cleanup();vi.restoreAllMocks()});
function mockDb({status='open',published=false}:{status?:'open'|'closed'|'published';published?:boolean}={}){
 const poll={id:'p',title:'لابی را رنگ کنیم؟',description:'نظر خود را ثبت کنید',status,created_at:'2026-11-28T10:00:00Z',closed_at:status==='open'?null:'2026-11-28T11:00:00Z',published_at:published?'2026-11-28T12:00:00Z':null};
 const options=[{id:'o1',poll_id:'p',label:'موافقم',position:1},{id:'o2',poll_id:'p',label:'مخالفم',position:2}];
 const rpc=vi.fn(async(name:string)=>({data:name==='building_poll_results'?options.map(x=>({option_id:x.id,label:x.label,vote_count:x.id==='o1'?3:1})):null,error:null}));
 const from=vi.fn((table:string)=>{const queryData=()=>table==='building_polls'?[poll]:table==='building_poll_options'?options:[];const q={select:()=>q,eq:()=>q,order:()=>q,in:()=>q,range:async()=>({data:queryData(),error:null}),then:(resolve:(value:{data:unknown[];error:null})=>void)=>Promise.resolve({data:queryData(),error:null}).then(resolve)};return q});
 return {db:{rpc,from} as unknown as SupabaseClient,rpc,from};
}
it('lets a resident vote while hiding unpublished results',async()=>{
 const {db,rpc}=mockDb();vi.spyOn(window,'confirm').mockReturnValue(true);render(<BuildingPolls db={db} buildingId="b" userId="resident" manager={false}/>);
 await screen.findByText('لابی را رنگ کنیم؟');expect(rpc).not.toHaveBeenCalledWith('building_poll_results',expect.anything());
 fireEvent.click(screen.getByLabelText('موافقم'));fireEvent.click(screen.getByRole('button',{name:'ثبت رأی'}));
 await waitFor(()=>expect(rpc).toHaveBeenCalledWith('vote_building_poll',{poll:'p',selected_option:'o1'}));expect(screen.getByText(/نتیجه پس از پایان/)).toBeTruthy();
});
it('lets a manager create a poll with discrete choices',async()=>{
 const {db,rpc}=mockDb();vi.spyOn(window,'confirm').mockReturnValue(true);render(<BuildingPolls db={db} buildingId="b" userId="manager" manager/>);await screen.findByText('ساخت نظرخواهی');
 fireEvent.change(screen.getByLabelText('موضوع'),{target:{value:'کدام روز نظافت؟'}});fireEvent.change(screen.getByLabelText('گزینه‌ها (هر گزینه در یک خط)'),{target:{value:'شنبه\nیکشنبه'}});fireEvent.click(screen.getByRole('button',{name:'انتشار نظرخواهی'}));
 await waitFor(()=>expect(rpc).toHaveBeenCalledWith('create_building_poll',{b:'b',p_title:'کدام روز نظافت؟',p_description:'',p_options:['شنبه','یکشنبه']}));
});
it('shows results to residents only after manager publication',async()=>{
 const {db,rpc}=mockDb({status:'published',published:true});render(<BuildingPolls db={db} buildingId="b" userId="resident" manager={false}/>);await screen.findByText(/نتیجه نهایی/);expect(rpc).toHaveBeenCalledWith('building_poll_results',{poll:'p'});
});
