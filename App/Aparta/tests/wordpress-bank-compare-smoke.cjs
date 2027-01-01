const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs'),path=require('node:path');
const src=fs.readFileSync(process.argv[2]||path.join(__dirname,'../wordpress/ideal-core/ideal.js'),'utf8');
const root={addEventListener(){},toggleAttribute(){},querySelector(){return null}};
const context={document:{querySelector:()=>root},window:{idealConfig:{manager:false}},location:{hash:'',search:''},URLSearchParams,Intl,Date,console,Map,WeakMap,Set,WeakSet,TextEncoder,TextDecoder,crypto:globalThis.crypto};
assert.match(src,/\n *load\(\);\n *\}\)\(\);/);
vm.runInNewContext(src.replace(/\n *load\(\);\n *\}\)\(\);/,'\n globalThis.test={parseBankStatement,bankLedgerRows,compareBankRows,jalaliToIso,fundState,bankCompareForm};\n })();'),context);
const t=context.test,from=t.jalaliToIso('1405/09/01'),to=t.jalaliToIso('1405/09/30'),day=t.jalaliToIso('1405/09/20');
const bank=t.parseBankStatement('۱۴۰۵/۰۹/۲۰\t۱۰٬۰۰۰\t۰۰۱\n1405/09/20\t-2000\tP2\n1405/09/20\t3000\tDUP\n1405/09/20\t3000\tDUP\n1405/09/20\t7000\tNEW\n1405/09/20\t-1000\t',from,to,1);
const mk=(type,amount,reference,fields={})=>({type,id:reference,fund:'bank',amount,reference,on:day,...fields});
const building={events:[{type:'fund_create',id:'bank',kind:'bank',amount:100000,title:'حساب بانک'},
 {type:'fund_create',id:'other',kind:'bank',amount:0,title:'حساب دیگر'},
 mk('payment',10000,'001'),mk('expense',2000,'P2'),mk('payment',3000,'DUP'),mk('expense',4000,'BOOK'),
 mk('fund_transfer',1000,'',{from:'bank',to:'other'}),mk('financial_reverse',2000,'REV',{cash_delta:2000}),
 mk('payment',7000,'NEW',{fund:'other'}),mk('payment',100,'PAST',{on:'2025-01-01'}),
 mk('invoice',999,'INVOICE'),mk('expense',123,'BAD',{on:'invalid'})]};
const ledger=t.bankLedgerRows(building,'bank',from,to);
assert.equal(ledger.excluded,1);assert.equal(ledger.rows.length,6);
assert.equal(ledger.rows[4].amount,-1000);assert.equal(ledger.rows[5].amount,2000);
const r=t.compareBankRows(bank,ledger.rows);
const eq=(a,b)=>assert.equal(JSON.stringify(a),JSON.stringify(b));
eq(r.bank.map(x=>x.status),['matched','matched','review','review','bank_only','review']);
eq(r.books.map(x=>x.status),['matched','matched','review','ledger_only','review','ledger_only']);
assert.equal(r.matched,2);assert.equal(r.bankNet,20000);assert.equal(r.ledgerNet,8000);
assert.equal(t.parseBankStatement('1405/09/20\t10000\tX',from,to,10)[0].amount,1000);
for(const line of ['1405/09/20\t1.5\tX','1405/09/20\t1,00\tX','1405/09/20\t1e3\tX','1405/09/20\t1,000٬000\tX','1405/09/31\t100\tX','1405/08/20\t100\tX','1405/09/20\t100','1405/09/20\t0\tX']){
 assert.throws(()=>t.parseBankStatement(line,from,to,1));
}
assert.throws(()=>t.parseBankStatement('1405/09/20\t11\tX',from,to,10));
assert.throws(()=>t.parseBankStatement(Array(501).fill('1405/09/20\t100\tX').join('\n'),from,to,1));
const conflict=t.compareBankRows([{day,amount:900,ref:'001'}],ledger.rows);assert.equal(conflict.bank[0].status,'review');assert.equal(conflict.matched,0);
const duplicate=t.compareBankRows([{day,amount:10000,ref:'001'}],[ledger.rows[0],ledger.rows[0]]);assert.equal(duplicate.matched,0);
assert.match(t.bankCompareForm(building),/data-bank-compare/);assert.doesNotMatch(t.bankCompareForm({events:[]}),/data-bank-compare/);
console.log('PASS: input validation, toman/rial conversion, ledger scope, transfer and reversal directions, counts, unique matching, duplicates, unmatched and invalid rows.');
