// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen,waitFor} from '@testing-library/dom';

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

const importFile=(name:string,bytes:Uint8Array)=>{
 const file={name,size:bytes.length,arrayBuffer:async()=>bytes.buffer};
 fireEvent.change(field('bank_file'),{target:{files:[file]}});
 click('خواندن فایل');
};
const status=()=>form().querySelector('[data-bank-status]')?.textContent;
const fileBytes=(blob:Blob)=>new Promise<Uint8Array>((resolve,reject)=>{
 const reader=new FileReader();reader.onload=()=>resolve(new Uint8Array(reader.result as ArrayBuffer));reader.onerror=reject;reader.readAsArrayBuffer(blob);
});
const fixture=()=>Uint8Array.from(atob('UEsDBBQAAAAAAC1flV2/5K0ZbAEAAGwBAAAYAAAAeGwvd29ya3NoZWV0cy9zaGVldDEueG1sPHdvcmtzaGVldCB4bWxucz0iaHR0cDovL3NjaGVtYXMub3BlbnhtbGZvcm1hdHMub3JnL3NwcmVhZHNoZWV0bWwvMjAwNi9tYWluIj48c2hlZXREYXRhPjxyb3cgcj0iMSI+PGMgcj0iQTEiIHQ9ImlubGluZVN0ciI+PGlzPjx0PjE0MDUvMDkvMjA8L3Q+PC9pcz48L2M+PGMgcj0iQjEiIHQ9Im4iPjx2PjEwMDAwPC92PjwvYz48YyByPSJDMSIgdD0iaW5saW5lU3RyIj48aXM+PHQ+MDAxPC90PjwvaXM+PC9jPjwvcm93Pjxyb3cgcj0iMiI+PGMgcj0iQTIiIHQ9ImlubGluZVN0ciI+PGlzPjx0PjE0MDUvMDkvMjA8L3Q+PC9pcz48L2M+PGMgcj0iQjIiIHQ9Im4iPjx2Pi0zMDA8L3Y+PC9jPjwvcm93Pjwvc2hlZXREYXRhPjwvd29ya3NoZWV0PlBLAwQUAAAAAAAtX5VdfY/DOU0AAABNAAAAEwAAAFtDb250ZW50X1R5cGVzXS54bWw8VHlwZXMgeG1sbnM9Imh0dHA6Ly9zY2hlbWFzLm9wZW54bWxmb3JtYXRzLm9yZy9wYWNrYWdlLzIwMDYvY29udGVudC10eXBlcyIvPlBLAQIUAxQAAAAAAC1flV2/5K0ZbAEAAGwBAAAYAAAAAAAAAAAAAACAAQAAAAB4bC93b3Jrc2hlZXRzL3NoZWV0MS54bWxQSwECFAMUAAAAAAAtX5VdfY/DOU0AAABNAAAAEwAAAAAAAAAAAAAAgAGiAQAAW0NvbnRlbnRfVHlwZXNdLnhtbFBLBQYAAAAAAgACAIcAAAAgAgAAAAA='),c=>c.charCodeAt(0));
const numericFixture=()=>Uint8Array.from(atob('UEsDBBQAAAAAAC1flV0GpszBWQEAAFkBAAAYAAAAeGwvd29ya3NoZWV0cy9zaGVldDEueG1sPHdvcmtzaGVldCB4bWxucz0iaHR0cDovL3NjaGVtYXMub3BlbnhtbGZvcm1hdHMub3JnL3NwcmVhZHNoZWV0bWwvMjAwNi9tYWluIj48c2hlZXREYXRhPjxyb3cgcj0iMSI+PGMgcj0iQTEiIHQ9ImlubGluZVN0ciI+PGlzPjx0PjE0MDUvMDkvMjA8L3Q+PC9pcz48L2M+PGMgcj0iQjEiIHQ9Im4iPjx2PjEwMDAwPC92PjwvYz48YyByPSJDMSIgdD0ibiI+PHY+MTwvdj48L2M+PC9yb3c+PHJvdyByPSIyIj48YyByPSJBMiIgdD0iaW5saW5lU3RyIj48aXM+PHQ+MTQwNS8wOS8yMDwvdD48L2lzPjwvYz48YyByPSJCMiIgdD0ibiI+PHY+LTMwMDwvdj48L2M+PC9yb3c+PC9zaGVldERhdGE+PC93b3Jrc2hlZXQ+UEsDBBQAAAAAAC1flV19j8M5TQAAAE0AAAATAAAAW0NvbnRlbnRfVHlwZXNdLnhtbDxUeXBlcyB4bWxucz0iaHR0cDovL3NjaGVtYXMub3BlbnhtbGZvcm1hdHMub3JnL3BhY2thZ2UvMjAwNi9jb250ZW50LXR5cGVzIi8+UEsBAhQDFAAAAAAALV+VXQamzMFZAQAAWQEAABgAAAAAAAAAAAAAAIABAAAAAHhsL3dvcmtzaGVldHMvc2hlZXQxLnhtbFBLAQIUAxQAAAAAAC1flV19j8M5TQAAAE0AAAATAAAAAAAAAAAAAACAAY8BAABbQ29udGVudF9UeXBlc10ueG1sUEsFBgAAAAACAAIAhwAAAA0CAAAAAA=='),c=>c.charCodeAt(0));

