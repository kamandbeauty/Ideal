// @vitest-environment jsdom
import {Buffer} from 'node:buffer';
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, within} from '@testing-library/dom';

afterEach(()=>{
 vi.restoreAllMocks();
 vi.unstubAllGlobals();
 document.body.replaceChildren();
});

const readBlob=(blob:Blob)=>new Promise<Buffer>((resolve,reject)=>{
 const reader=new FileReader();
 reader.onload=()=>resolve(Buffer.from(new Uint8Array(reader.result as ArrayBuffer)));
 reader.onerror=()=>reject(reader.error);
 reader.readAsArrayBuffer(blob);
});

function zipEntries(blob:Buffer){
 const files=new Map<string,string>();
 for(let offset=0;offset+30<blob.length&&blob.readUInt32LE(offset)===0x04034b50;){
  const count=blob.readUInt32LE(offset+18),names=blob.readUInt16LE(offset+26),extra=blob.readUInt16LE(offset+28);
  const name=blob.subarray(offset+30,offset+30+names).toString('utf8');
  const body=offset+30+names+extra;
  files.set(name,blob.subarray(body,body+count).toString('utf8'));
  offset=body+count;
 }
 return files;
}

it.each([true,false])('includes standalone receipts in print and Excel only in manager view (%s)',async canManage=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const deposit={type:'advance_deposit',unit:'u',role:'resident',amount:2500,at,fund:'bank-1'};
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱۰۲'}],canManage,events:[
  {type:'fund_create',id:'bank-1',title:'حساب جاری',kind:'bank',amount:0,at},
  {...deposit,id:'legacy',number:1,reference:'LEGACY-999'},
  {...deposit,id:'pos',number:2,method:'pos',reference:'000345',has_image:true,image:'PRIVATE_IMAGE_SHOULD_NOT_EXPORT'},
  {...deposit,id:'bank',number:3,method:'bank',reference:'',fund:undefined},
  {...deposit,id:'cash',number:5,method:'cash',reference:'',fund:'former-fund'},
  {type:'financial_reverse',source_type:'advance_deposit',id:'reverse',number:4,reverses:'pos',amount:2500,cash_delta:-2500,fund:'bank-1',unit:'u',role:'resident',reason:'اصلاح ثبت',at},
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone([building])}));
 const create=vi.fn((_blob:Blob)=>'blob:https://example.invalid/report');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:create,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'گزارش و خروجی'}));
 fireEvent.click(screen.getByRole('button',{name:'دانلود فایل Excel (.xlsx)'}));
 expect(create).toHaveBeenCalledTimes(1);
 const results=zipEntries(await readBlob(create.mock.calls[0][0]));
 const workbook=results.get('xl/workbook.xml')!;
 const sheetId=workbook.match(/name="دریافت بدون فاکتور" sheetId="(\d+)"/)?.[1];
 expect(Boolean(sheetId)).toBe(canManage);
 const allContent=[...results.values()].join('\n');
 expect(allContent).not.toContain('PRIVATE_IMAGE_SHOULD_NOT_EXPORT');
 expect(allContent).not.toContain('LEGACY-999');
 if(canManage){
  const sheet=results.get('xl/worksheets/sheet'+sheetId+'.xml')!;
  expect(sheet).toContain('<c r="F2" t="n"><v>2500</v>');
  expect(sheet).toMatch(/<c r="H2" t="inlineStr">.*?000345<\/t>/);
  expect(sheet).toContain('برگشت‌خورده');
  expect(sheet).toContain('بانکی');
  expect(sheet).toContain('حساب جاری');
  expect(sheet).toContain('صندوق اصلی');
  expect(sheet).toContain('صندوق نامشخص');
  expect(sheet).toContain('آذر');
 }else{
  expect(allContent).not.toContain('000345');
 }
 fireEvent.click(screen.getByRole('button',{name:'چاپ یا ذخیره PDF گزارش'}));
 const heading=screen.queryByRole('heading',{name:'دریافت بدون فاکتور'});
 expect(Boolean(heading)).toBe(canManage);
 if(heading){
  const table=within(heading.closest('section')!).getByRole('table');
  expect(within(table).getAllByRole('row')).toHaveLength(4);
  expect(within(table).getByText('کارت‌خوان')).toBeTruthy();
  expect(within(table).getByText('برگشت‌خورده')).toBeTruthy();
  for(const name of ['حساب جاری','صندوق اصلی','صندوق نامشخص']) expect(within(table).getByText(name)).toBeTruthy();
 }
 expect(api).toHaveBeenCalledTimes(1);
});

