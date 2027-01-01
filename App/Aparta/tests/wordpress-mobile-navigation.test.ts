// @vitest-environment jsdom
import {afterEach, expect, it, vi} from 'vitest';
import {fireEvent, screen, within} from '@testing-library/dom';

afterEach(()=>{
 vi.unstubAllGlobals();
 document.body.replaceChildren();
 history.replaceState(null,'','/');
});

it('navigates the guest workspace from mobile shortcuts without fetching or writing',async()=>{
 vi.resetModules();
 history.replaceState(null,'','/?ideal_app=1&mode=guest');
 document.body.innerHTML='<div id="ideal-app"></div>';
 const fetch=vi.fn();
 vi.stubGlobal('fetch',fetch);
 vi.stubGlobal('idealConfig',{url:'/test',siteHome:'https://apartano.example/'});
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'مجتمع آفتاب'}));
 const nav=()=>within(screen.getByRole('navigation',{name:'میانبرهای موبایل'}));
 expect(nav().getByRole('button',{name:'میانبر خانه'}).getAttribute('aria-current')).toBe('page');
 fireEvent.click(nav().getByRole('button',{name:'میانبر صورتحساب‌ها'}));
 expect(nav().getByRole('button',{name:'میانبر صورتحساب‌ها'}).getAttribute('aria-current')).toBe('page');
 expect(document.activeElement?.tagName).toBe('H2');
 const invoices=screen.getByRole('region',{name:'فهرست صورتحساب‌ها'});
 const unpaid=Array.from(invoices.querySelectorAll('details')).find(item=>item.querySelector('[data-page="receipt_submit"]'));
 unpaid?.querySelector('summary')?.click();
 expect(unpaid?.open).toBe(true);
 fireEvent.click(within(unpaid!).getByRole('button',{name:'اعلام پرداخت با تصویر'}));
 expect(screen.getByRole('heading',{name:'اعلام پرداخت'})).toBeTruthy();
 expect(document.querySelector('input[type="file"]')).toBeTruthy();

 fireEvent.click(nav().getByRole('button',{name:'میانبر ساختمان'}));
 const units=screen.getByRole('region',{name:'واحدهای ساختمان'});
 const unit=units.querySelector('details');
 const summary=unit?.querySelector('summary');
 expect(summary?.textContent).toContain('متر مربع');
 summary?.click();
 expect(unit?.open).toBe(true);
 expect(unit?.querySelector('[data-page="unit_save"]')).toBeTruthy();
 fireEvent.click(nav().getByRole('button',{name:'میانبر تقویم'}));
 expect(screen.getByRole('heading',{name:'تقویم ساختمان'})).toBeTruthy();
 const month=document.querySelector('.ideal-agenda-head h3')?.textContent;
 fireEvent.click(screen.getByRole('button',{name:'ماه قبل'}));
 expect(document.querySelector('.ideal-agenda-head h3')?.textContent).not.toBe(month);
 fireEvent.click(screen.getByRole('button',{name:'ماه بعد'}));
 expect(document.querySelector('.ideal-agenda-head h3')?.textContent).toBe(month);
 expect(document.querySelector('.ideal-agenda-grid [aria-current="date"]')).toBeTruthy();
 fireEvent.click(screen.getByRole('button',{name:'ماه قبل'}));
 const day=document.querySelector<HTMLButtonElement>('.ideal-agenda-grid button.has-events')!;
 const details=document.getElementById(day.getAttribute('aria-controls')!) as HTMLDetailsElement;
 fireEvent.click(day);
 expect(details.open).toBe(true);
 expect(document.activeElement).toBe(details.querySelector('summary'));
 const today=screen.getByRole('button',{name:'بازگشت به امروز'});
 fireEvent.click(today);
 expect(document.querySelector('.ideal-agenda-head h3')?.textContent).toBe(month);
 expect(document.activeElement).toBe(screen.getByRole('button',{name:'بازگشت به امروز'}));

 fireEvent.click(nav().getByRole('button',{name:'همهٔ امکانات'}));
 expect(document.activeElement?.closest('nav')?.getAttribute('aria-label')).toBe('منوی آپارتانو');
 fireEvent.click(nav().getByRole('button',{name:'میانبر خانه'}));
 expect(nav().getByRole('button',{name:'میانبر خانه'}).getAttribute('aria-current')).toBe('page');
 expect(fetch).not.toHaveBeenCalled();
});

it('includes only permitted shortcuts for a maintenance-only workspace',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false});
 vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[
  {id:'sample',name:'ساختمان نمونه',staff:{roles:['technician']},units:[],events:[]}
 ]})));
 await import('../wordpress/ideal-core/ideal.js');
 const nav=within(await screen.findByRole('navigation',{name:'میانبرهای موبایل'}));
 expect(nav.getByRole('button',{name:'میانبر کارها'})).toBeTruthy();
 expect(nav.queryByRole('button',{name:'میانبر صورتحساب‌ها'})).toBeNull();
 fireEvent.click(nav.getByRole('button',{name:'میانبر کارها'}));
 expect(within(screen.getByRole('navigation',{name:'میانبرهای موبایل'})).getByRole('button',{name:'میانبر کارها'}).getAttribute('aria-current')).toBe('page');
});

it.each([true,false])('keeps receipt review scoped to managers (manager=%s)',async manager=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager});
 const fetch=vi.fn(async()=>({ok:true,json:async()=>[{
  id:'sample',name:'ساختمان نمونه',units:[{id:'u',number:'1',people:[]}],events:[],
  payment_receipts:[
   {id:'pending',unit:'u',amount:10000,status:'pending',at:'2026-12-15T10:00:00Z',reference:'ABC'},
   {id:'approved',unit:'u',amount:20000,status:'approved',at:'2026-12-15T10:00:00Z',reference:'DEF'}
  ]
 }]}));
 vi.stubGlobal('fetch',fetch);
 await import('../wordpress/ideal-core/ideal.js');
 fireEvent.click(await screen.findByRole('button',{name:'رسیدهای واریز'}));
 const inbox=screen.getByRole('region',{name:'فهرست رسیدهای واریز'});
 const pending=within(inbox).getByText('در انتظار بررسی').closest('details')!;
 const approved=within(inbox).getByText('تأیید شده').closest('details')!;
 pending.querySelector('summary')?.click();
 approved.querySelector('summary')?.click();
 expect(within(pending).getByRole('button',{name:'مشاهده تصویر'})).toBeTruthy();
 expect(within(approved).queryByRole('button',{name:'تأیید و ثبت دریافت'})).toBeNull();
 const review=within(pending).queryByRole('button',{name:'تأیید و ثبت دریافت'});
 if(manager){
  fireEvent.click(review!);
  expect(screen.getByRole('heading',{name:'بررسی رسید'})).toBeTruthy();
  expect(screen.getByLabelText('صندوق دریافت')).toBeTruthy();
 }else expect(review).toBeNull();
 expect(fetch).toHaveBeenCalledTimes(1);
});
