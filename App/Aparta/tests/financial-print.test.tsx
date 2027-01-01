// @vitest-environment jsdom
import {afterEach,describe,it,expect,vi} from 'vitest';
import {cleanup,fireEvent,render,screen,waitFor} from '@testing-library/react';
import FinancialPrint from '../src/FinancialPrint';
const mocks=vi.hoisted(()=>({print:vi.fn(async()=>{})}));
vi.mock('../src/printDocument',()=>({printDocument:mocks.print}));
vi.mock('@capacitor/core',()=>({Capacitor:{isNativePlatform:()=>false}}));
afterEach(()=>{cleanup();mocks.print.mockClear()});
describe('isolated financial document printing',()=>{
 it('selects a thermal paper width and preserves the document until afterprint',async()=>{
  render(<FinancialPrint title="رسید پرداخت" buildingName="آفتاب"><p>۱۰۰۰ تومان</p></FinancialPrint>);
  fireEvent.change(screen.getByRole('combobox'),{target:{value:'thermal58'}});
  fireEvent.click(screen.getByRole('button',{name:'چاپ و PDF'}));
  await waitFor(()=>expect(document.body.querySelector('.print-thermal58')).not.toBeNull());
  const print=await screen.findByRole('button',{name:'چاپ همین سند'});
  await waitFor(()=>expect((print as HTMLButtonElement).disabled).toBe(false));
  expect(mocks.print).not.toHaveBeenCalled();
  fireEvent.click(print);
  await waitFor(()=>expect(mocks.print).toHaveBeenCalledWith('رسید پرداخت','thermal58'));
  fireEvent(window,new Event('afterprint'));
  expect(document.body.querySelector('.print-document-active')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'بستن پیش‌نمایش'}));
  expect(document.body.querySelector('.print-document-root')).toBeNull();
 });
 it('mounts the selected document outside application layout and removes it after printing',async()=>{
  const {container}=render(<div><span>Private application navigation</span><FinancialPrint title="فاکتور خرید" buildingName="آفتاب" number="A-1"><p>مبلغ ۱۰۰۰ تومان</p></FinancialPrint></div>);
  fireEvent.click(screen.getByRole('button',{name:'چاپ و PDF'}));
  await waitFor(()=>expect(document.body.querySelector('.print-document-root')).not.toBeNull());
  const root=document.body.querySelector('.print-document-root');
  expect(root?.parentElement).toBe(document.body);
  expect(container.querySelector('.invoice-print-sheet')).not.toBeNull();
  expect(root?.textContent).toContain('A-1');
  expect(root?.textContent).not.toContain('Private application navigation');
  const print=await screen.findByRole('button',{name:'چاپ همین سند'});
  await waitFor(()=>expect((print as HTMLButtonElement).disabled).toBe(false));
  expect(mocks.print).not.toHaveBeenCalled();
  fireEvent.click(print);
  await waitFor(()=>expect(mocks.print).toHaveBeenCalledWith('فاکتور خرید','a4'));
  fireEvent(window,new Event('afterprint'));
  expect(document.body.querySelector('.print-document-active')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'بستن پیش‌نمایش'}));
  expect(document.body.querySelector('.print-document-root')).toBeNull();
  expect(document.body.classList.contains('printing-document')).toBe(false);
 });
});
