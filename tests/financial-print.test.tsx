// @vitest-environment jsdom
import {afterEach,describe,it,expect,vi} from 'vitest';
import {cleanup,fireEvent,render,screen,waitFor} from '@testing-library/react';
import FinancialPrint from '../src/FinancialPrint';
const mocks=vi.hoisted(()=>({print:vi.fn(async()=>{})}));
vi.mock('../src/printDocument',()=>({printDocument:mocks.print}));
vi.mock('@capacitor/core',()=>({Capacitor:{isNativePlatform:()=>false}}));
afterEach(()=>{cleanup();mocks.print.mockClear()});
describe('isolated financial document printing',()=>{
 it('mounts the selected document outside application layout and removes it after printing',async()=>{
  const {container}=render(<div><span>Private application navigation</span><FinancialPrint title="فاکتور خرید" buildingName="آفتاب" number="A-1"><p>مبلغ ۱۰۰۰ تومان</p></FinancialPrint></div>);
  fireEvent.click(screen.getByRole('button',{name:'چاپ / ذخیره PDF'}));
  const root=document.body.querySelector('.print-document-root');
  expect(root?.parentElement).toBe(document.body);
  expect(container.querySelector('.invoice-print-sheet')).toBeNull();
  expect(root?.textContent).toContain('A-1');
  expect(root?.textContent).not.toContain('Private application navigation');
  await waitFor(()=>expect(mocks.print).toHaveBeenCalledWith('فاکتور خرید'));
  fireEvent(window,new Event('afterprint'));
  await waitFor(()=>expect(document.body.querySelector('.print-document-root')).toBeNull());
  expect(document.body.classList.contains('printing-document')).toBe(false);
 });
});