it.each([true,false])('never carries old-building receipt detail after the manager switches (new building manager: %s)',async canManageSecond=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const makeBuilding=(id:string,name:string,reference:string,amount:number,canManage:boolean)=>({
  id,name,canManage,floors:[],units:[{id:'local-unit',number:'۱۰۲'}],
  events:[{id:'local-receipt',type:'advance_deposit',unit:'local-unit',role:'resident',amount,at,
   fund:'default',method:'pos',reference,number:1}],
 });
 const snapshot=[
  makeBuilding('one','ساختمان الف','ONLY-BUILDING-A',11800,true),
  makeBuilding('two','ساختمان ب','ONLY-BUILDING-B',27900,canManageSecond),
 ];
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone(snapshot)}));
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/report');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,signout:'/signout'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'ساختمان الف',exact:true}));
 const exportCurrent=async()=>{
  fireEvent.click(screen.getByRole('button',{name:'گزارش و خروجی'}));
  fireEvent.click(screen.getByRole('button',{name:'دانلود فایل Excel (.xlsx)'}));
  const files=zipEntries(await readBlob(download.mock.calls.at(-1)![0]));
  const workbook=files.get('xl/workbook.xml')!;
  const sheetId=workbook.match(/name="دریافت بدون فاکتور" sheetId="(\d+)"/)?.[1];
  fireEvent.click(screen.getByRole('button',{name:'چاپ یا ذخیره PDF گزارش'}));
  return {sheet:sheetId?files.get('xl/worksheets/sheet'+sheetId+'.xml'):undefined,
   contents:[...files.values()].join('\n'),print:document.querySelector('article.ideal-print')!.textContent!};
 };
 const first=await exportCurrent();
 expect(first.sheet).toContain('ONLY-BUILDING-A');
 expect(first.sheet).toContain('<v>11800</v>');
 expect(first.print).toContain('ONLY-BUILDING-A');
 expect(first.contents).not.toContain('ONLY-BUILDING-B');
 fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
 fireEvent.click(screen.getByRole('button',{name:'ساختمان ب',exact:true}));
 const second=await exportCurrent();
 expect(second.print).toContain('ساختمان ب');
 expect(second.print).not.toContain('ONLY-BUILDING-A');
 expect(second.contents).not.toContain('ONLY-BUILDING-A');
 expect(second.contents).not.toContain('<v>11800</v>');
 if(canManageSecond){
  expect(second.sheet).toContain('ONLY-BUILDING-B');
  expect(second.sheet).toContain('<v>27900</v>');
  expect(second.print).toContain('ONLY-BUILDING-B');
 }else{
  expect(second.sheet).toBeUndefined();
  expect(second.contents).not.toContain('ONLY-BUILDING-B');
  expect(second.print).not.toContain('ONLY-BUILDING-B');
 }
 expect(api).toHaveBeenCalledTimes(1);
 expect(download).toHaveBeenCalledTimes(2);
});

