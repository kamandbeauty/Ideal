import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';
const source=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const start=source.indexOf('function dashboardMetrics('),end=source.indexOf('\nfunction dashTile',start);
assert.ok(start>=0&&end>start,'dashboard calculation present');
const dates=source.slice(source.indexOf('const financeCategories'),source.indexOf('function recurringCycle'));
const calendar=source.slice(source.indexOf('const digits='),source.indexOf('function attachJalaliPicker'));
const {calculate,financeReport,financeEventDay}=runInNewContext(calendar+dates+source.slice(start,end)+';({calculate:dashboardMetrics,financeReport,financeEventDay})');
const events=[
 {id:'i1',type:'invoice',unit:'a',role:'resident',tenancy:'old',amount:1000},
 {id:'i2',type:'invoice',unit:'a',role:'resident',tenancy:'new',amount:500},
 {id:'i3',type:'invoice',unit:'a',role:'owner',amount:100},
 {id:'discount',type:'invoice_adjust',target:'i1',kind:'discount',amount:100},
 {id:'p1',type:'payment',target:'i1',amount:400,at:'2026-12-01T10:00:00Z'},
 {id:'p2',type:'payment',target:'i2',amount:200,at:'2026-12-02T10:00:00Z'},
 {id:'reversal',type:'financial_reverse',source_type:'payment',reverses:'p2',target:'i2',cash_delta:-200,at:'2026-12-03T10:00:00Z'},
 {id:'a',type:'advance_apply',target:'i1',amount:100},
 {id:'deposit',type:'advance_deposit',amount:100,at:'2026-11-02T10:00:00Z'},
 {id:'p3',type:'payment',target:'i3',amount:100,at:'2026-12-04T10:00:00Z'},
 {id:'e',type:'expense',amount:80,at:'2026-12-04T10:00:00Z'},
 {id:'refund',type:'financial_reverse',source_type:'expense',reverses:'e',cash_delta:80,at:'2026-12-05T10:00:00Z'}
];
const r=calculate(events,new Date('2026-12-14T12:00:00Z'));
assert.equal(r.due,900);
assert.equal(r.gross,1500);
assert.equal(r.paid,500);
assert.equal(r.credit,100);
assert.equal(r.count,3);
assert.equal(r.settled,1);
assert.equal(r.groups.length,2);
assert.equal(r.groups[0].tenancy,'new');
assert.equal(r.groups[0].amount,500);
assert.equal(r.groups[1].amount,400);
assert.equal(r.months.length,6);
assert.equal(r.months[0].month,'1405/04');
assert.equal(r.months[4].income,100);
assert.equal(r.months[5].income,500);
assert.equal(r.months[5].expense,0);
const empty=calculate([],new Date('2026-01-01T12:00:00Z'));
assert.equal(empty.due,0);
assert.equal(empty.count,0);
assert.equal(empty.months[0].month,'1404/05');
const cutoff=[
 {type:'payment',amount:120,at:'2026-12-31T20:29:59Z'},
 {type:'payment',amount:200,at:'2026-12-31T20:30:00Z'},
 {type:'payment',amount:50,at:'2027-01-01T00:00:00+03:30'},
 {type:'expense',category:'utilities',amount:30,on:'2026-12-31',at:'2027-01-01T12:00:00Z'},
 {type:'expense',category:'maintenance',amount:40,at:'2026-12-31T21:00:00Z'},
 {type:'expense',category:'maintenance',amount:300,at:'invalidZ'},
 {type:'expense',category:'maintenance',amount:500,at:'2027-01-01T12:00:00'},
];
const local=calculate(cutoff,new Date('2026-12-31T21:00:00Z'));
assert.equal(local.months[5].month,'1405/10');
assert.equal(local.months[5].income,370);
assert.equal(local.months[5].expense,70);
const newYear=[
 {type:'expense',amount:6,at:'2025-03-20T20:29:59Z'},
 {type:'payment',amount:12,at:'2025-03-20T20:30:00Z'},
 {type:'financial_reverse',cash_delta:-2,at:'2025-03-21T07:00:00Z'},
 {type:'expense',amount:100,on:'2025-04-21'},
];
const solar=calculate(newYear,new Date('2025-03-20T20:30:00Z'));
assert.equal(solar.months[4].month,'1403/12');
assert.equal(solar.months[4].expense,6);
assert.equal(solar.months[5].month,'1404/01');
assert.equal(solar.months[5].expense,0);
assert.equal(solar.months[5].income,10);
for(const m of solar.months){
 const report=financeReport({events:newYear},'j-'+m.month.replace('/','-'));
 assert.equal(m.income,report.income);
 assert.equal(m.expense,report.expense);
}
assert.equal(financeReport({events:cutoff},'2027-01').income,250);
assert.equal(financeReport({events:cutoff},'2027-01').expense,40);
assert.equal(financeReport({events:cutoff},'2026').income,120);
assert.equal(financeReport({events:cutoff},'2026').expense,30);
assert.equal(financeEventDay({on:'2026-12-31',at:'2027-01-01T12:00:00Z'}),'2026-12-31');
console.log('Dashboard and financial report reconcile across Persian month and Tehran midnight boundaries.');
