import {describe,it,expect} from 'vitest';
import {parseUnitRows,unitHeaders} from '../src/unitExcelImport';
import {formulaCharges} from '../src/ChargeFormula';
import {tradeTotal} from '../src/TradeInvoices';
import {calculateDebtPenalty} from '../src/InvoiceAdjustmentForm';
describe('extended financial controls',()=>{
 it('parses Persian Excel unit values and rejects invalid headers',()=>{
  const units=parseUnitRows([unitHeaders,['۱۰۱','۱','A','۸۰٫۵','۲','۱','۱','خیر','۰','۱۰۰۰']]);
  expect(units[0]).toMatchObject({area:80.5,occupants:2,default_resident_charge:1000});
  expect(()=>parseUnitRows([['number'],['1']])).toThrow();
 });
 it('calculates independent charge shares from formula coefficients',()=>{
  const r=formulaCharges([{id:'a',number:'1',area:80,occupants:2,parking:1,storage:1},{id:'b',number:'2',area:100,occupants:3}],{fixed:10000,area:1000,people:5000,parking:2000,storage:1000});
  expect(r.map(x=>x.amount)).toEqual([103000,125000]);
 });
 it('validates purchase totals and discounts',()=>{
  expect(tradeTotal([{title:'item',quantity:3,unit_price:1000}],500)).toBe(2500);
  expect(()=>tradeTotal([{title:'item',quantity:3,unit_price:1000}],3000)).toThrow();
 });
 it('applies capped noncompounding late fees after the grace period',()=>{
  const invoice={principal:100000,discount:10000,paid_amount:20000,due_on:'2026-11-01'};
  expect(calculateDebtPenalty(invoice,10,5,5000,'2026-11-10')).toBe(5000);
  expect(()=>calculateDebtPenalty(invoice,10,5,5000,'2026-11-05')).toThrow();
 });
});