it('reconciles an invoice without counting unapplied credit or a reversed receipt',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const common={unit:'u',role:'resident',tenancy:'t',at};
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'u',number:'۱۰۲'},{id:'empty',number:'۲۰۳'}],canManage:true,tenancy_periods:[
  {id:'t',unit:'u',role:'resident',start:'2026-09-10'},
  {id:'past',unit:'u',role:'resident',start:'2026-06-01',end:'2026-09-10'},
  {id:'other',unit:'empty',role:'resident',start:'2026-01-15'},
 ],events:[
  {...common,id:'invoice',type:'invoice',number:1,title:'شارژ نمونه',amount:100000},
  {...common,id:'bank',type:'payment',target:'invoice',amount:25000,method:'bank',number:2},
  {...common,id:'cash',type:'payment',target:'invoice',amount:12000,method:'cash',number:3},
  {...common,id:'reverse',type:'financial_reverse',source_type:'payment',reverses:'cash',target:'invoice',amount:12000,cash_delta:-12000,number:4},
  {...common,id:'discount',type:'invoice_adjust',target:'invoice',kind:'discount',amount:5000},
  {...common,id:'deposit',type:'advance_deposit',amount:50000,fund:'default',method:'pos',number:5},
  {...common,id:'applied',type:'advance_apply',target:'invoice',amount:10000},
  {...common,id:'prior',tenancy:'past',type:'advance_deposit',amount:8000,method:'cash',fund:'default'},
  {...common,id:'prior-reverse',tenancy:'past',type:'financial_reverse',source_type:'advance_deposit',reverses:'prior',amount:8000,cash_delta:-8000,fund:'default'},
  {...common,id:'owner-credit',role:'owner',tenancy:'',type:'advance_deposit',amount:4000,method:'bank',fund:'default'},
  {...common,id:'other-credit',unit:'empty',type:'advance_deposit',amount:19000,method:'pos',fund:'default'},

 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone([building])}));
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/report');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'گزارش و خروجی'}));
 expect(screen.getByText(/تعداد صورتحساب:.*مانده: ۶۰٬۰۰۰ تومان/)).toBeTruthy();
 fireEvent.click(screen.getByRole('button',{name:'دانلود فایل Excel (.xlsx)'}));
 const files=zipEntries(await readBlob(download.mock.calls[0][0]));
 const workbook=files.get('xl/workbook.xml')!;
 const sheetId=workbook.match(/name="صورتحساب‌ها" sheetId="(\d+)"/)![1];
 const sheet=files.get('xl/worksheets/sheet'+sheetId+'.xml')!;
 for(const [cell,value] of Object.entries({F2:100000,G2:95000,H2:25000,I2:10000,J2:60000})){
  expect(sheet).toContain('<c r="'+cell+'" t="n"><v>'+value+'</v>');
 }
 fireEvent.click(screen.getByRole('button',{name:'واحدها',exact:true}));
 fireEvent.click(screen.getByRole('button',{name:'ریز گردش حساب واحد',exact:true}));
 expect(screen.queryByText(/شارژ نمونه/)).toBeNull();
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'u'}});
 const resident=screen.getByRole('region',{name:'حساب ساکن'});
 expect(within(resident).getByText('شارژ نمونه · ماندهٔ صورتحساب: ۶۰٬۰۰۰ تومان')).toBeTruthy();
 const details=resident.querySelector('details')!;
 details.open=true;
 expect(within(details).getByText(/دریافت ثبت‌شده برای صورتحساب: ۲۵٬۰۰۰ تومان.*پیش‌پرداخت مصرف‌شده: ۱۰٬۰۰۰ تومان/)).toBeTruthy();
 expect(within(details).getByRole('heading',{name:'ریز دریافت‌های این صورتحساب'})).toBeTruthy();
 const receiptHistory=within(details).getAllByRole('listitem').map(e=>e.textContent);
 expect(receiptHistory).toHaveLength(3);
 expect(receiptHistory[0]).toContain('سند برگشت دریافت · ۱۲٬۰۰۰ تومان');
 expect(receiptHistory[1]).toContain('دریافت صورتحساب · ۱۲٬۰۰۰ تومان · برگشت‌خورده · نقدی');
 expect(receiptHistory[2]).toContain('دریافت صورتحساب · ۲۵٬۰۰۰ تومان · بانکی · صندوق اصلی');
 expect(receiptHistory[2]).toContain('آذر');
 expect(receiptHistory.join(' ')).not.toMatch(/۵۰٬۰۰۰|۱۹٬۰۰۰/);
 const owner=screen.getByRole('region',{name:'حساب مالک'});
 expect(within(owner).queryByText(/شارژ نمونه/)).toBeNull();
 const credits=within(within(resident).getByRole('heading',{name:'سوابق پیش‌پرداخت'}).nextElementSibling as HTMLElement).getAllByRole('listitem').map(e=>e.textContent).join(' ');
 expect(credits).toContain('دریافت پیش‌پرداخت · ۵۰٬۰۰۰ تومان · کارت‌خوان');
 expect(credits).toContain('مصرف پیش‌پرداخت · ۱۰٬۰۰۰ تومان');
 expect(credits).toContain('برگشت دریافت پیش‌پرداخت · ۸٬۰۰۰ تومان');
 expect(credits).toContain('دریافت پیش‌پرداخت · ۸٬۰۰۰ تومان · برگشت‌خورده');
 expect(credits).not.toMatch(/۴٬۰۰۰|۱۹٬۰۰۰/);
 expect(within(owner).getByRole('listitem').textContent).toContain('۴٬۰۰۰ تومان · بانکی');
 const filter=()=>screen.getByLabelText('دورهٔ مالکیت یا سکونت') as HTMLSelectElement;
 expect([...filter().options].map(o=>o.value)).toEqual(['','period:t','period:past','unassigned']);
 fireEvent.change(filter(),{target:{value:'period:past'}});
 expect(document.activeElement).toBe(filter());
 expect(screen.queryByText(/شارژ نمونه|۵۰٬۰۰۰ تومان|۴٬۰۰۰ تومان|۱۹٬۰۰۰ تومان/)).toBeNull();
 expect(screen.getByText(/برگشت دریافت پیش‌پرداخت · ۸٬۰۰۰ تومان/)).toBeTruthy();
 fireEvent.change(filter(),{target:{value:'period:t'}});
 expect(screen.getByText(/شارژ نمونه · ماندهٔ صورتحساب: ۶۰٬۰۰۰ تومان/)).toBeTruthy();
 expect(screen.queryByText(/۸٬۰۰۰ تومان/)).toBeNull();
 fireEvent.change(filter(),{target:{value:'unassigned'}});
 expect(screen.getByText(/۴٬۰۰۰ تومان · بانکی/)).toBeTruthy();
 expect(screen.queryByText(/شارژ نمونه|۸٬۰۰۰ تومان/)).toBeNull();
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'empty'}});
 expect(screen.getByRole('heading',{name:'صورتحساب‌های واحد ۲۰۳'})).toBeTruthy();
 expect(filter().value).toBe('');
 expect([...filter().options].map(o=>o.value)).not.toContain('period:t');
 expect(screen.queryByText(/شارژ نمونه/)).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
});

