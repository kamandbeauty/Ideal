import {describe,it,expect} from 'vitest';
import {generateUnitSetup,validateUnitSetup} from '../src/bulkUnits';
describe('building setup',()=>{
 it('generates numbered units on every floor including ground floor',()=>{
  const rows=generateUnitSetup(3,2,0,1,'floor','A',80);
  expect(rows.map(r=>r.number)).toEqual(['1','2','101','102','201','202']);
  expect(rows.map(r=>r.floor)).toEqual(['0','0','1','1','2','2']);
 });
 it('supports sequential numbering and shared defaults',()=>{
  const rows=generateUnitSetup(2,2,1,7,'sequential','B',95);
  expect(rows.map(r=>r.number)).toEqual(['7','8','9','10']);
  expect(rows.every(r=>r.block==='B'&&r.area===95)).toBe(true);
 });
 it('rejects repeated normalized numbers and existing units',()=>{
  const rows=generateUnitSetup(1,2,1,1,'sequential','',80);
  expect(()=>validateUnitSetup(rows,['۱'],'b')).toThrow();
  rows[1].number='١';
  expect(()=>validateUnitSetup(rows,[],'b')).toThrow();
 });
 it('keeps vacant occupancy zero and scopes writes to the selected building',()=>{
  const rows=generateUnitSetup(1,1,1,1,'floor','',80);
  rows[0].is_vacant=true;rows[0].occupants=3;
  expect(validateUnitSetup(rows,[],'b')[0]).toMatchObject({building_id:'b',occupants:0,number:'101'});
 });
 it('rejects oversized batches',()=>expect(()=>generateUnitSetup(21,10,1,1,'floor','',80)).toThrow());
});
