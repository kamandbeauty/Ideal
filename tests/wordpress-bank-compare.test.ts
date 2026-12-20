// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen} from '@testing-library/dom';

const at='2026-12-11T12:00:00Z';
const fund=(id:string)=>({id,type:'fund_create',kind:'bank',title:'بانک '+id,amount:0,at});
const movement=(fund:string,ref:string,amount:number,type='payment')=>({id:ref,type,fund,reference:ref,amount,at});
const bankLine='۱۴۰۵/۰۹/۲۰\t۱۰٬۰۰۰\t۰۰۱';
const building=(id:string,canManage=true)=>({id,name:'ساختمان '+id,canManage,units:[],floors:[],events:[
 fund('bank'),fund('other'),movement('bank','001',10000),movement('bank','book',2000,'expense'),movement('other','other-only',7000)
]});
const click=(label:string)=>fireEvent.click(screen.getAllByRole('button',{name:label,exact:true})[0]);
const form=()=>document.querySelector<HTMLFormElement>('[data-bank-compare]')!;
const field=(name:string)=>form().elements.namedItem(name) as HTMLInputElement;
const result=()=>screen.getByRole('region',{name:'نتیجه مقایسه گردش بانک'});
const fill=()=>{
 fireEvent.change(field('from'),{target:{value:'۱۴۰۵/۰۹/۰۱'}});
 fireEvent.change(field('to'),{target:{value:'۱۴۰۵/۰۹/۳۰'}});
 fireEvent.change(field('statement'),{target:{value:bankLine+'\n۱۴۰۵/۰۹/۲۰\t۳۰۰۰\tNEW'}});
};

it('compares bank rows in the selected fund, works offline without a write, and invalidates stale results when inputs change',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A'),building('B')]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 const online=vi.spyOn(window.navigator,'onLine','get').mockReturnValue(true);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان A');click('صندوق‌ها');click('تطبیق گردش بانک');
  fill();const original=form();online.mockReturnValue(false);
  click('مقایسه گردش بانک');
  expect(result().textContent).toContain('تطبیق دقیق: ۱ جفت');
  expect(result().textContent).toContain('فقط بانک: ۱ · فقط دفتر: ۱');
  expect(result().textContent).not.toContain('other-only');
  expect(result().textContent).toContain('۵٬۰۰۰ تومان');
  expect(form()).toBe(original);
  expect(field('statement').value).toContain(bankLine);
  fireEvent.change(field('statement'),{target:{value:'invalid'}});
  expect(result().textContent).toBe('');
  click('مقایسه گردش بانک');
  expect(form().querySelector('[data-bank-status]')?.textContent).toContain('ردیف ۱');
  expect(field('statement').value).toBe('invalid');
  online.mockReturnValue(true);
  click('تعویض ساختمان');click('ساختمان B');click('صندوق‌ها');click('تطبیق گردش بانک');
  expect(field('statement').value).toBe('');
  expect(result().textContent).toBe('');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{online.mockRestore();vi.unstubAllGlobals()}
});

it('does not expose bank comparison via the resident UI',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A',false)]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('heading',{name:'خانه'});
  expect(screen.queryByRole('button',{name:'تطبیق گردش بانک'})).toBeNull();
  expect(screen.queryByRole('button',{name:'صندوق‌ها'})).toBeNull();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});