it('downloads only currently filtered cash ledger rows and leaves the workspace unchanged',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const deposit={type:'advance_deposit',unit:'u',role:'resident',at};
 const building={id:'b',name:'ساختمان گزارش',canManage:true,floors:[{id:'f',name:'طبقه دوم'}],units:[{id:'u',number:'0102',block:'الف & ب',floor:'f'}],events:[
  {type:'fund_create',id:'bank',title:'حساب بانک',kind:'bank',amount:900,at},
  {...deposit,id:'pos',method:'pos',fund:'bank',amount:12345,reference:'INTERNAL-REF'},
  {...deposit,id:'cash',method:'cash',fund:'default',amount:6789},
  {type:'fund_transfer',id:'transfer',from:'bank',to:'default',amount:1500,at},
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone([building])}));
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/ledger');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 await screen.findByRole('heading',{name:'آخرین صورتحساب‌ها'});
 fireEvent.click(document.querySelector('[data-page="receipt_history"]')!);
 const exportBtn=screen.getByRole('button',{name:'اکسل گردش نمایش‌داده‌شده'}) as HTMLButtonElement;
 const method=screen.getByLabelText('فیلتر دریافت از واحد'),fund=screen.getByLabelText('فیلتر صندوق');
 fireEvent.change(fund,{target:{value:'bank'}});
 fireEvent.change(method,{target:{value:'cash'}});
 expect(exportBtn.disabled).toBe(true);
 fireEvent.change(method,{target:{value:'pos'}});
 expect(exportBtn.disabled).toBe(false);
 fireEvent.click(exportBtn);
 const files=zipEntries(await readBlob(download.mock.calls[0][0]));
 const scope=files.get('xl/worksheets/sheet1.xml')!,sheet=files.get('xl/worksheets/sheet2.xml')!;
 expect(scope).toContain('ساختمان گزارش');
 expect(scope).toContain('حساب بانک');
 expect(sheet).toContain('<c r="F2" t="n"><v>12345</v>');
 expect(sheet).not.toContain('6789');
 expect(sheet).not.toContain('INTERNAL-REF');
 expect(sheet).toMatch(/<c r="I1" t="inlineStr">.*?واحد دریافت<\/t>/);
 expect(sheet).toMatch(/<c r="I2" t="inlineStr">.*?واحد ۰۱۰۲ · بلوک الف &amp; ب · طبقه دوم<\/t>/);
 expect(sheet).not.toContain('انتقال داخلی');
 fireEvent.change(method,{target:{value:''}});
 fireEvent.click(exportBtn);
 const full=zipEntries(await readBlob(download.mock.calls[1][0])).get('xl/worksheets/sheet2.xml')!;
 expect(full.match(/انتقال داخلی/g)).toHaveLength(1);
 expect(full).toContain('صندوق اصلی');
 expect(full).toMatch(/<c r="I2" t="inlineStr"><is><t(?: [^>]*)?><\/t>/);
 expect(full).toMatch(/<c r="I3" t="inlineStr">.*?واحد ۰۱۰۲/);
 expect(full).not.toContain('6789');
 expect(api).toHaveBeenCalledTimes(1);
});

it('looks up an invoice-free receipt by unit, fund and Tehran Shamsi month across month and building boundaries',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-21T20:29:59Z',next='2026-12-21T20:30:00Z';
 const deposit={type:'advance_deposit',unit:'u',role:'resident',method:'pos',fund:'bank',at};
 const buildings=[{id:'one',name:'ساختمان الف',canManage:true,floors:[],units:[{id:'u',number:'۱۰۲'},{id:'v',number:'۲۰۳'},{id:'none',number:'۴۰۵'}],events:[
  {type:'fund_create',id:'bank',title:'حساب بانک',kind:'bank',amount:0,at},
  {...deposit,id:'pos',amount:12345,reference:'000012345'},
  {...deposit,id:'other-unit',unit:'v',amount:28001,reference:'OTHER-UNIT'},
  {...deposit,id:'other-month',at:next,amount:29001,reference:'OTHER-MONTH'},
  {...deposit,id:'other-fund',fund:'default',amount:30001,reference:'OTHER-FUND'},
  {type:'financial_reverse',source_type:'advance_deposit',id:'reverse',reverses:'pos',cash_delta:-12345,amount:12345,fund:'bank',at:next},
 ]},{id:'two',name:'ساختمان ب',canManage:true,floors:[],units:[{id:'u',number:'۳۰۴'}],events:[
  {...deposit,id:'pos',fund:'default',amount:41001,reference:'OTHER-BUILDING'},
 ]}];
 const api=vi.fn(async()=>({ok:true,json:async()=>structuredClone(buildings)}));
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/ledger-lookup');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,signout:'/signout'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'ساختمان الف',exact:true}));
 const openLedger=()=>fireEvent.click(document.querySelector('nav [data-page="receipt_history"]')!);
 const shown=()=>Array.from(document.querySelector('[data-ledger-rows]')!.children).filter(e=>!e.hasAttribute('hidden'));
 fireEvent.click(screen.getByRole('button',{name:'واحدها',exact:true}));
 const units=screen.getByRole('region',{name:'واحدهای ساختمان'});
 const cards=Array.from(units.querySelectorAll('details')).filter(e=>e.parentElement===units);
 cards[2].open=true;
 expect(within(cards[2]).queryByRole('button',{name:'دریافت‌های این واحد'})).toBeNull();
 cards[0].open=true;
 fireEvent.click(within(cards[0]).getByRole('button',{name:'دریافت‌های این واحد'}));
 expect((screen.getByLabelText('شماره واحد دریافت') as HTMLSelectElement).value).toBe('u');
 expect(shown()).toHaveLength(3);
 expect(shown().map(e=>e.textContent).join(' ')).not.toContain('OTHER-UNIT');
 expect(document.activeElement?.textContent).toBe('دریافت‌های واحدها');
 openLedger();
 expect((screen.getByLabelText('شماره واحد دریافت') as HTMLSelectElement).value).toBe('');
 const choose=(label:string,value:string)=>fireEvent.change(screen.getByLabelText(label),{target:{value}});
 const balance=document.querySelector('[data-ledger-balance]')!.textContent;
 choose('شماره واحد دریافت','u');
 choose('فیلتر صندوق','bank');
 expect(shown().map(e=>e.getAttribute('data-ledger-month'))).toEqual(['1405/10','1405/09']);
 choose('ماه شمسی دریافت','1405/09');
 expect(shown()).toHaveLength(1);
 expect(shown()[0].textContent).toContain('000012345');
 expect(shown()[0].textContent).toContain('برگشت‌خورده');
 expect(document.querySelector('[data-ledger-balance]')!.textContent).toBe(balance);
 fireEvent.click(screen.getByRole('button',{name:'اکسل گردش نمایش‌داده‌شده'}));
 const files=zipEntries(await readBlob(download.mock.calls[0][0]));
 const scope=files.get('xl/worksheets/sheet1.xml')!,rows=files.get('xl/worksheets/sheet2.xml')!;
 expect(scope).toContain('واحد ۱۰۲');
 expect(scope).toContain('آذر ۱۴۰۵');
 expect(scope).toContain('همهٔ روش‌های دریافت از واحد');
 expect(rows).toContain('<c r="F2" t="n"><v>12345</v>');
 expect(rows).toContain('برگشت‌خورده');
 expect(rows).not.toMatch(/000012345|28001|29001|30001|سند معکوس/);
 choose('ماه شمسی دریافت','1405/10');
 expect(shown().map(e=>e.textContent)).toEqual([expect.stringContaining('OTHER-MONTH')]);
 fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
 fireEvent.click(screen.getByRole('button',{name:'ساختمان ب',exact:true}));
 openLedger();
 expect((screen.getByLabelText('شماره واحد دریافت') as HTMLSelectElement).value).toBe('');
 expect((screen.getByLabelText('ماه شمسی دریافت') as HTMLSelectElement).value).toBe('');
 expect(screen.getByLabelText('شماره واحد دریافت').textContent).toContain('۳۰۴');
 expect(screen.getByLabelText('شماره واحد دریافت').textContent).not.toContain('۱۰۲');
 expect(shown().map(e=>e.textContent)).toEqual([expect.stringContaining('OTHER-BUILDING')]);
 expect(api).toHaveBeenCalledTimes(1);
});

