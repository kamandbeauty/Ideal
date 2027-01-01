import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const path = fileURLToPath(new URL('./wordpress-persian-calendar.php', import.meta.url));
const months = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [path, '--json'], { encoding: 'utf8' }));
const calendar = new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn', {
  timeZone: 'UTC', year: 'numeric', month: 'numeric', day: 'numeric',
});
const parts = iso => {
  const values = Object.fromEntries(calendar.formatToParts(new Date(iso + 'T12:00:00Z')).map(({type,value}) => [type,Number(value)]));
  return [values.year, values.month, values.day];
};
assert.equal(months.length, 279 * 12);
for (const [i, [year, month, first, last, days]] of months.entries()) {
  assert.deepEqual(parts(first), [year, month, 1], first);
  assert.deepEqual(parts(last), [year, month, days], last);
  if (i > 0) assert.equal(Date.parse(first) - Date.parse(months[i-1][3]), 86400000);
}
console.log('3,348 Persian periods agree between PHP and the browser Intl calendar.');
