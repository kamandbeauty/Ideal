import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { runInNewContext } from 'node:vm';

const source = await readFile(new URL('../wordpress/ideal-core/ideal.js', import.meta.url), 'utf8');
const listeners = {};
const makeField = (value) => ({
  value, attrs: {}, focused: false,
  setAttribute(k,v) { this.attrs[k]=v; },
  getAttribute(k) { return this.attrs[k]; },
  removeAttribute(k) { delete this.attrs[k]; },
  focus() { this.focused=true; },
});
const status = { textContent: '' };
const code = makeField('');
const quote = { textContent: '' };
const root = {
  innerHTML:'',
  addEventListener(type, cb) { (listeners[type]??=[]).push(cb); },
  querySelector(sel) {
    return sel==='[name=code]' ? code : sel==='[data-ideal-quote-result]' ? quote : status;
  },
};
const makeForm = (elements) => {
  const button = {disabled:false};
  return {...makeField(''), id:'ideal-otp', elements, button,
    matches:()=>false, querySelectorAll:()=>[], querySelector:selector=>selector==='button:not([type]),button[type=submit]'?button:null};
};
const sent=[];
let finish, reloaded=0;
const config={loginLogo:'/apartano-logo.svg',requestCode:'/request',verifyCode:'/verify',manager:false};
runInNewContext(source,{
  document:{querySelector:()=>root}, window:{idealConfig:config},
  location:{hash:'',pathname:'/',search:'?ideal_app=1',reload(){reloaded++;}},
  history:{replaceState(){}}, URLSearchParams,
  FormData:class {constructor(form){return Object.entries(form.elements).map(([k,f])=>[k,f.value]);}},
  fetch(url,options){sent.push({url,body:JSON.parse(options.body)});return new Promise(resolve=>{finish=resolve;});},
});
const submit = target => listeners.submit[0]({target, preventDefault(){}});
assert.match(root.innerHTML, /ideal-login-logo.*alt="آپارتانو"/);
assert.match(root.innerHTML, /ورود مهمان/);
const phone=makeField('۱۲۳');
const form=makeForm({phone});
await submit(form);
assert.equal(sent.length,0);
assert.equal(phone.attrs['aria-invalid'],'true');
assert.ok(phone.focused);
assert.match(status.textContent,/۱۱ رقمی/);
phone.value='۰۹۱۲۰۰۰۰۰۰۰';
const first=submit(form);
assert.equal(form.button.disabled,true);
assert.equal(form.attrs['aria-busy'],'true');
await submit(form);
assert.equal(sent.length,1);
finish({ok:false,json:async()=>{throw SyntaxError();}}); await first;
assert.equal(form.button.disabled,false);
assert.equal(phone.value,'۰۹۱۲۰۰۰۰۰۰۰');
assert.match(status.textContent,/دوباره امتحان کنید/);
const retry=submit(form);
assert.equal(sent[1].body.phone,'09120000000');
finish({ok:true}); await retry;
assert.match(root.innerHTML,/name="code"/);
assert.ok(code.focused);
code.value='۱۱۲';
const verification=makeForm({code});
await submit(verification);
assert.equal(sent.length,2);
assert.equal(code.attrs['aria-invalid'],'true');
code.value='۱۲۳۴۵۶';
const verify=submit(verification);
assert.equal(sent[2].body.code,'123456');
finish({ok:true}); await verify;
assert.equal(reloaded,1);
const count={...makeField(''),id:'ideal-quote-units'};
for(const [units,expected] of [['۴',/رایگان/],['۵',/۷۵٬۰۰۰/],['۹',/۱۳۵٬۰۰۰/],['۱۰',/۱۳۰٬۰۰۰/],['۱۹',/۲۴۷٬۰۰۰/],['۲۰',/۲۰۰٬۰۰۰/],['۴۹',/۴۹۰٬۰۰۰/],['۵۰',/۴۰۰٬۰۰۰/],['٠',/بزرگ‌تر از صفر/]]){
  count.value=units;
  listeners.input[0]({target:count});
  assert.match(quote.textContent,expected);
}
config.pricing={period:'فصل',tiers:[{min:0,rate:0},{min:5,rate:null},{min:10,rate:12000},{min:30,rate:9000},{min:50,rate:7000}]};
count.value='۵';listeners.input[0]({target:count});assert.match(quote.textContent,/تعیین نشده/);assert.doesNotMatch(quote.textContent,/رایگان/);
count.value='۲۹';listeners.input[0]({target:count});assert.match(quote.textContent,/۳۴۸٬۰۰۰.*فصل/);
count.value='۳۰';listeners.input[0]({target:count});assert.match(quote.textContent,/۲۷۰٬۰۰۰.*فصل/);
assert.equal(sent.length,3,'The price estimator must not send requests.');
console.log('Login logo, local validation, duplicate blocking, retry, OTP and all pricing boundaries passed.');

const policyRoot={addEventListener(){},toggleAttribute(){},querySelector(){return null},querySelectorAll(){return []}};
const policyContext={document:{querySelector:()=>policyRoot},window:{idealConfig:{manager:false}},location:{hash:'',search:''},URLSearchParams,Intl,Date,Map,WeakMap,Set,WeakSet,TextEncoder,TextDecoder,crypto:globalThis.crypto};
runInNewContext(source.replace(/\n *load\(\);\n *\}\)\(\);/,'\n globalThis.policy={set:(b)=>{buildings=[b];index=0;guest=false;},button,managerWritePageBlocked,expiredWriteAllowed};\n })();'),policyContext);
const policy=policyContext.policy;
const manager={id:'b',canManage:true,plan:{read_only:true}};
policy.set(manager);
for(const operation of ['expense','charge_batch','budget_save','financial_reverse','receipt_approve','receipt_submit','space_approve','staff_membership','equipment_create','repair']){
 assert.equal(policy.managerWritePageBlocked(operation),true,operation);
 assert.match(policy.button(operation,'QA'),/disabled aria-describedby="ideal-membership-readonly"/);
}
for(const operation of ['reports','print','list','polls','attachment_view'])assert.equal(policy.managerWritePageBlocked(operation),false,operation);
assert.equal(policy.expiredWriteAllowed('receipt_submit'),false);
const resident={id:'b',canManage:false,plan:{read_only:true}};
policy.set(resident);
for(const operation of ['repair','space_book','space_cancel','rental_request','staff_done','guard_arrival'])assert.equal(policy.managerWritePageBlocked(operation),true,operation);
for(const operation of ['receipt_submit','reports','list','polls','attachment_view'])assert.equal(policy.managerWritePageBlocked(operation),false,operation);
for(const operation of ['receipt_submit','poll_vote','attachment_read'])assert.equal(policy.expiredWriteAllowed(operation),true,operation);
for(const operation of ['repair','expense','receipt_approve','poll_create'])assert.equal(policy.expiredWriteAllowed(operation),false,operation);
manager.plan.read_only=false;policy.set(manager);
assert.equal(policy.managerWritePageBlocked('expense'),false);
assert.doesNotMatch(policy.button('expense','QA'),/disabled/);
console.log('Expired membership blocks write routes, preserves authorized personal claims and reads, and restores write buttons on renewal.');
