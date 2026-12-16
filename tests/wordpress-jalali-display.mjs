import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';

const source=await readFile(new URL('../wordpress/ideal-core/ideal.js',import.meta.url),'utf8');
const section=(start,end)=>source.slice(source.indexOf(start),source.indexOf(end,source.indexOf(start)));
const code=[
 section('const digits=', 'function attachJalaliPicker'),
 section('function financeJalaliBounds(', 'function financeEventDay('),
 section('function tehranIsoDate(', 'function recurringCycle('),
 section('function reportFileDate(', 'function downloadWorkbook('),
 section('const activityClock=', 'function dashActivities(')
].join('\n');
const {activityTime,reportFileDate}=runInNewContext(code+';({activityTime,reportFileDate})');
assert.equal(reportFileDate('2027-01'),'۱۴۰۵-۱۰-۱۱_تا_۱۴۰۵-۱۱-۱۱');
assert.equal(reportFileDate('j-1403-12'),'۱۴۰۳-۱۲-۰۱_تا_۱۴۰۳-۱۲-۳۰');
assert.match(reportFileDate(),/^[۰-۹]{4}-[۰-۹]{2}-[۰-۹]{2}$/);
const visible=at=>activityTime(at,'2026-03-21').replace(/<[^>]+>/g,'');
assert.equal(visible('2026-03-20T20:30:00Z'),'امروز ۰۰:۰۰');
assert.equal(visible('2026-03-20T20:29:00Z'),'دیروز ۲۳:۵۹');
assert.equal(visible('2026-03-19T10:00:00Z'),'۱۴۰۴/۱۲/۲۸ ۱۳:۳۰');
console.log('Jalali report filenames and Tehran activity times passed.');
