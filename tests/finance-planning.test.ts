import {describe,it,expect} from 'vitest';
import {nextPersianMonth,annualActual} from '../src/FinancePlanning';
import {fromJalali} from '../src/JalaliDateField';
describe('monthly recurrence and annual budget',()=>{
 it('advances Persian months and year boundaries',()=>{
  expect(nextPersianMonth(fromJalali('1405/12/15'))).toBe(fromJalali('1406/1/15'));
  expect(nextPersianMonth(fromJalali('1405/6/28'))).toBe(fromJalali('1405/7/28'));
 });
 it('rejects ambiguous last days and malformed dates',()=>{
  expect(()=>nextPersianMonth(fromJalali('1405/6/31'))).toThrow();
  expect(()=>nextPersianMonth('')).toThrow();
 });
 it('counts only expenses and their actual reversals in the Persian year',()=>{
  const t=(id:string,type:string,amount:number,date:string,category?:string,reverses_id?:string)=>({id,transaction_type:type,amount,occurred_at:fromJalali(date)+'T10:00:00Z',category,reverses_id});
  expect(annualActual([t('a','expense',100,'1405/1/2','water'),t('b','adjustment_in',100,'1405/2/2',undefined,'a'),t('c','expense',200,'1405/2/3','gas'),t('d','transfer_out',500,'1405/2/3'),t('e','expense',900,'1404/12/20','gas')],1405)).toEqual({water:0,gas:200});
 });
});
