const assert = require('node:assert/strict');
const fs = require('node:fs');
const {spawnSync} = require('node:child_process');
const path = require('node:path');
const { JSDOM } = require('jsdom');
const root = path.join(__dirname, 'restaurant-menu');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const php = read('includes/qr.php');
// Use the page's actual markup with fixed, synthetic replacements for PHP.
const template = php.match(/<form id="srm-qr-form"[\s\S]*?<\/main>/)?.[0];
assert.ok(template);
const url = 'https://example.test/?srm_menu=12';
const dom = new JSDOM(template.replace(/<\?php[\s\S]*?\?>/g, url), {runScripts:'outside-only'});
const doc = dom.window.document;
const get = id => doc.getElementById('srm-qr-'+id);
const canvas = get('canvas');
const raster = process.argv.includes('--raster');
let expectedUrl = url;
let draws = [], printed = 0, pngCalls = 0;
canvas.getContext = () => ({
 fillStyle: '#fff',
 fillRect(...rect) { draws.push([this.fillStyle, ...rect]); }
});
canvas.toDataURL = type => {
 assert.equal(type,'image/png');
 pngCalls++;
 if (!raster) return 'data:image/png;base64,TEST'+pngCalls;
 const side = canvas.width, pixels = Buffer.alloc(side * side);
 assert.ok(side === canvas.height && side > 0 && side <= 1024);
 for (const [color,x,y,w,h] of draws) {
  assert.ok(x >= 0 && y >= 0 && x+w <= side && y+h <= side);
  assert.ok(color === '#fff' || color === '#000');
  for(let row=y;row<y+h;row++) pixels.fill(color === '#fff' ? 255 : 0, row*side+x, row*side+x+w);
 }
 const result = spawnSync(process.env.PYTHON || 'python3', [path.join(__dirname,'check-qr-raster.py'),String(side),expectedUrl], {input:pixels});
 if(result.status !== 0) { console.error(String(result.stderr || result.error)); throw new Error('Raster QR scan failed'); }
 assert.equal(result.stdout.subarray(1,4).toString(),'PNG');
 return 'data:image/png;base64,'+result.stdout.toString('base64');
};
dom.window.print = () => printed++;
dom.window.eval(read('assets/qr-engine.js'));
dom.window.eval(read('assets/qr-page.js'));
(async()=>{
let copied=[];
Object.defineProperty(dom.window.navigator,'clipboard',{value:{writeText:async url=>{copied.push(url);}},configurable:true});
const settle=()=>new Promise(resolve=>setImmediate(resolve));
assert.equal(get('copy').disabled,false);
get('copy').click();await settle();
assert.deepEqual(copied,[url]);
assert.match(get('status').textContent,/کپی شد/);
assert.equal(get('download').hidden,false);
assert.ok(draws.length > 100);
assert.equal(canvas.width,canvas.height);
assert.equal(get('url').href,url);
assert.equal(get('print').disabled,false);
const edit = text => {
 get('table').value = text;
 get('table').dispatchEvent(new dom.window.Event('input'));
};
const submit = () => get('form').dispatchEvent(new dom.window.Event('submit',{cancelable:true}));
edit('  میز ۷  ');
assert.equal(get('download').hidden,true);
assert.equal(get('download').hasAttribute('href'),false);
assert.equal(canvas.hidden,true);
assert.equal(get('url').hidden,true);
assert.equal(get('print').disabled,true);
assert.equal(get('copy').disabled,true);get('copy').click();assert.equal(copied.length,1);
assert.match(get('status').textContent,/ساخت کد/);
get('print').click();
assert.equal(printed,0);
draws = [];
const tableUrl = new URL(url);
tableUrl.searchParams.set('srm_table','میز ۷');
expectedUrl = tableUrl.href;
submit();
assert.equal(new URL(get('url').href).searchParams.get('srm_table'),'میز ۷');
assert.equal(new URL(get('url').href).searchParams.get('srm_menu'),'12');
if(raster) assert.match(get('download').href,/^data:image\/png;base64,iVBORw0KGgo/);
else assert.equal(get('download').href,'data:image/png;base64,TEST2');
assert.equal(get('status').textContent,'');
assert.equal(get('print').disabled,false);
assert.equal(canvas.hidden,false);
assert.ok(draws.length > 100);
get('print').click();
assert.equal(printed,1);
get('copy').click();await settle();
assert.deepEqual(copied,[url,tableUrl.href]);
assert.match(get('status').textContent,/کپی شد/);
Object.defineProperty(dom.window.navigator,'clipboard',{value:undefined,configurable:true});
get('copy').click();await settle();
assert.match(get('status').textContent,/کپی خودکار ممکن نیست/);
assert.equal(dom.window.getSelection().toString(),tableUrl.href);
let finishCopy;
Object.defineProperty(dom.window.navigator,'clipboard',{value:{writeText:()=>new Promise(resolve=>finishCopy=resolve)},configurable:true});
get('copy').click();
edit('');finishCopy();await settle();
assert.match(get('status').textContent,/ساخت کد/);
assert.equal(get('copy').disabled,true);
canvas.toDataURL = () => 'data:,';
submit();
assert.equal(get('download').hidden,true);
assert.equal(get('print').disabled,true);
assert.match(get('error').textContent,/ساخت QR انجام نشد/);
dom.window.close();
console.log('Real QR matrix, Persian table URL, stale card, and export failure checks passed.');
if(raster) console.log('ZBar decoded both generated PNGs at full size and after downscaling/rotation.');

})().catch(err=>{dom.window.close();console.error(err);process.exitCode=1;});
