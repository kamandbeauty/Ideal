import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';
const source=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const root={addEventListener(){},toggleAttribute(){},querySelector(){return null},querySelectorAll(){return []}};
const context={document:{querySelector:()=>root},window:{idealConfig:{manager:false}},location:{hash:'',search:''},URLSearchParams,TextEncoder,TextDecoder,crypto:globalThis.crypto};
runInNewContext(source.replace(/\n *load\(\);\n *\}\)\(\);/,'\n globalThis.test={make:idealXlsx,report:financeReport,sheets:financePeriodSheets,periodLabel,periodOptions,label:historicalPeriodLabel,bounds:financeJalaliBounds,setGuest:v=>guest=v};\n })();'),context);
const {make,report,sheets,periodLabel,periodOptions,label,bounds,setGuest}=context.test;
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
assert.equal(out[0].rows[1][1],'۱۴۰۵/۱۰/۱۱ تا ۱۴۰۵/۱۱/۱۱');
assert.equal(label('2024-02'),'۱۴۰۲/۱۱/۱۲ تا ۱۴۰۲/۱۲/۱۰');
assert.equal(label('2024'),'۱۴۰۲/۱۰/۱۱ تا ۱۴۰۳/۱۰/۱۱');
assert.equal(label('2026-13'),'—');
assert.deepEqual(Array.from(bounds('j-1403-12')),['2025-02-19','2025-03-20']);
assert.deepEqual(Array.from(bounds('j-1404-12')),['2026-02-20','2026-03-20']);
assert.deepEqual(Array.from(bounds('j-1404')),['2025-03-21','2026-03-20']);
const solar={name:'شمسی',events:[
 {type:'expense',amount:3,at:'2025-03-20T20:29:59Z',title:'پیش از نوروز'},
 {type:'expense',amount:8,at:'2025-03-20T20:30:00Z',title:'نوروز تهران'},
 {type:'purchase_doc',amount:11,on:'2025-04-20',at:'2025-05-01T10:00:00Z',title:'آخر فروردین'},
 {type:'payment',amount:29,on:'2025-04-21',title:'اردیبهشت'},
 {type:'budget_save',category:'other',period:'2025-04',amount:12345},
 {type:'budget_save',category:'other',period:'j-1404-01',amount:42},
 {type:'budget_save',category:'other',period:'j-1404-01',amount:20},
 {type:'budget_save',category:'other',period:'j-1404-02',amount:7},
 {type:'budget_save',category:'staff',period:'j-1404-01',amount:0},
]};
const first=sheets(solar,'j-1404-01'),whole=sheets(solar,'j-1404');
assert.equal(report(solar,'j-1404-01').expense,19);
assert.equal(report(solar,'j-1404-01').rows.at(-1).remaining,1);
assert.equal(report(solar,'j-1404-01').rows[0].budget,null);
assert.equal(report(solar,'j-1404-01').rows[3].budget,0);
assert.equal(report(solar,'j-1404').rows.at(-1).budget,27);
assert.ok(first[1].rows.some(row=>row[1]==='—'&&row[3]==='—'));
assert.equal(report(solar,'j-1404').income,29);
assert.equal(report(solar,'2025-04').rows.at(-1).budget,12345);
assert.equal(first[0].rows[1][1],'۱۴۰۴/۰۱/۰۱ تا ۱۴۰۴/۰۱/۳۱');
assert.deepEqual(Array.from(first[2].rows.slice(1),row=>[...row.slice(0,3)]),[
 ['1404/01/31','خرید','آخر فروردین'],['1404/01/01','هزینه','نوروز تهران']
]);
assert.doesNotMatch(Buffer.from(make(whole)).toString('utf8'),/12345|پیش از نوروز/);
assert.match(Buffer.from(make(whole)).toString('utf8'),/اردیبهشت/);
const notes=reportSheets=>Array.from(reportSheets[1].rows.filter(row=>row.length===1),row=>row[0]);
assert.deepEqual(notes(first),[
 'خط تیره یعنی بودجه ثبت نشده است. در گزارش سالانه فقط بودجهٔ ماه‌های ثبت‌شده جمع می‌شود.',
 'بودجه‌های میلادی به این بازهٔ شمسی منتقل نشده‌اند. برای دیدن آن‌ها بازهٔ قبلی را انتخاب کنید.',
]);
assert.deepEqual(notes(out),[]);
setGuest(true);
assert.deepEqual(notes(sheets(solar,'j-1404-01')),notes(first).slice(0,1));
assert.equal(sheets(solar,'j-1404-01')[0].rows.at(-1)[1],first[0].rows.at(-1)[1]);
console.log('Gregorian and Persian financial export, reconciliation and XLSX tests passed.');

