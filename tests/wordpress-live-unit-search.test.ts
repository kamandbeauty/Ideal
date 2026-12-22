// @vitest-environment jsdom
import {afterEach,expect,it,vi} from 'vitest';
import {fireEvent,screen,within} from '@testing-library/dom';

afterEach(()=>{vi.restoreAllMocks();vi.unstubAllGlobals();document.body.replaceChildren();});
async function setup(){
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',canManage:true,
  floors:[{id:'f1',name:'طبقه اول'},{id:'f2',name:'طبقه دوم'}],
  units:[{id:'a',number:'12',block:'A',floor:'f1',area:80,owner_name:'احمد رضایی'},{id:'b2',number:'12',block:'B',floor:'f2',area:91,tenant_name:'مریم احمدی'},{id:'c',number:'23',block:'B',floor:'f2',area:73}],
  events:[{id:'i1',type:'invoice',unit:'a',title:'شارژ آذر',role:'owner',number:1,amount:100000,at:'2026-12-21T08:00:00Z'},
   {id:'i2',type:'invoice',unit:'b2',title:'شارژ آبان',role:'resident',number:2,amount:200000,at:'2026-12-21T08:00:00Z'}]};
 const api=vi.fn(async(_url:string,opts:RequestInit)=>({ok:true,json:async()=>[structuredClone(building)]}));
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('button',{name:'واحدها',exact:true});
 return api;
}
const navigate=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
const panel=()=>screen.getByRole('group',{name:'نتایج جست‌وجوی واحد'});
it.each(['payment','unit_receipt','unit_payout','invoice'] as const)('filters %s immediately with localized search and selects only an explicitly tapped result',async route=>{
 const api=await setup();navigate(route);
 const input=document.querySelector<HTMLInputElement>(route==='payment'?'[data-payment-unit-search]':'[data-direct-unit-search]')!;
 fireEvent.input(input,{target:{value:'۱۲ B'}});
 const result=panel();
 expect(within(result).getAllByRole('button')).toHaveLength(1);
 expect(result.textContent).toContain('۱۲');
 fireEvent.click(within(result).getByRole('button'));
 const select=input.form!.elements.namedItem(route==='payment'?'target':'unit') as HTMLSelectElement;
 expect(select.value).toBe(route==='payment'?'i2':'b2');
 expect(api).toHaveBeenCalledTimes(1);
 fireEvent.input(input,{target:{value:'رضایی'}});
 expect(within(panel()).getAllByRole('button')).toHaveLength(1);
 fireEvent.keyDown(input,{key:'ArrowDown'});
 expect(document.activeElement).toBe(within(panel()).getByRole('button'));
 fireEvent.input(input,{target:{value:'ناموجود'}});
 expect(screen.queryByRole('group',{name:'نتایج جست‌وجوی واحد'})).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
});
it('opens the correct account and detailed account by instant name/floor results without extra network calls',async()=>{
 const api=await setup();navigate('unit_statement');
 const input=document.querySelector<HTMLInputElement>('[data-unit-search]')!;
 fireEvent.input(input,{target:{value:'۱۲ دوم'}});
 expect(within(panel()).getAllByRole('button')).toHaveLength(1);
 fireEvent.click(within(panel()).getByRole('button'));
 expect(document.querySelector<HTMLSelectElement>('[data-statement-unit]')?.value).toBe('b2');
 fireEvent.click(document.querySelector<HTMLButtonElement>('[data-page=unit_statement_detail]')!);
 const detail=document.querySelector<HTMLInputElement>('[data-unit-statement-search]')!;
 fireEvent.input(detail,{target:{value:'رضایی'}});
 expect(within(panel()).getAllByRole('button')).toHaveLength(1);
 fireEvent.click(within(panel()).getByRole('button'));
 expect(document.querySelector<HTMLSelectElement>('[data-unit-statement]')?.value).toBe('a');
 expect(api).toHaveBeenCalledTimes(1);
});
it('lets the block manager search only open invoices of authorized units without posting or fetching on each key',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const building={id:'b',name:'ساختمان',canManage:false,block_scope:{id:'block-a',name:'A',balance:0},
  floors:[{id:'f1',name:'طبقه اول'},{id:'f2',name:'طبقه دوم'}],
  units:[{id:'a',number:'12',block:'A',floor:'f1',area:80,owner_name:'احمد رضایی'},{id:'b2',number:'12',block:'A',floor:'f2',area:91,tenant_name:'مریم احمدی'}],
  block_invoices:[{id:'i1',unit:'a',title:'شارژ آذر',role:'owner',due:100000},{id:'i2',unit:'b2',title:'شارژ آبان',role:'resident',due:200000},{id:'settled',unit:'a',title:'تسویه شده',role:'owner',due:0},{id:'foreign',unit:'outside',title:'خارج از بلوک',role:'owner',due:90000}],events:[]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[structuredClone(building)]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر بلوک'});vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 const input=await screen.findByLabelText<HTMLInputElement>('جست‌وجوی واحد');
 const select=input.form!.elements.namedItem('target') as HTMLSelectElement;
 expect(Array.from(select.options).map(o=>o.value)).toEqual(['','i1','i2']);
 fireEvent.input(input,{target:{value:'۱۲ دوم'}});
 expect(within(panel()).getAllByRole('button')).toHaveLength(1);
 expect(fireEvent.keyDown(input,{key:'Enter'})).toBe(false);
 expect(api).toHaveBeenCalledTimes(1);
 fireEvent.click(within(panel()).getByRole('button'));
 expect(select.value).toBe('i2');
 fireEvent.input(input,{target:{value:'رضایی'}});
 expect(within(panel()).getAllByRole('button')).toHaveLength(1);
 fireEvent.click(within(panel()).getByRole('button'));
 expect(select.value).toBe('i1');
 fireEvent.input(input,{target:{value:'خارج از بلوک'}});
 expect(select.value).toBe('');
 expect(screen.queryByRole('group',{name:'نتایج جست‌وجوی واحد'})).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
});
