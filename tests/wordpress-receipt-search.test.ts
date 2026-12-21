// @vitest-environment jsdom
import {expect, it, vi} from 'vitest';
import {fireEvent, screen} from '@testing-library/dom';

it('opens and filters a large receipt unit list without rescanning floors or fetching data',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const floors=Array.from({length:100},(_,i)=>({id:'f'+i,name:'طبقه '+i}));
 const units=Array.from({length:600},(_,i)=>({id:'u'+i,number:String(1000+i),block:'A',floor:'f'+(i%100),area:70,people:[]}));
 units[17]={...units[17],number:'012',block:'A',floor:'f17'};
 units[117]={...units[117],number:'012',block:'B',floor:'f17'};
 const building={id:'a',name:'ساختمان دریافت',canManage:true,units,floors,events:[]};
 const unitFind=vi.spyOn(units,'find'), floorFind=vi.spyOn(floors,'find');
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText('ساختمان دریافت');
  unitFind.mockClear();floorFind.mockClear();
  fireEvent.click(document.querySelector('[data-page=unit_receipt]')!);
  const search=screen.getByLabelText('جست‌وجوی واحد') as HTMLInputElement;
  const select=screen.getByLabelText('شماره واحد') as HTMLSelectElement;
  expect(select.options.length).toBe(601);
  expect(unitFind).not.toHaveBeenCalled();
  expect(floorFind).not.toHaveBeenCalled();
  fireEvent.input(search,{target:{value:'۰۱۲ B ١٧'}});
  expect([...select.options].map(o=>o.value)).toEqual(['','u117']);
  search.focus();
  expect(fireEvent.keyDown(search,{key:'Enter',isComposing:true})).toBe(true);
  expect(document.activeElement).toBe(search);
  expect(fireEvent.keyDown(search,{key:'Enter'})).toBe(false);
  expect(document.activeElement).toBe(select);
  expect(select.value).toBe('');
  const matched=select.options[1];
  expect(matched.textContent).toBe('واحد ۰۱۲ · بلوک B · طبقه 17');
  fireEvent.change(select,{target:{value:'u117'}});
  const replace=vi.spyOn(select,'replaceChildren');
  fireEvent.input(search,{target:{value:'٠١٢ b ۱۷'}});
  expect(replace).not.toHaveBeenCalled();
  expect(select.value).toBe('u117');
  fireEvent.input(search,{target:{value:'۰۱۲ A ۱۷'}});
  expect(select.value).toBe('');
  expect([...select.options].map(o=>o.value)).toEqual(['','u17']);
  search.focus();
  fireEvent.input(search,{target:{value:'no matching unit'}});
  expect(fireEvent.keyDown(search,{key:'Enter'})).toBe(false);
  expect(document.activeElement).toBe(search);
  expect(select.options.length).toBe(1);
  fireEvent.input(search,{target:{value:''}});
  expect(select.options.length).toBe(601);
  expect(fireEvent.keyDown(select,{key:'Enter'})).toBe(true);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{
  vi.restoreAllMocks();vi.unstubAllGlobals();document.body.replaceChildren();
 }
});
