import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { runInNewContext } from 'node:vm';
const js=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const {tehranIsoDate,recurringCycle,recurringView}=runInNewContext(
 js.slice(js.indexOf('function tehranIsoDate'),js.indexOf('function recurringForm'))+';({tehranIsoDate,recurringCycle,recurringView})',
 {managerWriteAttributes:()=>'',esc:String,jalaliDisplay:String,historicalPeriodLabel:String,fmt:String,button:id=>id,row:(t,v)=>t+v}
);
assert.equal(tehranIsoDate(new Date('2027-01-31T21:00:00Z')),'2027-02-01');
assert.equal(recurringCycle('2026-12-31','2027-02-27').due,'2027-02-28');
assert.equal(recurringCycle('2026-12-31','2027-02-27').eligible,false);
assert.equal(recurringCycle('2026-12-31','2027-02-28').eligible,true);
assert.equal(recurringCycle('2027-03-01','2027-02-28').eligible,false);
const rule={id:'a',title:'آسانسور',type:'recurring_save',kind:'repair',on:'2026-12-31'};
assert.doesNotMatch(recurringView({events:[rule]},'2027-02-27'),/data-page="recurring_run"/);
assert.match(recurringView({events:[rule]},'2027-02-28'),/data-period="2027-02"/);
assert.doesNotMatch(recurringView({events:[rule,{type:'recurring_run',target:'a',period:'2027-02',documents:['d']}]},'2027-02-28'),/data-page="recurring_run"/);
assert.doesNotMatch(recurringView({events:[rule,{type:'recurring_stop',target:'a'}]},'2027-02-28'),/data-page="recurring_run"/);
console.log('Nine recurring schedule, timezone, state and UI assertions passed.');
