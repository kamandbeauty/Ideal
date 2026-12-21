import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';
const source=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const calendar=source.slice(source.indexOf('const digits='),source.indexOf('function attachJalaliPicker'));
const finance=source.slice(source.indexOf('const financeCategories='),source.indexOf('function recurringCycle'));
const dates=source.slice(source.indexOf('const persianParts='),source.indexOf('function jalaliToIso'));
const {make,report,sheets,periodLabel,periodOptions}=runInNewContext(source.slice(source.indexOf('function idealXlsx(sheets)'),source.indexOf('\nfunction exportSheets'))+dates+finance+';({make:idealXlsx,report:financeReport,sheets:financePeriodSheets,periodLabel,periodOptions})',{TextEncoder,esc:String});
const b={name:'مجتمع',events:[
 {type:'expense',category:'maintenance',title:'ماه قبل',amount:93,at:'2026-12-31T20:29:59Z'},
 {type:'expense',category:'missing',title:'در دوره',amount:17,at:'2026-12-31T20:30:00Z'},
 {type:'financial_reverse',category:'missing',amount:2,cash_delta:2,at:'2027-01-01T08:00:00Z'},
 {type:'advance_deposit',amount:50,at:'2027-01-01T09:00:00Z'},
 {type:'financial_reverse',amount:3,cash_delta:-3,at:'2027-01-01T10:00:00Z'},
 {type:'fund_transfer',amount:500,at:'2027-01-01T11:00:00Z'},
 {type:'budget_save',category:'other',period:'2027-01',amount:60},
 {type:'budget_save',category:'other',period:'2027-01',amount:40},
]};
const period='2027-01',r=report(b,period,true),out=sheets(b,period);
assert.equal(periodLabel(period),'۱۴۰۵/۱۰/۱۱ تا ۱۴۰۵/۱۱/۱۱');
assert.equal(periodLabel('2027'),'۱۴۰۵/۱۰/۱۱ تا ۱۴۰۶/۱۰/۱۰');
assert.equal(out[0].rows[1][1],periodLabel(period));
assert.match(periodOptions(period,b.events),/<option value="2027-01" selected>۱۴۰۵\/۱۰\/۱۱ تا ۱۴۰۵\/۱۱\/۱۱<\/option>/);
assert.equal(r.expense,15);
assert.equal(r.income,47);
assert.equal(r.rows.at(-1).remaining,25);
assert.equal(r.movements.length,4);
assert.ok(out[2].rows.every(row=>!row.includes('ماه قبل')));
assert.equal(out[0].rows.at(-1)[1],32);
assert.equal(out[2].rows.slice(1).reduce((n,row)=>n+row[3],0),r.income);
assert.equal(out[2].rows.slice(1).reduce((n,row)=>n+row[4],0),r.expense);
const file=Buffer.from(make(out)).toString('utf8');
assert.match(file,/در دوره/);
assert.doesNotMatch(file,/ماه قبل/);
assert.match(file,/<v>-3<\/v>/);
console.log('15 filtered financial export, reconciliation and XLSX tests passed.');