it('searches the account card by localized unit number, block and floor without selecting a new unit',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const building={
  id:'b',name:'ساختمان نمونه',canManage:true,events:[
   {id:'ia',title:'شارژ نمونه الف',unit:'a',type:'invoice',role:'owner',number:1,amount:15000,at:'2026-12-01T04:30:00Z'},
   {id:'ib',title:'شارژ نمونه ب',unit:'b',type:'invoice',role:'resident',number:2,amount:17000,at:'2026-12-02T04:30:00Z'},
  ],
  floors:[{id:'one',name:'طبقه اول'},{id:'two',name:'طبقه دوم'}],
  units:[{id:'a',number:'۱۰۲',block:'یک',floor:'one'},{id:'b',number:'0102',block:'دو',floor:'two'},{id:'c',number:'۲۰۳',block:'دو',floor:'two'}],
 };
 const extraUnits=Array.from({length:597},(_,i)=>({id:'extra-'+i,number:String(5000+i),block:'سه',floor:'floor-'+(i%98)}));
 building.units.push(...extraUnits);
 building.floors.push(...Array.from({length:98},(_,i)=>({id:'floor-'+i,name:'طبقه '+i})));
 const findUnit=vi.spyOn(building.units,'find'), findFloor=vi.spyOn(building.floors,'find');
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,status:200,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 const unitsButton=await screen.findByRole('button',{name:'واحدها',exact:true});
 findUnit.mockClear();findFloor.mockClear();
 fireEvent.click(unitsButton);
 expect(findUnit.mock.calls.length).toBeLessThanOrEqual(2);
 expect(findFloor.mock.calls.length).toBeLessThanOrEqual(2);
 const first=screen.getByText(/شارژ نمونه الف/).closest('details')?.parentElement;
 const second=screen.getByText(/شارژ نمونه ب/).closest('details')?.parentElement;
 expect(first?.querySelector('[data-page=unit_statement]')?.getAttribute('data-target')).toBe('a');
 expect(second?.querySelector('[data-page=unit_statement]')?.getAttribute('data-target')).toBe('b');
 findUnit.mockClear();findFloor.mockClear();
 fireEvent.click(screen.getByRole('button',{name:'ریز گردش حساب واحد',exact:true}));
 expect(findUnit.mock.calls.length).toBeLessThanOrEqual(1);
 expect(findFloor).not.toHaveBeenCalled();
 const search=()=>screen.getByRole('searchbox',{name:'جست‌وجوی واحد، بلوک یا طبقه'});
 const select=()=>screen.getByLabelText('شماره واحد') as HTMLSelectElement;
 const ids=()=>Array.from(select().options).map(option=>option.value);
 fireEvent.input(search(),{target:{value:'٠١٠٢ دوم'}});
 expect(ids()).toEqual(['','b']);
 expect(select().value).toBe('');
 fireEvent.change(select(),{target:{value:'b'}});
 expect(screen.getByRole('region',{name:'حساب مالک'})).toBeTruthy();
 fireEvent.input(search(),{target:{value:'اول يك'}});
 expect(ids()).toEqual(['','a','b']);
 expect(select().value).toBe('b');
 const replace=vi.spyOn(select(),'replaceChildren');
 fireEvent.input(search(),{target:{value:'اول یک'}});
 expect(replace).not.toHaveBeenCalled();
 fireEvent.input(search(),{target:{value:'ناموجود'}});
 expect(ids()).toEqual(['','b']);
 expect(screen.getByText('واحدی با این جست‌وجو پیدا نشد.')).toBeTruthy();
 fireEvent.input(search(),{target:{value:''}});
 expect(ids()).toEqual(['','a','b','c',...extraUnits.map(u=>u.id)]);
 findUnit.mockRestore();findFloor.mockRestore();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET']);
});