it('imports CSV locally, preserves leading zeros, exports signed numeric amounts and invalidates report on editing',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A'),building('B')]}));
 const create=vi.fn((_blob:Blob)=>'blob:bank-report'),BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:create,revokeObjectURL:vi.fn()}));
 const anchor=vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان A');click('صندوق‌ها');click('تطبیق گردش بانک');fill();
  importFile('statement.csv',new TextEncoder().encode('\uFEFFتاریخ شمسی,مبلغ علامت‌دار,کد رهگیری\r\n1405/09/20,"10,000",001\r\n1405/09/20,-2000,book'));
  await waitFor(()=>expect(status()).toContain('۲ ردیف'));
  expect(field('statement').value).toContain('10,000\t001');
  click('مقایسه گردش بانک');expect(result().textContent).toContain('تطبیق دقیق: ۲ جفت');
  click('دانلود Excel نتیجه تطبیق');
  const xml=new TextDecoder().decode(await fileBytes(create.mock.calls[0][0]));
  expect(xml).toContain('<v>-2000</v>');expect(xml).toContain('>001</t>');expect(xml).not.toContain('other-only');
  fireEvent.change(field('scale'),{target:{value:'10'}});
  expect(screen.queryByRole('button',{name:'دانلود Excel نتیجه تطبیق'})).toBeNull();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{anchor.mockRestore();vi.unstubAllGlobals()}
});

it('imports XLSX text references and blank references, rejects numeric references and malformed CSV without overwriting pasted data',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A'),building('B')]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان A');click('صندوق‌ها');click('تطبیق گردش بانک');fill();
  importFile('statement.xlsx',fixture());await waitFor(()=>expect(status()).toContain('۲ ردیف'));
  const original=field('statement').value;expect(original).toBe('1405/09/20\t10000\t001\n1405/09/20\t-300\t');
  importFile('numeric.xlsx',numericFixture());await waitFor(()=>expect(status()).toContain('باید متن باشند'));
  expect(field('statement').value).toBe(original);
  importFile('bad.csv',new TextEncoder().encode('1405/09/20,"100,001'));
  await waitFor(()=>expect(status()).toContain('CSV نامعتبر'));
  expect(field('statement').value).toBe(original);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('ignores a delayed file read after user edits the input',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[building('A'),building('B')]}));
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');await screen.findByRole('button',{name:'ساختمان A'});
  click('ساختمان A');click('صندوق‌ها');click('تطبیق گردش بانک');fill();
  let resolve!:(bytes:ArrayBuffer)=>void;
  const file={name:'statement.tsv',size:50,arrayBuffer:()=>new Promise<ArrayBuffer>(r=>{resolve=r;})};
  fireEvent.change(field('bank_file'),{target:{files:[file]}});click('خواندن فایل');
  fireEvent.input(field('statement'),{target:{value:bankLine}});
  resolve(new TextEncoder().encode('1405/09/20\t100\tX').buffer);
  await waitFor(()=>expect(form().getAttribute('aria-busy')).toBeNull());
  expect(field('statement').value).toBe(bankLine);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});
