import {describe,it,expect} from 'vitest';
import {allocateCharge,meterWeight,readingThousandths} from '../src/chargeAllocation';
describe('utility bill allocation',()=>{
 it('preserves every toman and breaks ties by stable unit ID',()=>{
  expect(allocateCharge(10,[{id:'b',weight:1},{id:'a',weight:1},{id:'c',weight:1}])).toEqual([{id:'b',amount:3},{id:'a',amount:4},{id:'c',amount:3}]);
 });
 it('allocates by consumption without floating point loss',()=>{
  expect(meterWeight('۱۲٫۵','۱۳٫۷۵')).toBe(1250);
  expect(allocateCharge(100,[{id:'a',weight:1250},{id:'b',weight:3750},{id:'c',weight:0}])).toEqual([{id:'a',amount:25},{id:'b',amount:75},{id:'c',amount:0}]);
 });
 it('handles large legal amounts and weights exactly',()=>{
  const rows=allocateCharge(1e12,[{id:'a',weight:999999999999},{id:'b',weight:999999999998}]);
  expect(rows.reduce((n,r)=>n+r.amount,0)).toBe(1e12);
 });
 it('rejects invalid readings, repeated units and zero consumption',()=>{
  expect(()=>meterWeight('20','19')).toThrow();
  expect(()=>readingThousandths('1.0001')).toThrow();
  expect(()=>allocateCharge(100,[{id:'a',weight:0}])).toThrow();
  expect(()=>allocateCharge(100,[{id:'a',weight:1},{id:'a',weight:2}])).toThrow();
 });
});