it('filters unit statements by inclusive Tehran days without changing linked receipt balances',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const invoice=(id:string,title:string,at:string)=>({id,title,at,number:1,type:'invoice',role:'resident',amount:100000,unit:'u'});
 const building={
  id:'b',name:'ساختمان نمونه',canManage:true,floors:[],units:[{id:'u',number:'۱۰۲'},{id:'v',number:'۲۰۳'}],
  events:[
   invoice('old','شارژ روز قبل','2026-12-15T20:29:59Z'),
   invoice('inside','شارژ نیمه‌شب تهران','2026-12-15T20:30:00Z'),
   invoice('next','شارژ روز بعد','2026-12-16T20:30:00Z'),
   {id:'pay',number:4,type:'payment',target:'inside',amount:20000,fund:'default',method:'cash',at:'2026-12-17T06:00:00Z'},
  ],
 };
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/unit-statement');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,status:200,json:async()=>[building]}));
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'واحدها',exact:true}));
 fireEvent.click(screen.getByRole('button',{name:'ریز گردش حساب واحد',exact:true}));
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'u'}});
 const form=()=>document.querySelector('[data-unit-statement-dates]')!;
 const start=()=>screen.getByLabelText('از تاریخ شمسی');
 const end=()=>screen.getByLabelText('تا تاریخ شمسی');
 fireEvent.input(start(),{target:{value:'۱۴۰۵/۰۹/۲۵'}});
 fireEvent.input(end(),{target:{value:'۱۴۰۵/۰۹/۲۵'}});
 fireEvent.submit(form());
 expect(screen.getByText('شارژ نیمه‌شب تهران · ماندهٔ صورتحساب: ۸۰٬۰۰۰ تومان')).toBeTruthy();
 expect(screen.queryByText(/شارژ روز قبل|شارژ روز بعد/)).toBeNull();
 expect(screen.getByText(/نه مانده در پایان بازه/)).toBeTruthy();
 fireEvent.click(screen.getByRole('button',{name:'اکسل کارت حساب'}));
 expect(download).toHaveBeenCalledTimes(1);
 const sheets=zipEntries(await readBlob(download.mock.calls[0][0]));
 const scope=sheets.get('xl/worksheets/sheet1.xml')!;
 const invoices=sheets.get('xl/worksheets/sheet2.xml')!;
 const receipts=sheets.get('xl/worksheets/sheet3.xml')!;
 expect(scope).toContain('ساختمان نمونه');
 expect(scope).toContain('۱۴۰۵/۰۹/۲۵');
 expect(invoices).toContain('شارژ نیمه‌شب تهران');
 expect(invoices).toContain('<c r="J2" t="n"><v>80000</v>');
 expect(invoices).not.toMatch(/شارژ روز قبل|شارژ روز بعد/);
 expect(receipts).toContain('<c r="H2" t="n"><v>20000</v>');
 const print=vi.spyOn(window,'print').mockImplementation(()=>{});
 fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش چاپ کارت حساب'}));
 const printable=document.querySelector('[data-unit-statement-print]') as HTMLElement;
 expect(within(printable).getByText('شارژ نیمه‌شب تهران')).toBeTruthy();
 expect(within(printable).getByText('۸۰٬۰۰۰')).toBeTruthy();
 expect(within(printable).queryByText(/شارژ روز قبل|شارژ روز بعد/)).toBeNull();
 expect(within(printable).getAllByText('۱۴۰۵/۰۹/۲۵')).toHaveLength(3);
 expect(print).not.toHaveBeenCalled();
 fireEvent.click(screen.getByRole('button',{name:'چاپ یا ذخیره PDF کارت حساب'}));
 expect(print).toHaveBeenCalledTimes(1);
 const rendered:string[]=[];
 vi.spyOn(HTMLCanvasElement.prototype,'getContext').mockReturnValue({
  scale:()=>{},fillRect:()=>{},measureText:(value:string)=>({width:value.length*5}),
  fillText:(value:string)=>rendered.push(value),
 } as unknown as CanvasRenderingContext2D);
 const jpeg={arrayBuffer:async()=>Uint8Array.of(255,216,255,217).buffer} as Blob;
 const canvas=vi.spyOn(HTMLCanvasElement.prototype,'toBlob').mockImplementation(done=>done(jpeg));
 fireEvent.click(screen.getByRole('button',{name:'دانلود PDF کارت حساب'}));
 await vi.waitFor(()=>expect(download).toHaveBeenCalledTimes(2));
 const pdf=download.mock.calls[1][0];
 expect(pdf.type).toBe('application/pdf');
 expect((await readBlob(pdf)).toString('latin1')).toMatch(/^%PDF-1\.4/);
 const labels=rendered.join(' ');
 expect(labels).toContain('کارت حساب واحد');
 expect(labels).toContain('شارژ نیمه‌شب تهران');
 expect(labels).toContain('ماندهٔ جاری: ۸۰٬۰۰۰');
 expect(labels).toContain('مبلغ: ۲۰٬۰۰۰');
 expect(labels).not.toMatch(/شارژ روز قبل|شارژ روز بعد/);
 let finish:BlobCallback|undefined;
 canvas.mockImplementation(done=>{ finish=done; });
 fireEvent.click(screen.getByRole('button',{name:'دانلود PDF کارت حساب'}));
 // Wait until the asynchronous renderer actually owns a pending canvas before leaving.
 await vi.waitFor(()=>expect(finish).toBeDefined());
 fireEvent.click(screen.getByRole('button',{name:'بازگشت به کارت حساب'}));
 canvas.mockImplementation(done=>done(jpeg));
 finish!(jpeg);
 await new Promise(resolve=>setTimeout(resolve,0));
 expect(download).toHaveBeenCalledTimes(2);
 expect((start() as HTMLInputElement).value).toBe('۱۴۰۵/۰۹/۲۵');
 expect((end() as HTMLInputElement).value).toBe('۱۴۰۵/۰۹/۲۵');
 fireEvent.input(start(),{target:{value:'۱۴۰۵/۰۹/۲۶'}});
 fireEvent.submit(form());
 expect(screen.getByText('تاریخ شروع نباید پس از تاریخ پایان باشد.')).toBeTruthy();
 expect(screen.getByText(/شارژ نیمه‌شب تهران/)).toBeTruthy();
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'v'}});
 expect((start() as HTMLInputElement).value).toBe('');
 expect((end() as HTMLInputElement).value).toBe('');
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET']);
});

