import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';

const source=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const root={addEventListener(){},toggleAttribute(){},querySelector(){return null},querySelectorAll(){return []}};
const context={document:{querySelector:()=>root},window:{idealConfig:{manager:false}},location:{hash:'',search:''},URLSearchParams,TextEncoder,TextDecoder,crypto:globalThis.crypto};
runInNewContext(source.replace(/\n *load\(\);\n *\}\)\(\);/,'\n globalThis.test={activityTime,reportFileDate};\n })();'),context);
const {activityTime,reportFileDate}=context.test;
assert.equal(reportFileDate('2027-01'),'۱۴۰۵-۱۰-۱۱_تا_۱۴۰۵-۱۱-۱۱');
assert.equal(reportFileDate('j-1403-12'),'۱۴۰۳-۱۲-۰۱_تا_۱۴۰۳-۱۲-۳۰');
assert.match(reportFileDate(),/^[۰-۹]{4}-[۰-۹]{2}-[۰-۹]{2}$/);
const visible=at=>activityTime(at,'2026-03-21').replace(/<[^>]+>/g,'');
assert.equal(visible('2026-03-20T20:30:00Z'),'امروز ۰۰:۰۰');
assert.equal(visible('2026-03-20T20:29:00Z'),'دیروز ۲۳:۵۹');
assert.equal(visible('2026-03-19T10:00:00Z'),'۱۴۰۴/۱۲/۲۸ ۱۳:۳۰');
console.log('Jalali report filenames and Tehran activity times passed.');