it('carries a newly recorded invoice-free bank receipt from the form into the ledger and only its unit statement',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const at='2026-12-16T08:00:00Z';
 const building={id:'b',name:'ساختمان نمونه',floors:[],units:[{id:'one',number:'۱۰۱'},{id:'two',number:'۲۰۲'}],canManage:true,events:[
  {type:'fund_create',id:'bank',title:'حساب بانک ساختمان',kind:'bank',amount:0,at},
  {type:'expense',id:'expense',title:'هزینهٔ نمونه',fund:'default',amount:100,at},
  {type:'invoice',id:'invoice',unit:'one',role:'resident',title:'شارژ نمونه',number:1,amount:90000,at},
 ] as Record<string,unknown>[]};
 const writes:Record<string,unknown>[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   writes.push(body);
   building.events.push({...body,at,number:2});
   return {ok:true,status:200,json:async()=>({saved:true})};
  }
  return {ok:true,status:200,json:async()=>structuredClone([building])};
 });
 const download=vi.fn((_blob:Blob)=>'blob:https://example.invalid/new-receipt');
 const BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:download,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test'});
 vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت از واحد',exact:true}))[0]);
 const form=document.querySelector('[data-unit-receipt]')!;
 expect(form.querySelector('[name=target]')).toBeNull();
 fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'one'}});
 fireEvent.change(form.querySelector('[name=fund]')!,{target:{value:'bank'}});
 fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'bank'}});
 fireEvent.input(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۳۷٬۵۰۰'}});
 expect(form.checkValidity()).toBe(true);
 fireEvent.submit(form);
 await screen.findByText('ثبت شد');
 fireEvent.click(screen.getByRole('button',{name:'دریافت‌های واحدها'}));
 await screen.findByRole('heading',{name:'دریافت‌های واحدها'});
 expect(screen.getByText(/^دریافت از واحد · بانکی ·/)).toBeTruthy();
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'advance_deposit',unit:'one',fund:'bank',method:'bank',amount:37500,reference:''});
 expect(writes[0]).not.toHaveProperty('target');
 const ledgerFilterValues={'filter':'bank','fund-filter':'bank','unit-filter':'one','month-filter':'1405/09'};
 const ledgerControl=(name:string)=>document.querySelector<HTMLSelectElement>('[data-ledger-'+name+']')!;
 for(const [name,value] of Object.entries(ledgerFilterValues)){
  fireEvent.change(ledgerControl(name),{target:{value}});
  expect(ledgerControl(name).value).toBe(value);
 }
 const receipt=screen.getByText(/^دریافت از واحد · بانکی ·/).closest('details')!;
 receipt.open=true;
 fireEvent.click(within(receipt).getByRole('button',{name:'کارت حساب این واحد'}));
 expect((screen.getByLabelText('شماره واحد') as HTMLSelectElement).value).toBe('one');
 expect(document.activeElement?.textContent).toBe('ریز گردش حساب واحد');
 const choose=(value:string)=>fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value}});
 choose('two');
 expect(screen.queryByText(/دریافت پیش‌پرداخت · ۳۷٬۵۰۰/)).toBeNull();
 choose('one');
 expect(screen.getByText(/دریافت پیش‌پرداخت · ۳۷٬۵۰۰ تومان · بانکی · حساب بانک ساختمان/)).toBeTruthy();
 expect(screen.getByText('شارژ نمونه · ماندهٔ صورتحساب: ۹۰٬۰۰۰ تومان')).toBeTruthy();
 fireEvent.click(screen.getByRole('button',{name:'اکسل کارت حساب'}));
 expect(download).toHaveBeenCalledTimes(1);
 const sheets=zipEntries(await readBlob(download.mock.calls[0][0]));
 expect(sheets.get('xl/worksheets/sheet4.xml')).toContain('<c r="H2" t="n"><v>37500</v>');
 expect(sheets.get('xl/worksheets/sheet2.xml')).toContain('<c r="J2" t="n"><v>90000</v>');
 fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش چاپ کارت حساب'}));
 fireEvent.click(screen.getByRole('button',{name:'بازگشت به کارت حساب'}));
 fireEvent.click(screen.getByRole('button',{name:'بازگشت به گردش صندوق'}));
 expect(screen.getByRole('heading',{name:'دریافت‌های واحدها'})).toBeTruthy();
 for(const [name,value] of Object.entries(ledgerFilterValues))expect(ledgerControl(name).value).toBe(value);
 const restored=screen.getByText(/^دریافت از واحد · بانکی ·/).closest('details')!;
 expect(restored.open).toBe(true);
 expect(document.activeElement).toBe(restored.querySelector('summary'));
 expect(screen.getByText(/هزینه · هزینهٔ نمونه/).closest('details')?.hidden).toBe(true);
 fireEvent.click(within(restored).getByRole('button',{name:'کارت حساب این واحد'}));
 fireEvent.click(screen.getAllByRole('button',{name:'واحدها',exact:true})[0]);
 fireEvent.click(screen.getByRole('button',{name:'کارت حساب واحد'}));
 expect(screen.queryByRole('button',{name:'بازگشت به گردش صندوق'})).toBeNull();
 expect(api.mock.calls.map(([,options])=>options.method)).toEqual(['GET','POST','GET']);
});

it('pages large unit directories, searches beyond the first page, and exports every matching unit without writes',async()=>{
 vi.resetModules();document.body.innerHTML='<div id="ideal-app"></div>';
 const units=Array.from({length:121},(_,i)=>({id:'u'+i,number:String(6000+i),block:i<110?'A':'B',floor:'f',area:70,occupants:1}));
 const b={id:'a',name:'ساختمان A',canManage:true,units,floors:[{id:'f',name:'اول'}],events:[]};
 const other={...b,id:'b',name:'ساختمان B',units:[{id:'private',number:'99999',floor:'f',area:80}]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[b,other]}));
 const create=vi.fn((_blob:Blob)=>'blob:directory'),BrowserUrl=URL;
 vi.stubGlobal('URL',Object.assign(class extends BrowserUrl {},{createObjectURL:create,revokeObjectURL:vi.fn()}));
 vi.spyOn(HTMLAnchorElement.prototype,'click').mockImplementation(()=>{});
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});vi.stubGlobal('fetch',api);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'ساختمان A'}));
 fireEvent.click(document.querySelector('[data-page=units]')!);
 const list=()=>document.querySelector('[data-directory-list]')!;
 const next=()=>document.querySelector<HTMLButtonElement>('[data-page=directory_next]')!;
 const prev=()=>document.querySelector<HTMLButtonElement>('[data-page=directory_prev]')!;
 expect(list().querySelectorAll(':scope>details')).toHaveLength(50);
 expect(prev().disabled).toBe(true);
 fireEvent.click(next());expect(list().querySelectorAll(':scope>details')).toHaveLength(50);
 expect(list().querySelector('[data-page=unit_save][data-target=u50]')).toBeTruthy();
 fireEvent.click(next());expect(list().querySelectorAll(':scope>details')).toHaveLength(21);
 expect(next().disabled).toBe(true);
 const query=document.querySelector<HTMLInputElement>('[data-directory-query]')!;
 fireEvent.input(query,{target:{value:'۶۱۲۰'}});
 expect(list().querySelectorAll(':scope>details')).toHaveLength(1);
 expect(list().querySelector('[data-page=unit_save][data-target=u120]')).toBeTruthy();
 expect(document.querySelector<HTMLElement>('[data-directory-pager]')!.hidden).toBe(true);
 fireEvent.input(query,{target:{value:''}});
 fireEvent.change(document.querySelector('[data-directory-block]')!,{target:{value:'A'}});
 expect(list().querySelectorAll(':scope>details')).toHaveLength(50);
 fireEvent.click(next());
 const rendered=list().firstElementChild;
 fireEvent.click(document.querySelector('[data-page=directory_xlsx]')!);
 expect(list().firstElementChild).toBe(rendered);
 expect(create).toHaveBeenCalledTimes(1);
 const sheet=zipEntries(await readBlob(create.mock.calls[0][0])).get('xl/worksheets/sheet2.xml')!;
 expect((sheet.match(/<row r=/g)||[]).length).toBe(111);
 expect(sheet).toContain('>6109</t>');expect(sheet).not.toContain('>6110</t>');expect(sheet).not.toContain('99999');
 fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));fireEvent.click(screen.getByRole('button',{name:'ساختمان B'}));
 fireEvent.click(document.querySelector('[data-page=units]')!);
 expect(list().querySelectorAll(':scope>details')).toHaveLength(1);
 expect(list().querySelector('[data-page=unit_save][data-target=private]')).toBeTruthy();
 expect(list().querySelector('[data-page=unit_save][data-target=u50]')).toBeNull();
 expect(api).toHaveBeenCalledTimes(1);
});
