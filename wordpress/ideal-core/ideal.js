(()=>{
'use strict';
const root=document.querySelector('#ideal-app');
if(!root)return;
const config=window.idealConfig||{};
const inviteToken=location.hash.startsWith('#invite=')?location.hash.slice(8):'';
let otpDetails=null;
let signup=false;
let leftGuest=false;
let ledgerStatementReturn=null;
function publicNavigation(showAccount){
 if(!config.siteHome||!config.accountEntry)return '';
 const home='<a class="ideal-public-home" href="'+esc(config.siteHome)+'">صفحهٔ اصلی آپارتانو</a>';
 const account=showAccount?'<a class="ideal-public-account" href="'+esc(config.accountEntry)+'">ورود یا ثبت‌نام</a>':'';
 return '<nav class="ideal-public-navigation" aria-label="مسیرهای آپارتانو">'+account+home+'</nav>';
}
function landing(){
 const fields=otpDetails
  ? '<label>کد ۶ رقمی بله<input name="code" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" required></label><button class="ideal-login-primary">تأیید و ورود</button>'+button('otp-reset','تغییر شماره یا دریافت دوباره کد')
  : '<label>شماره موبایل<input name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" placeholder="۰۹xxxxxxxxx" required></label>'+(inviteToken||signup?'<label>نام و نام خانوادگی<input name="name" autocomplete="name" required></label>':'')+'<button class="ideal-login-primary">دریافت کد در بله</button>';
 const login=config.requestCode?'<form id="ideal-otp" novalidate>'+fields+'</form>':'<a href="https://javiiid.ir/?ideal_app=1">ورود به آپارتانو</a>';
 const logo=config.loginLogo?'<img class="ideal-login-logo" src="'+esc(config.loginLogo)+'" width="360" height="120" alt="آپارتانو" fetchpriority="high">':'';
 const title=inviteToken?'پذیرش دعوت ساختمان':signup?'ثبت‌نام مدیر ساختمان':'ورود به آپارتانو';
 const guidance=otpDetails?'کدی که در بله دریافت کردی اینجا وارد کن.':signup?'با نام و شمارهٔ موبایل، حساب مدیریت ساختمان بساز.':'حساب ساختمان، از شارژ واحدها تا گزارش صندوق.';
 root.innerHTML='<section class="ideal-login" aria-labelledby="ideal-login-title"><div class="ideal-login-brand">'+logo+'<h1 id="ideal-login-title">'+title+'</h1><p>'+guidance+'</p></div>'+
 login+'<p id="ideal-otp-status" role="alert"></p><div class="ideal-login-actions">'+(config.requestCode&&!otpDetails&&!inviteToken?button('signup',signup?'بازگشت به ورود':'ثبت‌نام مدیر ساختمان'):'')+button('switch','ورود مهمان')+'</div>'+
 (!inviteToken?publicNavigation(leftGuest):'')+privacyPolicyLink()+'</section>';
}
const fmt=n=>n.toLocaleString('fa-IR');
const money=n=>fmt(n)+' تومان';
const dateFormatter=new Intl.DateTimeFormat('fa-IR-u-ca-persian',{dateStyle:'full',timeStyle:'short',timeZone:'Asia/Tehran'});
const date=t=>dateFormatter.format(new Date(t));
const esc=x=>String(x??'').replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
function privacyPolicyLink(){
 return config.privacyPolicy?'<p><a href="'+esc(config.privacyPolicy)+'">سیاست حریم خصوصی</a></p>':'';
}
const digits=s=>String(s??'').replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16)).replace(/[,٬]/g,'');
const persianParts=new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn',{timeZone:'UTC',year:'numeric',month:'2-digit',day:'2-digit'});
function isoToJalali(iso){
 if(!/^\d{4}-\d{2}-\d{2}$/.test(iso))return '';
 const day=new Date(iso+'T12:00:00Z');
 if(!Number.isFinite(day.getTime())||day.toISOString().slice(0,10)!==iso)return '';
 const parts=Object.fromEntries(persianParts.formatToParts(day).filter(p=>['year','month','day'].includes(p.type)).map(p=>[p.type,p.value]));
 return parts.year.padStart(4,'0')+'/'+parts.month.padStart(2,'0')+'/'+parts.day.padStart(2,'0');
}
// Keep ISO dates for storage and comparisons; display calendar dates in Persian.
const jalaliDisplay=iso=>isoToJalali(iso).replace(/[0-9]/g,d=>'۰۱۲۳۴۵۶۷۸۹'[Number(d)])||'—';
function historicalPeriodBounds(period){
 const match=/^([1-9]\d{3})(?:-(0[1-9]|1[0-2]))?$/.exec(period);
 if(!match)return null;
 const year=Number(match[1]),month=Number(match[2]||1);
 const first=new Date(Date.UTC(year,month-1,1)).toISOString().slice(0,10);
 const last=new Date(Date.UTC(year,match[2]?month:12,0)).toISOString().slice(0,10);
 return [first,last];
}
function historicalPeriodLabel(period){
 const bounds=historicalPeriodBounds(period);
 return bounds?bounds.map(jalaliDisplay).join(' تا '):'—';
}
function jalaliToIso(value){
 const normalized=digits(String(value).trim()).replace(/-/g,'/');
 const match=/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/.exec(normalized);
 if(!match)throw Error('تاریخ شمسی را به صورت ۱۴۰۵/۰۹/۲۳ وارد کنید.');
 const [,y,m,d]=match.map(Number);
 if(y<1300||y>1578||m<1||m>12||d<1||d>31)throw Error('تاریخ شمسی نامعتبر است.');
 const target=y*10000+m*100+d;
 let lo=Math.floor(Date.UTC(y+621,2,18)/86400000),hi=lo+370;
 while(lo<=hi){
  const mid=Math.floor((lo+hi)/2),iso=new Date(mid*86400000).toISOString().slice(0,10);
  const converted=Number(isoToJalali(iso).replace(/\//g,''));
  if(converted===target)return iso;
  if(converted<target)lo=mid+1;else hi=mid-1;
 }
 throw Error('روز انتخاب‌شده در تقویم شمسی وجود ندارد.');
}
const jalaliYearLabel=new Intl.NumberFormat('fa-IR',{useGrouping:false});
const jalaliMonths=['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
function jalaliMonthGrid(year,month){
 const iso=jalaliToIso(year+'/'+month+'/1');
 const weekday=(new Date(iso+'T12:00:00Z').getUTCDay()+1)%7;
 let length=month<=6?31:30;
 if(month===12){try{jalaliToIso(year+'/12/30');}catch{length=29;}}
 return {weekday,length};
}
function tehranJalaliToday(){
 const parts=new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date());
 const value=Object.fromEntries(parts.map(p=>[p.type,p.value]));
 return value.year+'/'+value.month+'/'+value.day;
}
function attachJalaliPicker(field,label,index){
 const wrapper=document.createElement('div'),toggle=document.createElement('button'),panel=document.createElement('section');
 wrapper.className='ideal-jalali-picker';toggle.type='button';toggle.textContent='انتخاب تاریخ شمسی';toggle.setAttribute('aria-expanded','false');
 panel.id='ideal-jalali-calendar-'+index;toggle.setAttribute('aria-controls',panel.id);field.setAttribute('aria-controls',panel.id);
 panel.hidden=true;panel.className='ideal-jalali-panel';panel.setAttribute('aria-label','تقویم شمسی');
 wrapper.append(toggle,panel);(label||field).insertAdjacentElement('afterend',wrapper);
 let year,month;
 const today=tehranJalaliToday();
 const current=()=>{try{return isoToJalali(jalaliToIso(field.value));}catch{return today;}};
 const close=(returnFocus=false)=>{panel.hidden=true;toggle.setAttribute('aria-expanded','false');if(returnFocus)toggle.focus();};
 const choose=value=>{field.value=jalaliDisplay(jalaliToIso(value));field.removeAttribute('aria-invalid');close(true);field.dispatchEvent(new Event('input',{bubbles:true}));};
 const open=()=>{if(!panel.hidden)return;[year,month]=current().split('/').map(Number);panel.hidden=false;toggle.setAttribute('aria-expanded','true');draw();};
 function draw(){
  const {weekday,length}=jalaliMonthGrid(year,month),selected=current();
  panel.innerHTML='<div class="ideal-jalali-controls"><button type="button" data-cal="prev" aria-label="ماه قبل">‹</button><div class="ideal-jalali-month-year"><select aria-label="ماه شمسی" data-cal-month>'+jalaliMonths.map((name,i)=>'<option value="'+(i+1)+'" '+(i+1===month?'selected':'')+'>'+name+'</option>').join('')+'</select><select aria-label="سال شمسی" data-cal-year>'+Array.from({length:279},(_,i)=>'<option value="'+(1578-i)+'" '+(1578-i===year?'selected':'')+'>'+jalaliYearLabel.format(1578-i)+'</option>').join('')+'</select></div><button type="button" data-cal="next" aria-label="ماه بعد">›</button></div><div class="ideal-jalali-grid">'+['ش','ی','د','س','چ','پ','ج'].map(d=>'<span>'+d+'</span>').join('')+'<span></span>'.repeat(weekday)+Array.from({length},(_,i)=>{const d=i+1,v=year+'/'+String(month).padStart(2,'0')+'/'+String(d).padStart(2,'0');return '<button type="button" data-cal-day="'+v+'" aria-label="'+fmt(d)+' '+jalaliMonths[month-1]+' '+jalaliYearLabel.format(year)+'" aria-pressed="'+(v===selected)+'" '+(v===today?'aria-current="date"':'')+'>'+fmt(d)+'</button>';}).join('')+'</div><div class="ideal-jalali-controls"><button type="button" data-cal="today">امروز</button><button type="button" data-cal="close">بستن</button></div>';
  panel.querySelector('[data-cal=prev]').disabled=year===1300&&month===1;
  panel.querySelector('[data-cal=next]').disabled=year===1578&&month===12;
 }
 // Focusing the input works with touch and keyboard without disabling manual entry.
 field.addEventListener('focus',open);
 field.addEventListener('click',open);
 toggle.addEventListener('click',()=>{if(panel.hidden)open();else close();});
 const escape=ev=>{if(ev.key==='Escape'&&!panel.hidden){ev.preventDefault();close(true);}};
 field.addEventListener('keydown',escape);wrapper.addEventListener('keydown',escape);
 const onLeave=ev=>{
  const next=ev.relatedTarget;
  if(next&&next!==field&&!wrapper.contains(next))close();
 };
 field.addEventListener('focusout',onLeave);wrapper.addEventListener('focusout',onLeave);
 panel.addEventListener('change',ev=>{
  const select=ev.target.closest('select[data-cal-month],select[data-cal-year]');
  if(!select)return;
  const isYear=select.hasAttribute('data-cal-year');
  if(isYear)year=Number(select.value);else month=Number(select.value);
  draw();panel.querySelector(isYear?'[data-cal-year]':'[data-cal-month]')?.focus();
 });
 panel.addEventListener('click',ev=>{
  const btn=ev.target.closest('button');if(!btn)return;
  if(btn.dataset.calDay){choose(btn.dataset.calDay);return;}
  if(btn.dataset.cal==='today'){choose(today);return;}
  if(btn.dataset.cal==='close'){close(true);return;}
  const action=btn.dataset.cal;
  if(action==='prev'){if(month===1){year--;month=12;}else month--;}
  if(action==='next'){if(month===12){year++;month=1;}else month++;}
  draw();
  const navigation=panel.querySelector('[data-cal='+action+']');
  (navigation?.disabled?panel.querySelector('[data-cal-month]'):navigation)?.focus();
 });
}
function enhanceDateFields(){
 let index=0;
 for(const field of root.querySelectorAll('input[type=date]')){
  const old=field.value;
  field.type='text';field.inputMode='numeric';field.placeholder='۱۴۰۵/۰۹/۲۳';field.dir='ltr';field.dataset.jalali='1';
  if(old&&isoToJalali(old))field.value=jalaliDisplay(old);
  const label=field.closest('label');
  if(label)for(const child of label.childNodes)if(child.nodeType===3)child.textContent=child.textContent.replace('میلادی','شمسی');
  attachJalaliPicker(field,label,++index);
 }
}
function normalizeDateFields(form,data,ignored=null){
 for(const field of form.querySelectorAll('[data-jalali]')){
  if(field.name===ignored){delete data[field.name];continue;}
  if(!field.value&&!field.required)continue;
  try{data[field.name]=jalaliToIso(field.value);field.removeAttribute('aria-invalid');}
  catch(err){field.setAttribute('aria-invalid','true');field.focus();throw err;}
 }
 return data;
}
const names={invoice_payment:'ثبت دریافت برای این صورتحساب',charge_settings:'تنظیمات شارژ',receipts:'پرداخت‌های آنلاین',payment_receipts:'رسیدهای واریز',polls:'نظرخواهی',community:'تابلو اعلانات و قوانین',building_create:'ساختمان جدید',floor_save:'طبقه',unit_save:'واحد',settlements:'تسویه ساختمان‌ها',settlement_account:'شبای مقصد',settlement:'ثبت واریز',collected_payment:'ثبت وصول به حساب اپ',home:'خانه',invoice:'صدور شارژ',charge_batch:'صدور گروهی شارژ',payment:'ثبت دریافت',expense:'ثبت هزینه',repair:'درخواست تعمیر',list:'صورتحساب‌ها',ledger:'گردش صندوق',funds:'صندوق‌ها',checks:'مدیریت چک‌ها',rentals:'اجاره پارکینگ و انباری',meters:'کنتورها و قبوض',finance:'بودجه و اسناد مالی',recurring:'برنامه‌های ماهانه',recurring_save:'برنامه جدید',spaces:'رزرو مشاعات',messages:'پیام‌های خصوصی',notifications:'اعلان‌ها',reports:'گزارش و خروجی',staff:'پنل کارکنان',advances:'پیش‌پرداخت واحدها',reversals:'برگشت اسناد',tenancies:'دوره‌های مالکیت و سکونت',debtors:'گزارش بدهکاران',units:'واحدها',unit_statement:'کارت حساب واحد',repairs:'تعمیرات'};
const publicGuestRequested=Boolean(config.siteHome)&&!inviteToken&&new URLSearchParams(location.search).get('mode')==='guest';
let buildings=[],guest=publicGuestRequested,index=0,page='home',busy=false,requestId;
function sample(){
 const now=new Date(),atNow=now.toISOString(),today=tehranIsoDate(now);
 const [year,number]=isoToJalali(today).split('/').map(Number);
 const period=offset=>{
  const ordinal=year*12+number-1+offset;
  return 'j-'+Math.floor(ordinal/12)+'-'+String(ordinal%12+1).padStart(2,'0');
 };
 const month=period(0);
 const monthStart=new Map();
 const stamp=(p,day)=>{
  if(!monthStart.has(p))monthStart.set(p,Date.parse(jalaliToIso(p.slice(2)+'/1')+'T08:30:00Z'));
  return new Date(monthStart.get(p)+(day-1)*86400000).toISOString();
 };
 return ['آفتاب','بهار'].map((name,k)=>{
  const tower=k===0,bank='bank'+k;
  const floors=tower?[{id:'f0-lobby',name:'همکف · فقط لابی و نگهبانی'},...Array.from({length:12},(_,i)=>({id:'f0-'+(i+1),name:'طبقه '+fmt(i+1)}))]:Array.from({length:5},(_,i)=>({id:'f1-'+(i+1),name:'طبقه '+fmt(i+1)}));
  const units=Array.from({length:tower?24:5},(_,i)=>{
   const level=tower?Math.floor(i/2)+1:i+1;
   return {id:k+'-'+i,floor:'f'+k+'-'+level,number:String(tower?level*100+i%2+1:i+1),area:tower?85+i%2*20:70+i*12,occupants:i%5===4?0:i%4+1,people:[{kind:'owner',name:'مالک '+fmt(i+1)},{kind:'tenant',name:'ساکن '+fmt(i+1)}]};
  });
  const events=[{id:bank,type:'fund_create',title:'حساب بانکی',kind:'bank',amount:0,at:stamp(period(-5),1)}];
  let serial=0;
  const owner=i=>units[i].occupants===0?'owner':'resident';
  const upkeep=(p,stampFor,variation)=>{
   events.push(
    {id:'service-'+k+'-'+p,type:'expense',title:'سرویس و نگهداری آسانسور',category:'maintenance',fund:bank,amount:(tower?2400000:720000)+variation*40000,at:stampFor(15)},
    {id:'guard-'+k+'-'+p,type:'expense',title:'حقوق نگهبان',category:'staff',fund:bank,amount:tower?15500000:4250000,at:stampFor(20)},
    {id:'repair-expense-'+k+'-'+p,type:'expense',title:'تعمیر آسانسور',category:'maintenance',fund:bank,amount:tower?2750000:550000,at:stampFor(24)}
   );
  };
  for(let offset=-5;offset<0;offset++){
   const p=period(offset);
   units.forEach((u,i)=>events.push({id:'historical-'+p+'-'+i,type:'invoice',unit:u.id,number:++serial,role:owner(i),amount:(tower?1150000:1500000)+10000*i,title:'شارژ دوره '+jalaliDisplay(stamp(p,1).slice(0,10)),at:stamp(p,2)}));
   units.forEach((u,i)=>{
    const amount=(tower?1150000:1500000)+10000*i;
    events.push({id:'received-'+p+'-'+i,type:'payment',target:'historical-'+p+'-'+i,number:++serial,amount:i===units.length-1?amount-100000:amount,reference:'DEMO-'+k+'-'+(offset+6)+'-'+i,method:'bank',fund:bank,at:stamp(p,8+i%6)});
   });
   upkeep(p,day=>stamp(p,day),offset+5);
   events.push({id:'budget-service-'+k+'-'+p,type:'budget_save',period:p,category:'maintenance',amount:tower?5800000:1400000,at:stamp(p,1)});
  }
  units.forEach((u,i)=>events.push({id:'i'+i,type:'invoice',unit:u.id,number:++serial,role:owner(i),amount:(tower?1150000:1500000)+10000*i,title:'شارژ ماه جاری',at:atNow}));
  units.forEach((u,i)=>{
   if(i%3===1)return;
   const amount=(tower?1150000:1500000)+10000*i;
   events.push({id:'current-payment-'+i,type:'payment',target:'i'+i,number:++serial,amount,reference:'TEST-'+k+'-'+i,method:'bank',fund:bank,at:atNow});
  });
  upkeep(month,()=>atNow,5);
  events.push({id:'parking'+k,type:'rental_asset',kind:'parking',title:'پارکینگ ۱',unit:units[0].id,at:atNow});
  const [rentalStart,rentalEnd]=financeJalaliBounds(month);
  events.push({id:'rent'+k,type:'rental_request',asset:'parking'+k,unit:units[1].id,owner_unit:units[0].id,role:'resident',start:rentalStart,end:rentalEnd,amount:200000,at:atNow});
  events.push({id:'approved'+k,type:'rental_approve',target:'rent'+k,at:atNow});
  events.push({id:'meter'+k,type:'meter_create',title:'آب مشترک',kind:'water',scope:'shared',reading:100,on:'2026-11-01'});
  events.push({id:'read'+k,type:'meter_read',target:'meter'+k,previous:100,reading:125,consumption:25,previous_on:'2026-11-01',on:'2026-12-01'});
  events.push({id:'space'+k,type:'space_save',space_id:'space'+k,title:'سالن اجتماعات',opens:'08:00',closes:'22:00',days:[0,1,2,3,4,5,6],fee:150000,capacity:20,limit:2,active:true});
  events.push({id:'expense'+k,type:'expense',title:'نظافت مشاعات',category:'cleaning',fund:bank,amount:120000,at:atNow});
  events.push({id:'budget'+k,type:'budget_save',period:month,category:'cleaning',amount:500000,at:atNow});
  events.push({id:'check'+k,type:'check_create',direction:'issued',reference:'SAMPLE-101',bank:'بانک نمونه',party:'تأمین‌کننده خدمات',fund:bank,amount:150000,due:today,title:'خدمات ساختمان',at:atNow});
  const tomorrow=tehranIsoDate(new Date(now.getTime()+86400000));
  events.push({id:'booking'+k,type:'space_book',space:'space'+k,title:'سالن اجتماعات',unit:units[2].id,role:'resident',on:tomorrow,start:'15:00',end:'17:00',guests:4,fee:150000,at:atNow});
  events.push({id:'r'+k,type:'repair',unit:units[0].id,title:'سرویس آسانسور',body:'درخواست نمونه',at:atNow});
  return {id:String(k),name:'مجتمع '+name,units,floors,events,payment_receipts:[{id:'sample-receipt-'+k,target:'i1',unit:units[1].id,role:'resident',amount:300000,reference:'SAMPLE-RECEIPT-01',at:atNow,status:'pending',has_image:false}],notifications:[{id:'sample-notice-'+k,title:'درخواست تعمیر جدید',at:atNow,page:'repairs',target:'',read:false}],messages:[{id:'sample-thread-'+k,unit:units[0].id,role:'resident',member:'ساکن نمونه',active:true,unread:1,messages:[{id:'sample-message-'+k,side:'member',body:'سلام، لطفاً وضعیت سرویس آسانسور را اعلام کنید.',at:atNow}]}],polls:[{id:'poll'+k,title:'زمان جلسه ساختمان',options:['صبح','عصر'],eligible:units.map(u=>u.id),closed:false}]};
 });
}
async function api(body){
 const res=await fetch(idealConfig.url,{method:body?'POST':'GET',cache:'no-store',credentials:'same-origin',headers:{...(config.central?{'X-WP-Nonce':config.nonce}:{'X-Ideal-App':'1'}),'Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});
 let data;
 try{data=await res.json();}
 catch(err){
  if(!body&&[401,403].includes(res.status))throw Object.assign(Error('دسترسی به حساب تأیید نشد.'),{httpStatus:res.status});
  throw err;
 }
 if(!res.ok)throw Object.assign(Error(data?.message||'خطای ارتباط'),{httpStatus:res.status});
 return data;
}
const current=()=>buildings[index];
const payments=id=>current().events.filter(e=>e.type==='payment'&&e.target===id);
const total=rows=>rows.reduce((s,e)=>s+e.amount,0);
const reversalOf=id=>current().events.find(e=>e.type==='financial_reverse'&&e.reverses===id);
const activePayments=id=>payments(id).filter(e=>!reversalOf(e.id));
const invoiceAdjustments=id=>current().events.filter(e=>e.type==='invoice_adjust'&&e.target===id);
const invoiceGross=e=>e.amount+invoiceAdjustments(e.id).filter(a=>!reversalOf(a.id)).reduce((sum,a)=>sum+(a.kind==='late_fee'?a.amount:-a.amount),0);
const appliedAdvance=id=>total(current().events.filter(e=>e.type==='advance_apply'&&e.target===id&&!reversalOf(e.id)));
const left=e=>Math.max(0,invoiceGross(e)-total(activePayments(e.id))-appliedAdvance(e.id));
const advanceBalance=(b,unitId,role,tenancy='')=>b.events.filter(e=>e.unit===unitId&&e.role===role&&(e.tenancy||'')===tenancy).reduce((sum,e)=>sum+(e.type==='advance_deposit'?e.amount:e.type==='advance_apply'?-e.amount:e.type==='financial_reverse'&&e.source_type==='advance_deposit'?-e.amount:e.type==='financial_reverse'&&e.source_type==='advance_apply'?e.amount:0),0);
const adjustmentLabels={discount:'تخفیف',late_fee:'جریمه دیرکرد',correction:'اصلاح کاهشی'};
function adjustmentBreakdown(e){
 const b=current(),adjustments=invoiceAdjustments(e.id),credit=appliedAdvance(e.id);
 const plan=b.events.filter(x=>x.type==='installment_save'&&x.target===e.id).at(-1);
 let html=adjustments.map(a=>'<p>'+esc(adjustmentLabels[a.kind])+' · '+money(a.amount)+' · '+esc(a.reason)+(reversalOf(a.id)?' · برگشت خورده':'')+'</p>').join('');
 if(credit)html+='<p>مصرف پیش‌پرداخت: '+money(credit)+'</p>';
 html+=b.events.filter(x=>x.type==='financial_reverse'&&x.target===e.id).map(x=>'<p>سند برگشت · '+money(x.amount)+' · '+esc(x.reason)+'</p>').join('');
 if(plan){
  let remaining=Math.max(0,total(activePayments(e.id))+credit-plan.opening_paid);
  const stale=left(e)!==Math.max(0,plan.opening_due-remaining);
  html+='<h4>برنامه اقساط</h4>'+(stale?'<p>مانده پس از تنظیم برنامه تغییر کرده است؛ نیاز به بازتنظیم دارد.</p>':'')+plan.rows.map(r=>{const applied=Math.min(r.amount,remaining);remaining-=applied;return '<p>'+jalaliDisplay(r.on)+' · '+money(r.amount)+' · مانده برنامه '+money(r.amount-applied)+'</p>';}).join('');
 }
 return html;
}
const unitLocation=(u,floor)=>'واحد '+String(u?.number||'').replace(/[0-9]/g,x=>fmt(Number(x)))+(u?.block?' · بلوک '+u.block:'')+(floor?' · '+floor:'');
const unit=id=>{const b=current(),u=b.units.find(x=>x.id===id);return esc(unitLocation(u,u?.floor&&b.floors?.find(f=>f.id===u.floor)?.name));};
const unitSetupPages=new Set(['floor_save','unit_save','units_bulk','membership']);
const financialEntryPages=new Set(['invoice','charge_batch','payment','invoice_payment','expense']);
const managerWriteDestinations={charge_settings:'home',fund_create:'funds',fund_transfer:'funds',fund_reconcile:'funds',check_create:'checks',check_clear:'checks',check_return:'checks',recurring_save:'recurring',recurring_run:'recurring',recurring_stop:'recurring',meter_create:'meters',meter_read:'meters',meter_replace:'meters',meter_bill:'meters'};
const managerWritePageBlocked=id=>(unitSetupPages.has(id)||financialEntryPages.has(id)||Object.hasOwn(managerWriteDestinations,id))&&canManage()&&readOnly();
const managerWriteAttributes=id=>managerWritePageBlocked(id)?' disabled aria-describedby="ideal-membership-readonly"':'';
const button=(id,label,target='')=>'<button type="button" data-page="'+id+'" data-target="'+esc(target)+'"'+
 managerWriteAttributes(id)+'>'+esc(label)+'</button>';
const row=(heading,body,scope=null)=>'<details'+(scope?' data-ledger-fund="'+esc(scope.main)+'" data-ledger-other-fund="'+esc(scope.other)+'"'+
 (scope.receiptId?' data-ledger-receipt-id="'+esc(scope.receiptId)+'"':'')+
 (scope.receipt?' data-ledger-receipt-method="'+esc(scope.receipt)+'" data-ledger-unit="'+esc(scope.unit)+'" data-ledger-month="'+esc(scope.month)+'"':''):'')+
 '><summary>'+heading+'</summary>'+body+'</details>';
const receipt=e=>'<p>رسید '+(reversalOf(e.id)?'برگشت‌خورده · ':'')+fmt(e.number)+' · '+money(e.amount)+' · '+(e.method==='bank'?'بانکی · رهگیری '+esc(e.reference):'نقدی')+'</p><p>'+date(e.at)+'</p>';
const canManage=()=>guest||(current()?.canManage??(config.manager!==false))===true;
const staffRoles=()=>current()?.staff?.roles||[];
const staffOnly=()=>!canManage()&&staffRoles().length>0&&!current()?.units?.length;
const staffLabels={accountant:'حسابدار',guard:'نگهبان',technician:'تعمیرکار'};
const readOnly=()=>!guest&&!config.central&&current()?.plan?.read_only===true;
function onlinePaymentForm(purpose,amount,target=''){
 const label={charge:'پرداخت شارژ ساختمان',sms:'افزایش اعتبار پیامک'}[purpose];
 return '<form data-online-payment><input type="hidden" name="purpose" value="'+purpose+'"><input type="hidden" name="target" value="'+esc(target)+'">'+
  (purpose==='sms'?'<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label>':'<input type="hidden" name="amount" value="'+amount+'">')+
  '<button>'+label+(amount?' · '+money(amount):'')+'</button></form>';
}

function meterBreakdown(e){
 const m=e.meter_breakdown;
 return m?'<p>دوره مصرف: '+jalaliDisplay(m.previous_on)+' تا '+jalaliDisplay(m.on)+' · مصرف '+fmt(m.consumption)+' · '+(m.scope==='shared'?'مشترک':'اختصاصی')+'</p>':'';
}
function rentalBreakdown(e){
 const r=e.rental_breakdown;
 if(!r)return '';
 return '<p>دوره اجاره: '+historicalPeriodLabel(r.period)+'</p><p>شارژ پایه: '+money(r.base)+' · بدهکار اجاره: '+money(r.debit)+' · بستانکار اجاره: '+money(r.credit)+' · اعتبار قبلی: '+money(r.prior_credit)+'</p>'+(r.carry?'<p>اعتبار انتقالی: '+money(r.carry)+'</p>':'');
}
function card(e){
 const due=left(e);
 return row(unit(e.unit)+' · '+esc(e.title)+' · '+(e.role==='owner'?'مالک':'ساکن')+' · '+(due===0?'تسویه شده':due===invoiceGross(e)?'بدهکار':'پرداخت جزئی'),
 '<p>فاکتور '+fmt(e.number)+' · '+date(e.at)+'</p><p>'+esc(tenancyLabel(current(),e.tenancy||''))+'</p><p>مبلغ اولیه '+money(e.amount)+' · مبلغ اصلاح‌شده '+money(invoiceGross(e))+' · مانده '+money(due)+'</p>'+adjustmentBreakdown(e)+rentalBreakdown(e)+meterBreakdown(e)+payments(e.id).map(receipt).join('')+(due&&canManage()?button('invoice_payment','ثبت دریافت برای این صورتحساب',e.id):'')+(canManage()?button('invoice_adjust','تخفیف / جریمه / اصلاح',e.id)+(due?button('installment_save','تنظیم اقساط',e.id)+button('advance_apply','مصرف پیش‌پرداخت',e.id):''):'')+((due>0)?button('receipt_submit','اعلام پرداخت با تصویر',e.id):'')+button('print','چاپ و PDF',e.id));
}
const reversalTypes={payment:'دریافت',expense:'هزینه',purchase_doc:'خرید',sale_doc:'فروش',advance_deposit:'دریافت پیش‌پرداخت',advance_apply:'مصرف پیش‌پرداخت',invoice_adjust:'اصلاح صورتحساب'};
function canReverse(e){return !!reversalTypes[e.type]&&!reversalOf(e.id)&&!e.settlement_iban&&!e.check_id&&!String(e.reference||'').startsWith('AQ-');}
function reversalView(b){
 const eligible=b.events.filter(canReverse);
 const history=b.events.filter(e=>e.type==='financial_reverse');
 return '<p>سند اولیه حذف نمی‌شود. برگشت نقدی فقط برای وجهی که واقعاً استرداد یا اصلاح شده ثبت شود؛ این عملیات انتقال بانکی انجام نمی‌دهد.</p><h3>اسناد قابل برگشت</h3>'+
 (eligible.map(e=>row(esc(reversalTypes[e.type])+' · '+money(e.amount),'<p>'+esc(e.title||e.reference||e.id)+' · '+(e.at?date(e.at):'')+'</p>'+button('financial_reverse','ثبت سند معکوس',e.id))).join('')||'<p>سندی وجود ندارد.</p>')+
 '<h3>تاریخچه برگشت‌ها</h3>'+(history.slice().reverse().map(e=>row(esc(reversalTypes[e.source_type])+' · '+money(e.amount),'<p>'+esc(e.reason)+' · '+date(e.at)+'</p><p>سند اصلی: '+esc(e.reverses)+'</p>')).join('')||'<p>برگشتی ثبت نشده است.</p>');
}
function reversalForm(b,target){
 const e=b.events.find(x=>x.id===target);
 if(!e||!canReverse(e))return '<p>سند قابل برگشت نیست.</p>';
 const cash=['payment','expense','purchase_doc','sale_doc','advance_deposit'].includes(e.type);
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+esc(reversalTypes[e.type])+' · '+money(e.amount)+'</p><label>دلیل برگشت<textarea name="reason" maxlength="500" required></textarea></label>'+(cash?'<p>صندوق اصلی سند: '+esc(fundName(b,e.fund))+'</p><label>شناسه یکتای سند اصلاحی یا استرداد<input name="reference" required maxlength="100"></label>':'')+'<p>برگشت کامل مبلغ با حفظ سابقه ثبت می‌شود.</p><button>ثبت نهایی سند معکوس</button></form>';
}
function tenancyLabel(b,id){
 const p=(b.tenancy_periods||[]).find(t=>t.id===id);
 return p?(p.end?'دوره پایان‌یافته':'دوره جاری')+' · '+jalaliDisplay(p.start):'گردش قبل از تعریف دوره';
}
function unitStatementCreditHistory(b,entries,reversed,funds){
 if(!entries.length)return '';
 const label={advance_deposit:'دریافت پیش‌پرداخت',advance_apply:'مصرف پیش‌پرداخت'};
 const rows=entries.map(e=>{
  const reversal=e.type==='financial_reverse';
  const action=reversal?'برگشت '+label[e.source_type]:label[e.type];
  const method=e.type==='advance_deposit'&&Object.hasOwn(unitReceiptMethods,e.method)?' · '+unitReceiptMethods[e.method]:'';
  const fund=e.fund?' · '+esc(funds.get(e.fund)?.title||'صندوق نامشخص'):'';
  return '<li>'+action+' · '+money(e.amount)+(reversed.has(e.id)?' · برگشت‌خورده':'')+method+fund+
   ' · '+esc(tenancyLabel(b,e.tenancy))+(e.at?' · '+date(e.at):'')+(e.title?' · '+esc(e.title):'')+'</li>';
 });
 return '<h4>سوابق پیش‌پرداخت</h4><ul>'+rows.join('')+'</ul>';
}
function unitStatementPaymentHistory(entries,reversed,funds){
 if(!entries.length)return '';
 const rows=entries.map(e=>{
  const reversal=e.type==='financial_reverse';
  const method=!reversal&&Object.hasOwn(unitReceiptMethods,e.method)?' · '+unitReceiptMethods[e.method]:'';
  const fund=esc(funds.get(e.fund||'default')?.title||'صندوق نامشخص');
  return '<li>'+(reversal?'سند برگشت دریافت':'دریافت صورتحساب')+' · '+money(e.amount)+(reversed.has(e.id)?' · برگشت‌خورده':'')+
   method+' · '+fund+(e.number?' · سند '+fmt(e.number):'')+(e.at?' · '+date(e.at):'')+'</li>';
 });
 return '<h4>ریز دریافت‌های این صورتحساب</h4><ul>'+rows.join('')+'</ul>';
}
function unitStatementData(b,invoices,selected,period,range){
 const unitInvoices=invoices.filter(e=>e.unit===selected.id);
 const creditTypes=new Set(['advance_deposit','advance_apply']);
 const unitCredits=b.events.filter(e=>e.unit===selected.id&&(creditTypes.has(e.type)||e.type==='financial_reverse'&&creditTypes.has(e.source_type)));
 const periods=(b.tenancy_periods||[]).filter(p=>p.unit===selected.id&&p.id).slice().sort((a,b)=>String(b.start).localeCompare(String(a.start)));
 const periodIds=new Set(periods.map(p=>p.id));
 const uncategorized=[...unitInvoices,...unitCredits].some(e=>!periodIds.has(e.tenancy));
 const scope=period==='unassigned'&&uncategorized||period.startsWith('period:')&&periodIds.has(period.slice(7))?period:'';
 const matches=e=>!scope||(scope==='unassigned'?!periodIds.has(e.tenancy):e.tenancy===scope.slice(7));
 const [from,to]=range;
 const inRange=e=>{
  if(!from&&!to)return true;
  const day=financeEventDay(e);
  return Boolean(day)&&(!from||day>=from)&&(!to||day<=to);
 };
 const scoped=unitInvoices.filter(e=>matches(e)&&inRange(e)).reverse();
 const creditEvents=unitCredits.filter(e=>matches(e)&&inRange(e)).reverse();
 const options=[['','همهٔ دوره‌ها'],...periods.map(p=>['period:'+p.id,(p.role==='owner'?'مالک':'ساکن')+' · '+tenancyLabel(b,p.id)]),
  ...(uncategorized?[['unassigned','بدون دورهٔ ثبت‌شده']]:[])];
 const invoiceIds=new Set(scoped.map(e=>e.id));
 const linkedPayments=new Map(b.events.filter(e=>e.type==='payment'&&invoiceIds.has(e.target)).map(e=>[e.id,e]));
 const reversed=new Set(),byInvoice=new Map();
 for(const e of b.events){
  let invoiceId='';
  if(linkedPayments.has(e.id))invoiceId=e.target;
  else if(e.type==='financial_reverse'){
   const original=linkedPayments.get(e.reverses);
   if(original)invoiceId=original.target;
   if(original||e.unit===selected.id&&creditTypes.has(e.source_type))reversed.add(e.reverses);
  }
  if(invoiceId){
   if(!byInvoice.has(invoiceId))byInvoice.set(invoiceId,[]);
   byInvoice.get(invoiceId).push(e);
  }
 }
 for(const rows of byInvoice.values())rows.reverse();
 const funds=linkedPayments.size||creditEvents.some(e=>e.fund)?fundState(b):new Map();
 return {scope,options,periods,scoped,creditEvents,byInvoice,reversed,funds};
}
function unitStatementView(b,invoices,target,period,range){
 if(!b.units.length)return '<p>واحدی برای نمایش صورتحساب وجود ندارد.</p>'+button('units','بازگشت به واحدها');
 const selected=b.units.find(u=>u.id===target);
 const floors=new Map((b.floors||[]).map(f=>[f.id,f.name]));
 const header=button('units','بازگشت به واحدها')+
  '<label>جست‌وجوی واحد، بلوک یا طبقه<input type="search" data-unit-statement-search autocomplete="off" aria-describedby="unit-statement-search-status"></label>'+
  '<p id="unit-statement-search-status" role="status" data-unit-statement-search-result></p><label>شماره واحد<select data-unit-statement><option value="">انتخاب واحد</option>'+
  b.units.map(u=>'<option value="'+esc(u.id)+'"'+(selected===u?' selected':'')+'>'+esc(unitLocation(u,u.floor&&floors.get(u.floor)))+'</option>').join('')+'</select></label>';
 if(!selected)return header+'<p>یک واحد از همین ساختمان انتخاب کنید.</p>';
 const {scope,options,periods,scoped,creditEvents,byInvoice,reversed,funds}=unitStatementData(b,invoices,selected,period,range);
 const [from,to]=range;
 const dateControl='<form data-unit-statement-dates data-from="'+esc(from)+'" data-to="'+esc(to)+'">'+
  '<label>از تاریخ شمسی<input name="from" type="date" value="'+esc(from)+'"></label>'+
  '<label>تا تاریخ شمسی<input name="to" type="date" value="'+esc(to)+'"></label>'+
  '<button type="submit">اعمال بازه</button></form>';
 const rangeNote=from||to?'<p>بازه بر اساس تاریخ سند است. ریز دریافت و ماندهٔ صورتحساب بر اساس همهٔ ثبت‌های آن نمایش داده می‌شود، نه مانده در پایان بازه.</p>':'';
 const periodControl=periods.length?'<label>دورهٔ مالکیت یا سکونت<select data-unit-account-period>'+
  options.map(([key,label])=>'<option value="'+esc(key)+'"'+(key===scope?' selected':'')+'>'+esc(label)+'</option>').join('')+'</select></label>':'';
 const hasRole=(e,role)=>e.role===role||(role==='resident'&&!e.role);
 const group=(role,label)=>{
  const rows=scoped.filter(e=>hasRole(e,role));
  return '<section aria-label="'+label+'"><h3>'+label+'</h3>'+
   (rows.map(e=>row(esc(e.title)+' · ماندهٔ صورتحساب: '+money(left(e)),
    '<p>شمارهٔ سند: '+(e.number?fmt(e.number):'—')+' · '+(e.at?date(e.at):'—')+'</p>'+
    '<p>'+esc(tenancyLabel(b,e.tenancy))+'</p><p>مبلغ اولیه: '+money(e.amount)+' · مبلغ پس از اصلاح: '+money(invoiceGross(e))+'</p>'+
    '<p>دریافت ثبت‌شده برای صورتحساب: '+money(total(activePayments(e.id)))+' · پیش‌پرداخت مصرف‌شده: '+money(appliedAdvance(e.id))+'</p>'+unitStatementPaymentHistory(byInvoice.get(e.id)||[],reversed,funds))).join('')||
    '<p>در محدودهٔ انتخابی صورتحسابی برای این حساب نیست.</p>')+
    unitStatementCreditHistory(b,creditEvents.filter(e=>hasRole(e,role)),reversed,funds)+'</section>';
 };
 return header+periodControl+dateControl+button('export_unit_statement_xlsx','اکسل کارت حساب')+button('unit_statement_print','پیش‌نمایش چاپ کارت حساب')+rangeNote+'<h3>صورتحساب‌های '+unit(selected.id)+'</h3><p>صورتحساب‌ها و سوابق پیش‌پرداخت جدا نمایش داده می‌شوند. اعتبار مصرف‌نشده از ماندهٔ صورتحساب کم نمی‌شود.</p>'+
  group('owner','حساب مالک')+group('resident','حساب ساکن');
}
function unitStatementSelection(){
 const dates=root.querySelector('[data-unit-statement-dates]');
 return {
  target:root.querySelector('[data-unit-statement]')?.value||'',
  period:root.querySelector('[data-unit-account-period]')?.value||'',
  range:[dates?.dataset.from||'',dates?.dataset.to||''],
 };
}
function unitStatementSheets(b,selected,period,range){
 const [from,to]=range;
 const {scope,options,scoped,creditEvents,byInvoice,reversed,funds}=unitStatementData(b,b.events.filter(e=>e.type==='invoice'),selected,period,range);
 const role=e=>e.role==='owner'?'مالک':!e.role||e.role==='resident'?'ساکن':'';
 const docDate=e=>jalaliDisplay(financeEventDay(e));
 const fundLabel=id=>funds.get(id)?.title||'صندوق نامشخص';
 const methodLabel=e=>Object.hasOwn(unitReceiptMethods,e.method)?unitReceiptMethods[e.method]:'';
 const status=e=>reversed.has(e.id)?'برگشت‌خورده':e.type==='financial_reverse'?'سند برگشت':'ثبت‌شده';
 const creditLabels={advance_deposit:'دریافت پیش‌پرداخت',advance_apply:'مصرف پیش‌پرداخت'};
 const invoiceRows=scoped.filter(role);
 return [
  {name:'محدودهٔ کارت حساب',rows:[['عنوان','مقدار'],['ساختمان',b.name],['واحد',unitLocation(selected,b.floors?.find(f=>f.id===selected.floor)?.name)],
   ['دوره',options.find(([key])=>key===scope)?.[1]||'همهٔ دوره‌ها'],['از تاریخ',from?jalaliDisplay(from):'بدون محدودیت'],
   ['تا تاریخ',to?jalaliDisplay(to):'بدون محدودیت'],['یادداشت','مبالغ به تومان‌اند. ماندهٔ صورتحساب جاری است؛ ریز دریافت همان صورتحساب ممکن است بیرون از بازه باشد.'],
   ...(guest?[['اعتبار','نمونهٔ آزمایشی، فاقد اعتبار مالی']]:[])]},
  {name:'صورتحساب‌ها',rows:[['حساب','شماره سند','عنوان','تاریخ شمسی','دوره','مبلغ اولیه','پس از اصلاح','دریافت معتبر','پیش‌پرداخت مصرف‌شده','ماندهٔ جاری'],
   ...invoiceRows.map(e=>[role(e),e.number||'',e.title,docDate(e),tenancyLabel(b,e.tenancy),e.amount,invoiceGross(e),total(activePayments(e.id)),appliedAdvance(e.id),left(e)])]},
  {name:'ریز دریافت صورتحساب',rows:[['حساب','شماره صورتحساب','شماره سند','تاریخ شمسی','نوع','روش','صندوق','مبلغ','وضعیت'],
   ...invoiceRows.flatMap(invoice=>(byInvoice.get(invoice.id)||[]).map(e=>[role(invoice),invoice.number||'',e.number||'',docDate(e),e.type==='financial_reverse'?'برگشت دریافت':'دریافت صورتحساب',methodLabel(e),fundLabel(e.fund||'default'),e.amount,status(e)]))]},
  {name:'سوابق پیش‌پرداخت',rows:[['حساب','شماره سند','تاریخ شمسی','نوع','دوره','روش','صندوق','مبلغ','وضعیت'],
   ...creditEvents.filter(role).map(e=>[role(e),e.number||'',docDate(e),e.type==='financial_reverse'?'برگشت '+creditLabels[e.source_type]:creditLabels[e.type],
    tenancyLabel(b,e.tenancy),methodLabel(e),e.fund?fundLabel(e.fund):'',e.amount,status(e)])]},
 ];
}
function downloadUnitStatement(b){
 if(!b||page!=='unit_statement'||!canManage())return;
 const {target,period,range}=unitStatementSelection();
 const selected=b.units.find(u=>u.id===target);
 if(!selected)return;
 saveWorkbook(unitStatementSheets(b,selected,period,range),'apartano-'+(guest?'sample-':'')+'unit-statement-'+reportFileDate('')+'.xlsx');
}
function printUnitStatement(b,selected,period,range){
 const tr=(row,tag)=>'<tr>'+row.map(value=>'<'+tag+(tag==='th'?' scope="col"':'')+'>'+esc(typeof value==='number'?fmt(value):value)+'</'+tag+'>').join('')+'</tr>';
 return '<article class="ideal-print ideal-official" data-unit-statement-print data-target="'+esc(selected.id)+'" data-period="'+esc(period)+
  '" data-from="'+esc(range[0])+'" data-to="'+esc(range[1])+'"><h2>کارت حساب واحد</h2>'+
  unitStatementSheets(b,selected,period,range).map(({name,rows:[head,...rows]})=>'<section><h3>'+esc(name)+'</h3>'+
   (rows.length?'<table><thead>'+tr(head,'th')+'</thead><tbody>'+rows.map(r=>tr(r,'td')).join('')+'</tbody></table>':'<p>رکوردی در محدودهٔ انتخابی وجود ندارد.</p>')+
   '</section>').join('')+'</article>';
}
function tenancyView(b){
 const periods=b.tenancy_periods||[];
 return (canManage()?button('tenancy_change','ثبت تغییر مالک یا مستأجر'):'')+
 '<p>تغییر دوره از امروز اعمال می‌شود. بدهی و اعتبار دوره قبلی منتقل نمی‌شود؛ مدیر سوابق قبلی را نگه می‌دارد.</p>'+
 (periods.map(p=>row(unit(p.unit)+' · '+(p.role==='owner'?'مالک':'مستأجر')+' · '+(p.end?'پایان‌یافته':'جاری'),
 '<p>شروع: '+jalaliDisplay(p.start)+' · پایان: '+(p.end?jalaliDisplay(p.end):'ادامه دارد')+'</p>'+
 (canManage()?'<p>شماره: '+esc(p.phone||'')+'</p>':'')+
 '<p>مانده بدهی دوره: '+money(b.events.filter(e=>e.type==='invoice'&&e.tenancy===p.id).reduce((sum,e)=>sum+left(e),0))+' · اعتبار '+money(advanceBalance(b,p.unit,p.role,p.id))+'</p>')).join('')||'<p>هنوز دوره مشخصی ثبت نشده است.</p>');
}
function tenancyForm(b){
 return '<form><label>واحد<select name="unit" required>'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label><label>حساب<select name="role"><option value="resident">مستأجر / ساکن</option><option value="owner">مالک</option></select></label><label>شماره موبایل شخص جدید (برای پایان دوره، خالی بگذارید)<input name="member" type="tel" maxlength="20"></label><p>از امروز دسترسی دوره قبلی لغو می‌شود. اسناد قبلی نزد مدیر باقی می‌مانند. شخص جدید باید دعوت را بپذیرد. قبل از تغییر، اجاره و رزروهای باز باید تعیین تکلیف شوند.</p><button>ثبت نهایی تغییر دوره</button></form>';
}
function advanceView(b){
 const accounts=b.units.flatMap(u=>(canManage()?['owner','resident']:(u.roles||[])).flatMap(role=>{const periods=(b.tenancy_periods||[]).filter(p=>p.unit===u.id&&p.role===role);return [...(canManage()||!periods.length?[{unit:u.id,role,tenancy:''}]:[]),...periods.map(p=>({unit:u.id,role,tenancy:p.id}))];}));
 return (canManage()?button('advance_deposit','ثبت دریافت پیش‌پرداخت'):'')+'<p>پیش‌پرداخت از شارژ کیف پیامک جداست و فقط برای حساب همان واحد و نقش قابل مصرف است.</p>'+
 (accounts.map(a=>row(unit(a.unit)+' · '+(a.role==='owner'?'مالک':'ساکن')+' · '+money(advanceBalance(b,a.unit,a.role,a.tenancy))+' · '+esc(tenancyLabel(b,a.tenancy)),
 b.events.filter(e=>(['advance_deposit','advance_apply'].includes(e.type)||e.type==='financial_reverse'&&['advance_deposit','advance_apply'].includes(e.source_type))&&e.unit===a.unit&&e.role===a.role&&(e.tenancy||'')===a.tenancy).map(e=>'<p>'+date(e.at)+' · '+(e.type==='financial_reverse'?'برگشت':e.type==='advance_deposit'?'دریافت':'مصرف')+' · '+money(e.amount)+'</p>').join('')||'<p>گردشی ثبت نشده است.</p>')).join('')||'<p>حساب واحدی وجود ندارد.</p>');
}
function adjustmentForm(b,type,target){
 if(type==='advance_deposit')return '<form><label>واحد<select name="unit">'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label><label>حساب<select name="role"><option value="owner">مالک</option><option value="resident">ساکن</option></select></label><label>صندوق دریافت<select name="fund">'+fundOptions(b)+'</select></label><label>مبلغ تومان<input name="amount" inputmode="numeric" required></label><label>شناسه یکتای دریافت<input name="reference" required maxlength="100"></label><button>ثبت دریافت پیش‌پرداخت</button></form>';
 const e=b.events.find(x=>x.type==='invoice'&&x.id===target);
 if(!e)return '<p>صورتحساب پیدا نشد.</p>';
 const head='<form><input type="hidden" name="target" value="'+esc(e.id)+'"><p>'+unit(e.unit)+' · '+esc(e.title)+' · مانده '+money(left(e))+'</p>';
 if(type==='invoice_adjust')return head+'<label>نوع اصلاح<select name="kind">'+Object.entries(adjustmentLabels).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'</select></label><label>مبلغ تومان<input name="amount" inputmode="numeric" required></label><label>علت اصلاح<textarea name="reason" maxlength="500" required></textarea></label><p>سند اصلی حذف نمی‌شود؛ اصلاح کاهشی نباید از بدهی باقی‌مانده بیشتر باشد.</p><button>ثبت اصلاح</button></form>';
 if(type==='advance_apply')return head+'<p>اعتبار قابل مصرف '+money(advanceBalance(b,e.unit,e.role,e.tenancy||''))+'</p><label>مبلغ مصرفی تومان<input name="amount" inputmode="numeric" required></label><button>مصرف پیش‌پرداخت</button></form>';
 return head+'<label>اقساط (تاریخ شمسی YYYY/MM/DD | مبلغ تومان؛ هر قسط یک سطر)<textarea name="installments" rows="5" required></textarea></label><p>حداکثر ۲۴ قسط؛ جمع مبالغ باید برابر مانده باشد. دریافت‌های بعدی به ترتیب اقساط نمایش داده می‌شوند.</p><button>ذخیره برنامه اقساط</button></form>';
}
function imageInput(required=false){
 return '<label>تصویر (JPEG، PNG یا WebP؛ حداکثر ۲ مگابایت)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" '+(required?'required':'')+'></label>';
}
function receiptSubmitForm(b,target){
 const invoice=b.events.find(e=>e.type==='invoice'&&e.id===target);
 if(!invoice||left(invoice)<=0)return '<p>صورتحساب قابل پرداخت نیست.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+unit(invoice.unit)+' · '+esc(invoice.title)+' · مانده '+money(left(invoice))+'</p><label>مبلغ واریز (تومان)<input name="amount" inputmode="numeric" required></label><label>شماره رهگیری<input name="reference" maxlength="100" required></label>'+imageInput(true)+'<p>اعلام پرداخت به معنی تسویه نیست؛ مدیر باید رسید را بررسی کند.</p><button>ارسال رسید برای مدیر</button></form>';
}
function receiptInbox(b){
 const labels={pending:'در انتظار بررسی',approved:'تأیید شده',rejected:'رد شده',reversed:'برگشت‌خورده'};
 const cards=(b.payment_receipts||[]).slice().reverse().map(r=>{
  const status=Object.hasOwn(labels,r.status)?'<span class="ideal-receipt-status" data-status="'+r.status+'">'+labels[r.status]+'</span>':'';
  const review=canManage()&&r.status==='pending'
   ?button('receipt_approve','تأیید و ثبت دریافت',r.id)+button('receipt_reject','رد رسید',r.id):'';
  return row(unit(r.unit)+' · '+money(r.amount)+status,
   '<p>رهگیری '+esc(r.reference)+' · '+date(r.at)+'</p>'+button('attachment_view','مشاهده تصویر',r.id)+review);
 }).join('');
 return '<p>رسیدهای بانکی پس از تأیید مدیر در حساب ثبت می‌شوند.</p>'+button('list','انتخاب صورتحساب')+
  '<section class="ideal-record-grid" aria-label="فهرست رسیدهای واریز">'+(cards||'<p>هنوز رسیدی ثبت نشده است.</p>')+'</section>';
}
function receiptApproveForm(b,target){
 const r=(b.payment_receipts||[]).find(e=>e.id===target&&e.status==='pending');
 if(!r)return '<p>رسید در انتظار بررسی پیدا نشد.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+unit(r.unit)+' · '+money(r.amount)+' · '+esc(r.reference)+'</p><label>صندوق دریافت<select name="fund">'+fundOptions(b)+'</select></label><button>تأیید نهایی و ثبت دریافت</button></form>';
}
async function encodePrivateImage(file){
 if(!(file instanceof File)||!file.size)return '';
 if(file.size>2097152||!['image/jpeg','image/png','image/webp'].includes(file.type))throw Error('تصویر باید JPEG، PNG یا WebP و حداکثر ۲ مگابایت باشد.');
 const bytes=new Uint8Array(await file.arrayBuffer());let binary='';
 for(let i=0;i<bytes.length;i+=16384)binary+=String.fromCharCode(...bytes.subarray(i,i+16384));
 return btoa(binary);
}
async function showPrivateImage(target){
 if(guest){page='home';render();root.querySelector('[role=alert]').textContent='تصاویر خصوصی در حالت مهمان در دسترس نیستند.';return;}
 busy=true;
 try{
  const result=await api({type:'attachment_read',id:crypto.randomUUID(),building:current().id,target});
  if(result.mime!=='image/webp'||typeof result.image!=='string'||!/^[A-Za-z0-9+/]+={0,2}$/.test(result.image))throw Error('تصویر نامعتبر است.');
  const dialog=document.createElement('dialog'),img=document.createElement('img'),close=document.createElement('button');
  dialog.className='ideal-private-image';img.src='data:image/webp;base64,'+result.image;img.alt='تصویر خصوصی';
  close.type='button';close.textContent='بستن';close.onclick=()=>dialog.close();dialog.addEventListener('close',()=>dialog.remove(),{once:true});
  dialog.append(img,close);root.append(dialog);dialog.showModal();
 }catch(err){error(err)}finally{busy=false}
}
function staffUnit(b,id){return 'واحد '+esc((b.staff_units||b.units||[]).find(u=>u.id===id)?.number||'');}
function staffView(b){
 const state=b.staff||{roles:[],directory:[],repairs:[],bookings:[],finance:{}};
 const roles=canManage()?['accountant','guard','technician']:state.roles;
 const directory=guest?[{member:'09120000000',role:'technician',active:true}]:(state.directory||[]);
 let html='<p>نقش‌های این بخش: '+roles.map(r=>staffLabels[r]).join('، ')+'</p>';
 if(canManage())html+=button('staff_membership','افزودن یا لغو نقش کارکنان')+'<h3>کارکنان ساختمان</h3>'+(directory.map(d=>row(esc(staffLabels[d.role])+' · '+esc(d.member),'<p>'+(d.active?'فعال':'در انتظار پذیرش دعوت')+'</p>')).join('')||'<p>هنوز کارمندی ثبت نشده است.</p>');
 if(roles.includes('technician')){
  const repairs=guest?b.events.filter(e=>e.type==='repair').map(e=>({...e,done:false})):state.repairs||[];
  html+='<h3>کارهای تعمیراتی</h3>'+(repairs.map(r=>row(staffUnit(b,r.unit)+' · '+esc(r.title),'<p>'+esc(r.body||'')+'</p><p>'+(r.done?'تکمیل شده':'در انتظار تکمیل')+'</p>'+
   (r.has_image?button('attachment_view','تصویر تعمیر',r.id):'')+
   (canManage()&&!r.done?'<p>تعمیرکار: '+esc(r.assigned||'تعیین نشده')+'</p>'+button('repair_assign','تعیین تعمیرکار',r.id):'')+
   (!r.done?button('staff_done','ثبت تکمیل کار',r.id):''))).join('')||'<p>کار تعمیراتی در دسترس نیست.</p>');
 }
 if(roles.includes('guard')){
  const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  html+='<h3>رزروهای تأییدشده</h3>'+((state.bookings||[]).map(r=>row(esc(r.title)+' · '+staffUnit(b,r.unit),'<p>'+jalaliDisplay(r.on)+' · '+esc(r.start)+' تا '+esc(r.end)+' · '+fmt(r.guests)+' نفر</p>'+(r.arrived?'<p>ورود ثبت شد</p>':r.on===today?button('guard_arrival','ثبت ورود',r.id):''))).join('')||'<p>رزروی ثبت نشده است.</p>');
 }
 if(roles.includes('accountant')){
  html+='<h3>نمای مالی حسابدار (فقط خواندنی)</h3>'+((state.finance?.funds||[]).map(f=>row(esc(f.title),'<p>مانده '+money(f.balance)+'</p>')).join('')||'<p>صندوقی برای نمایش وجود ندارد.</p>')+
  '<h4>اسناد مالی</h4>'+((state.finance?.events||[]).slice().reverse().map(e=>row(esc(({invoice:'صورتحساب',payment:'دریافت',expense:'هزینه',purchase_doc:'خرید',sale_doc:'فروش',fund_transfer:'انتقال'})[e.type])+' · '+money(e.amount),'<p>'+esc(e.title||'')+' · '+date(e.at)+'</p>'+(e.unit?'<p>'+staffUnit(b,e.unit)+'</p>':''))).join('')||'<p>سندی وجود ندارد.</p>');
 }
 return html;
}
function staffMembershipForm(b){
 return '<form><input type="hidden" name="unit" value="'+esc(b.id)+'"><label>شماره موبایل<input name="member" type="tel" required></label><label>نقش<select name="role">'+Object.entries(staffLabels).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'</select></label><label>عملیات<select name="grant"><option value="yes">افزودن نقش</option><option value="no">لغو نقش</option></select></label><button>ثبت دسترسی کارکنان</button></form>';
}
function repairAssignForm(b,target){
 const directory=guest?[{role:'technician',active:true,member:'09120000000'}]:(b.staff?.directory||[]);
 const people=directory.filter(d=>d.role==='technician'&&d.active);
 if(!people.length)return '<p>ابتدا تعمیرکار فعال اضافه کنید.</p>'+button('staff_membership','افزودن تعمیرکار');
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><label>تعمیرکار<select name="member" required>'+people.map(d=>'<option value="'+esc(d.member)+'">'+esc(d.member)+'</option>').join('')+'</select></label><button>واگذاری تعمیر</button></form>';
}
function idealXlsx(sheets){
 const encoder=new TextEncoder(),files=[];
 const xml=v=>String(v??'').replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\uFFFE\uFFFF]/g,'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'})[c]);
 const decl='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
 const ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main',rel='http://schemas.openxmlformats.org/package/2006/relationships',office='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
 const add=(name,body)=>files.push({name:encoder.encode(name),data:encoder.encode(body)});
 const col=n=>{let result='';for(n++;n;n=Math.floor((n-1)/26))result=String.fromCharCode(65+(n-1)%26)+result;return result;};
 add('[Content_Types].xml',decl+'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'+sheets.map((_,i)=>'<Override PartName="/xl/worksheets/sheet'+(i+1)+'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>').join('')+'</Types>');
 add('_rels/.rels',decl+'<Relationships xmlns="'+rel+'"><Relationship Id="rId1" Type="'+office+'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
 add('xl/workbook.xml',decl+'<workbook xmlns="'+ns+'" xmlns:r="'+office+'"><sheets>'+sheets.map((sheet,i)=>'<sheet name="'+xml(sheet.name)+'" sheetId="'+(i+1)+'" r:id="rId'+(i+1)+'"/>').join('')+'</sheets></workbook>');
 add('xl/_rels/workbook.xml.rels',decl+'<Relationships xmlns="'+rel+'">'+sheets.map((_,i)=>'<Relationship Id="rId'+(i+1)+'" Type="'+office+'/worksheet" Target="worksheets/sheet'+(i+1)+'.xml"/>').join('')+'</Relationships>');
 sheets.forEach((sheet,i)=>{
  const width=Math.max(1,...sheet.rows.map(r=>r.length));
  const body=sheet.rows.map((r,j)=>'<row r="'+(j+1)+'">'+r.map((v,k)=>{
   const ref=col(k)+(j+1);
   return typeof v==='number'&&Number.isFinite(v)?'<c r="'+ref+'" t="n"><v>'+v+'</v></c>':'<c r="'+ref+'" t="inlineStr"><is><t xml:space="preserve">'+xml(v)+'</t></is></c>';
  }).join('')+'</row>').join('');
  add('xl/worksheets/sheet'+(i+1)+'.xml',decl+'<worksheet xmlns="'+ns+'"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews><cols><col min="1" max="'+width+'" width="25" customWidth="1"/></cols><sheetData>'+body+'</sheetData></worksheet>');
 });
 const crc=data=>{let c=0xffffffff;for(const byte of data){c^=byte;for(let i=0;i<8;i++)c=(c>>>1)^((c&1)?0xedb88320:0);}return (c^0xffffffff)>>>0;};
 const chunks=[],central=[];let offset=0,centralSize=0;
 for(const {name,data} of files){
  const checksum=crc(data),local=new Uint8Array(30),l=new DataView(local.buffer);
  l.setUint32(0,0x04034b50,true);l.setUint16(4,20,true);l.setUint16(6,0x800,true);l.setUint16(12,33,true);l.setUint32(14,checksum,true);l.setUint32(18,data.length,true);l.setUint32(22,data.length,true);l.setUint16(26,name.length,true);
  const c=new Uint8Array(46),v=new DataView(c.buffer);
  v.setUint32(0,0x02014b50,true);v.setUint16(4,20,true);v.setUint16(6,20,true);v.setUint16(8,0x800,true);v.setUint16(14,33,true);v.setUint32(16,checksum,true);v.setUint32(20,data.length,true);v.setUint32(24,data.length,true);v.setUint16(28,name.length,true);v.setUint32(42,offset,true);
  chunks.push(local,name,data);central.push(c,name);offset+=local.length+name.length+data.length;centralSize+=c.length+name.length;
 }
 const end=new Uint8Array(22),e=new DataView(end.buffer);
 e.setUint32(0,0x06054b50,true);e.setUint16(8,files.length,true);e.setUint16(10,files.length,true);e.setUint32(12,centralSize,true);e.setUint32(16,offset,true);
 const result=new Uint8Array(offset+centralSize+22);let cursor=0;
 for(const chunk of [...chunks,...central,end]){result.set(chunk,cursor);cursor+=chunk.length;}
 return result;
}
function exportSheets(b){
 const invoices=b.events.filter(e=>e.type==='invoice'),byId=new Map(invoices.map(e=>[e.id,e]));
 const unitNumbers=new Map(b.units.map(u=>[u.id,String(u.number||'')]));
 const number=id=>unitNumbers.get(id)||'';
 const role=e=>e.role==='owner'?'مالک':'ساکن';
 const stamp=e=>e.at?date(e.at):'';
 const sheets=[{name:'صورتحساب‌ها',rows:[['شماره','واحد','حساب','عنوان','تاریخ شمسی','مبلغ اولیه تومان','مبلغ اصلاح‌شده تومان','پرداخت تومان','پیش‌پرداخت مصرفی تومان','مانده تومان','دوره سکونت','شناسه'],...invoices.map(e=>[e.number,number(e.unit),role(e),e.title,stamp(e),e.amount,invoiceGross(e),total(activePayments(e.id)),appliedAdvance(e.id),left(e),tenancyLabel(b,e.tenancy||''),e.id])]},
 {name:'دریافت‌ها',rows:[['شماره رسید','واحد','حساب','تاریخ شمسی','مبلغ تومان','روش','رهگیری','وضعیت'],...b.events.filter(e=>e.type==='payment'&&byId.has(e.target)).map(e=>[e.number,number(byId.get(e.target).unit),role(byId.get(e.target)),stamp(e),e.amount,e.method==='bank'?'بانکی':'نقدی',e.reference||'',reversalOf(e.id)?'برگشت‌خورده':'فعال'])]}];
 sheets.push({name:'پیش‌پرداخت و اصلاحات',rows:[['نوع','واحد','حساب','مبلغ تومان','تاریخ','علت'],...b.events.filter(e=>['advance_deposit','advance_apply','invoice_adjust'].includes(e.type)).map(e=>[e.type==='invoice_adjust'?adjustmentLabels[e.kind]:e.type==='advance_deposit'?'دریافت پیش‌پرداخت':'مصرف پیش‌پرداخت',number(e.unit),role(e),e.amount,stamp(e),e.reason||''])]});
 sheets.push({name:'اسناد معکوس',rows:[['نوع سند','شناسه اصلی','مبلغ تومان','تاریخ','علت'],...b.events.filter(e=>e.type==='financial_reverse').map(e=>[reversalTypes[e.source_type],e.reverses,e.amount,stamp(e),e.reason])]});
 if(canManage()){
  const funds=fundState(b),nameForFund=id=>funds.get(id||'default')?.title||'صندوق نامشخص';
  const standalone=b.events.filter(e=>e.type==='advance_deposit'&&Object.hasOwn(unitReceiptMethods,e.method));
  const reversed=new Set(b.events.filter(e=>e.type==='financial_reverse'&&e.source_type==='advance_deposit').map(e=>e.reverses));
  if(standalone.length)sheets.push({name:'دریافت بدون فاکتور',rows:[
   ['شماره سند','واحد','حساب','تاریخ شمسی','صندوق','مبلغ تومان','روش','رهگیری','وضعیت'],
   ...standalone.map(e=>[e.number,number(e.unit),role(e),stamp(e),nameForFund(e.fund),e.amount,unitReceiptMethods[e.method],e.reference||'',reversed.has(e.id)?'برگشت‌خورده':'فعال'])
  ]});
  sheets.push({name:'بدهکاران',rows:[['واحد','حساب','دوره سکونت','تعداد اسناد باز','مانده تومان'],...dashboardMetrics(b.events).groups.map(g=>[number(g.unit),role(g),tenancyLabel(b,g.tenancy),g.invoices.length,g.amount])]});
  sheets.push({name:'تطبیق صندوق‌ها',rows:[['صندوق','موجودی ثبت‌شده','موجودی واقعی','مغایرت','تاریخ','توضیح'],...b.events.filter(e=>e.type==='fund_reconcile').map(e=>[nameForFund(e.fund),e.expected,e.actual,e.difference,stamp(e),e.reason])]});
  sheets.push({name:'صندوق‌ها',rows:[['عنوان','نوع','مانده اولیه تومان','مانده جاری تومان'],...Array.from(funds.values(),f=>[f.title,f.kind==='bank'?'بانکی':'نقدی',f.opening,f.balance])]});
  sheets.push({name:'هزینه و خرید و فروش',rows:[['نوع','عنوان','طرف حساب','صندوق','تاریخ','مبلغ تومان'],...b.events.filter(e=>['expense','purchase_doc','sale_doc'].includes(e.type)).map(e=>[{expense:'هزینه',purchase_doc:'خرید',sale_doc:'فروش'}[e.type],e.title,e.party||'',nameForFund(e.fund),e.on||stamp(e),e.amount])]});
  sheets.push(...financePeriodSheets(b,selectedFinancePeriod()).slice(0,2));
 }
 return sheets;
}
function reportFileDate(period){
 const label=period?financePeriodLabel(period):jalaliDisplay(tehranIsoDate());
 return label.replaceAll('/','-').replace(' تا ','_تا_');
}
function saveWorkbook(sheets,filename){
 const blob=new Blob([idealXlsx(sheets)],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
 const urlApi=URL,href=urlApi.createObjectURL(blob),a=document.createElement('a');
 a.href=href;a.download=filename;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>urlApi.revokeObjectURL(href),1000);
}
function downloadWorkbook(b,period=''){
 if(!b||(period&&!canManage()))return;
 saveWorkbook(period?financePeriodSheets(b,period):exportSheets(b),'apartano-'+(guest?'sample-':'')+(period?'finance-':'')+reportFileDate(period)+'.xlsx');
}
function reportView(b){
 const invoices=b.events.filter(e=>e.type==='invoice');
 return '<p>خروجی فقط شامل اطلاعات مجاز همین ساختمان است. مبالغ به تومان و سلول‌های مبلغ عددی هستند.</p>'+button('export_xlsx','دانلود فایل Excel (.xlsx)')+
 (canManage()?button('print_profile_save','تنظیمات سربرگ چاپ'):'')+button('report_print','چاپ یا ذخیره PDF گزارش')+'<p>تعداد صورتحساب: '+fmt(invoices.length)+' · مانده: '+money(invoices.reduce((sum,e)=>sum+left(e),0))+'</p>'+(!guest&&!staffOnly()&&config.url?invoiceQrLookupView():'');
}
function invoiceQrLookupView(){
 return '<section aria-labelledby="ideal-qr-lookup-title"><h3 id="ideal-qr-lookup-title">یافتن صورتحساب با QR</h3><p>QR روی صورتحساب را با دوربین گوشی بخوانید و متن کد را اینجا جای‌گذاری کنید. فقط صورتحساب‌های مجاز ساختمان انتخابی نمایش داده می‌شوند.</p>'+
 '<form data-invoice-qr novalidate><label for="ideal-invoice-qr">متن کد QR</label><input id="ideal-invoice-qr" name="qr" dir="ltr" maxlength="96" autocomplete="off" spellcheck="false" required><button>بررسی کد</button></form>'+
 '<div data-invoice-qr-result aria-live="polite" aria-atomic="true"></div></section>';
}
function invoiceQrId(value){
 const match=/^APARTANO:([A-Za-z0-9][A-Za-z0-9_-]{0,63})$/.exec(String(value??'').trim());
 return match?.[1]??'';
}
function findAuthorizedQrInvoice(workspace,buildingId,invoiceId){
 const building=Array.isArray(workspace)?workspace.find(b=>b?.id===buildingId):null;
 if(!building||!Array.isArray(building.events)||!invoiceId)return null;
 const invoice=building.events.find(e=>e?.type==='invoice'&&e.id===invoiceId);
 return invoice?{building,invoice}:null;
}
async function submitInvoiceQr(form){
 const buildingId=current()?.id;
 if(guest||staffOnly()||!buildingId||!config.url)return;
 const result=root.querySelector('[data-invoice-qr-result]');
 if(!result)return;
 const field=form.elements.qr,submit=form.querySelector('button'),invoiceId=invoiceQrId(field.value);
 result.textContent='';
 if(!invoiceId){
  field.setAttribute('aria-invalid','true');
  field.focus();
  result.textContent='متن کامل QR صورتحساب را وارد کنید؛ کد با APARTANO: شروع می‌شود.';
  return;
 }
 field.removeAttribute('aria-invalid');
 busy=true;submit.disabled=true;field.readOnly=true;form.setAttribute('aria-busy','true');
 result.textContent='در حال بررسی دسترسی به صورتحساب…';
 try{
  // Refresh the usual authorized workspace. The scanned ID is never sent to the server.
  const workspace=await api(),found=findAuthorizedQrInvoice(workspace,buildingId,invoiceId);
  if(!found){result.textContent='صورتحساب در دسترس ساختمان انتخابی پیدا نشد.';return;}
  buildings[index]=found.building;
  result.innerHTML='<h4>صورتحساب پیدا شد</h4><p>'+esc(found.invoice.title)+' · شماره '+fmt(found.invoice.number)+'</p>'+
    '<p>مانده: '+money(left(found.invoice))+'</p>'+button('print','باز کردن صورتحساب',found.invoice.id);
 }catch{
  result.textContent='دسترسی به صورتحساب بررسی نشد. اتصال یا ورود به حساب را بررسی کنید.';
 }finally{
  busy=false;submit.disabled=false;field.readOnly=false;form.removeAttribute('aria-busy');
 }
}
function printProfileForm(b){
 const p=b.print_profile||{};
 return '<form>'+[['issuer','نام مدیر یا صادرکننده'],['address','نشانی ساختمان'],['registration','شناسه ثبتی (اختیاری)'],['phone','تلفن تماس'],['footer','توضیحات پایین برگه']].map(([key,label])=>'<label>'+label+'<input name="'+key+'" maxlength="250" value="'+esc(p[key]||'')+'"></label>').join('')+'<button>ذخیره تنظیمات چاپ</button></form>';
}
function idealInvoiceQr(value){
 // QR Model 2, version 3-L, byte mode, mask 0. Single Reed-Solomon block.
 const input=new TextEncoder().encode(value);
 if(input.length>53)throw Error('QR payload too long');
 const bits=[],append=(v,n)=>{for(let i=n-1;i>=0;i--)bits.push((v>>>i)&1);};
 append(4,4);append(input.length,8);for(const b of input)append(b,8);
 append(0,Math.min(4,440-bits.length));while(bits.length%8)bits.push(0);
 const data=[];for(let i=0;i<bits.length;i+=8)data.push(bits.slice(i,i+8).reduce((a,b)=>(a<<1)|b,0));
 for(let i=0;data.length<55;i++)data.push(i%2?17:236);
 const mul=(a,b)=>{let r=0;while(b){if(b&1)r^=a;b>>>=1;a<<=1;if(a&256)a^=285;}return r;};
 let gen=[1],power=1;
 for(let i=0;i<15;i++){const next=new Array(gen.length+1).fill(0);gen.forEach((v,j)=>{next[j]^=v;next[j+1]^=mul(v,power);});gen=next;power=mul(power,2);}
 const rem=[...data,...new Array(15).fill(0)];
 for(let i=0;i<55;i++){const factor=rem[i];for(let j=0;j<gen.length;j++)rem[i+j]^=mul(gen[j],factor);}
 const words=[...data,...rem.slice(55)],payload=words.flatMap(v=>Array.from({length:8},(_,i)=>(v>>>(7-i))&1));
 const n=29,m=Array.from({length:n},()=>Array(n).fill(null));
 const set=(x,y,v)=>{if(x>=0&&y>=0&&x<n&&y<n)m[y][x]=v?1:0;};
 const finder=(cx,cy)=>{for(let y=-4;y<=4;y++)for(let x=-4;x<=4;x++){const d=Math.max(Math.abs(x),Math.abs(y));set(cx+x,cy+y,d!==2&&d!==4);}};
 finder(3,3);finder(n-4,3);finder(3,n-4);
 for(let i=8;i<n-8;i++){set(i,6,i%2===0);set(6,i,i%2===0);}
 for(let y=-2;y<=2;y++)for(let x=-2;x<=2;x++)set(22+x,22+y,Math.max(Math.abs(x),Math.abs(y))!==1);
 // BCH format field for error correction L and mask 0.
 let fmt=8,rest=fmt;for(let i=0;i<10;i++)rest=(rest<<1)^(((rest>>>9)&1)*0x537);
 fmt=((fmt<<10)|rest)^0x5412;
 const bit=i=>(fmt>>>i)&1;
 for(let i=0;i<=5;i++)set(8,i,bit(i));set(8,7,bit(6));set(8,8,bit(7));set(7,8,bit(8));
 for(let i=9;i<15;i++)set(14-i,8,bit(i));
 for(let i=0;i<8;i++)set(n-1-i,8,bit(i));for(let i=8;i<15;i++)set(8,n-15+i,bit(i));set(8,n-8,1);
 let cursor=0;
 for(let right=n-1;right>=1;right-=2){if(right===6)right=5;for(let j=0;j<n;j++){const y=((right+1)&2)===0?n-1-j:j;for(let dx=0;dx<2;dx++){const x=right-dx;if(m[y][x]===null){set(x,y,(payload[cursor++]||0)^((x+y)%2===0?1:0));}}}}
 if(cursor!==567)throw Error('QR module count mismatch');
 return m;
}
function invoiceQrMarkup(id){
 const value='APARTANO:'+String(id);
 if(new TextEncoder().encode(value).length>53)return '';
 const matrix=idealInvoiceQr(value);
 const modules=matrix.map((row,y)=>row.map((v,x)=>v?'M'+(x+4)+' '+(y+4)+'h1v1h-1z':'').join('')).join('');
 return '<div class="ideal-invoice-qr"><svg xmlns="http://www.w3.org/2000/svg" width="112" height="112" viewBox="0 0 37 37" role="img" aria-label="شناسه صورتحساب" shape-rendering="crispEdges"><rect width="37" height="37" fill="white"/><path d="'+modules+'" fill="black"/></svg><p>شناسه سند؛ بدون اطلاعات شخصی</p></div>';
}
function invoicePrintUnit(e){
 const snapshot=e.print_unit;
 if(!snapshot||typeof snapshot.number!=='string'||!snapshot.number)return unit(e.unit);
 return 'واحد '+esc(snapshot.number.replace(/[0-9]/g,x=>fmt(Number(x))))+
  (snapshot.block?' · بلوک '+esc(snapshot.block):'')+(snapshot.floor?' · '+esc(snapshot.floor):'');
}
function printInvoice(b,e,thermal){
 const p=e.print_profile||b.print_profile||{},role=e.role==='owner'?'مالک':'ساکن',paid=total(activePayments(e.id));
 return '<article class="ideal-print '+(thermal?'ideal-thermal':'ideal-official')+'"><header><strong>آپارتانو · صورتحساب ساختمان</strong><h2>'+esc(e.print_building||b.name)+'</h2></header><p>'+esc(p.issuer||'مدیریت ساختمان')+'</p>'+
 (p.address?'<p>نشانی: '+esc(p.address)+'</p>':'')+(p.registration?'<p>شناسه ثبتی: '+esc(p.registration)+'</p>':'')+(p.phone?'<p>تماس: '+esc(p.phone)+'</p>':'')+
 '<h3>'+esc(e.title)+' · '+invoicePrintUnit(e)+'</h3><p>شماره '+fmt(e.number)+' · حساب '+role+'</p><p>'+date(e.at)+'</p>'+
 '<table><tbody><tr><th>مبلغ اولیه</th><td>'+money(e.amount)+'</td></tr><tr><th>مبلغ اصلاح‌شده</th><td>'+money(invoiceGross(e))+'</td></tr><tr><th>پرداخت ثبت‌شده</th><td>'+money(paid)+'</td></tr><tr><th>پیش‌پرداخت مصرفی</th><td>'+money(appliedAdvance(e.id))+'</td></tr><tr><th>مانده</th><td>'+money(left(e))+'</td></tr></tbody></table>'+
 adjustmentBreakdown(e)+rentalBreakdown(e)+meterBreakdown(e)+payments(e.id).map(receipt).join('')+'<p>شناسه سند: <span dir="ltr">'+esc(e.id)+'</span></p>'+invoiceQrMarkup(e.id)+'<p>'+esc(p.footer||'')+'</p>'+
 (thermal?'':'<div class="ideal-signatures"><div>محل مهر ساختمان</div><div>محل امضای صادرکننده</div></div>')+(guest?'<p>نمونه آزمایشی، فاقد اعتبار مالی</p>':'')+'</article>';
}
// PDF objects contain only ASCII syntax and JPEG image streams. No data leaves this device.
function idealPdfBytes(pages){
 if(!Array.isArray(pages)||!pages.length||pages.length>80)throw Error('تعداد صفحات PDF نامعتبر است.');
 const encoder=new TextEncoder(),chunks=[],offsets=[0];let length=0;
 const append=value=>{const bytes=typeof value==='string'?encoder.encode(value):value;chunks.push(bytes);length+=bytes.length;};
 const object=(id,value)=>{offsets[id]=length;append(id+' 0 obj\n');for(const part of value)append(part);append('\nendobj\n');};
 append('%PDF-1.4\n%');append(new Uint8Array([226,227,207,211,10]));
 object(1,['<< /Type /Catalog /Pages 2 0 R >>']);
 object(2,['<< /Type /Pages /Count '+pages.length+' /Kids [ '+pages.map((_,i)=>(3+i*3)+' 0 R').join(' ')+' ] >>']);
 for(const [i,p] of pages.entries()){
  const {jpeg,width,height,ptWidth,ptHeight}=p;
  if(!(jpeg instanceof Uint8Array)||jpeg.length<4||jpeg[0]!==255||jpeg[1]!==216||jpeg.at(-2)!==255||jpeg.at(-1)!==217||![width,height].every(x=>Number.isSafeInteger(x)&&x>0&&x<=4000)||![ptWidth,ptHeight].every(x=>Number.isFinite(x)&&x>0&&x<2000))throw Error('صفحه PDF نامعتبر است.');
  const id=3+i*3,w=ptWidth.toFixed(2),h=ptHeight.toFixed(2);
  object(id,['<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '+w+' '+h+'] /Resources << /XObject << /Im0 '+(id+1)+' 0 R >> >> /Contents '+(id+2)+' 0 R >>']);
  object(id+1,['<< /Type /XObject /Subtype /Image /Width '+width+' /Height '+height+' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '+jpeg.length+' >>\nstream\n',jpeg,'\nendstream']);
  const draw='q\n'+w+' 0 0 '+h+' 0 0 cm\n/Im0 Do\nQ\n';
  object(id+2,['<< /Length '+encoder.encode(draw).length+' >>\nstream\n',draw,'endstream']);
  if(length>40*1024*1024)throw Error('حجم PDF زیاد است؛ گزارش کوتاه‌تری انتخاب کنید.');
 }
 const xref=length,count=3+pages.length*3;
 append('xref\n0 '+count+'\n0000000000 65535 f \n');
 for(let i=1;i<count;i++)append(String(offsets[i]).padStart(10,'0')+' 00000 n \n');
 append('trailer\n<< /Size '+count+' /Root 1 0 R >>\nstartxref\n'+xref+'\n%%EOF\n');
 const out=new Uint8Array(length);let at=0;for(const chunk of chunks){out.set(chunk,at);at+=chunk.length;}return out;
}
function pdfWrap(ctx,text,width){
 const lines=[];let line='';
 for(const word of String(text).replace(/\s+/g,' ').trim().split(' ')){
  if(!word)continue;
  const candidate=line?line+' '+word:word;
  if(ctx.measureText(candidate).width<=width){line=candidate;continue;}
  if(line){lines.push(line);line='';}
  if(ctx.measureText(word).width<=width){line=word;continue;}
  for(const char of Array.from(word)){const next=line+char;if(line&&ctx.measureText(next).width>width){lines.push(line);line=char;}else line=next;}
 }
 if(line)lines.push(line);
 return lines;
}
async function idealPdfPages(lines,{thermal=false,qr='',sample=false}={}){
 const ptWidth=thermal?226.77:595.28,ptHeight=thermal?566.93:841.89;
 const margin=thermal?12:32,bodySize=thermal?10:14,headingSize=thermal?13:18;
 const pages=[];let canvas,ctx,y,pageNumber=0;
 if(document.fonts?.load){try{await document.fonts.load('14px IdealFa','آپارتانو');await document.fonts.ready;}catch{}}
 const setFont=(size,bold=false)=>{ctx.font=(bold?'700 ':'400 ')+size+'px IdealFa, Tahoma, Arial, sans-serif';};
 function begin(){
  if(pages.length>=80)throw Error('گزارش بیش از ۸۰ صفحه است.');
  canvas=document.createElement('canvas');canvas.width=Math.ceil(ptWidth*2);canvas.height=Math.ceil(ptHeight*2);
  ctx=canvas.getContext('2d',{alpha:false});if(!ctx)throw Error('ساخت PDF در این مرورگر در دسترس نیست.');
  ctx.scale(canvas.width/ptWidth,canvas.height/ptHeight);ctx.fillStyle='#ffffff';ctx.fillRect(0,0,ptWidth,ptHeight);
  ctx.direction='rtl';ctx.textAlign='right';ctx.textBaseline='top';
  ctx.fillStyle='#075e48';ctx.fillRect(0,0,ptWidth,thermal?30:42);
  setFont(thermal?12:18,true);ctx.fillStyle='#ffffff';ctx.fillText('آپارتانو',ptWidth-margin,thermal?7:10);
  y=thermal?40:54;pageNumber++;
  if(sample){setFont(bodySize,true);ctx.fillStyle='#a83c20';ctx.fillText('نمونه آزمایشی، فاقد اعتبار مالی',ptWidth-margin,y);y+=bodySize+8;}
 }
 async function finish(){
  ctx.fillStyle='#476158';setFont(thermal?9:10);ctx.fillText('صفحه '+fmt(pageNumber),ptWidth-margin,ptHeight-margin-10);
  const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',0.94));
  if(!blob)throw Error('تبدیل تصویر صفحه ناموفق بود.');
  pages.push({jpeg:new Uint8Array(await blob.arrayBuffer()),width:canvas.width,height:canvas.height,ptWidth,ptHeight});
  canvas.width=1;canvas.height=1;
 }
 begin();
 for(const entry of lines){
  const size=entry.heading?headingSize:bodySize;
  setFont(size,!!entry.heading);
  const wrapped=pdfWrap(ctx,entry.text,ptWidth-margin*2);
  for(const line of wrapped){
   if(y+size*1.7>ptHeight-margin-20){await finish();begin();setFont(size,!!entry.heading);}
   ctx.fillStyle=entry.heading?'#075e48':'#1d2925';
   ctx.fillText(line,ptWidth-margin,y);y+=size*1.55;
  }
  y+=entry.heading?6:3;
 }
 if(qr&&new TextEncoder().encode(qr).length<=53){
  const matrix=idealInvoiceQr(qr),scale=thermal?3:4,side=37*scale;
  if(y+side+16>ptHeight-margin-20){await finish();begin();}
  const x=ptWidth-margin-side;
  ctx.fillStyle='#ffffff';ctx.fillRect(x,y,side,side);
  ctx.fillStyle='#000000';matrix.forEach((row,j)=>row.forEach((v,i)=>{if(v)ctx.fillRect(x+(i+4)*scale,y+(j+4)*scale,scale,scale);}));
 }
 await finish();return pages;
}
let unitPdfBusy=false;
async function downloadPdf(target){
 if(busy||unitPdfBusy||staffOnly())return;
 const b=current(),article=root.querySelector('article.ideal-print');
 if(!b||!article)return error(Error('ابتدا پیش‌نمایش سند را باز کنید.'));
 const isUnitStatement=page==='unit_statement_print';
 const unitSelection=isUnitStatement?article.dataset:null;
 const selectedUnit=unitSelection&&b.units.find(u=>String(u.id)===unitSelection.target);
 if(isUnitStatement&&(!canManage()||!article.hasAttribute('data-unit-statement-print')||!selectedUnit||target))return;
 const period=page==='finance_print'?selectedFinancePeriod():'';
 if(period&&!canManage())return;
 const invoice=target?b.events.find(e=>e.id===target&&e.type==='invoice'):null;
 if(target&&!invoice)return error(Error('صورتحساب مجاز یافت نشد.'));
 if(isUnitStatement)unitPdfBusy=true;else busy=true;
 const validView=()=>!isUnitStatement||(page==='unit_statement_print'&&root.contains(article)&&current()===b&&canManage());
 const status=root.querySelector('[role=alert]');if(status)status.textContent='در حال ساخت فایل PDF…';
 try{
  let lines;
  if(invoice){
   lines=Array.from(article.querySelectorAll('header strong,h2,h3,h4,p,tr,.ideal-signatures>div')).map(el=>({heading:/^H[2-4]$/.test(el.tagName),text:el.tagName==='TR'?Array.from(el.cells,c=>c.textContent.trim()).join(' · '):el.textContent.trim()})).filter(el=>el.text);
  }else{
   lines=[{heading:true,text:isUnitStatement?'کارت حساب واحد':'گزارش مالی '+b.name+(period?' | بازهٔ گزارش '+financePeriodLabel(period)+' به وقت تهران':'')},{text:date(Date.now())}];
   const sheets=isUnitStatement?unitStatementSheets(b,selectedUnit,unitSelection.period,[unitSelection.from,unitSelection.to]):period?financePeriodSheets(b,period):exportSheets(b);
   for(const sheet of sheets){
    lines.push({heading:true,text:sheet.name});
    const [headers,...rows]=sheet.rows;
    if(!rows.length)lines.push({text:'رکوردی ثبت نشده است.'});
    rows.forEach((row,i)=>lines.push({text:fmt(i+1)+' · '+row.map((v,j)=>headers[j]+': '+(typeof v==='number'?fmt(v):String(v??''))).join(' | ')}));
   }
  }
  if(lines.length>10000)throw Error('گزارش بیش از حد بزرگ است.');
  const pages=await idealPdfPages(lines,{thermal:page==='print_thermal',qr:invoice?'APARTANO:'+invoice.id:'',sample:guest});
  if(!validView())return;
  const blob=new Blob([idealPdfBytes(pages)],{type:'application/pdf'}),href=URL.createObjectURL(blob),a=document.createElement('a');
  a.href=href;a.download='apartano-'+(guest?'sample-':'')+(invoice?'invoice-'+String(invoice.number):isUnitStatement?'unit-statement-'+reportFileDate(''):period?'finance-'+reportFileDate(period):'report')+'.pdf';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(href),30000);
  if(status)status.textContent='فایل PDF آماده شد.';
 }catch(err){if(validView())error(err)}finally{if(isUnitStatement)unitPdfBusy=false;else busy=false;}
}
function printReport(b,period=''){
 return '<article class="ideal-print ideal-official"><h2>گزارش مالی '+esc(b.name)+'</h2><p>'+date(Date.now())+'</p>'+
 (period?'<p>بازهٔ گزارش به وقت تهران: <bdi>'+financePeriodLabel(period)+'</bdi></p>':'')+(period?financePeriodSheets(b,period):exportSheets(b)).map(sheet=>'<section><h3>'+esc(sheet.name)+'</h3><table><tbody>'+sheet.rows.map((r,i)=>'<tr>'+r.map(v=>'<'+(i===0?'th':'td')+'>'+esc(typeof v==='number'?fmt(v):v)+'</'+(i===0?'th':'td')+'>').join('')+'</tr>').join('')+'</tbody></table></section>').join('')+(guest?'<p>نمونه آزمایشی، فاقد اعتبار مالی</p>':'')+'</article>';
}
function fundState(b){
 const funds=new Map([['default',{id:'default',title:'صندوق اصلی',kind:'cash',opening:0,balance:0}]]);
 for(const e of b.events){
  if(e.type==='fund_create')funds.set(e.id,{id:e.id,title:e.title,kind:e.kind,opening:e.amount,balance:e.amount});
  if(['payment','expense','purchase_doc','sale_doc','advance_deposit'].includes(e.type)){const f=funds.get(e.fund||'default');if(f)f.balance+=(['payment','sale_doc','advance_deposit'].includes(e.type)?1:-1)*e.amount;}
  if(e.type==='financial_reverse'&&Number.isFinite(e.cash_delta)){const f=funds.get(e.fund);if(f)f.balance+=e.cash_delta;}
  if(e.type==='fund_transfer'){const from=funds.get(e.from),to=funds.get(e.to);if(from&&to){from.balance-=e.amount;to.balance+=e.amount;}}
 }
 return funds;
}
const fundOptions=b=>Array.from(fundState(b).values(),f=>'<option value="'+esc(f.id)+'">'+esc(f.title)+'</option>').join('');
const fundName=(b,id)=>fundState(b).get(id||'default')?.title||'صندوق نامشخص';
function fundForm(b,type){
 if(type==='fund_create')return '<form><label>نام صندوق<input name="title" required maxlength="160"></label><label>نوع<select name="kind"><option value="cash">نقدی</option><option value="bank">بانکی</option></select></label><label>مانده اولیه (تومان)<input name="amount" inputmode="numeric" value="0" required></label><button>ایجاد صندوق</button></form>';
 return '<form><label>صندوق مبدا<select name="from">'+fundOptions(b)+'</select></label><label>صندوق مقصد<select name="to">'+fundOptions(b)+'</select></label><label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><label>توضیح<input name="title" maxlength="160"></label><button>ثبت انتقال وجه</button></form>';
}
function fundReconcileForm(b){
 return '<form><label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>موجودی واقعی به تومان<input name="actual" inputmode="numeric" required></label><label>توضیح مغایرت<textarea name="reason" maxlength="500"></textarea></label><p>این گزارش موجودی ثبت‌شده را تغییر نمی‌دهد.</p><button>ثبت تطبیق حساب</button></form>';
}
function fundView(b){
 const funds=Array.from(fundState(b).values());
 const balances=funds.map(f=>row(esc(f.title)+' · '+money(f.balance),
  '<p>نوع: '+(f.kind==='bank'?'بانکی':'نقدی')+'</p><p>مانده اولیه: '+money(f.opening)+'</p><p>مانده جاری: '+money(f.balance)+'</p>')).join('');
 const reconciliations=b.events.filter(e=>e.type==='fund_reconcile').reverse().map(e=>
  row(esc(fundName(b,e.fund))+' · مغایرت '+money(e.difference),
   '<p>ثبت‌شده: '+money(e.expected)+' · واقعی: '+money(e.actual)+'</p><p>'+esc(e.reason)+' · '+date(e.at)+'</p>')).join('');
 const transfers=b.events.filter(e=>e.type==='fund_transfer').reverse().map(e=>
  row(esc(fundName(b,e.from))+' به '+esc(fundName(b,e.to))+' · '+money(e.amount),
   '<p>'+esc(e.title||'')+'</p><p>'+date(e.at)+'</p>')).join('');
 return '<div class="ideal-fund-overview"><span>مانده کل صندوق‌ها</span><strong>'+money(funds.reduce((sum,f)=>sum+f.balance,0))+'</strong></div>'+
  button('fund_create','صندوق جدید')+button('fund_transfer','انتقال بین صندوق‌ها')+button('fund_reconcile','تطبیق موجودی صندوق')+
  '<section class="ideal-record-grid" aria-label="مانده صندوق‌ها">'+balances+'</section>'+
  '<h3 id="ideal-fund-reconciliation-title">سوابق تطبیق</h3><section class="ideal-record-grid" aria-labelledby="ideal-fund-reconciliation-title">'+
  (reconciliations||'<p>تطبیقی ثبت نشده است.</p>')+'</section>'+
  '<h3 id="ideal-fund-transfers-title">انتقال‌های ثبت‌شده</h3><section class="ideal-record-grid" aria-labelledby="ideal-fund-transfers-title">'+
  (transfers||'<p>انتقالی ثبت نشده است.</p>')+'</section>';
}
const financeCategories={utilities:'آب، برق و گاز',maintenance:'تعمیرات',cleaning:'نظافت',staff:'حقوق و دستمزد',insurance:'بیمه',supplies:'ملزومات',other:'سایر'};
const categoryOptions=()=>Object.entries(financeCategories).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('');
let financeMonth=tehranIsoDate().slice(0,7),financeAnnual=false,financeCalendar='jalali';
let [financeYear,financeJalaliMonth]=tehranJalaliToday().split('/').map(Number);
const legacyBudgetNote='بودجه‌های میلادی به این بازهٔ شمسی منتقل نشده‌اند. برای دیدن آن‌ها بازهٔ قبلی را انتخاب کنید.';
const budgetReportNote='خط تیره یعنی بودجه ثبت نشده است. در گزارش سالانه فقط بودجهٔ ماه‌های ثبت‌شده جمع می‌شود.';
function financeJalaliBounds(period){
 const match=/^j-(1[345]\d{2})(?:-(0[1-9]|1[0-2]))?$/.exec(period);
 if(!match)return null;
 const year=Number(match[1]),first=Number(match[2]||1),last=Number(match[2]||12);
 if(year>1578)return null;
 return [jalaliToIso(year+'/'+first+'/1'),jalaliToIso(year+'/'+last+'/'+jalaliMonthGrid(year,last).length)];
}
function financePeriodLabel(period){
 const bounds=financeJalaliBounds(period);
 return bounds?bounds.map(jalaliDisplay).join(' تا '):historicalPeriodLabel(period);
}
function financeEventDay(e){
 // Explicit document dates are local dates; timestamped entries are instants.
 if(typeof e.on==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(e.on))return e.on;
 if(typeof e.at!=='string'||!/(?:Z|[+-]\d{2}:\d{2})$/i.test(e.at))return '';
 const instant=new Date(e.at);
 return Number.isFinite(instant.getTime())?tehranIsoDate(instant):'';
}
function selectedFinancePeriod(){
 if(!guest&&financeCalendar==='legacy')return financeAnnual?financeMonth.slice(0,4):financeMonth;
 return 'j-'+financeYear+(financeAnnual?'':'-'+String(financeJalaliMonth).padStart(2,'0'));
}
function financeMovement(e){
 const category=Object.hasOwn(financeCategories,e.category)?e.category:'other';
 const labels={expense:'هزینه',purchase_doc:'خرید',payment:'دریافت',sale_doc:'فروش',advance_deposit:'پیش‌پرداخت'};
 if(e.type==='financial_reverse'&&Number.isSafeInteger(e.cash_delta)&&e.cash_delta!==0){
  return {label:'سند معکوس',category,income:Math.min(0,e.cash_delta),expense:-Math.max(0,e.cash_delta)};
 }
 if(!Object.hasOwn(labels,e.type)||!Number.isSafeInteger(e.amount))return null;
 const isExpense=e.type==='expense'||e.type==='purchase_doc';
 return {label:labels[e.type],category,income:isExpense?0:e.amount,expense:isExpense?e.amount:0};
}
function financeReport(b,period,includeMovements=false){
 const bounds=financeJalaliBounds(period),budgets=new Map(),spent=new Map(),movements=[];let income=0;
 for(const e of b.events){
  if(e.type==='budget_save'){
   if(typeof e.period==='string'&&(e.period===period||e.period.startsWith(period+'-'))&&Object.hasOwn(financeCategories,e.category)&&Number.isSafeInteger(e.amount))budgets.set(e.period+':'+e.category,e.amount);
   continue;
  }
  const day=financeEventDay(e);
  if(bounds?day<bounds[0]||day>bounds[1]:!day.startsWith(period))continue;
  const movement=financeMovement(e);
  if(!movement)continue;
  income+=movement.income;
  if(movement.expense)spent.set(movement.category,(spent.get(movement.category)||0)+movement.expense);
  if(includeMovements)movements.push({...movement,day,title:e.title||''});
 }
 const rows=Object.entries(financeCategories).map(([category,label])=>{
  const planned=Array.from(budgets.entries()).filter(([k])=>k.endsWith(':'+category));
  const budget=bounds&&!planned.length?null:planned.reduce((s,[,v])=>s+v,0),actual=spent.get(category)||0;
  return {label,budget,actual,remaining:budget===null?null:budget-actual};
 });
 return {rows,income,expense:rows.reduce((s,r)=>s+r.actual,0),movements};
}
function financePeriodSheets(b,period){
 const r=financeReport(b,period,true);
 return [
  {name:'خلاصه دوره',rows:[['عنوان','مقدار'],['بازهٔ شمسی به وقت تهران',financePeriodLabel(period)],['ساختمان',b.name],['دریافتی (تومان)',r.income],['پرداختی (تومان)',r.expense],['خالص (تومان)',r.income-r.expense]]},
  {name:'بودجه و هزینه',rows:[['دسته','بودجه (تومان)','هزینه (تومان)','مانده بودجه (تومان)'],...r.rows.map(row=>[row.label,row.budget??'—',row.actual,row.remaining??'—']),...(period.startsWith('j-')?(guest?[[budgetReportNote]]:[[budgetReportNote],[legacyBudgetNote]]):[])]},
  {name:'گردش دوره',rows:[['تاریخ شمسی','نوع','عنوان','دریافتی (تومان)','پرداختی (تومان)'],...r.movements.slice().reverse().map(m=>[isoToJalali(m.day),m.label,m.title,m.income,m.expense])]},
 ];
}
function tehranIsoDate(at=new Date()){
 const formatter=tehranIsoDate.formatter??=new Intl.DateTimeFormat('en-CA-u-ca-gregory-nu-latn',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'});
 const parts=formatter.formatToParts(at);
 const p=Object.fromEntries(parts.map(({type,value})=>[type,value]));
 return p.year+'-'+p.month+'-'+p.day;
}
function recurringCycle(start,today,calendar){
 if(calendar==='persian'){
  const first=isoToJalali(start),current=isoToJalali(today);
  if(!first||!current)return null;
  const [year,month]=current.split('/').map(Number),period='j-'+current.slice(0,7).replace('/','-');
  if(!financeJalaliBounds(period))return null;
  const day=Math.min(Number(first.slice(8,10)),jalaliMonthGrid(year,month).length);
  const due=jalaliToIso(year+'/'+month+'/'+day);
  return {period,due,eligible:today>=start&&today>=due};
 }
 const period=today.slice(0,7);
 const last=new Date(Date.UTC(Number(period.slice(0,4)),Number(period.slice(5,7)),0)).getUTCDate();
 const due=period+'-'+String(Math.min(Number(start.slice(8,10)),last)).padStart(2,'0');
 return {period,due,eligible:today>=start&&today>=due};
}
function recurringView(b,today=tehranIsoDate()){
 const rules=b.events.filter(e=>e.type==='recurring_save'),stopped=new Set(b.events.filter(e=>e.type==='recurring_stop').map(e=>e.target));
 return button('recurring_save','تعریف برنامه ماهانه')+'<p>برنامه‌های تازه بر اساس ماه شمسی و ساعت تهران‌اند. برنامه‌های قبلی، دورهٔ خودشان را حفظ می‌کنند. صدور فقط با تأیید مدیر انجام می‌شود.</p>'+
 (rules.map(r=>{
 const cycle=recurringCycle(r.on,today,r.calendar),history=b.events.filter(e=>e.type==='recurring_run'&&e.target===r.id),
 done=history.some(e=>e.period===cycle?.period),active=!stopped.has(r.id);
 const state=!active?'متوقف':done?'این ماه ثبت شد':!cycle?'تاریخ خارج از بازهٔ تقویم':today<r.on?'هنوز شروع نشده':cycle.eligible?'آمادهٔ ثبت':'هنوز سررسید نشده';
 const due=cycle&&active&&today>=r.on?' · سررسید این دوره: '+jalaliDisplay(cycle.due):'';
 const run=active&&!done&&cycle?.eligible?'<button type="button" data-page="recurring_run" data-target="'+esc(r.id)+'" data-period="'+esc(cycle.period)+'"'+managerWriteAttributes('recurring_run')+'>ثبت دوره جاری</button>':'';
 return row(esc(r.title)+' · '+({charge:'شارژ',expense:'هزینه',repair:'سرویس'}[r.kind]||''),'<p>شروع: '+jalaliDisplay(r.on)+' · '+(r.calendar==='persian'?'ماه شمسی':'دورهٔ قبلی (میلادی)')+' · '+state+due+'</p>'+
 run+(active?button('recurring_stop','توقف برنامه',r.id):'')+
 history.map(e=>'<p>دوره '+financePeriodLabel(e.period)+' · '+fmt(e.documents.length)+' سند</p>').join(''));}).join('')||'<p>برنامه‌ای ثبت نشده است.</p>');
}
function recurringForm(b){
 const options=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 return '<form><input type="hidden" name="calendar" value="persian"><p>سررسید ماهانه بر اساس تقویم شمسی است.</p><label>عنوان<input name="title" maxlength="160" required></label><label>نوع برنامه<select name="kind" data-recurring-kind><option value="charge">صدور شارژ</option><option value="expense">هزینه پرداخت‌شده</option><option value="repair">درخواست سرویس</option></select></label><label>تاریخ اولین سررسید<input type="date" name="on" value="'+tehranIsoDate()+'" required></label>'+
 '<section data-recurring-panel="charge"><label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>روش<select name="charge_method">'+Object.entries(chargeMethods).map(([k,v])=>'<option value="'+k+'">'+esc(v)+'</option>').join('')+'</select></label><label>واحد خالی<select name="vacancy"><option value="include">طبق فرمول</option><option value="exclude">معاف</option></select></label>'+Object.entries(rateLabels).map(([k,v])=>'<label data-charge-rate="'+k+'" '+(k==='fixed'?'':'hidden')+'>'+esc(v)+'<input name="rate_'+k+'" inputmode="numeric" value="0"></label>').join('')+'</section>'+
 '<section data-recurring-panel="expense" hidden><label>مبلغ<input name="amount" inputmode="numeric" disabled></label><label>صندوق<select name="fund" disabled>'+fundOptions(b)+'</select></label><label>دسته<select name="category" disabled>'+categoryOptions()+'</select></label></section>'+
 '<section data-recurring-panel="repair" hidden><label>واحد مرتبط<select name="unit" disabled>'+options+'</select></label><label>شرح سرویس<textarea name="body" disabled></textarea></label></section><button>ثبت برنامه</button></form>';
}
const financeOption=(value,title,current)=>'<option value="'+value+'"'+(value===current?' selected':'')+'>'+title+'</option>';
function financeYearOptions(){
 const now=Number(tehranJalaliToday().slice(0,4)),end=Math.min(1578,now+5);
 return Array.from({length:end-1300+1},(_,i)=>end-i).map(y=>financeOption(y,fmt(y).replace(/[,٬]/g,''),financeYear)).join('');
}
const financeMonthOptions=()=>jalaliMonths.map((m,i)=>financeOption(i+1,m,financeJalaliMonth)).join('');
function financeView(b){
 const period=selectedFinancePeriod(),report=financeReport(b,period),solar=guest||financeCalendar==='jalali',option=financeOption;
 const periodControls=solar?'<label>سال شمسی<select data-finance-jyear>'+financeYearOptions()+'</select></label>'+
 (!financeAnnual?'<label>ماه شمسی<select data-finance-jmonth>'+financeMonthOptions()+'</select></label>':''):
 '<form data-legacy-report-period><p>برای پیدا کردن یک بازهٔ قبلی، یکی از روزهای داخل آن را از تقویم شمسی انتخاب کنید. مرزهای گزارش و بودجهٔ قبلی تغییر نمی‌کند.</p>'+
 '<label>انتخاب روز از بازهٔ قبلی (شمسی)<input type="date" name="legacy_anchor" value="'+esc(financeMonth)+'-01" required></label><button type="submit">نمایش بازهٔ قبلی</button></form>';
 return button('budget_save','تعیین بودجه')+button('purchase_doc','ثبت فاکتور خرید')+button('sale_doc','ثبت فاکتور فروش')+
 '<h3>عملکرد مالی</h3>'+(guest?'':'<label>تقویم گزارش<select data-finance-calendar>'+option('jalali','شمسی',financeCalendar)+option('legacy','بازه‌های قبلی و بودجه‌های میلادی',financeCalendar)+'</select></label>')+
 '<label>نوع گزارش<select data-finance-annual>'+option('month','ماهانه',financeAnnual?'year':'month')+option('year','سالانه',financeAnnual?'year':'month')+'</select></label>'+periodControls+
 '<p>بازهٔ گزارش به وقت تهران: <bdi>'+financePeriodLabel(period)+'</bdi></p>'+
 '<dl class="ideal-finance-metrics" aria-label="خلاصه عملکرد مالی">'+[['دریافتی واقعی',report.income],['پرداختی واقعی',report.expense],['خالص جریان نقد',report.income-report.expense]].map(([label,amount])=>'<div><dt>'+label+'</dt><dd>'+money(amount)+'</dd></div>').join('')+'</dl>'+
 button('export_period_xlsx','دانلود Excel دوره انتخابی')+button('finance_print','پیش‌نمایش PDF دوره انتخابی')+
 '<h3>بودجه در برابر هزینه واقعی</h3>'+(solar?'<p>'+budgetReportNote+'</p>'+(guest?'':'<p>'+legacyBudgetNote+'</p>'):'')+
 report.rows.map(r=>row(esc(r.label)+' · مانده '+(r.remaining===null?'—':money(r.remaining)),'<p>بودجه '+(r.budget===null?'ثبت نشده':money(r.budget))+' · هزینه واقعی '+money(r.actual)+'</p>')).join('')+
 '<h3>اسناد خرید و فروش</h3>'+(b.events.filter(e=>['purchase_doc','sale_doc'].includes(e.type)).slice().reverse().map(e=>row((e.type==='purchase_doc'?'خرید':'فروش')+' · '+esc(e.title)+' · '+money(e.amount),'<p>شماره سند '+esc(e.reference)+' · طرف حساب '+esc(e.party)+' · '+jalaliDisplay(e.on)+'</p><p>صندوق '+esc(fundName(b,e.fund))+'</p>'+e.lines.map(l=>'<p>'+esc(l.title)+' · '+fmt(l.qty)+' × '+money(l.price)+' = '+money(l.amount)+'</p>').join('')+(e.has_image&&canManage()?button('attachment_view','تصویر فاکتور خرید',e.id):''))).join('')||'<p>سندی ثبت نشده است.</p>');
}
function financeForm(b,type){
 if(type==='budget_save'){
  const controls=!guest&&financeCalendar==='legacy'?'<label>روز در بازهٔ بودجهٔ قبلی (شمسی)<input name="legacy_budget_day" type="date" value="'+esc(financeMonth)+'-01" aria-describedby="ideal-legacy-budget-range" required></label>'+
   '<p id="ideal-legacy-budget-range">بازهٔ بودجهٔ قبلی: <bdi data-legacy-budget-range aria-live="polite">'+historicalPeriodLabel(financeMonth)+'</bdi></p>':
   '<label>سال بودجهٔ شمسی<select name="budget_year">'+financeYearOptions()+'</select></label><label>ماه بودجهٔ شمسی<select name="budget_month">'+financeMonthOptions()+'</select></label>';
  return '<form>'+controls+'<label>دسته هزینه<select name="category">'+categoryOptions()+'</select></label><label>بودجه (تومان)<input name="amount" inputmode="numeric" required></label><p>ثبت مجدد همان ماه و دسته، بودجه جاری را تغییر می‌دهد و سابقه قبلی حفظ می‌شود.</p><button>ذخیره بودجه</button></form>';
 }

 return '<form><label>عنوان سند<input name="title" maxlength="160" required></label><label>طرف حساب<input name="party" maxlength="160" required></label><label>شماره سند<input name="reference" maxlength="100" required></label><label>تاریخ سند (میلادی)<input name="on" type="date" value="'+tehranIsoDate()+'" required></label><label>دسته<select name="category">'+categoryOptions()+'</select></label><label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>اقلام (عنوان | تعداد | قیمت واحد به تومان)<textarea name="items" rows="5" required placeholder="لامپ | ۲ | ۵۰۰۰۰"></textarea></label><p>هر قلم در یک سطر. ثبت سند به معنای تسویه نقدی/بانکی است و موجودی صندوق را تغییر می‌دهد.</p>'+(type==='purchase_doc'?imageInput(false):'')+'<button>ثبت سند تسویه‌شده</button></form>';
}
function meterState(b){
 const meters=new Map(),reads=new Map(),bills=new Map();
 for(const e of b.events){
  if(e.type==='meter_create')meters.set(e.id,{...e,current:e.reading,date:e.on});
  if(['meter_read','meter_replace'].includes(e.type)&&meters.has(e.target)){
   const m=meters.get(e.target);m.current=e.reading;m.date=e.on;
   if(e.type==='meter_read')reads.set(e.id,e);
  }
  if(e.type==='meter_bill')bills.set(e.target,e);
 }
 return {meters,reads,bills};
}
const meterKind={water:'آب',gas:'گاز',electricity:'برق'};
function meterView(b){
 const {meters,reads,bills}=meterState(b);
 return button('meter_create','تعریف کنتور جدید')+(Array.from(meters.values()).map(m=>row(esc(m.title)+' · '+(m.scope==='shared'?'مشترک':unit(m.unit)),
 '<p>'+esc(meterKind[m.kind])+' · عدد فعلی '+fmt(m.current)+' · تاریخ '+jalaliDisplay(m.date)+'</p>'+button('meter_read','ثبت قرائت',m.id)+button('meter_replace','تعویض کنتور',m.id)+
 '<h3>سوابق قرائت و قبض</h3>'+Array.from(reads.values()).filter(r=>r.target===m.id).reverse().map(r=>{
  const bill=bills.get(r.id);
  return row(jalaliDisplay(r.on)+' · مصرف '+fmt(r.consumption),'<p>از '+fmt(r.previous)+' تا '+fmt(r.reading)+'</p>'+(bill?'<p>قبض صادر شد: '+money(bill.amount)+'</p>':button('meter_bill','صدور قبض',r.id)));
 }).join('')+b.events.filter(r=>r.type==='meter_replace'&&r.target===m.id).map(r=>'<p>تعویض در '+jalaliDisplay(r.on)+' · '+esc(r.title)+' · عدد جدید '+fmt(r.reading)+'</p>').join('')
 )).join('')||'<p>کنتوری تعریف نشده است.</p>');
}
function meterForm(b,type,target){
 const state=meterState(b),today=tehranIsoDate();
 const reading='<label>عدد کنتور<input name="reading" inputmode="numeric" required></label><label>تاریخ (شمسی)<input name="on" type="date" required value="'+today+'"></label>';
 if(type==='meter_create')return '<form><label>نام کنتور<input name="title" maxlength="160" required></label><label>نوع مصرف<select name="kind">'+Object.entries(meterKind).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'</select></label><label>دامنه<select name="scope"><option value="shared">مشترک ساختمان</option><option value="unit">اختصاصی واحد</option></select></label><label data-meter-unit hidden>واحد<select name="unit" disabled>'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label>'+reading+'<button>ثبت کنتور</button></form>';
 if(type==='meter_bill'){
  const r=state.reads.get(target);
  if(!r||state.bills.has(target))return '<p>قرائت قابل صدور نیست.</p>';
  return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>مصرف ثبت‌شده: '+fmt(r.consumption)+'</p><label>روش صدور<select name="billing_mode"><option value="actual">مبلغ کل قبض واقعی</option><option value="rate">نرخ هر واحد مصرف</option></select></label><label>مبلغ یا نرخ (تومان)<input name="amount" inputmode="numeric" required></label><label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><p>قبض اختصاصی برای همان واحد و قبض مشترک به‌صورت مساوی بین واحدهای ساختمان صادر می‌شود.</p><button>تأیید و صدور قبض</button></form>';
 }
 const m=state.meters.get(target);
 if(!m)return '<p>کنتور پیدا نشد.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>عدد قبلی: '+fmt(m.current)+' · '+jalaliDisplay(m.date)+'</p>'+reading+(type==='meter_replace'?'<label>علت تعویض<input name="title" required maxlength="160"></label>':'')+'<button>ثبت</button></form>';
}
const weekDays=['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
function spaceState(b){
 if(!canManage())return b.spaces||{spaces:[],bookings:[],busy:[]};
 const spaces=new Map(),bookings=new Map();
 for(const e of b.events){
  if(e.type==='space_save')spaces.set(e.space_id,e);
  if(e.type==='space_book')bookings.set(e.id,{...e,status:'pending'});
  if(['space_approve','space_reject','space_cancel'].includes(e.type)&&bookings.has(e.target)){
   const r=bookings.get(e.target);r.status={space_approve:'approved',space_reject:'rejected',space_cancel:'cancelled'}[e.type];if(e.invoice)r.invoice=e.invoice;
  }
 }
 const list=Array.from(bookings.values());
 return {spaces:Array.from(spaces.values()),bookings:list,busy:list.filter(r=>['pending','approved'].includes(r.status))};
}
function spaceView(b){
 const state=spaceState(b),manager=canManage();
 const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
 return (manager?button('space_save','تعریف مشاعات'):'')+'<h3>فضاها و زمان‌بندی</h3>'+(state.spaces.map(s=>{
  const busy=state.busy.filter(r=>r.space===s.space_id&&r.on>=today).sort((a,b)=>(a.on+a.start).localeCompare(b.on+b.start));
  return row(esc(s.title)+' · '+(s.fee?money(s.fee):'رایگان')+' · '+(s.active?'فعال':'غیرفعال'),
   '<p>ساعت '+esc(s.opens)+' تا '+esc(s.closes)+' · ظرفیت '+fmt(s.capacity)+' نفر · سقف رزرو فعال '+fmt(s.limit)+'</p><p>'+s.days.map(d=>weekDays[d]).join('، ')+'</p>'+
   (manager?button('space_save','ویرایش فضا',s.space_id):'')+(s.active?button('space_book','درخواست رزرو',s.space_id):'')+
   '<h4>بازه‌های رزرو شده</h4>'+(busy.map(r=>'<p>'+jalaliDisplay(r.on)+' · '+esc(r.start)+' تا '+esc(r.end)+'</p>').join('')||'<p>بازه‌ای ثبت نشده است.</p>'));
 }).join('')||'<p>فضایی تعریف نشده است.</p>')+
 '<h3>درخواست‌های رزرو</h3>'+(state.bookings.slice().reverse().map(r=>row(esc(r.title)+' · '+jalaliDisplay(r.on)+' · '+({pending:'در انتظار بررسی',approved:'تأیید شده',rejected:'رد شده',reversed:'برگشت‌خورده',cancelled:'لغو شده'}[r.status]),
 '<p>'+esc(r.start)+' تا '+esc(r.end)+' · '+fmt(r.guests)+' نفر · '+money(r.fee)+'</p><p>'+unit(r.unit)+' · '+(r.role==='owner'?'مالک':'ساکن')+'</p>'+
 (r.invoice?'<p>هزینه در صورتحساب واحد ثبت شده است.</p>'+button('list','مشاهده صورتحساب‌ها'):'')+
 (manager&&r.status==='pending'?button('space_approve','تأیید رزرو',r.id)+button('space_reject','رد رزرو',r.id):'')+
 (r.on>=today&&(r.status==='pending'||r.status==='approved'&&!r.fee)?button('space_cancel','لغو رزرو',r.id):'')
 )).join('')||'<p>درخواستی ثبت نشده است.</p>');
}
function spaceForm(b,type,target){
 const state=spaceState(b),s=state.spaces.find(x=>x.space_id===target);
 if(type==='space_save'){
  if(target&&!s)return '<p>فضا پیدا نشد.</p>';
  const days=s?.days||[0,1,2,3,4,5,6];
  return '<form><input type="hidden" name="target" value="'+esc(target||'')+'"><label>نام فضا<input name="title" maxlength="160" required value="'+esc(s?.title||'')+'"></label><label>شروع ساعت مجاز<input name="opens" type="time" required value="'+esc(s?.opens||'08:00')+'"></label><label>پایان ساعت مجاز<input name="closes" type="time" required value="'+esc(s?.closes||'22:00')+'"></label><fieldset><legend>روزهای مجاز</legend>'+weekDays.map((d,i)=>'<label><input type="checkbox" name="days" value="'+i+'" '+(days.includes(i)?'checked':'')+'>'+d+'</label>').join('')+'</fieldset><label>ظرفیت نفر<input name="capacity" inputmode="numeric" required value="'+esc(s?.capacity??10)+'"></label><label>سقف رزرو فعال هر واحد<input name="limit" inputmode="numeric" required value="'+esc(s?.limit??2)+'"></label><label>هزینه هر رزرو (تومان؛ صفر رایگان)<input name="fee" inputmode="numeric" required value="'+esc(s?.fee??0)+'"></label><label><input type="checkbox" name="active" '+(s?.active===false?'':'checked')+'>فضا فعال باشد</label><button>ذخیره تنظیمات مشاعات</button></form>';
 }
 if(!s||!s.active)return '<p>فضای فعال پیدا نشد.</p>';
 const options=b.units.flatMap(u=>(canManage()?['owner','resident']:(u.roles||[])).map(role=>'<option value="'+esc(u.id+':'+role)+'">'+unit(u.id)+' · '+(role==='owner'?'مالک':'ساکن')+'</option>')).join('');
 if(!options)return '<p>حساب واحد برای رزرو در دسترس نیست.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+esc(s.title)+' · '+money(s.fee)+' برای هر رزرو</p><label>حساب واحد<select name="booking_account" required>'+options+'</select></label><label>تاریخ رزرو (شمسی)<input name="on" type="date" required></label><label>ساعت شروع (تهران)<input name="start" type="time" required value="'+esc(s.opens)+'"></label><label>ساعت پایان (تهران)<input name="end" type="time" required></label><label>تعداد نفرات<input name="guests" inputmode="numeric" required value="1"></label><p>رزرو پس از تأیید مدیر قطعی می‌شود. در صورت پولی بودن، هزینه در حساب واحد ثبت می‌شود و پرداخت آنلاین لازم نیست.</p><button>ارسال درخواست رزرو</button></form>';
}
function notificationView(b){
 const notices=b.notifications||[];
 return '<p>اعلان‌های خوانده‌نشده: '+fmt(notices.filter(n=>!n.read).length)+'</p>'+button('notifications','بازخوانی اعلان‌ها')+
 (canManage()?button('debt_reminder','یادآوری بدهی شارژ'):'<form><input type="hidden" name="kind" value="notice_preference"><label><input type="checkbox" name="sms" '+(b.sms_consent?'checked':'')+'>رضایت دریافت پیامک یادآوری بدهی</label><button>ذخیره تنظیمات پیامک</button></form>')+
 '<section class="ideal-record-grid" aria-label="فهرست اعلان‌ها">'+
 (notices.map(n=>row(esc(n.title)+(!n.read?'<span class="ideal-receipt-status" data-status="pending">خوانده‌نشده</span>':''),'<p>'+date(n.at)+'</p>'+button(n.page,'مشاهده جزئیات',n.target||'')+(!n.read?button('notice_read','علامت‌گذاری خوانده‌شده',n.id):''))).join('')||'<p>اعلانی وجود ندارد.</p>')+'</section>'+
 (canManage()?'<h3>صف آماده‌سازی پیامک</h3><p>سرویس ارسال هنوز متصل نیست؛ هیچ پیامکی ارسال نشده و اعتباری کسر نمی‌شود.</p>'+((b.sms_outbox||[]).map(x=>'<p>'+date(x.at)+' · '+fmt(x.count)+' گیرنده مجاز · در انتظار اتصال سرویس</p>').join('')||'<p>درخواستی ثبت نشده است.</p>'):'');
}
function debtReminderForm(b){
 const invoices=b.events.filter(e=>e.type==='invoice'&&left(e)>0);
 if(!invoices.length)return '<p>صورتحساب بدهکار وجود ندارد.</p>';
 return '<form><label>صورتحساب بدهکار<select name="target" required>'+invoices.map(e=>'<option value="'+esc(e.id)+'">'+unit(e.unit)+' · '+esc(e.title)+' · '+money(left(e))+'</option>').join('')+'</select></label><label><input type="checkbox" name="sms">آماده‌سازی پیامک برای گیرندگان دارای رضایت</label><p>اعلان داخلی فوراً ثبت می‌شود. پیامک تا اتصال سرویس ارسال نخواهد شد.</p><button>ثبت یادآوری بدهی</button></form>';
}
function messageLabel(thread){
 return unit(thread.unit)+' · '+(thread.role==='owner'?'مالک':'ساکن')+(canManage()&&thread.member?' · '+thread.member:' · مدیریت ساختمان');
}
function messageView(b){
 const threads=(b.messages||[]).slice().sort((a,b)=>b.unread-a.unread||(b.messages.at(-1)?.at||'').localeCompare(a.messages.at(-1)?.at||''));
 return '<p>گفتگوها خصوصی‌اند و بین حساب مجاز واحد و مدیر ساختمان برقرار می‌شوند.</p>'+button('messages','بازخوانی گفتگوها')+
 (threads.map(t=>row(esc(messageLabel(t))+(t.unread?' · '+fmt(t.unread)+' خوانده‌نشده':''),
 '<p>'+(t.active?'گفتگوی فعال':'عضویت پایان یافته؛ فقط تاریخچه')+'</p>'+
 '<p>'+esc(t.messages.at(-1)?.body.slice(0,100)||'هنوز پیامی ثبت نشده است.')+'</p>'+button('message_thread','باز کردن گفتگو',t.id))).join('')||'<p>هنوز حساب فعالی برای گفتگو وجود ندارد.</p>');
}
function messageThread(b,target){
 const t=(b.messages||[]).find(x=>x.id===target);
 if(!t)return '<p>گفتگو در دسترس نیست.</p>'+button('messages','بازگشت');
 return button('messages','بازگشت به گفتگوها')+button('message_refresh','بازخوانی پیام‌ها',t.id)+'<h3>'+esc(messageLabel(t))+'</h3>'+
 '<div class="ideal-message-history">'+(t.messages.map(m=>'<article class="ideal-message"><strong>'+(m.side==='manager'?'مدیر ساختمان':'عضو واحد')+'</strong><p>'+esc(m.body).replace(/\n/g,'<br>')+'</p><time>'+date(m.at)+'</time></article>').join('')||'<p>اولین پیام را ارسال کنید.</p>')+'</div>'+
 (t.active?(t.unread?button('message_read','علامت‌گذاری به‌عنوان خوانده‌شده',t.id):'')+'<form><input type="hidden" name="target" value="'+esc(t.id)+'"><label>متن پیام<textarea name="body" maxlength="3000" rows="4" required></textarea></label><button>ارسال پیام</button></form>':'<p>ارسال پیام به حساب غیرفعال ممکن نیست.</p>');
}
function rentalState(b){
 if(!canManage())return b.rentals||{assets:[],requests:[]};
 const assets=new Map(),requests=new Map();
 for(const e of b.events){
  if(e.type==='rental_asset')assets.set(e.id,e);
  if(e.type==='rental_request')requests.set(e.id,{...e,status:'pending'});
  if(['rental_approve','rental_reject'].includes(e.type)&&requests.has(e.target))requests.get(e.target).status=e.type==='rental_approve'?'approved':'rejected';
 }
 return {assets:Array.from(assets.values()),requests:Array.from(requests.values())};
}
function rentalCredits(b){
 if(!canManage())return b.rental_credits||[];
 const credits=new Map();
 for(const e of b.events.filter(e=>e.type==='rental_cycle'))for(const r of e.rows)credits.set(e.role+':'+r.unit,{unit:r.unit,role:e.role,amount:r.carry});
 return Array.from(credits.values()).filter(r=>r.amount>0);
}
const rentalCreditView=b=>rentalCredits(b).map(r=>'<p>بستانکاری اجاره · '+unit(r.unit)+' · '+(r.role==='owner'?'مالک':'ساکن')+' · '+money(r.amount)+'</p>').join('');
const rentalKind=e=>e.kind==='parking'?'پارکینگ':'انباری';
function rentalView(b){
 const state=rentalState(b);
 return (canManage()?button('rental_asset','تعریف فضای قابل اجاره'):'')+button('rental_request','درخواست اجاره')+
 '<h3>فضاهای تعریف‌شده</h3>'+(state.assets.map(a=>row(rentalKind(a)+' · '+esc(a.title),a.unit?unit(a.unit):'فضای قابل اجاره ساختمان')).join('')||'<p>فضایی ثبت نشده است.</p>')+
 '<h3>درخواست‌ها</h3>'+(state.requests.slice().reverse().map(r=>{const a=state.assets.find(x=>x.id===r.asset);return row(esc(a?.title||'فضا')+' · '+money(r.amount)+' در ماه · '+({pending:'در انتظار بررسی',approved:'تأیید شده',rejected:'رد شده',reversed:'برگشت‌خورده'}[r.status]),'<p>'+jalaliDisplay(r.start)+' تا '+jalaliDisplay(r.end)+'</p><p>'+(r.unit?unit(r.unit):'اعتبار اجاره‌دهنده')+' · '+(r.role==='owner'?'حساب مالک':'حساب ساکن')+'</p>'+(canManage()&&r.status==='pending'?button('rental_approve','تأیید درخواست',r.id)+button('rental_reject','رد درخواست',r.id):''));}).join('')||'<p>درخواستی ثبت نشده است.</p>')+
 '<h3>اعتبار منتقل‌شده</h3>'+(rentalCreditView(b)||'<p>اعتباری ثبت نشده است.</p>');
}
function rentalForm(b,type){
 const units=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 if(type==='rental_asset')return '<form><label>نوع فضا<select name="kind"><option value="parking">پارکینگ</option><option value="storage">انباری</option></select></label><label>شماره یا عنوان فضا<input name="title" required maxlength="100"></label><label>واحد مالک<select name="unit" required>'+units+'</select></label><button>ثبت فضا</button></form>';
 const state=rentalState(b);
 if(!state.assets.length)return '<p>ابتدا مدیر باید یک فضای قابل اجاره تعریف کند.</p>';
 return '<form><label>فضای موردنظر<select name="target" required>'+state.assets.map(a=>'<option value="'+esc(a.id)+'">'+rentalKind(a)+' · '+esc(a.title)+'</option>').join('')+'</select></label><label>واحد اجاره‌گیرنده<select name="unit" required>'+units+'</select></label><label>حساب هر دو طرف<select name="role"><option value="owner">مالک</option><option value="resident">ساکن</option></select></label><label>تاریخ شروع (شمسی)<input name="start" type="date" required></label><label>تاریخ پایان (شمسی، شامل روز پایان)<input name="end" type="date" required></label><label>مبلغ اجاره ماهانه (تومان)<input name="amount" inputmode="numeric" required></label><p>مبلغ پس از تأیید مدیر، به نسبت روزهای اجاره در ماه انتخاب‌شده برای صدور گروهی اعمال می‌شود.</p><button>ارسال درخواست اجاره</button></form>';
}
function checkView(b){
 const state=new Map();
 for(const e of b.events){
  if(e.type==='check_create')state.set(e.id,{...e,status:'pending'});
  if(e.check_id&&state.has(e.check_id))state.get(e.check_id).status=e.type==='check_return'?'returned':'cleared';
 }
 return button('check_create','ثبت چک جدید')+'<section class="ideal-record-grid" aria-label="فهرست چک‌ها">'+(Array.from(state.values()).reverse().map(e=>{
  const status={pending:'در انتظار وصول',cleared:'وصول شده',returned:'برگشت خورده'}[e.status];
  return row(esc(e.reference)+' · '+(e.direction==='received'?'دریافتی':'پرداختی')+' · '+money(e.amount)+' · '+status,
   '<p>بانک: '+esc(e.bank)+' · طرف حساب: '+esc(e.party)+'</p><p>صندوق: '+esc(fundName(b,e.fund))+'</p><p>سررسید: '+jalaliDisplay(e.due)+'</p><p>'+esc(e.title||'')+'</p>'+
   (e.status==='pending'?button('check_clear','ثبت وصول / پرداخت',e.id)+button('check_return','ثبت برگشت',e.id):''));
 }).join('')||'<p>چکی ثبت نشده است.</p>')+'</section>';
}
function checkForm(b,invoices){
 return '<form><label>نوع چک<select name="direction"><option value="received">دریافتی</option><option value="issued">پرداختی</option></select></label>'+
 '<label data-check-invoice>صورتحساب مرتبط<select name="target" required><option value="">انتخاب صورتحساب</option>'+invoices.filter(i=>left(i)>0).map(i=>'<option value="'+esc(i.id)+'">'+unit(i.unit)+' · '+esc(i.title)+' · '+money(left(i))+'</option>').join('')+'</select></label>'+
 '<label>شماره چک<input name="reference" required maxlength="100"></label><label>بانک<input name="bank" required maxlength="100"></label><label>طرف حساب<input name="party" maxlength="160"></label><label>سررسید (شمسی)<input name="due" type="date" required></label>'+
 '<label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><label>توضیح<input name="title" maxlength="160"></label><button>ثبت چک</button></form>';
}
const isCashLedgerEntry=e=>(['payment','expense','fund_create','fund_transfer','purchase_doc','sale_doc','advance_deposit'].includes(e.type)||e.type==='financial_reverse'&&Number.isFinite(e.cash_delta));
const unitReceiptMethods={bank:'بانکی',cash:'نقدی',pos:'کارت‌خوان'};
const isDirectUnitReceipt=e=>e.type==='advance_deposit'&&Object.hasOwn(unitReceiptMethods,e.method);
function ledgerScope(e){
 const receipt=isDirectUnitReceipt(e)?e.method:'';
 const at=receipt&&e.at?new Date(e.at):null;
 return {
  main:e.type==='fund_create'?e.id:e.type==='fund_transfer'?e.from:e.fund||'default',
  other:e.type==='fund_transfer'?e.to:'',
  receipt,unit:receipt?e.unit||'':'',
  month:at&&Number.isFinite(at.getTime())?isoToJalali(tehranIsoDate(at)).slice(0,7):'',
 };
}
const ledgerFilterFields={method:'filter',fund:'fund-filter',unit:'unit-filter',month:'month-filter'};
function ledgerFilters(ledger){
 return Object.fromEntries(Object.entries(ledgerFilterFields).map(([key,name])=>[key,ledger.querySelector('[data-ledger-'+name+']')?.value||'']));
}
function restoreLedgerStatementOrigin(origin){
 const ledger=root.querySelector('[data-cash-ledger]');
 if(!ledger){focusWorkspaceHeading();return;}
 for(const [key,name] of Object.entries(ledgerFilterFields)){
  const select=ledger.querySelector('[data-ledger-'+name+']');
  if(select&&Array.from(select.options).some(option=>option.value===origin.filters[key]))select.value=origin.filters[key];
 }
 applyLedgerFilters(ledger);
 const entry=Array.from(ledger.querySelectorAll('details[data-ledger-receipt-id]')).find(row=>row.dataset.ledgerReceiptId===origin.receiptId&&!row.hidden);
 if(entry){entry.open=true;entry.querySelector('summary')?.focus();}
 else focusWorkspaceHeading();
}
function ledgerMatches(entry,{fund,method,unit,month}){
 return (!fund||fund===entry.main||fund===entry.other)&&(!method||(method==='unit'?Boolean(entry.receipt):entry.receipt===method))&&
  (!unit||unit===entry.unit)&&(!month||month===entry.month);
}
function ledgerMonthLabel(key){
 const [year,month]=key.split('/').map(Number);
 return jalaliMonths[month-1]+' '+jalaliYearLabel.format(year);
}
function downloadLedger(b,ledger){
 if(!b||!ledger||!canManage()||page!=='ledger')return;
 const filters=ledgerFilters(ledger),events=b.events.filter(isCashLedgerEntry).map(e=>[e,ledgerScope(e)]).filter(([,scope])=>ledgerMatches(scope,filters)).reverse();
 if(!events.length)return;
 const funds=fundState(b),name=id=>funds.get(id)?.title||'صندوق نامشخص';
 const title={payment:'دریافت صورتحساب',expense:'هزینه',fund_create:'ماندهٔ اولیه',fund_transfer:'انتقال داخلی',purchase_doc:'خرید',sale_doc:'فروش',advance_deposit:'پیش‌پرداخت',financial_reverse:'سند معکوس'};
 const reversed=new Set(b.events.filter(e=>e.type==='financial_reverse').map(e=>e.reverses));
 const units=new Map(b.units.map(u=>[u.id,u])),floorNames=new Map((b.floors||[]).map(f=>[f.id,f.name]));
 const rows=events.map(([e,{main,other,receipt,unit:unitId}])=>{
  const u=receipt?units.get(unitId):null;
  const unitLabel=receipt?(u?.number?unitLocation(u,floorNames.get(u.floor)):'واحد نامشخص'):'';
  return [e.at?date(e.at):'',receipt?'دریافت از واحد':title[e.type],e.title||'',name(main),other?name(other):'',
   e.type==='financial_reverse'?e.cash_delta:e.amount,receipt?unitReceiptMethods[receipt]:e.type==='payment'?(e.method==='bank'?'بانکی':'نقدی'):'',
   reversed.has(e.id)?'برگشت‌خورده':'',unitLabel];
 });
 saveWorkbook([
  {name:'محدودهٔ خروجی',rows:[['عنوان','مقدار'],['ساختمان',b.name],['صندوق',filters.fund?name(filters.fund):'همهٔ صندوق‌ها'],
   ['نوع دریافت',unitReceiptMethods[filters.method]||(filters.method==='unit'||filters.unit||filters.month?'همهٔ روش‌های دریافت از واحد':'همهٔ تراکنش‌ها')],
   ...(filters.unit?[['واحد دریافت',ledger.querySelector('[data-ledger-unit-filter]').selectedOptions[0].textContent]]:[]),
   ...(filters.month?[['ماه شمسی دریافت',ledgerMonthLabel(filters.month)]]:[]),
   ['یادداشت','مبالغ به تومان‌اند. انتقال داخلی یک بار ثبت می‌شود. از جمع این ستون نمی‌توان ماندهٔ صندوق را به دست آورد.'],
   ...(guest?[['اعتبار','نمونهٔ آزمایشی، فاقد اعتبار مالی']]:[])]},
  {name:'گردش صندوق',rows:[['تاریخ شمسی','نوع سند','عنوان','صندوق','مقصد انتقال','مبلغ تومان','روش','وضعیت','واحد دریافت'],...rows]},
 ],'apartano-'+(guest?'sample-':'')+'ledger-'+reportFileDate('')+'.xlsx');
}
function unitReceiptForm(b){
 if(!b.units.length)return '<p>برای ثبت دریافت ابتدا یک واحد اضافه کنید.</p>'+button('units','واحدهای ساختمان');
 const floorNames=new Map((b.floors||[]).map(f=>[f.id,f.name]));
 return '<form data-unit-receipt><label>جست‌وجوی واحد<input type="search" data-direct-receipt-search autocomplete="off" placeholder="شماره، بلوک یا طبقه" aria-describedby="direct-receipt-search-status"></label><p id="direct-receipt-search-status" role="status"></p><label>شماره واحد<select name="unit" required><option value="">انتخاب واحد</option>'+
 b.units.map(u=>'<option value="'+esc(u.id)+'">'+esc(unitLocation(u,u.floor&&floorNames.get(u.floor)))+'</option>').join('')+'</select></label>'+
 '<label>صندوق<select name="fund" required>'+fundOptions(b)+'</select></label>'+
 '<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><p id="ideal-ledger-amount-error" role="status"></p>'+
 '<label>روش دریافت<select name="method" required><option value="">انتخاب روش</option>'+Object.entries(unitReceiptMethods).map(([key,label])=>'<option value="'+key+'">'+label+'</option>').join('')+'</select></label>'+
 '<label>توضیحات (اختیاری)<input name="title" maxlength="160" placeholder="مثلاً بابت شارژ آذرماه"></label>'+ 
 '<label>کد رهگیری (اختیاری)<input name="reference" maxlength="100" autocomplete="off"></label>'+
 '<label>تصویر رسید (اختیاری؛ حداکثر ۲ مگابایت)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>'+
 '<label>حساب واحد<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label>'+
 '<p>مبلغ به صندوق و اعتبار همین حساب اضافه می‌شود. هیچ صورتحسابی خودکار تسویه نمی‌شود.</p><button aria-describedby="unit-receipt-submit-status">ثبت دریافت</button></form><p id="unit-receipt-submit-status" role="status"></p>';
}
function unitReceiptDetails(e){
 const method=unitReceiptMethods[e.method];
 return (Object.hasOwn(unitReceiptMethods,e.method)?'<p>روش: '+method+'</p>':'')+
 (e.title?'<p>توضیحات: '+esc(e.title)+'</p>':'')+
 (e.reference?'<p>کد رهگیری: <bdi>'+esc(e.reference)+'</bdi></p>':'')+
 (e.has_image&&canManage()?button('attachment_view','تصویر رسید',e.id):'');
}
function cashLedgerView(b,invoices,cash){
 const events=b.events.filter(isCashLedgerEntry).reverse().map(e=>[e,ledgerScope(e)]);
 const action=canManage()?button('payment','ثبت دریافت از واحد'):'';
 const summary='<p>ماندهٔ کل صندوق‌ها</p><h3 data-ledger-balance>'+money(cash)+'</h3>'+action;
 if(!events.length)return summary+'<p>هنوز تراکنشی برای این ساختمان ثبت نشده است.</p>';
 const funds=fundState(b),nameForFund=id=>funds.get(id||'default')?.title||'صندوق نامشخص';
 const fundFilter=funds.size>1?'<label>فیلتر صندوق<select data-ledger-fund-filter><option value="">همهٔ صندوق‌ها</option>'+
  Array.from(funds.values(),f=>'<option value="'+esc(f.id)+'" data-balance="'+esc(money(f.balance))+'">'+esc(f.title)+'</option>').join('')+
  '</select></label><p data-ledger-fund-balance role="status" hidden></p>':'';
 const reversedReceipts=new Set(b.events.filter(e=>e.type==='financial_reverse'&&e.source_type==='advance_deposit').map(e=>e.reverses));
 const receipts=events.map(([,scope])=>scope).filter(scope=>scope.receipt);
 const hasUnitReceipts=receipts.length>0;
 const filters=hasUnitReceipts?'<label>فیلتر دریافت از واحد<select data-ledger-filter><option value="">همهٔ تراکنش‌ها</option><option value="unit">همهٔ دریافت‌ها از واحد</option>'+
 Object.entries(unitReceiptMethods).map(([key,label])=>'<option value="'+key+'">'+label+'</option>').join('')+
 '</select></label>':'';
 const receiptUnitIds=new Set(receipts.map(r=>r.unit));
 const receiptUnits=b.units.filter(u=>receiptUnitIds.has(u.id));
 const receiptMonths=Array.from(new Set(receipts.map(r=>r.month).filter(Boolean))).sort().reverse();
 const unitFilter=canManage()&&receiptUnits.length?'<label>شماره واحد دریافت<select data-ledger-unit-filter><option value="">همهٔ واحدها</option>'+
  receiptUnits.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label>':'';
 const monthFilter=canManage()&&receiptMonths.length?'<label>ماه شمسی دریافت<select data-ledger-month-filter><option value="">همهٔ ماه‌ها</option>'+
  receiptMonths.map(key=>'<option value="'+key+'">'+ledgerMonthLabel(key)+'</option>').join('')+'</select></label>':'';
 const statementUnits=canManage()?new Set(b.units.map(u=>u.id)):null;
 const rows=events.map(([e,scope])=>{
  const when='<p>'+date(e.at)+'</p>';
  const {receipt:method}=scope;
  const entry=(heading,body)=>row(heading,body,e.type==='advance_deposit'?{...scope,receiptId:e.id}:scope);
  if(e.type==='fund_create')return entry('مانده اولیه · '+esc(e.title)+' · '+money(e.amount),when);
  if(e.type==='fund_transfer')return entry('انتقال · '+money(e.amount),'<p>'+esc(nameForFund(e.from))+' به '+esc(nameForFund(e.to))+'</p>'+when);
  const detail='<p>'+esc(nameForFund(e.fund))+'</p>';
  if(e.type==='financial_reverse')return entry('سند معکوس · '+money(e.cash_delta),detail+when+'<p>'+esc(e.reason)+'</p>');
  if(e.type==='advance_deposit'){
   return entry((method?'دریافت از واحد · '+unitReceiptMethods[method]+' · ':'پیش‌پرداخت · ')+unit(e.unit)+' · '+money(e.amount)+(reversedReceipts.has(e.id)?' · برگشت‌خورده':''),detail+when+unitReceiptDetails(e)+(statementUnits?.has(e.unit)?button('ledger_unit_statement','کارت حساب این واحد',e.unit):''));
  }
  if(['purchase_doc','sale_doc'].includes(e.type))return entry((e.type==='purchase_doc'?'خرید':'فروش')+' · '+esc(e.title)+' · '+money(e.amount),detail+when);
  if(e.type==='expense')return entry('هزینه · '+esc(e.title)+' · '+money(e.amount),detail+when+(e.has_image&&canManage()?button('attachment_view','تصویر هزینه',e.id):''));
  const invoice=invoices.find(i=>i.id===e.target);
  return entry('دریافت · '+money(e.amount),detail+receipt(e)+(invoice?card(invoice):''));
 }).join('');
 return summary+'<section data-cash-ledger>'+fundFilter+filters+unitFilter+monthFilter+((fundFilter||filters||unitFilter||monthFilter)?'<button type="button" data-page="reset_ledger_filters" hidden>پاک کردن فیلترهای گردش صندوق</button>':'')+(canManage()?button('export_ledger_xlsx','اکسل گردش نمایش‌داده‌شده'):'')+'<p data-ledger-empty role="status" hidden>تراکنشی مطابق این فیلترها نیست.</p><div data-ledger-rows>'+rows+'</div></section>';
}
function form(b,invoices,target){
 const pay=['invoice_payment','collected_payment'].includes(page),due=invoices.filter(e=>left(e)>0);
 if(pay&&!due.length)return '<p>فاکتور باز وجود ندارد.</p>'+button('invoice','صدور شارژ');
 const options=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 const fields=[
 ['invoice','repair'].includes(page)?'<label>واحد<select name="unit">'+options+'</select></label>':'',
 page==='invoice'?'<label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label>':'',
 pay?'<label>فاکتور<select name="target">'+due.map(e=>'<option value="'+esc(e.id)+'" '+(target===e.id?'selected':'')+'>'+unit(e.unit)+' · '+esc(e.title)+' · '+(e.role==='owner'?'مالک':'ساکن')+' · شماره '+fmt(e.number)+' · مانده '+money(left(e))+'</option>').join('')+'</select></label>':'<label>عنوان<input name="title" maxlength="160" required></label>',
 page==='expense'?'<label>دسته هزینه<select name="category">'+categoryOptions()+'</select></label>':'',
 (pay||page==='expense')?'<label>صندوق<select name="fund">'+fundOptions(b)+'</select></label>':'',
 page!=='repair'?'<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><p id="ideal-ledger-amount-error" role="status"></p>':'<label>توضیحات درخواست<textarea name="body" maxlength="3000" rows="4"></textarea></label>',
 ['repair','expense'].includes(page)?imageInput(false):'',
 pay?'<label>روش دریافت<select name="method"><option value="bank">بانکی</option>'+(page==='invoice_payment'?'<option value="cash">نقدی</option>':'')+'</select></label><label>کد رهگیری بانکی<input name="reference" maxlength="100" required></label>':''
 ];
 const feedbackType=['expense','invoice'].includes(page)?page:'';
 return '<form'+(feedbackType?' data-'+feedbackType:'')+'>'+fields.join('')+'<button'+(feedbackType?' aria-describedby="'+feedbackType+'-submit-status"':'')+'>'+names[page]+'</button></form>'+
  (feedbackType?'<p id="'+feedbackType+'-submit-status" role="status"></p>':'');
}
function validateLedgerAmount(form,data){
 const status=form.querySelector('#ideal-ledger-amount-error');
 if(!status)return true;
 const field=form.elements.amount;
 const raw=String(data.amount??'').trim();
 const grouped=/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/;
 const amount=Number(digits(raw));
 const valid=(/^[0-9۰-۹٠-٩]+$/.test(raw)||grouped.test(raw))&&Number.isSafeInteger(amount)&&amount>=1&&amount<=1e12;
 const invoice=valid&&['invoice_payment','collected_payment'].includes(page)
  ?current()?.events.find(entry=>entry.id===data.target&&entry.type==='invoice')
  :null;
 const balance=invoice?left(invoice):null;
 const overBalance=balance!==null&&amount>balance;
 status.toggleAttribute('data-invoice-balance-error',overBalance);
 if(valid&&!overBalance){
  status.textContent='';
  field.removeAttribute('aria-invalid');
  field.removeAttribute('aria-describedby');
  return true;
 }
 status.textContent=overBalance?'مبلغ بیشتر از ماندهٔ این صورتحساب ('+money(balance)+') است.':'مبلغ را به تومان و به صورت عدد صحیح مثبت، تا یک تریلیون، وارد کنید.';
 field.setAttribute('aria-invalid','true');
 field.setAttribute('aria-describedby',status.id);
 field.focus();
 return false;
}
const central=()=>!guest&&config.central===true;
const settlementPages=['settlements','settlement_account','settlement','collected_payment'];
const settlementDay=value=>new Intl.DateTimeFormat('fa-IR-u-ca-persian',{
 dateStyle:'medium',timeZone:'Asia/Tehran'
}).format(new Date(value));

function settlements(building){
 const balances=new Map();
 for(const item of buildings){
  const settled=new Set(item.events.filter(e=>e.type==='settlement').map(e=>e.target));
  for(const entry of item.events.filter(e=>e.type==='payment'&&e.settlement_iban)){
   const key=entry.settlement_iban;
   const balance=balances.get(key)||{received:0,settled:0,today:0};
   balance.received+=entry.amount;
   if(settled.has(entry.id))balance.settled+=entry.amount;
   if(settlementDay(entry.at)===settlementDay(Date.now()))balance.today+=entry.amount;
   balances.set(key,balance);
  }
 }
 const totals=Array.from(balances,([iban,balance])=>row(esc(iban),
  '<p>وصول امروز '+money(balance.today)+'</p><p>کل وصول '+money(balance.received)+'</p><p>تسویه‌شده '+money(balance.settled)+'</p><p>مانده قابل واریز '+money(balance.received-balance.settled)+'</p>'
 )).join('');
 const rows=building.events.filter(e=>e.type==='payment'&&e.settlement_iban).slice().reverse().map(e=>{
  const payout=building.events.find(x=>x.type==='settlement'&&x.target===e.id);
  return row(settlementDay(e.at)+' · '+money(e.amount),'<p>'+esc(e.settlement_iban)+'</p>'+receipt(e)+
   (payout?'<p>تسویه '+date(payout.at)+' · رهگیری '+esc(payout.reference)+'</p>':button('settlement','ثبت واریز انجام‌شده',e.id)));
 }).join('');
 return button('settlement_account','تعیین شبای ساختمان')+button('collected_payment','ثبت وصول به حساب اپ')+
  '<p>شبای فعلی '+esc(building.settlement_iban||'تعیین نشده')+'</p><h3>جمع همه ساختمان‌ها به تفکیک شبا</h3>'+
  (totals||'<p>وصولی ثبت نشده است.</p>')+'<h3>ریز تسویه ساختمان انتخابی</h3>'+rows;
}

const chargeMethods={fixed:'شارژ واحدی',area:'شارژ متراژی',people:'شارژ نفری',people_area:'نفر و متراژ',fixed_people:'واحد و نفر',fixed_area:'واحد و متراژ',fixed_people_area:'واحد، نفر و متراژ',people_times_area:'نفر × متراژ'};
const chargeKeys={fixed:['fixed'],area:['area'],people:['people'],people_area:['people','area'],fixed_people:['fixed','people'],fixed_area:['fixed','area'],fixed_people_area:['fixed','people','area'],people_times_area:['product']};
const rateLabels={fixed:'نرخ ثابت هر واحد',area:'نرخ هر متر مربع',people:'نرخ هر نفر',product:'نرخ نفر × متر مربع'};
let chargeDraft=null;
function chargePolicy(b){
 const saved=b.charge_settings;
 if(saved&&Object.hasOwn(chargeKeys,saved.charge_method)&&chargeKeys[saved.charge_method].every(k=>Number.isSafeInteger(saved.rates?.[k])))return saved;
 return guest?{charge_method:'fixed',rates:{fixed:1100000},vacancy:'include'}:null;
}
function chargeSettingsForm(b){
 const previous=chargePolicy(b)||{},selected=previous.charge_method||'fixed';
 return '<form data-charge-settings><p>این روش و نرخ‌ها فقط برای '+esc(b.name)+' ذخیره می‌شوند و در صدورهای بعدی ثابت می‌مانند.</p>'+
 '<label>روش محاسبه<select name="charge_method">'+Object.entries(chargeMethods).map(([key,label])=>'<option value="'+key+'" '+(key===selected?'selected':'')+'>'+esc(label)+'</option>').join('')+'</select></label>'+
 '<label>واحد خالی<select name="vacancy"><option value="include">محاسبه طبق فرمول</option><option value="exclude" '+(previous.vacancy==='exclude'?'selected':'')+'>معاف از شارژ</option></select></label>'+
 Object.entries(rateLabels).map(([key,label])=>'<label data-charge-rate="'+key+'" '+(chargeKeys[selected]?.includes(key)?'':'hidden')+'>'+esc(label)+' (تومان)<input name="rate_'+key+'" inputmode="numeric" value="'+esc(previous.rates?.[key]??0)+'"></label>').join('')+'<button type="submit">ذخیره تنظیمات شارژ</button></form>';
}
function chargeForm(b){
 const policy=chargePolicy(b);
 if(!policy)return '<p>برای اولین صدور، یک‌بار روش محاسبه و نرخ‌ها را در تنظیمات شارژ این ساختمان ذخیره کنید.</p>'+button('charge_settings','رفتن به تنظیمات شارژ');
 const defaultPeriod=rentalState(b).requests.some(r=>r.status==='approved')||rentalCredits(b).length?tehranIsoDate().slice(0,7):'';
 const [year,month]=tehranJalaliToday().split('/').map(Number);
 return '<p>روش ذخیره‌شده: <strong>'+esc(chargeMethods[policy.charge_method])+'</strong> · '+chargeKeys[policy.charge_method].map(key=>esc(rateLabels[key])+': '+money(policy.rates[key])).join(' · ')+' · '+(policy.vacancy==='exclude'?'واحد خالی معاف است':'واحد خالی طبق فرمول محاسبه می‌شود')+'</p>'+
 (!guest?button('charge_settings','ویرایش تنظیمات شارژ'):'')+
 '<form data-charge-preview><label>عنوان شارژ<input name="title" maxlength="160" required></label><label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label>'+
 (guest?'<p>برای دیدن تأثیر اجاره‌های نمونه بر شارژ، پیش‌نمایش ماه شمسی را باز کنید.</p>':'<label>روز در دورهٔ قبلی اجاره (شمسی)<input name="legacy_rental_day" type="date" value="'+(defaultPeriod?esc(defaultPeriod)+'-01':'')+'" aria-describedby="ideal-legacy-rental-range"></label><p>بازهٔ قبلی اجاره: <bdi id="ideal-legacy-rental-range" data-legacy-rental-range aria-live="polite">'+historicalPeriodLabel(defaultPeriod)+'</bdi></p><p>برای اعمال اجاره و بستانکاری، یک روز از همان بازهٔ قبلی را انتخاب کنید. برای صدور بدون تعدیل اجاره خالی بگذارید.</p>')+
 '<p>برای محاسبه نفری، تعداد ساکنان را در ویرایش واحد مشخص کنید.</p><button>پیش‌نمایش شارژ</button>'+
 '<details><summary>پیش‌نمایش اجاره برای ماه شمسی</summary><p>این گزینه فقط پیش‌نمایش است و شارژ صادر نمی‌کند.</p><label>سال شمسی اجاره<select name="rental_jyear">'+Array.from({length:Math.min(1578,year+5)-1300+1},(_,i)=>Math.min(1578,year+5)-i).map(y=>financeOption(y,fmt(y).replace(/[,٬]/g,''),year)).join('')+'</select></label>'+
 '<label>ماه شمسی اجاره<select name="rental_jmonth">'+jalaliMonths.map((label,i)=>financeOption(i+1,label,month)).join('')+'</select></label><button data-rental-persian>نمایش اجارهٔ شمسی</button>'+
 (!guest?'<p>اگر قبلاً اجاره را میلادی ثبت کرده‌اید، ماه شمسیِ اولین روز ثبت‌نشده را انتخاب کنید. روزهای قبلی دوباره حساب نمی‌شوند.</p><button data-rental-transition>پیش‌نمایش گذار از میلادی</button>':'')+'</details></form>';
}
function guestChargeQuote(b,data){
 const quote={settings:{charge_method:data.charge_method,rates:data.rates,vacancy:data.vacancy},rows:b.units.map(u=>{
  const r=data.rates;
  const calculated=data.vacancy==='exclude'&&u.occupants===0?0:(r.product??0)*u.occupants*u.area+(r.fixed??0)+(r.people??0)*u.occupants+(r.area??0)*u.area;
  if(!Number.isSafeInteger(calculated)||calculated<0||calculated>1e12)throw Error('مبلغ محاسبه‌شده نامعتبر است.');
  return {unit:u.id,amount:calculated,calculated};
 })};
 if(data.rental_period){
  const rows=new Map(b.units.map(u=>[u.id,{unit:u.id,debit:0,credit:0,prior_credit:0}]));
  const solar=financeJalaliBounds(data.rental_period);
  const [first,last]=solar||historicalPeriodBounds(data.rental_period)||[];
  if(!first||!last)throw Error('دورهٔ اجاره نامعتبر است.');
  const days=(Date.parse(last)-Date.parse(first))/86400000+1;
  for(const r of rentalState(b).requests){
   if(r.status!=='approved'||r.role!==data.role)continue;
   const start=r.start>first?r.start:first,end=r.end<last?r.end:last;
   if(start>end)continue;
   const amount=Math.round(r.amount*((Date.parse(end)-Date.parse(start))/86400000+1)/days);
   rows.get(r.unit).debit+=amount;rows.get(r.owner_unit).credit+=amount;
  }
  quote.rental={rows:Array.from(rows.values()),token:'guest-preview',...(solar?{bounds:{start:first,end:last},preview_only:true}:{})};
 }
 return quote;
}
function displayChargeQuote(form,quote){
 const offsets=new Map((quote.rental?.rows||[]).map(r=>[r.unit,r]));
 let sum=0;
 const readOnly=quote.rental?.preview_only===true;
 const transition=readOnly?quote.rental.transition:null;
 const explanation=transition?'<p>دورهٔ گذار: '+fmt(transition.covered_days)+' روز از '+fmt(transition.month_days)+' روز ماه شمسی محاسبه می‌شود.</p><p>آخرین روزی که قبلاً برای آن اجاره ثبت شده: '+esc(jalaliDisplay(transition.closed_through))+'</p>':'';
 const intro=readOnly?'<section data-rental-readonly><p>بازهٔ اجاره: '+esc(jalaliDisplay(quote.rental.bounds.start))+' تا '+esc(jalaliDisplay(quote.rental.bounds.end))+'</p>'+explanation+'<p>فقط پیش‌نمایش؛ هیچ شارژی صادر نمی‌شود.</p>':'<form data-charge-confirm><p>مبلغ پایه هر واحد قابل ویرایش است؛ تعدیلات اجاره قابل تغییر دستی نیستند.</p>';
 form.outerHTML=intro+quote.rows.map((item,i)=>{
  const r=offsets.get(item.unit)||{debit:0,credit:0,prior_credit:0};
  const delta=r.debit-r.credit-r.prior_credit;
  sum+=Math.max(0,item.amount+delta);
  return '<label>'+unit(item.unit)+' · مبلغ محاسبه‌شده '+money(item.calculated)+'<input name="charge_'+i+'" data-delta="'+delta+'" inputmode="numeric" '+(readOnly?'readonly':'required')+' value="'+item.amount+'"></label>'+
  (quote.rental?'<p>بدهکار اجاره: '+money(r.debit)+' · بستانکار اجاره: '+money(r.credit)+' · اعتبار قبلی: '+money(r.prior_credit)+' · مبلغ نهایی: <span data-net="'+i+'">'+money(Math.max(0,item.amount+delta))+'</span> · انتقال اعتبار: <span data-carry="'+i+'">'+money(Math.max(0,-item.amount-delta))+'</span></p>':'');
 }).join('')+'<p>جمع نهایی: <strong data-charge-total>'+money(sum)+'</strong></p>'+(readOnly?'':'<button>تأیید صدور گروهی</button>')+button('charge_batch','بازگشت به تنظیمات')+(readOnly?'</section>':'</form>');
}
// Excel paste / import shares one bounded validation path.
const unitColumns=['number','area','occupants','block','parking','storage','owner_name','owner_phone','tenant_name','tenant_phone'];
const unitHeaders=['شماره واحد','متراژ','تعداد ساکنان','بلوک','پارکینگ','انباری','نام مالک','موبایل مالک','نام مستأجر','موبایل مستأجر'];
function parseUnitRows(text){
 const lines=text.replace(/^\uFEFF/,'').trim().split(/\r?\n/).filter(v=>v.trim());
 if(lines[0]?.split(/\t|[,،;]/)[0].trim()===unitHeaders[0])lines.shift();
 if(!lines.length||lines.length>100)throw Error('بین یک تا ۱۰۰ واحد وارد کنید.');
 return lines.map((line,i)=>{
  const cells=line.split(line.includes('\t')?'\t':/[,،;]/).map(v=>v.trim());
  if(cells.length<2||cells.length>10)throw Error('تعداد ستون نامعتبر؛ ردیف '+(i+1));
  const result={};
  cells.forEach((value,k)=>{
   const key=unitColumns[k];
   if(k===0){const n=digits(value);if(!/^\d{1,12}$/.test(n)||!Number(n))throw Error('شماره واحد نامعتبر؛ ردیف '+(i+1));result[key]=n.replace(/^0+/,'');}
   else if([1,2,4,5].includes(k)){
    if(!value&&k!==1)return;
    const n=digits(value);if(!/^\d+$/.test(n)||Number(n)>(k===1?1e6:1000)||k===1&&Number(n)<1)throw Error('مقدار عددی نامعتبر؛ ردیف '+(i+1));
    result[key]=Number(n);
   }else if(value){result[key]=[7,9].includes(k)?digits(value):value;}
  });
  return result;
 });
}
async function readUnitWorkbook(file){
 if(!file||file.size>2*1024*1024)throw Error('فایل حداکثر ۲ مگابایت باشد.');
 if(!/\.xlsx$/i.test(file.name))return await file.text();
 const bytes=new Uint8Array(await file.arrayBuffer()),view=new DataView(bytes.buffer);
 if(bytes.length<22)throw Error('فایل Excel نامعتبر است.');
 let end=bytes.length-22;while(end>=Math.max(0,bytes.length-65557)&&view.getUint32(end,true)!==0x06054b50)end--;
 if(end<0||view.getUint32(end,true)!==0x06054b50)throw Error('ساختار Excel نامعتبر است.');
 const count=view.getUint16(end+10,true);let offset=view.getUint32(end+16,true);
 if(count>200||offset>=end)throw Error('ساختار Excel نامعتبر است.');
 const files=new Map();let total=0;
 for(let i=0;i<count;i++){
  if(offset+46>end||view.getUint32(offset,true)!==0x02014b50)throw Error('فهرست فایل نامعتبر است.');
  const flags=view.getUint16(offset+8,true),method=view.getUint16(offset+10,true),packed=view.getUint32(offset+20,true),size=view.getUint32(offset+24,true),nl=view.getUint16(offset+28,true),extra=view.getUint16(offset+30,true),comment=view.getUint16(offset+32,true),local=view.getUint32(offset+42,true);
  if(offset+46+nl+extra+comment>end||local+30>offset||flags&1)throw Error('فایل رمزدار یا نامعتبر است.');
  const name=new TextDecoder().decode(bytes.subarray(offset+46,offset+46+nl));
  offset+=46+nl+extra+comment;
  if(!['xl/worksheets/sheet1.xml','xl/sharedStrings.xml'].includes(name))continue;
  if(size>4*1024*1024||(total+=size)>6*1024*1024||view.getUint32(local,true)!==0x04034b50)throw Error('حجم محتوای Excel بیش از حد است.');
  const pos=local+30+view.getUint16(local+26,true)+view.getUint16(local+28,true);
  if(pos+packed>bytes.length)throw Error('محتوای Excel نامعتبر است.');
  let data=bytes.subarray(pos,pos+packed);
  if(method===8){
   if(typeof DecompressionStream==='undefined')throw Error('این مرورگر از Excel فشرده پشتیبانی نمی‌کند؛ از کپی ستون‌ها استفاده کنید.');
   const reader=new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
   const chunks=[];let length=0;
   try{while(true){const {done,value}=await reader.read();if(done)break;length+=value.length;if(length>size||length>4*1024*1024)throw Error('حجم محتوای Excel نامعتبر است.');chunks.push(value);}}finally{await reader.cancel().catch(()=>{});}
   data=new Uint8Array(length);let at=0;for(const chunk of chunks){data.set(chunk,at);at+=chunk.length;}
  }else if(method!==0)throw Error('روش فشرده‌سازی Excel پشتیبانی نمی‌شود.');
  if(data.length!==size)throw Error('محتوای Excel ناقص است.');
  const xml=new TextDecoder().decode(data);
  if(/<!DOCTYPE|<!ENTITY/i.test(xml))throw Error('محتوای XML نامعتبر است.');
  const doc=new DOMParser().parseFromString(xml,'application/xml');
  if(doc.querySelector('parsererror'))throw Error('XML نامعتبر است.');
  files.set(name,doc);
 }
 const sheet=files.get('xl/worksheets/sheet1.xml');
 if(!sheet)throw Error('برگه اول Excel پیدا نشد.');
 const strings=Array.from(files.get('xl/sharedStrings.xml')?.getElementsByTagNameNS('*','si')||[],e=>Array.from(e.getElementsByTagNameNS('*','t'),t=>t.textContent).join(''));
 const rows=Array.from(sheet.getElementsByTagNameNS('*','row'));
 if(rows.length>101)throw Error('حداکثر ۱۰۰ واحد در هر نوبت.');
 return rows.map(row=>{
  const cells=[];
  for(const c of row.getElementsByTagNameNS('*','c')){
   const address=c.getAttribute('r')||'',col=/^([A-J])\d+$/.exec(address);
   if(!col)continue;
   if(c.getElementsByTagNameNS('*','f').length)throw Error('سلول فرمولی مجاز نیست؛ مقادیر را وارد کنید.');
   const t=c.getAttribute('t'),v=c.getElementsByTagNameNS('*','v')[0]?.textContent||'';
   let value=t==='s'?strings[Number(v)]||'':t==='inlineStr'?Array.from(c.getElementsByTagNameNS('*','t'),x=>x.textContent).join(''):v;
   if(/[\t\r\n]/.test(value))throw Error('سلول چندخطی مجاز نیست.');
   cells[col[1].charCodeAt(0)-65]=value;
  }
  return Array.from({length:cells.length},(_,i)=>cells[i]||'').join('\t');
 }).filter(r=>r.trim()).join('\n');
}
function downloadUnitTemplate(){
 const data=idealXlsx([{name:'واحدها',rows:[unitHeaders,['1',100,3,'A',1,1,'','','','']]}]);
 const href=URL.createObjectURL(new Blob([data],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}));
 const a=document.createElement('a');a.href=href;a.download='apartano-units.xlsx';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(href),1000);
}
function monthlyMembershipQuote(value){
 const normalized=String(value??'').trim().replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16));
 if(!/^\d{1,8}$/.test(normalized))return null;
 const units=Number(normalized);
 if(units<1)return null;
 const rate=units<5?0:units<10?15000:units<20?13000:units<50?10000:8000;
 return {units,rate,total:units*rate};
}
function membershipQuoteMarkup(){
 return '<section class="ideal-membership-quote" aria-labelledby="ideal-quote-title"><h3 id="ideal-quote-title">برآورد اشتراک ماهانه</h3>'+
 '<label for="ideal-quote-units">تعداد کل واحدهای ساختمان</label><input id="ideal-quote-units" inputmode="numeric" maxlength="8" autocomplete="off" placeholder="مثلاً ۱۲" aria-describedby="ideal-quote-info">'+
 '<p id="ideal-quote-info">این تعداد فقط برای محاسبه در همین صفحه است؛ ارسال یا ذخیره نمی‌شود.</p>'+
 '<p data-ideal-quote-result role="status" aria-live="polite" aria-atomic="true"></p></section>';
}
function propertyForm(type,entry,floors){
 const isUnit=type==='unit_save';
 const label={building_create:'نام ساختمان',floor_save:'عنوان طبقه',unit_save:'شماره واحد'}[type];
 const units=isUnit?'<label>طبقه<select name="floor" required>'+floors.map(f=>'<option value="'+esc(f.id)+'" '+(entry?.floor===f.id?'selected':'')+'>'+esc(f.name)+'</option>').join('')+'</select></label><label>متراژ<input name="area" inputmode="numeric" required value="'+esc(entry?.area)+'"></label><label>تعداد ساکنان (صفر برای واحد خالی)<input name="occupants" inputmode="numeric" value="'+esc(entry?.occupants??'')+'"></label>'+[['block','بلوک'],['parking','تعداد پارکینگ'],['storage','تعداد انباری'],['owner_name','نام مالک'],['owner_phone','موبایل مالک'],['tenant_name','نام مستأجر'],['tenant_phone','موبایل مستأجر']].map(([key,label])=>'<label>'+label+'<input name="'+key+'" value="'+esc(entry?.[key]??'')+'"></label>').join(''):'';
 return '<form><input type="hidden" name="target" value="'+esc(entry?.id)+'"><label>'+label+'<input name="title" maxlength="160" required value="'+esc(entry?.name??entry?.number)+'"></label>'+units+(isUnit?'<p id="ideal-unit-field-error" role="status"></p>':'')+'<button>ذخیره</button></form>';
}
function validateUnitFields(form,data){
 const status=form.querySelector('#ideal-unit-field-error');
 if(!status)return true;
 const rules=[
  ['area',1,1000000,'متراژ را به صورت عدد صحیح بین ۱ تا ۱ میلیون وارد کنید.'],
  ['occupants',0,1000,'تعداد ساکنان باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.'],
  ['parking',0,1000,'تعداد پارکینگ باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.'],
  ['storage',0,1000,'تعداد انباری باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.']
 ];
 status.textContent='';
 for(const field of form.querySelectorAll('[aria-describedby="ideal-unit-field-error"]')){field.removeAttribute('aria-describedby');field.removeAttribute('aria-invalid');}
 for(const [key,min,max,message] of rules){
  const field=form.elements[key],value=digits(String(data[key]??'').trim());
  if(!value&&min===0)continue;
  if(/^\d+$/.test(value)&&Number(value)>=min&&Number(value)<=max)continue;
  field.setAttribute('aria-invalid','true');
  field.setAttribute('aria-describedby',status.id);
  status.textContent=message;
  field.focus();
  return false;
 }
 return true;
}

// Build the dashboard from the already authorized workspace, never from another building.
function dashboardMetrics(events,now=new Date()){
 const reversed=new Set(events.filter(e=>e.type==='financial_reverse').map(e=>e.reverses));
 const balances=new Map(),groups=new Map();
 for(const e of events)if(e.type==='invoice')balances.set(e.id,{invoice:e,gross:e.amount,paid:0,credit:0});
 for(const e of events){
  if(reversed.has(e.id))continue;
  const item=balances.get(e.target);if(!item)continue;
  if(e.type==='payment')item.paid+=e.amount;
  if(e.type==='advance_apply')item.credit+=e.amount;
  if(e.type==='invoice_adjust')item.gross+=(e.kind==='late_fee'?1:-1)*e.amount;
 }
 let due=0,settled=0,gross=0,paid=0,credit=0;
 for(const item of balances.values()){
  const e=item.invoice;item.due=Math.max(0,item.gross-item.paid-item.credit);
  due+=item.due;gross+=item.gross;paid+=item.paid;credit+=item.credit;
  if(!item.due){settled++;continue;}
  const key=JSON.stringify([e.unit,e.role,e.tenancy||'']);
  if(!groups.has(key))groups.set(key,{unit:e.unit,role:e.role,tenancy:e.tenancy||'',amount:0,invoices:[]});
  const group=groups.get(key);group.amount+=item.due;group.invoices.push(e);
 }
 const months=[];
 let [year,month]=isoToJalali(tehranIsoDate(now)).split('/').map(Number);
 for(let i=0;i<6;i++){
  const key=year+'/'+String(month).padStart(2,'0');
  const [start,end]=financeJalaliBounds('j-'+key.replace('/','-'));
  months.unshift({month:key,start,end,income:0,expense:0});
  if(--month===0){year--;month=12;}
 }
 for(const e of events){
  const day=financeEventDay(e);
  if(!day)continue;
  const movement=financeMovement(e);
  if(!movement)continue;
  for(let i=months.length-1;i>=0;i--){
   const m=months[i];
   if(day<m.start)continue;
   if(day<=m.end){
    m.income+=movement.income;m.expense+=movement.expense;
   }
   break;
  }
 }
 return {due,settled,gross,paid,credit,count:balances.size,groups:Array.from(groups.values()).sort((a,b)=>b.amount-a.amount),months};
}
function dashTile(label,value,link,sub='',icon=''){
 return '<button class="ideal-kpi" type="button" data-page="'+link+'">'+(icon?emeraldIcon(icon):'')+'<span>'+esc(label)+'</span><strong>'+esc(value)+'</strong>'+(sub?'<small>'+esc(sub)+'</small>':'')+'</button>';
}
function dashChart(series){
 const months=series.map(m=>{
  const [year,month]=m.month.split('/').map(Number);
  return {...m,short:jalaliMonths[month-1],label:jalaliMonths[month-1]+' '+fmt(year).replace(/[,٬]/g,'')};
 });
 const max=Math.max(1,...months.flatMap(m=>[Math.abs(m.income),Math.abs(m.expense)]));
 return '<section class="ideal-dash-panel ideal-emerald-chart"><h3>وضعیت مالی ماهانه</h3><p class="ideal-muted">ماه شمسی · تومان · مبالغ خالص پس از برگشت</p><div class="ideal-emerald-months">'+
 months.map(m=>{
  return '<details class="ideal-month-column"><summary aria-label="'+esc(m.label)+'"><span class="ideal-column-pair" aria-hidden="true">'+['income','expense'].map(k=>'<i class="'+k+'" style="height:'+Math.max(3,Math.abs(m[k])*100/max).toFixed(2)+'%"></i>').join('')+'</span>'+esc(m.short)+'</summary><p>درآمد: '+money(m.income)+'<br>هزینه: '+money(m.expense)+'</p></details>';
 }).join('')+'</div>'+button('finance','جزئیات گزارش مالی')+'</section>';
}
const debtAccountLabel=(b,g)=>unit(g.unit)+' · '+(g.role==='owner'?'مالک':'ساکن')+' · '+esc(tenancyLabel(b,g.tenancy));
function debtorView(b){
 const m=dashboardMetrics(b.events);
 return '<div class="ideal-kpis">'+dashTile('کل مطالبات',money(m.due),'list')+dashTile('حساب‌های بدهکار',fmt(m.groups.length),'debtors')+'</div><p class="ideal-muted">مرتب‌شده بر اساس بیشترین مانده. حساب‌های دوره‌های مختلف جدا هستند. مانده بدهی به معنی سررسید گذشته نیست.</p>'+
 (m.groups.map(g=>row(debtAccountLabel(b,g)+' · '+money(g.amount),g.invoices.map(card).join(''))).join('')||'<p>بدهی ثبت‌شده‌ای وجود ندارد.</p>')+button('reports','گزارش و خروجی Excel');
}
const activityClock=new Intl.DateTimeFormat('fa-IR',{timeZone:'Asia/Tehran',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
function activityTime(at,today){
 const instant=new Date(at);
 const day=tehranIsoDate(instant);
 const days=(Date.parse(today)-Date.parse(day))/86400000;
 const label=days===0?'امروز':days===1?'دیروز':jalaliDisplay(day);
 return '<time datetime="'+instant.toISOString()+'">'+label+' <bdi>'+activityClock.format(instant)+'</bdi></time>';
}
function dashActivities(b){
 const today=tehranIsoDate();
 const labels={invoice:'صدور صورتحساب',payment:'ثبت دریافت',expense:'ثبت هزینه',repair:'درخواست تعمیر',done:'تکمیل تعمیر',announcement:'اطلاعیه',rule:'قانون ساختمان',receipt_submit:'اعلام پرداخت',receipt_reject:'رد رسید',space_book:'درخواست رزرو',space_approve:'تأیید رزرو',rental_request:'درخواست اجاره',rental_approve:'تأیید اجاره',advance_deposit:'پیش‌پرداخت',advance_apply:'مصرف اعتبار',invoice_adjust:'اصلاح صورتحساب',financial_reverse:'برگشت سند',fund_transfer:'انتقال صندوق',meter_bill:'صدور قبض',purchase_doc:'خرید',sale_doc:'فروش'};
 const items=b.events.filter(e=>labels[e.type]&&e.at&&Number.isFinite(Date.parse(e.at))).map(e=>({id:e.id,type:e.type,label:labels[e.type],detail:e.title||'',at:e.at,amount:e.amount}));
 for(const n of b.notifications||[])if(n.at&&Number.isFinite(Date.parse(n.at)))items.push({label:'اعلان',detail:n.title,at:n.at});
 items.sort((a,b)=>Date.parse(b.at)-Date.parse(a.at));
 return '<section class="ideal-dash-panel ideal-emerald-activity"><h3>آخرین فعالیت‌ها</h3>'+(items.slice(0,7).map(e=>{
  const outgoing=['expense','purchase_doc'].includes(e.type);
  const incoming=['payment','sale_doc','advance_deposit'].includes(e.type);
  const action=e.type==='invoice'?button('print','مشاهدهٔ صورتحساب',e.id):e.type==='repair'&&canManage()?button('repairs','درخواست‌های تعمیر'):incoming||outgoing?button(canManage()?'ledger':'list',canManage()?'گردش صندوق':'صورتحساب‌ها'):'';
  const icon=e.type==='repair'?'repair':incoming?'wallet':outgoing?'expense':'document';
  const sign=incoming?'+':outgoing?'−':'';
  return '<details><summary class="ideal-activity"><span class="ideal-activity-icon '+icon+'">'+emeraldIcon(icon)+'</span><strong>'+esc(e.detail||e.label)+'</strong>'+(Number.isFinite(e.amount)?'<b class="'+(outgoing?'outgoing':incoming?'incoming':'')+'">'+sign+money(e.amount)+'</b>':'')+activityTime(e.at,today)+'</summary><p>'+esc(e.label)+' · '+date(e.at)+'</p>'+action+'</details>';
 }).join('')||'<p>هنوز فعالیتی ثبت نشده است.</p>')+'</section>';
}
function dashboardView(b){
 const m=dashboardMetrics(b.events),manager=canManage();
 const notifications=(b.notifications||[]).filter(n=>!n.read).length;
 const cash=Array.from(fundState(b).values()).reduce((sum,f)=>sum+f.balance,0);
 const repairDone=new Set(b.events.filter(e=>e.type==='done').map(e=>e.target));
 const repairs=b.events.filter(e=>e.type==='repair'&&!repairDone.has(e.id)).length;
 const unread=(b.messages||[]).reduce((sum,t)=>sum+(Number(t.unread)||0),0);
 const pending=(b.payment_receipts||[]).filter(r=>r.status==='pending').length;
 const tiles=manager?[dashTile('مانده صندوق‌ها',money(cash),'ledger'),dashTile('کل مطالبات',money(m.due),'debtors'),dashTile('حساب‌های بدهکار',fmt(m.groups.length),'debtors'),dashTile('رسید در انتظار تأیید',fmt(pending),'payment_receipts')]:[dashTile('مانده صورتحساب‌های من',money(m.due),'list'),dashTile('صورتحساب تسویه‌شده',fmt(m.settled),'list'),dashTile('رسید در انتظار بررسی',fmt(pending),'payment_receipts'),dashTile('اعلان خوانده‌نشده',fmt(notifications),'notifications')];
 const ratio=m.count?Math.round(m.settled*100/m.count):0;
 const shortcuts=manager?[['expense','ثبت هزینه','plus'],['charge_batch','صدور شارژ','document'],['units','واحدها','building'],['reports','گزارش‌ها','chart']]:[['list','صورتحساب‌ها','document'],['repair','درخواست تعمیر','plus'],['spaces','رزرو مشاعات','building'],['reports','گزارش‌ها','chart']];
 const primary=manager?'<div class="ideal-emerald-kpis"><button class="ideal-fund-card" type="button" data-page="ledger">'+emeraldIcon('wallet')+'<span>موجودی صندوق ساختمان</span><strong>'+money(cash)+'</strong><small>'+fmt(b.units.length)+' واحد</small></button>'+
  dashTile('شارژ دریافتی',money(m.paid),'list','','coins')+dashTile('بدهی واحدها',money(m.due),'debtors','','wallet')+'</div>'+dashChart(m.months):'<div class="ideal-kpis">'+tiles.join('')+'</div>';
 let html='<div class="ideal-dashboard ideal-emerald-dashboard">'+primary+'<section class="ideal-emerald-shortcuts" aria-label="دسترسی سریع">'+shortcuts.map(([route,label,icon])=>'<button type="button" data-page="'+route+'" aria-label="'+label+' · دسترسی سریع">'+emeraldIcon(icon)+'<span>'+label+'</span></button>').join('')+'</section>'+dashActivities(b)+'<section class="ideal-dash-panel ideal-settlement"><h3>وضعیت صورتحساب‌ها</h3><div class="ideal-progress" role="progressbar" aria-valuenow="'+ratio+'" aria-valuemin="0" aria-valuemax="100" aria-label="درصد صورتحساب‌های تسویه شده"><span style="width:'+ratio+'%"></span></div><p>'+fmt(m.settled)+' از '+fmt(m.count)+' صورتحساب تسویه شده · '+fmt(ratio)+'٪</p><p>مبلغ اصلاح‌شده: '+money(m.gross)+' · دریافت خالص: '+money(m.paid)+' · اعتبار مصرفی: '+money(m.credit)+'</p></section>';
 if(manager)html+='<section class="ideal-dash-panel"><h3>بیشترین بدهی‌ها</h3>'+(m.groups.slice(0,5).map(g=>'<div class="ideal-debt-line"><span>'+debtAccountLabel(b,g)+'</span><strong>'+money(g.amount)+'</strong></div>').join('')||'<p>بدهی ثبت نشده است.</p>')+button('debtors','مشاهده همه بدهکاران')+'</section>';
 html+='<section class="ideal-dash-panel"><h3>کارهای در انتظار</h3><div class="ideal-quick">'+[dashTile('تعمیرات باز',fmt(repairs),'repairs'),dashTile('پیام‌های خوانده‌نشده',fmt(unread),'messages'),dashTile('اعلان‌ها',fmt(notifications),'notifications'),...(manager?[dashTile('درخواست رزرو',fmt(spaceState(b).bookings.filter(x=>x.status==='pending').length),'spaces'),dashTile('درخواست اجاره',fmt(rentalState(b).requests.filter(x=>x.status==='pending').length),'rentals')]:[])].join('')+'</div></section>';
 html+='<section class="ideal-dash-panel"><h3>دسترسی سریع</h3><div class="ideal-quick">'+(manager?button('charge_batch','صدور گروهی شارژ')+button('payment','ثبت دریافت')+button('expense','ثبت هزینه')+button('reports','گزارش‌ها'):button('list','صورتحساب‌ها')+button('repair','درخواست تعمیر')+button('spaces','رزرو مشاعات'))+'</div></section>';
 return html+'<section class="ideal-dash-panel"><h3>آخرین صورتحساب‌ها</h3>'+(b.events.filter(e=>e.type==='invoice').slice(-5).reverse().map(card).join('')||'<p>هنوز صورتحسابی ثبت نشده است.</p>')+'</section></div>';
}
function emeraldIcon(name){
 const paths={plus:'M12 5v14M5 12h14',building:'M3 21h18M5 21V5h9v16m0-12h5v12M8 9h3m-3 4h3m-3 4h3',document:'M6 3h8l4 4v14H6zM9 11h6m-6 4h6',chart:'M4 20h16M7 16v-5m5 5V7m5 9V4',wallet:'M3 7h17v13H3zM3 7l13-4 2 4m2 5h-5v4h5',bell:'M18 8a6 6 0 0 0-12 0c0 6-3 7-3 9h18c0-2-3-3-3-9m-8 12a2 2 0 0 0 4 0'};
 paths.repair='M21 5l-4 4-3-3 4-4a6 6 0 0 0-8 7L3 16a3 3 0 0 0 5 5l7-7a6 6 0 0 0 6-9Z';
 paths.expense='M4 13v7h16v-7M12 16V3m-5 5 5-5 5 5';
 paths.coins='M10 6a5 2 0 1 0 10 0 5 2 0 1 0-10 0v5m10-5v11q0 3-6 3M3 13a5 2 0 1 0 10 0 5 2 0 1 0-10 0v6a5 2 0 0 0 10 0v-6M3 16q5 4 10 0';
 paths.home='M3 11l9-8 9 8M5 10v11h14V10m-9 11v-6h4v6';
 paths.grid='M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm10 0h6v6h-6z';
 return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="'+paths[name]+'"/></svg>';
}
let agendaOffset=0;
names.agenda='تقویم ساختمان';
function agendaView(building){
 const [year,month,today]=tehranJalaliToday().split('/').map(Number);
 const absolute=year*12+month-1+agendaOffset;
 const y=Math.floor(absolute/12),m=absolute%12+1;
 const {weekday,length}=jalaliMonthGrid(y,m);
 const completed=new Set(building.events.filter(e=>e.check_id).map(e=>e.check_id));
 const entries=new Map();
 const labels={invoice:'صورتحساب',payment:'دریافت',repair:'درخواست تعمیر',announcement:'اعلان'};
 for(const event of building.events){
  const check=canManage()&&event.type==='check_create'&&!completed.has(event.id);
  if(!check&&!Object.hasOwn(labels,event.type))continue;
  const [ey,em,day]=isoToJalali(check?(event.due||''):financeEventDay(event)).split('/').map(Number);
  if(ey!==y||em!==m)continue;
  if(!entries.has(day))entries.set(day,[]);
  entries.get(day).push(check?'سررسید چک · '+(event.title||event.party||''):event.title||labels[event.type]);
 }
 const monthLabel=jalaliMonths[m-1];
 const days=Array.from({length},(_,i)=>{
  const day=i+1,count=entries.get(day)?.length;
  const current=agendaOffset===0&&day===today?' aria-current="date"':'';
  if(!count)return '<span'+current+'>'+fmt(day)+'</span>';
  return '<button type="button" class="has-events" data-page="agenda_day" data-target="'+day+'" aria-controls="ideal-agenda-day-'+day+'"'+current+
   ' aria-label="'+fmt(day)+' '+monthLabel+'، '+fmt(count)+' رویداد">'+fmt(day)+'</button>';
 }).join('');
 const events=[...entries].sort(([a],[b])=>a-b).map(([day,items])=>
  '<details id="ideal-agenda-day-'+day+'"><summary>'+fmt(day)+' '+monthLabel+' · '+fmt(items.length)+' رویداد</summary><ul>'+items.map(item=>'<li>'+esc(item)+'</li>').join('')+'</ul></details>'
 ).join('');
 return '<section class="ideal-dash-panel ideal-agenda"><div class="ideal-agenda-head">'+button('agenda_prev','ماه قبل')+
  '<h3 aria-live="polite">'+monthLabel+' '+fmt(y)+'</h3>'+button('agenda_next','ماه بعد')+'</div>'+
  button('agenda_today','بازگشت به امروز')+'<div class="ideal-agenda-grid">'+
  ['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'].map(day=>'<small>'+day+'</small>').join('')+
  '<span aria-hidden="true"></span>'.repeat(weekday)+days+'</div><h3>رویدادهای این ماه</h3>'+
  (events||'<p>رویدادی برای این ماه ثبت نشده است.</p>')+'</section>';
}
const navGroups=[
 ['نمای کلی',['home','agenda','notifications','messages','community','polls']],
 ['حسابداری',['invoice','charge_batch','payment','expense','list','debtors','ledger','funds','checks','finance','recurring','advances','reversals','reports','payment_receipts','receipts','settlements']],
 ['ساختمان و خدمات',['units','charge_settings','tenancies','staff','repair','repairs','meters','rentals','spaces']]
];
let desktopMenuCollapsed=false;
function groupedNav(b){
 const allowed=key=>staffOnly()?['home','staff'].includes(key):key==='staff'?canManage()||staffRoles().length>0:settlementPages.includes(key)?key==='settlements'&&central():canManage()||['home','agenda','list','units','community','polls','receipts','repair','repairs','rentals','spaces','messages','notifications','reports','payment_receipts','advances','tenancies'].includes(key);
 return '<button class="ideal-menu-toggle" type="button" data-page="menu_toggle" aria-controls="ideal-feature-menu" aria-expanded="false">منوی امکانات <span aria-hidden="true">⌄</span></button><button class="ideal-desktop-menu-toggle" type="button" data-page="desktop_menu_toggle" aria-controls="ideal-feature-menu" aria-expanded="'+!desktopMenuCollapsed+'">'+(desktopMenuCollapsed?'باز کردن منوی کناری':'جمع کردن منوی کناری')+'</button><nav id="ideal-feature-menu" aria-label="منوی آپارتانو" data-expanded="false" data-desktop-collapsed="'+desktopMenuCollapsed+'" class="ideal-grouped-nav">'+navGroups.map(([label,keys])=>{
  const visible=keys.filter(k=>names[k]&&allowed(k));
  if(!visible.length)return '';
  return '<section class="ideal-nav-group"><span>'+esc(label)+'</span><div>'+visible.map(k=>button(k,k==='notifications'&&(b.notifications||[]).some(n=>!n.read)?names[k]+' · '+fmt(b.notifications.filter(n=>!n.read).length):names[k])).join('')+'</div></section>';
 }).join('')+'</nav>';
}
function mobileNav(){
 const links=staffOnly()?[['home','خانه','خانه','home'],['staff','کارها','کارها','document']]:[['home','خانه','خانه','home'],['units','ساختمان','ساختمان','building'],['list','مالی','صورتحساب‌ها','wallet'],['agenda','تقویم','تقویم','document']];
 return '<nav class="ideal-mobile-nav" aria-label="میانبرهای موبایل">'+links.map(([key,label,accessible,icon])=>
  '<button type="button" data-page="'+key+'" aria-label="میانبر '+accessible+'"'+(key===page?' aria-current="page"':'')+'>'+emeraldIcon(icon)+'<span>'+label+'</span></button>'
 ).join('')+'<button type="button" data-page="mobile_more" aria-label="همهٔ امکانات">'+emeraldIcon('grid')+'<span>بیشتر</span></button></nav>';
}
function focusWorkspaceHeading(){
 const heading=root.querySelector(':scope > h2');
 if(heading){heading.tabIndex=-1;heading.focus();}
}
function renderBuildingPicker(){
 const back=current()?button('building_picker_back','بازگشت به داشبورد'):guest?
  button('switch','خروج از مهمان'):config.signout?button('signout','خروج از حساب'):'';
 root.innerHTML='<section class="ideal-login ideal-building-picker" aria-labelledby="ideal-building-picker-title">'+
  '<h1 id="ideal-building-picker-title" tabindex="-1">کدام ساختمان را می‌خواهید ببینید؟</h1>'+
  '<div class="ideal-building-choices">'+buildings.map(b=>button('building_open',esc(b.name),b.id)).join('')+'</div>'+
  back+(guest?publicNavigation(true):'')+'</section><p role="alert"></p>';
 root.querySelector('#ideal-building-picker-title').focus();
}
// Reuse the same context checks after a refresh and after a confirmed save.
const workspaceRole=()=>{
 const manager=canManage();
 // Managers can add units without changing their role; only member-scoped
 // workspaces depend on the assigned unit IDs and owner/resident roles.
 const membership=manager?[]:(current()?.units||[]).map(u=>JSON.stringify([u.id,[...new Set(u.roles||[])].sort()])).sort();
 return JSON.stringify([manager,staffOnly(),[...new Set(staffRoles())].sort(),membership]);
};
function adoptWorkspace(workspace,building,priorRole,registered=false,created=false){
 if(!Array.isArray(workspace))throw Error('پاسخ بازخوانی معتبر نیست.');
 buildings=workspace;
 index=buildings.findIndex(b=>b.id===building);
 if(index>=0&&(priorRole===workspaceRole()||created))return true;
 page='home';agendaOffset=0;chargeDraft=null;pendingLedgerWrite=null;
 if(index<0&&buildings.length)renderBuildingPicker();
 else{render();focusWorkspaceHeading();}
 const detail=index>=0?'نقش شما در این ساختمان تغییر کرده است. صفحهٔ اصلی به‌روز شد.':
  buildings.length?'دسترسی به ساختمان قبلی دیگر برقرار نیست. ساختمان مجاز را انتخاب کنید.':'هیچ ساختمان مجازی در دسترس نیست.';
 error(Error((registered?'ثبت شد. ':'')+detail));
 return false;
}
function showWorkspaceSignIn(err,registered=false){
 if(![401,403].includes(err?.httpStatus))return false;
 buildings=[];index=-1;page='home';agendaOffset=0;chargeDraft=null;pendingLedgerWrite=null;otpDetails=null;signup=false;
 if(config.requestCode)landing();
 else root.innerHTML='<p role="alert"></p>'+button('retry','بازخوانی دسترسی')+button('switch','ورود مهمان');
 error(Error((registered?'ثبت شد. ':'')+'دسترسی به حساب تأیید نشد. دوباره وارد شوید.'));
 return true;
}
function renderEntry(){
 render();
 if(page==='receipts')root.querySelector('[role=alert]').textContent='برای بررسی نتیجه، رسید ثبت‌شده را در فهرست پرداخت‌ها ببینید.';
}
function render(target='',statementPeriod='',statementRange=['','']){
 if(!['unit_statement','unit_statement_print'].includes(page)||ledgerStatementReturn?.building!==current()||!canManage())ledgerStatementReturn=null;
 pendingLedgerWrite=null;
 chargeDraft=null;
 requestId=crypto.randomUUID();
 const b=current();
 if(managerWritePageBlocked(page))page=unitSetupPages.has(page)?'units':managerWriteDestinations[page]||'home';
 const brand=config.loginLogo?'<img src="'+esc(config.loginLogo)+'" alt="آپارتانو" width="118" height="40">':'<strong>آپارتانو</strong>';
 const unreadAlerts=(b?.notifications||[]).filter(item=>!item.read).length;
 const alerts=b&&!staffOnly()?'<button type="button" class="ideal-header-alerts" data-page="notifications" aria-label="مرکز اعلان‌ها'+(unreadAlerts?'، '+fmt(unreadAlerts)+' خوانده‌نشده':'')+'">'+emeraldIcon('bell')+(unreadAlerts?'<span aria-hidden="true">'+fmt(unreadAlerts)+'</span>':'')+'</button>':'';
 let html='<header class="ideal-workspace-header"><div>'+brand+'<small>مدیریت آپارتمان</small></div><div class="ideal-header-actions">'+alerts+button('switch',guest?'خروج از مهمان':'ورود مهمان')+'</div></header>';
 if(guest)html+=publicNavigation(true);
 if(!guest&&config.signout)html+=button('signout','خروج از حساب');
 if(!guest&&config.privacyRequest)html+=button('privacy_request','درخواست حذف داده‌های حساب');
 html+=privacyPolicyLink();
 if(page==='home')html+='<section class="ideal-emerald-welcome"><strong>'+esc(guest?'آقای فلاحی، خوش آمدید':config.name?config.name+'، خوش آمدید':'خوش آمدید')+'</strong><time>'+date(Date.now())+'</time></section>';
 if(guest)html+='<p class="ideal-guest-notice"><strong>حالت مهمان</strong> شما در حالت مهمان هستید و نمی‌توانید چیزی ذخیره کنید.</p>';
 const newBuilding=guest||config.url||config.central?button('building_create','ساختمان جدید'):'';
 if(!b||page==='building_create')html+=newBuilding;
 if(page==='building_create')html+=propertyForm(page,null,[])+membershipQuoteMarkup();
 else if(!b)html+='<p>برای راه‌اندازی ساختمان، «ساختمان جدید» را انتخاب کنید. اگر مالک یا مستأجر هستید، پیوند دعوت مدیر را باز کنید.</p>';
 else{
  if(staffOnly()&&!['home','staff'].includes(page))page='staff';
  const invoices=b.events.filter(e=>e.type==='invoice');
  const cash=Array.from(fundState(b).values()).reduce((sum,f)=>sum+f.balance,0);
  html+='<div class="ideal-building-context"><strong>'+esc(b.name)+'</strong>'+
   (buildings.length>1?button('building_picker','تعویض ساختمان'):'')+newBuilding+'</div>';
  html+=groupedNav(b)+'<h2>'+(names[page]||(({membership:'مدیریت دسترسی واحد',manager:'تعیین مدیر ساختمان',units_bulk:'ورود گروهی واحدها',fund_create:'ایجاد صندوق',fund_transfer:'انتقال بین صندوق‌ها',check_create:'ثبت چک',rental_asset:'تعریف فضای اجاره',rental_request:'درخواست اجاره',meter_create:'تعریف کنتور',meter_read:'قرائت کنتور',meter_replace:'تعویض کنتور',meter_bill:'صدور قبض',budget_save:'تعیین بودجه',purchase_doc:'فاکتور خرید',sale_doc:'فاکتور فروش',space_save:'تنظیم مشاعات',space_book:'درخواست رزرو',message_thread:'گفتگوی خصوصی',debt_reminder:'یادآوری بدهی',print_profile_save:'تنظیمات سربرگ',report_print:'چاپ گزارش',finance_print:'چاپ گزارش دوره',print_thermal:'چاپ حرارتی',receipt_submit:'اعلام پرداخت',receipt_approve:'بررسی رسید',staff_membership:'مدیریت نقش کارکنان',repair_assign:'تعیین تعمیرکار',invoice_adjust:'اصلاح صورتحساب',installment_save:'اقساط',advance_deposit:'دریافت پیش‌پرداخت',advance_apply:'مصرف پیش‌پرداخت',financial_reverse:'ثبت سند معکوس',fund_reconcile:'تطبیق موجودی',tenancy_change:'تغییر دوره'})[page]||'پیش‌نمایش چاپ'))+'</h2>';
  if(['print','print_thermal'].includes(page)){
   const invoice=invoices.find(i=>i.id===target);
   if(invoice)html+=printInvoice(b,invoice,page==='print_thermal')+button('download_pdf','دانلود مستقیم PDF',invoice.id)+button('paper','چاپ یا ذخیره PDF')+button('print','قالب A4',invoice.id)+button('print_thermal','قالب حرارتی ۸۰ میلی‌متری',invoice.id)+button('list','بازگشت به صورتحساب‌ها');
  }
  else if(page==='report_print')html+=printReport(b)+button('download_pdf','دانلود مستقیم PDF')+button('paper','چاپ یا ذخیره PDF')+button('reports','بازگشت به گزارش‌ها');
  else if(page==='finance_print'){
   if(canManage())html+=printReport(b,selectedFinancePeriod())+button('download_pdf','دانلود مستقیم PDF دوره')+button('paper','چاپ یا ذخیره PDF')+button('finance','بازگشت به عملکرد مالی');
  }
  else if(page==='reports')html+=reportView(b);
  else if(page==='advances')html+=advanceView(b);
  else if(page==='tenancies')html+=tenancyView(b);
  else if(page==='tenancy_change'&&canManage())html+=tenancyForm(b);
  else if(page==='reversals'&&canManage())html+=reversalView(b);
  else if(page==='financial_reverse'&&canManage())html+=reversalForm(b,target);
  else if(['invoice_adjust','installment_save','advance_deposit','advance_apply'].includes(page)&&canManage())html+=adjustmentForm(b,page,target);
  else if(page==='print_profile_save'&&canManage())html+=printProfileForm(b);
  else if(page==='staff'||(page==='home'&&staffOnly()))html+=staffView(b);
  else if(page==='staff_membership'&&canManage())html+=staffMembershipForm(b);
  else if(page==='repair_assign'&&canManage())html+=repairAssignForm(b,target);
  else if(page==='home')html+=(canManage()&&!guest&&!readOnly()&&!chargePolicy(b)?'<p>برای صدور شارژ، یک‌بار روش محاسبهٔ این ساختمان را ذخیره کنید. '+button('charge_settings','تنظیم روش محاسبه')+'</p>':'')+dashboardView(b);
  else if(page==='agenda')html+=agendaView(b);
  else if(page==='debtors'&&canManage())html+=debtorView(b);
  else if(page==='payment_receipts')html+=receiptInbox(b);
  else if(page==='receipt_submit')html+=receiptSubmitForm(b,target);
  else if(page==='receipt_approve'&&canManage())html+=receiptApproveForm(b,target);
  else if(page==='receipts'){
   html+=(b.receipts||[]).map(receipt=>row(esc(receipt.title)+' · '+money(receipt.amount),
    '<p>'+date(receipt.at)+' · '+(receipt.status==='posted'?'ثبت شد':'در انتظار بررسی')+'</p><p>شناسه درگاه '+esc(receipt.reference)+'</p>'
   )).join('')||'<p>هنوز پرداخت آنلاین ثبت نشده است.</p>';
   if(!guest&&b.plan&&canManage()){
    if(b.plan.total>0)html+='<p>خرید و تمدید آنلاین عضویت برای نسخهٔ اندروید بازار در نظر گرفته شده است.</p>';
    if(config.payService)html+=onlinePaymentForm('sms',null);
   }
  }
  else if(page==='polls'){
   if(canManage()&&!readOnly())html+='<form><input type="hidden" name="kind" value="poll_create"><label>سؤال<input name="title" maxlength="160" required></label><label>گزینه‌ها، هر گزینه یک خط<textarea name="body" maxlength="1200" required></textarea></label><button>ایجاد نظرخواهی</button></form>';
   for(const poll of b.polls||[]){
    let content=poll.closed?'<ul>'+poll.options.map((choice,i)=>'<li>'+esc(choice)+' · '+fmt(poll.counts[i])+' رأی</li>').join('')+'</ul>':'<p>رأی‌گیری باز است.</p>';
    if(!poll.closed&&poll.eligible.length){
     content+='<form><input type="hidden" name="kind" value="poll_vote"><input type="hidden" name="target" value="'+esc(poll.id)+'">'+
      '<label>واحد<select name="unit">'+poll.eligible.map(id=>'<option value="'+esc(id)+'">'+unit(id)+'</option>').join('')+'</select></label>'+
      '<label>گزینه<select name="choice">'+poll.options.map((choice,i)=>'<option value="'+i+'">'+esc(choice)+'</option>').join('')+'</select></label><button>ثبت رأی</button></form>';
    }
    if(!poll.closed&&canManage()&&!readOnly()){
     content+='<form><input type="hidden" name="kind" value="poll_publish"><input type="hidden" name="target" value="'+esc(poll.id)+'"><button>بستن رأی‌گیری و انتشار نتیجه</button></form>';
    }
    html+=row(esc(poll.title),content);
   }
   if(!b.polls?.length)html+='<p>نظرخواهی ثبت نشده است.</p>';
  }
  else if(page==='community'){
   if(canManage()&&!readOnly())html+='<form><label>نوع<select name="kind"><option value="announcement">اعلان</option><option value="rule">قانون</option></select></label><label>عنوان<input name="title" maxlength="160" required></label><label>متن<textarea name="body" maxlength="3000" rows="4" required></textarea></label><button>انتشار در این ساختمان</button></form>';
   for(const [kind,label] of [['announcement','اعلان‌ها'],['rule','قوانین']]){
    const cards=b.events.filter(event=>event.type===kind).reverse().map(event=>row(
     esc(event.title),'<p>'+esc(event.body).replace(/\n/g,'<br>')+'</p><time>'+date(event.at)+'</time>'
    )).join('');
    const headingId='ideal-community-'+kind;
    html+='<h3 id="'+headingId+'">'+label+'</h3><section class="ideal-record-grid" aria-labelledby="'+headingId+'">'+
     (cards||'<p>هنوز موردی ثبت نشده است.</p>')+'</section>';
   }
  }
  else if(page==='list'){
   if(!guest&&!staffOnly()&&config.url)html+=invoiceQrLookupView();
   html+=rentalCreditView(b);
   html+='<section class="ideal-record-grid" aria-label="فهرست صورتحساب‌ها">'+
    (invoices.slice().reverse().map(invoice=>
     '<div class="ideal-invoice-entry">'+card(invoice)+
     (!guest&&!canManage()&&config.payCharge&&left(invoice)>0?onlinePaymentForm('charge',left(invoice),invoice.id):'')+'</div>'
    ).join('')||'<p>هنوز صورتحساب ندارید.</p>')+'</section>';
  }
  else if(page==='units_bulk'&&canManage()&&!readOnly()){
   html+=button('unit_template','دانلود نمونه Excel')+'<form><label>طبقه<select name="floor" required>'+b.floors.map(f=>'<option value="'+esc(f.id)+'">'+esc(f.name)+'</option>').join('')+'</select></label>'+
    '<label>فایل Excel یا CSV<input type="file" name="unit_file" accept=".xlsx,.csv,.tsv,.txt"></label><label>یا کپی ستون‌ها از Excel<textarea name="rows" maxlength="30000" rows="8"></textarea></label>'+
    '<p>ترتیب ستون‌ها: '+unitHeaders.join('، ')+'؛ فقط شماره و متراژ اجباری است. حداکثر ۱۰۰ ردیف.</p><button>ثبت گروهی</button></form>';
  }
  else if(['floor_save','unit_save'].includes(page)&&canManage()){
   const entries=page==='floor_save'?b.floors:b.units;
   html+=propertyForm(page,entries?.find(item=>item.id===target),b.floors||[]);
  }
  else if(page==='units'){
   const receiptUnitIds=canManage()?new Set(b.events.filter(isDirectUnitReceipt).map(e=>e.unit)):new Set();
   const floors=new Map((b.floors||[]).map(f=>[f.id,f.name]));
   const invoicesByUnit=new Map();
   for(const invoice of invoices){
    if(!invoicesByUnit.has(invoice.unit))invoicesByUnit.set(invoice.unit,[]);
    invoicesByUnit.get(invoice.unit).push(invoice);
   }
   if(canManage())html+=button('unit_statement','کارت حساب واحد');
   html+='<section class="ideal-record-grid" aria-label="واحدهای ساختمان">'+(b.units.map(u=>row(esc(unitLocation(u,u.floor&&floors.get(u.floor)))+' · '+esc(u.area)+' متر مربع'+(u.floor?' · '+esc(floors.get(u.floor)):''),(canManage()?'<p>تعداد ساکنان: '+esc(u.occupants??'تعیین نشده')+' · پارکینگ: '+esc(u.parking??'تعیین نشده')+' · انباری: '+esc(u.storage??'تعیین نشده')+'</p>'+[['owner','مالک'],['tenant','مستأجر']].map(([k,label])=>u[k+'_name']||u[k+'_phone']?'<p>'+label+' · '+esc(u[k+'_name']||'')+' · '+esc(u[k+'_phone']||'')+'</p>':'').join(''):'')+(u.people||[]).map(p=>'<p>'+(p.kind==='owner'?'مالک':'مستأجر')+' · '+esc(p.name)+'</p>').join('')+(invoicesByUnit.get(u.id)||[]).map(card).join('')+(canManage()?button('unit_save','ویرایش واحد',u.id)+button('unit_statement','دیدن کارت حساب',u.id)+(receiptUnitIds.has(u.id)?button('ledger','دریافت‌های این واحد',u.id):''):''))).join('')||'<p>واحدی در دسترس نیست.</p>')+'</section>';
  }
  else if(page==='unit_statement'&&canManage()){
   if(ledgerStatementReturn)html+=button('ledger_statement_return','بازگشت به گردش صندوق');
   html+=unitStatementView(b,invoices,target,statementPeriod,statementRange);
  }
  else if(page==='unit_statement_print'&&canManage()){
   const selected=b.units.find(u=>u.id===target);
   if(selected)html+=printUnitStatement(b,selected,statementPeriod,statementRange)+button('download_pdf','دانلود PDF کارت حساب')+button('paper','چاپ یا ذخیره PDF کارت حساب')+button('unit_statement_back','بازگشت به کارت حساب');
  }
  else if(page==='finance'&&canManage())html+=financeView(b);
  else if(page==='recurring'&&canManage())html+=recurringView(b);
  else if(page==='recurring_save'&&canManage())html+=recurringForm(b);
  else if(['budget_save','purchase_doc','sale_doc'].includes(page)&&canManage())html+=financeForm(b,page);
  else if(page==='meters'&&canManage())html+=meterView(b);
  else if(['meter_create','meter_read','meter_replace','meter_bill'].includes(page)&&canManage())html+=meterForm(b,page,target);
  else if(page==='notifications')html+=notificationView(b);
  else if(page==='debt_reminder'&&canManage())html+=debtReminderForm(b);
  else if(page==='messages')html+=messageView(b);
  else if(page==='message_thread')html+=messageThread(b,target);
  else if(page==='spaces')html+=spaceView(b);
  else if(page==='space_book'||(page==='space_save'&&canManage()))html+=spaceForm(b,page,target);
  else if(page==='rentals')html+=rentalView(b);
  else if(page==='rental_request'||(page==='rental_asset'&&canManage()))html+=rentalForm(b,page);
  else if(page==='funds'&&canManage())html+=fundView(b);
  else if(page==='fund_reconcile'&&canManage())html+=fundReconcileForm(b);
  else if(['fund_create','fund_transfer'].includes(page)&&canManage())html+=fundForm(b,page);
  else if(page==='checks'&&canManage())html+=checkView(b);
  else if(page==='check_create'&&canManage())html+=checkForm(b,invoices);
  else if(page==='ledger')html+=cashLedgerView(b,invoices,cash);
  else if(page==='payment'&&canManage())html+=unitReceiptForm(b);
  else if(page==='charge_settings'&&canManage())html+=chargeSettingsForm(b);
  else if(page==='charge_batch'&&canManage())html+=chargeForm(b);
  else if(page==='repair')html+=b.units.length?form(b,invoices,target):'<p>واحدی در دسترس نیست.</p>';
  else if(page==='repairs'){
   const completed=new Set(b.events.filter(e=>e.type==='done').map(e=>e.target));
   const cards=b.events.filter(e=>e.type==='repair').reverse().map(e=>{
    const done=completed.has(e.id);
    const status='<span class="ideal-receipt-status" data-status="'+(done?'approved':'pending')+'">'+
     (done?'انجام شد':'در انتظار رسیدگی')+'</span>';
    return row(unit(e.unit)+' · '+esc(e.title)+status,
     '<p>'+date(e.at)+'</p><p>'+esc(e.body||'')+'</p>'+
     (e.has_image?button('attachment_view','مشاهده تصویر تعمیر',e.id):'')+
     (!done&&canManage()?button('done','تکمیل درخواست',e.id):''));
   }).join('');
   html+='<section class="ideal-record-grid" aria-label="فهرست درخواست‌های تعمیر">'+
    (cards||'<p>درخواستی ثبت نشده است.</p>')+'</section>';
  }
  else if(page==='settlements'&&central())html+=settlements(b);
  else if(page==='settlement_account'&&central())html+='<form><label>شماره شبا<input name="iban" required value="'+esc(b.settlement_iban||'')+'"></label><button>ثبت شبا</button></form>';
  else if(page==='settlement'&&central())html+='<form><input name="target" type="hidden" value="'+esc(target)+'"><label>کد رهگیری واریز انجام‌شده<input required name="reference" maxlength="100"></label><button>ثبت واریز</button></form>';
  else if(page==='manager_access'&&central())html+='<form>'+accountFields()+'<label>عملیات<select name="grant"><option value="yes">افزودن مدیر</option><option value="no">لغو دسترسی</option></select></label><button>ذخیره دسترسی مدیر</button></form>';
  else if(page==='manager' &&config.central)html+='<form>'+accountFields()+'<button>تعیین مدیر</button></form>';
  else if(page==='membership'&&canManage())html+='<form><label>شماره موبایل<input required name="member" type="tel"></label>'+'<label>واحد<select name="unit">'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label><label>نقش<select name="role"><option value="owner">مالک</option><option value="resident">ساکن / مستأجر</option></select></label><label>عملیات<select name="grant"><option value="yes">افزودن دسترسی</option><option value="no">حذف دسترسی</option></select></label><button>ثبت</button></form>';
  else if(canManage()&&(!settlementPages.includes(page)||central()))html+=form(b,invoices,target);
 }
 if(readOnly())html+='<p id="ideal-membership-readonly" role="status">اطلاعات ساختمان قابل مشاهده است. برای ثبت تغییرات، عضویت را تمدید کنید.</p>';
 if(b?.plan&&page==='home'&&canManage()&&!guest){
  const plan=b.plan;
  const price=value=>value==null?'تعیین نشده':money(value);
  const membershipStatus={free:'رایگان',active:'فعال',expired:'منقضی',pending:'در انتظار ثبت'}[plan.status];
  const expiry=plan.ends_at&&plan.status!=='free'?'<p>پایان اعتبار '+date(plan.ends_at*1000)+'</p>':'';
  html+=row('عضویت · '+esc(plan.name)+' · '+fmt(plan.units)+' واحد',
   '<p>وضعیت '+esc(membershipStatus)+'</p>'+expiry+'<p>نرخ هر واحد '+price(plan.rate)+'</p><p>جمع هر '+esc(plan.period)+' '+price(plan.total)+'</p>'+
   '<p>اعتبار پیامک '+money(plan.balance)+'</p><p>ورود با بله رایگان است.</p><p>هر قطعه پیامک ورود '+price(plan.otp)+' · یادآوری '+price(plan.reminder)+'</p>');
 }
 if(b&&page==='units'&&canManage()){
  html+='<h3>طبقات</h3>'+(b.floors||[]).map(f=>row(esc(f.name),button('floor_save','ویرایش طبقه',f.id))).join('');
  html+=button('floor_save','افزودن طبقه');
  if(b.floors?.length)html+=button('unit_save','افزودن واحد')+button('units_bulk','ورود گروهی واحدها');
 }
 if(b&&page==='units'&&canManage())html+=button('membership','مدیریت دسترسی واحد');
 if(b&&page==='units'&&config.central&&!guest)html+='<p>مدیر ساختمان: '+esc(b.app_manager||'تعیین نشده')+'</p>'+button('manager','تعیین مدیر ساختمان')+(b.app_manager?'<p>مدیران دیگر: '+esc((b.additional_managers||[]).join('، ')||'ندارد')+'</p>'+button('manager_access','مدیریت دسترسی مدیران'):'');
 root.innerHTML=html+'<p role="alert" aria-live="assertive"></p>'+(b&&page!=='building_create'?mobileNav():'');
 enhanceDateFields();
 root.querySelector('nav [data-page="'+page+'"]')?.setAttribute('aria-current','page');
 if(page==='ledger'&&target&&canManage()){
  const selector=root.querySelector('[data-ledger-unit-filter]');
  if(selector&&Array.from(selector.options).some(option=>option.value===target)){
   selector.value=target;
   applyLedgerFilters(selector.closest('[data-cash-ledger]'));
  }
 }
 root.querySelector('form input')?.focus();
}
function accountFields(){return '<label>شماره موبایل<input required name="member" type="tel"></label><label>نام کاربر جدید<input name="name"></label>'}
async function authRequest(url,body){
 const result=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'X-Ideal-App':'1','Content-Type':'application/json'},body:JSON.stringify(body)});
 if(!result.ok){
  const payload=await result.json().catch(()=>null);
  throw Error(typeof payload?.message==='string'&&payload.message?payload.message:'ارتباط برقرار نشد. دوباره امتحان کنید.');
 }

}
function error(e){const alert=root.querySelector('[role=alert]');if(alert){alert.textContent=e.message||'عملیات ناموفق بود.';alert.scrollIntoView?.({block:'nearest'});}}
async function load(){
 if(!guest&&config.requestCode&&inviteToken){landing();return}
 if(!guest&&!config.url){landing();return}
 busy=true;
 root.innerHTML='<p>در حال دریافت اطلاعات…</p>';
 try{
  const workspace=guest?sample():await api();
  if(!Array.isArray(workspace))throw Error('پاسخ دریافت اطلاعات معتبر نیست.');
  buildings=workspace;
  page=!guest&&new URLSearchParams(location.search).has('payment_result')?'receipts':'home';
  const ask=!guest&&buildings.length>1&&(config.manager!==false||buildings.some(b=>b.canManage===true));
  index=ask?-1:0;
  if(ask)renderBuildingPicker();else renderEntry();
 }
 catch(e){
  if(!guest&&showWorkspaceSignIn(e))return;
  root.innerHTML='<p role="alert"></p>'+button('retry','تلاش مجدد')+button('switch','ورود مهمان');error(e);
 }
 finally{busy=false}
}
// A lost response is not proof of failure. Re-read the same building before
// telling the manager to retry, without ever issuing a second POST here.
let pendingLedgerWrite=null;
async function saveWorkspaceEntry(entry){
 if(!['invoice','payment','expense','advance_deposit'].includes(entry.type))return {saved:await api(entry),workspace:null};
 const fingerprint=JSON.stringify(entry);
 const sameForm=pendingLedgerWrite?.id===entry.id;
 if(sameForm&&pendingLedgerWrite.fingerprint!==fingerprint)throw Error('نتیجهٔ ثبت قبلی هنوز مشخص نیست. در همین فرم با اطلاعات قبلی دوباره تلاش کنید یا دفتر مالی را بررسی کنید.');
 try{
  const saved=await api(entry);
  pendingLedgerWrite=null;
  return {saved,workspace:null};
 }
 catch(err){
  if(err.httpStatus&&err.httpStatus<500&&err.httpStatus!==409)throw err;
  pendingLedgerWrite={id:entry.id,fingerprint};
  let workspace;
  try{workspace=await api();}catch{
   throw Error('نتیجهٔ ثبت مشخص نیست. وقتی اینترنت وصل شد، از همین فرم دوباره تلاش کنید.');
  }
  const building=Array.isArray(workspace)?workspace.find(b=>b.id===entry.building):null;
  if(!building)throw Error('نتیجهٔ ثبت مشخص نیست؛ برای بررسی، دسترسی به همین ساختمان لازم است.');
  const document=building.events?.find(e=>e.id===entry.id);
  if(!document){
   if(err.httpStatus===409)throw err;
   throw Error('ثبت این سند هنوز تأیید نشده. از همین فرم دوباره تلاش کنید.');
  }
  const fields={invoice:['unit','role','title'],payment:['target','method','reference','fund'],expense:['title','fund','category'],advance_deposit:['unit','role','fund','method','reference','title']}[entry.type];
  const matches=document.type===entry.type&&document.amount===entry.amount&&fields.every(key=>key==='title'?(document[key]??'')===(entry[key]??'').trim():(document[key]??'')===(entry[key]??''))
   &&(!['expense','advance_deposit'].includes(entry.type)||!!document.has_image===!!entry.image);
  if(!matches)throw Error('سند قبلی با همین شناسه ثبت شده، اما با اطلاعات فعلی فرق دارد. قبل از ثبت سند جدید، دفتر مالی را بررسی کنید.');
  pendingLedgerWrite=null;
  return {saved:{saved:true},workspace};
 }
}
async function save(e,sourceForm){
 if(busy)return;
 if(guest){
  page='home';render();
  root.querySelector('[role=alert]').textContent='شما در حالت مهمان هستید و نمی‌توانید چیزی ذخیره کنید.';
  return;
 }
 const statusConfig={
  expense:['#expense-submit-status','ثبت هزینه'],
  invoice:['#invoice-submit-status','صدور شارژ'],
  advance_deposit:['#unit-receipt-submit-status','ثبت دریافت']
 };
 const [statusSelector,operation]=statusConfig[e.type]||['','ثبت اطلاعات'];
 const feedback=statusSelector&&sourceForm?.nextElementSibling?.matches(statusSelector)?sourceForm.nextElementSibling:null;
 const alert=root.querySelector('[role=alert]');
 if(feedback&&navigator.onLine===false){
  if(alert)alert.textContent='';
  feedback.textContent='اینترنت قطع است. درخواست تازه‌ای ارسال نشد؛ بعد از وصل اینترنت، دوباره «'+operation+'» را بزنید.';
  return;
 }
 busy=true;
 const activeForm=sourceForm||root.querySelector('form:focus-within')||root.querySelector('form');
 const submitters=Array.from(activeForm?.querySelectorAll('button:not([type]),button[type=submit]')||[]).filter(btn=>!btn.disabled);
 activeForm?.setAttribute('aria-busy','true');
 submitters.forEach(btn=>{btn.disabled=true;});
 if(alert)alert.textContent=feedback?'':'در حال ثبت اطلاعات…';
 if(feedback)feedback.textContent='در حال '+operation+'…';
 try{
  const b=current();
  if(e.type!=='import'){
   e.id=requestId;
   if(e.type!=='building_create'){
    if(readOnly()&&e.type!=='poll_vote')throw Error('برای ثبت تغییرات، عضویت را تمدید کنید.');
    e.building=b.id;
   }
   if(e.amount!==undefined){
    e.amount=Number(digits(e.amount));
    if(!Number.isSafeInteger(e.amount)||e.amount<(['fund_create','budget_save'].includes(e.type)?0:1)||e.amount>1e12)throw Error('مبلغ نامعتبر است');
   }
   if(e.title!==undefined&&!e.title.trim()&&!['fund_transfer','check_create','advance_deposit'].includes(e.type))throw Error('عنوان را وارد کنید');
   if(['payment','collected_payment'].includes(e.type)){
    if(e.amount>left(b.events.find(x=>x.id===e.target)))throw Error('مبلغ بیشتر از مانده است');
    e.reference=e.method==='bank'?digits(e.reference.trim()):'';
    if(e.method==='bank'&&!e.reference)throw Error('رهگیری لازم است');
    if(e.reference&&b.events.some(x=>x.reference===e.reference))throw Error('رهگیری تکراری است');
   }
  }
  if(!canManage()&&!['building_create','poll_vote','repair','rental_request','space_book','space_cancel','message_send','message_read','notice_read','notice_preference','receipt_submit'].includes(e.type)&&!(e.type==='staff_done'&&staffRoles().includes('technician'))&&!(e.type==='guard_arrival'&&staffRoles().includes('guard')))throw Error('دسترسی به این عملیات ندارید');
  if(e.type==='recurring_save'&&e.kind==='charge'){
   const keys=chargeKeys[e.charge_method];if(!keys)throw Error('روش نامعتبر است.');
   e.rates=Object.fromEntries(keys.map(k=>{const n=digits(e['rate_'+k]);if(!/^\d+$/.test(n)||Number(n)>1e9)throw Error('نرخ نامعتبر است.');return [k,Number(n)];}));
   for(const k of Object.keys(rateLabels))delete e['rate_'+k];
  }
  if(['meter_create','meter_read','meter_replace'].includes(e.type)){
   const raw=digits(e.reading.trim());if(!/^\d+$/.test(raw)||Number(raw)>1e9)throw Error('عدد کنتور نامعتبر است');e.reading=Number(raw);
  }
  if(['purchase_doc','sale_doc'].includes(e.type)){
   const raw=e.items.trim().split(/\r?\n/).filter(v=>v.trim());
   if(!raw.length||raw.length>100)throw Error('تعداد اقلام نامعتبر است.');
   e.lines=raw.map(line=>{const parts=line.split('|').map(v=>v.trim());if(parts.length!==3||!parts[0])throw Error('هر قلم باید عنوان، تعداد و قیمت داشته باشد.');const qty=digits(parts[1]),price=digits(parts[2]);if(!/^\d+$/.test(qty)||!/^\d+$/.test(price))throw Error('تعداد و قیمت نامعتبر است.');return {title:parts[0],qty:Number(qty),price:Number(price)};});
   delete e.items;
  }
  if(e.type==='space_save'){
   for(const key of ['fee','capacity','limit']){const raw=digits(String(e[key]??'').trim());if(!/^\d+$/.test(raw))throw Error('مقدار عددی نامعتبر است.');e[key]=Number(raw);}
  }
  if(e.type==='space_book'){
   [e.unit,e.role]=e.booking_account.split(':');delete e.booking_account;
   const raw=digits(e.guests.trim());if(!/^\d+$/.test(raw))throw Error('تعداد نفرات نامعتبر است.');e.guests=Number(raw);
  }
  if(e.type==='poll_vote')e.choice=Number(e.choice);
  if(['membership','manager','manager_access','repair_assign','tenancy_change'].includes(e.type))e.member=digits(e.member.trim());
  if(e.type==='settlement_account')e.iban=digits(e.iban).replace(/\s/g,'').toUpperCase();
  if(['membership','manager_access'].includes(e.type))e.grant=e.grant==='yes';
  if(e.type==='units_bulk'){
   const raw=e.unit_file?.size?await readUnitWorkbook(e.unit_file):e.rows;
   e.rows=parseUnitRows(raw);delete e.unit_file;
  }
  if(e.type==='unit_save'){
   e.area=Number(digits(e.area));
   if(e.occupants?.trim()){e.occupants=Number(digits(e.occupants));if(!Number.isInteger(e.occupants)||e.occupants<0||e.occupants>1000)throw Error('تعداد ساکنان نامعتبر است');}
   else delete e.occupants;
   for(const key of ['parking','storage']){if(e[key]?.trim()){const n=digits(e[key].trim());if(!/^\d+$/.test(n)||Number(n)>1000)throw Error('تعداد پارکینگ یا انباری نامعتبر است.');e[key]=Number(n);}else delete e[key];}
   for(const key of ['owner_phone','tenant_phone'])if(e[key])e[key]=digits(e[key].trim());
  }
  if(e.type==='installment_save'){
   e.rows=e.installments.trim().split(/\r?\n/).filter(v=>v.trim()).map(line=>{const parts=line.split('|').map(v=>digits(v.trim()));if(parts.length!==2||!/^\d+$/.test(parts[1]))throw Error('تاریخ و مبلغ قسط نامعتبر است.');return {on:jalaliToIso(parts[0]),amount:Number(parts[1])};});
   delete e.installments;
  }
  if(e.type==='advance_deposit'){
   if(e.title!==undefined){e.title=e.title.trim();if(!e.title)delete e.title;}
   e.reference=digits((e.reference||'').trim());
   if('method' in e&&(!Object.hasOwn(unitReceiptMethods,e.method)||!b.units.some(u=>u.id===e.unit)))throw Error('شماره واحد و روش دریافت را انتخاب کنید.');
  }
  if(e.type==='tenancy_change'&&!window.confirm('تغییر دوره سکونت و لغو دسترسی قبلی را تأیید می‌کنید؟'))return;
  if(e.type==='fund_reconcile'){const raw=digits(e.actual.trim());if(!/^-?\d+$/.test(raw)||Math.abs(Number(raw))>1e12)throw Error('موجودی واقعی نامعتبر است.');e.actual=Number(raw);}
  if('image' in e){
   const image=await encodePrivateImage(e.image);
   if(image)e.image=image;else delete e.image;
  }
  if(e.type==='receipt_submit'){
   e.reference=digits(e.reference.trim());
   if(!e.image||!e.reference)throw Error('تصویر و شماره رهگیری لازم است.');
  }
  let invite='';
  {
   const {saved,workspace}=await saveWorkspaceEntry(e);
   invite=saved.invite||'';
   const priorRole=workspaceRole();
   try{
    const updated=workspace??await api();
    const created=e.type==='building_create';
    const target=created?saved.id:e.type==='import'&&!b?updated[0]?.id:b?.id;
    if(!adoptWorkspace(updated,target,priorRole,true,created))return;
   }catch(err){
    if(!showWorkspaceSignIn(err,true))root.innerHTML='<p>ثبت شد. دریافت مجدد ناموفق بود.</p>'+button('retry','بازخوانی');
    return;
   }
  }
  page=(e.type==='advance_deposit'&&e.method?'ledger':null)||({charge_settings_save:'charge_settings',recurring_save:'recurring',recurring_run:'recurring',recurring_stop:'recurring',tenancy_change:'tenancies',fund_reconcile:'funds',financial_reverse:'reversals',invoice_adjust:'list',installment_save:'list',advance_apply:'list',advance_deposit:'advances',repair_assign:'staff',staff_done:'staff',guard_arrival:'staff',receipt_submit:'payment_receipts',receipt_approve:'payment_receipts',receipt_reject:'payment_receipts',print_profile_save:'reports',notice_read:'notifications',notice_preference:'notifications',debt_reminder:'notifications',message_send:'message_thread',message_read:'message_thread',poll_create:'polls',poll_vote:'polls',poll_publish:'polls',units_bulk:'units',manager_access:'units',announcement:'community',rule:'community',building_create:'units',floor_save:'units',unit_save:'units',settlement:'settlements',settlement_account:'settlements',collected_payment:'settlements',charge_issue:'list',fund_create:'funds',fund_transfer:'funds',check_create:'checks',check_clear:'checks',check_return:'checks',rental_asset:'rentals',rental_request:'rentals',rental_approve:'rentals',rental_reject:'rentals',meter_create:'meters',meter_read:'meters',meter_replace:'meters',meter_bill:'meters',budget_save:'finance',purchase_doc:'finance',sale_doc:'finance',space_save:'spaces',space_book:'spaces',space_approve:'spaces',space_reject:'spaces',space_cancel:'spaces',invoice:'list',payment:'list',expense:'ledger',repair:'repairs',done:'repairs'})[e.type]||'home';
  if(e.type==='budget_save'){
   if(e.period.startsWith('j-'))[financeYear,financeJalaliMonth]=e.period.slice(2).split('-').map(Number);
   else financeMonth=e.period;
   financeAnnual=false;
  }
  if(e.type==='membership'&&['accountant','guard','technician'].includes(e.role))page='staff';
  render(['message_send','message_read'].includes(e.type)?e.target:'');
  if(invite){
   root.querySelector('[role=alert]').innerHTML='<p>این پیوند را خصوصی برای فرد دعوت‌شده بفرستید. اعتبار آن ۴۸ ساعت است.</p><label>پیوند دعوت<input dir="ltr" readonly value="'+esc(invite)+'"></label>';
   root.querySelector('[role=alert] input').select();
   return;
  }
  root.querySelector('[role=alert]').textContent='ثبت شد';
 }catch(err){if(feedback?.isConnected)feedback.textContent=err.message||(operation+' ناموفق بود.');else error(err)}finally{busy=false;activeForm?.removeAttribute('aria-busy');submitters.forEach(btn=>{btn.disabled=false;});}
}
root.addEventListener('invalid',ev=>{const el=ev.target;if(el.matches('input,select,textarea'))el.setAttribute('aria-invalid','true');},true);
root.addEventListener('keydown',ev=>{
 const el=ev.target;
 if(ev.key!=='Enter'||ev.isComposing||ev.keyCode===229||page!=='payment'||!canManage()||!el.matches('[data-direct-receipt-search]'))return;
 ev.preventDefault();
 const select=el.form?.elements.unit;
 if(!ev.repeat&&select?.options.length>1)select.focus();
});
const unitSearchOptions=new WeakMap(), directReceiptSearchOptions=new WeakMap();
const normalizeUnitSearch=value=>digits(value).replace(/ي/g,'ی').replace(/ك/g,'ک').trim().toLowerCase();
root.addEventListener('input',ev=>{
 const el=ev.target;
 if(page==='payment'&&canManage()&&el.matches('[data-direct-receipt-search]')){
  const select=el.form.elements.unit,result=el.form.querySelector('#direct-receipt-search-status');
  let state=directReceiptSearchOptions.get(select);
  if(!state){
   const initial=Array.from(select.options);
   state={all:initial.map(option=>({option,label:normalizeUnitSearch(option.textContent)})),visible:initial};
   directReceiptSearchOptions.set(select,state);
  }
  const terms=normalizeUnitSearch(el.value).split(/\s+/).filter(Boolean);
  const visible=state.all.filter(({option,label})=>!option.value||terms.every(term=>label.includes(term))).map(({option})=>option);
  if(visible.length!==state.visible.length||visible.some((option,i)=>option!==state.visible[i])){
   const selected=select.value;
   select.replaceChildren(...visible);
   select.value=visible.some(option=>option.value===selected)?selected:'';
   state.visible=visible;
  }
  const count=visible.length-1;
  const message=terms.length?(count?fmt(count)+' واحد پیدا شد.':'واحدی با این جست‌وجو پیدا نشد.'):'';
  if(result.textContent!==message)result.textContent=message;
  return;
 }
 if(page==='unit_statement'&&canManage()&&el.matches('[data-unit-statement-search]')){
  const select=root.querySelector('[data-unit-statement]');
  const result=root.querySelector('[data-unit-statement-search-result]');
  if(!select||!result)return;
  let state=unitSearchOptions.get(select);
  if(!state){
   const initial=Array.from(select.options);
   state={all:initial.map(option=>({option,label:normalizeUnitSearch(option.textContent)})),visible:initial};
   unitSearchOptions.set(select,state);
  }
  const terms=normalizeUnitSearch(el.value).split(/\s+/).filter(Boolean);
  const selected=select.value;
  let count=0;
  const visible=state.all.filter(({option,label})=>{
   if(!option.value)return true;
   if(terms.every(term=>label.includes(term))){count++;return true;}
   return option.value===selected;
  }).map(({option})=>option);
  if(visible.length!==state.visible.length||visible.some((option,i)=>option!==state.visible[i])){
   select.replaceChildren(...visible);
   select.value=selected;
   state.visible=visible;
  }
  const message=terms.length?(count?fmt(count)+' واحد پیدا شد.':'واحدی با این جست‌وجو پیدا نشد.'):'';
  if(result.textContent!==message)result.textContent=message;
  return;
 }
 el.removeAttribute?.('aria-invalid');
 if(el.id==='ideal-invoice-qr'&&!busy){root.querySelector('[data-invoice-qr-result]').textContent='';return;}
 if(el.getAttribute?.('aria-describedby')==='ideal-otp-status'){el.removeAttribute('aria-describedby');root.querySelector('#ideal-otp-status').textContent='';}
 const fieldError=el.getAttribute?.('aria-describedby');
 if(['ideal-unit-field-error','ideal-ledger-amount-error'].includes(fieldError)){
  el.removeAttribute('aria-describedby');
  const status=el.form?.querySelector('#'+fieldError);
  status?.replaceChildren();
  status?.removeAttribute('data-invoice-balance-error');
 }
 if(['legacy_budget_day','legacy_rental_day'].includes(el.name)){
  const output=el.form?.querySelector(el.name==='legacy_budget_day'?'[data-legacy-budget-range]':'[data-legacy-rental-range]');
  if(output){
   try{output.textContent=el.value?historicalPeriodLabel(jalaliToIso(el.value).slice(0,7)):'—';}catch{output.textContent='تاریخ شمسی معتبر انتخاب کنید.';}
  }
  return;
 }
 if(el.id!=='ideal-quote-units')return;
 const output=root.querySelector('[data-ideal-quote-result]');
 if(!output)return;
 const quote=monthlyMembershipQuote(el.value);
 if(!quote){
  output.textContent=el.value.trim()?'تعداد واحدها را به صورت یک عدد صحیح بزرگ‌تر از صفر وارد کنید.':'';
  if(el.value.trim())el.setAttribute('aria-invalid','true');
  return;
 }
 output.textContent=quote.rate
  ? 'نرخ هر واحد: '+money(quote.rate)+' در ماه؛ جمع اشتراک '+fmt(quote.units)+' واحد: '+money(quote.total)+' در ماه'
  : 'اشتراک ماهانه برای '+fmt(quote.units)+' واحد رایگان است.';
});
root.addEventListener('submit',async ev=>{
 ev.preventDefault();
 if(busy)return;
 if(ev.target.matches('[data-invoice-qr]'))return submitInvoiceQr(ev.target);
 let data;
 const ignoresLegacy=ev.target.matches('[data-charge-preview]')&&ev.submitter?.matches('[data-rental-persian],[data-rental-transition]');
 try{data=normalizeDateFields(ev.target,Object.fromEntries(new FormData(ev.target)),ignoresLegacy?'legacy_rental_day':null);}catch(err){error(err);return;}
 if(ev.target.matches('[data-unit-statement-dates]')){
  if(page!=='unit_statement'||!canManage())return;
  const from=data.from||'',to=data.to||'';
  if(from&&to&&from>to){error(Error('تاریخ شروع نباید پس از تاریخ پایان باشد.'));return;}
  render(root.querySelector('[data-unit-statement]')?.value||'',root.querySelector('[data-unit-account-period]')?.value||'',[from,to]);
  root.querySelector('[data-unit-statement-dates] button[type=submit]')?.focus();
  return;
 }
 if(ev.target.matches('[data-legacy-report-period]')){
  if(!guest&&page==='finance'&&financeCalendar==='legacy'){
   financeMonth=data.legacy_anchor.slice(0,7);
   render();root.querySelector('[data-legacy-report-period] button[type=submit]')?.focus();
  }
  return;
 }
 if(!guest&&page==='unit_save'&&!validateUnitFields(ev.target,data))return;
 if(!guest&&!validateLedgerAmount(ev.target,data))return;
 if(ev.target.matches('[data-unit-receipt]'))return save({...data,type:'advance_deposit'},ev.target);
 if(ev.target.matches('[data-expense]'))return save({...data,type:'expense'},ev.target);
 if(ev.target.matches('[data-invoice]'))return save({...data,type:'invoice'},ev.target);
 if(page==='invoice_payment')return save({...data,type:'payment'});
 if(ev.target.matches('[data-charge-settings]')){
  try{
   const keys=Object.hasOwn(chargeKeys,data.charge_method)?chargeKeys[data.charge_method]:null;
   if(!keys)throw Error('روش محاسبه معتبر نیست.');
   const rates=Object.fromEntries(keys.map(key=>{
    const raw=digits((data['rate_'+key]||'').trim());
    if(!/^\d+$/.test(raw)||Number(raw)>1e9)throw Error('نرخ شارژ نامعتبر است.');
    return [key,Number(raw)];
   }));
   return await save({type:'charge_settings_save',charge_method:data.charge_method,rates,vacancy:data.vacancy});
  }catch(err){error(err);return;}
 }
 if(ev.target.matches('[data-charge-preview]')){
  busy=true;
  try{
   const policy=chargePolicy(current());
   if(!policy||!data.title.trim())throw Error('عنوان و روش محاسبهٔ ذخیره‌شده لازم است.');
   const transition=ev.submitter?.hasAttribute('data-rental-transition')===true;
   const solar=transition||ev.submitter?.hasAttribute('data-rental-persian')===true;
   if(solar)chargeDraft=null;
   if(transition&&guest)throw Error('پیش‌نمایش گذار برای حساب مدیر در دسترس است.');
   const rental_period=solar?'j-'+data.rental_jyear+'-'+String(data.rental_jmonth).padStart(2,'0'):(guest?'':(data.legacy_rental_day||'').slice(0,7));
   if(solar&&!financeJalaliBounds(rental_period))throw Error('سال و ماه شمسی معتبر را انتخاب کنید.');
   const input={...policy,title:data.title,role:data.role,rental_period,...(transition?{rental_transition_preview:true}:{})};
   const quote=guest?guestChargeQuote(current(),input):await api({...input,building:current().id,id:requestId,type:'charge_preview'});
   if(solar&&(quote.rental?.preview_only!==true||!quote.rental.bounds))throw Error('پیش‌نمایش شمسی در این نسخه آماده نیست.');
   if(transition&&quote.rental?.transition?.period!==rental_period)throw Error('پیش‌نمایش گذار اجاره در این نسخه آماده نیست.');
   chargeDraft=solar?null:{...input,...quote.settings,building:current().id,rows:quote.rows,...(quote.rental?{rental_token:quote.rental.token}:{})};
   displayChargeQuote(ev.target,quote);
  }catch(err){error(err)}finally{busy=false}
  return;
 }
 if(ev.target.matches('[data-charge-confirm]')){
  if(!chargeDraft||chargeDraft.building!==current()?.id)return error(Error('پیش‌نمایش معتبر نیست.'));
  try{
   const rows=chargeDraft.rows.map((item,i)=>{
    const raw=digits(data['charge_'+i].trim());
    if(!/^\d+$/.test(raw)||Number(raw)>1e12)throw Error('مبلغ نهایی نامعتبر است.');
    return {...item,amount:Number(raw)};
   });
   await save({...chargeDraft,type:'charge_issue',rows});
  }catch(err){error(err)}
  return;
 }
 if(ev.target.matches('[data-online-payment]')){
  if(guest){page='home';render();root.querySelector('[role=alert]').textContent='شما در حالت مهمان هستید و نمی‌توانید چیزی ذخیره کنید.';return;}
  busy=true;
  try{
   const amount=Number(digits(data.amount));
   if(!Number.isSafeInteger(amount)||amount<100||amount>50000000)throw Error('مبلغ باید بین ۱۰۰ تا ۵۰ میلیون تومان باشد.');
   const result=await fetch(config.payUrl,{method:'POST',credentials:'same-origin',headers:{'X-Ideal-App':'1','Content-Type':'application/json'},
    body:JSON.stringify({building:current().id,purpose:data.purpose,target:data.target,amount})});
   const reply=await result.json();
   if(!result.ok)throw Error(reply.message||'خطا در اتصال به درگاه');
   const url=new URL(reply.url);
   if(url.origin!=='https://panel.aqayepardakht.ir'||!url.pathname.startsWith('/startpay/'))throw Error('نشانی درگاه نامعتبر است.');
   location.assign(url.href);
  }catch(err){error(err)}finally{busy=false}
  return;
 }
 if(page==='budget_save'&&data.budget_year){
  data.period='j-'+data.budget_year+'-'+String(data.budget_month).padStart(2,'0');
  if(!financeJalaliBounds(data.period)){error(Error('ماه بودجه نامعتبر است.'));return;}
  delete data.budget_year;delete data.budget_month;
 }
 if(page==='budget_save'&&data.legacy_budget_day){
  data.period=data.legacy_budget_day.slice(0,7);
  delete data.legacy_budget_day;
 }
 if(ev.target.id!=='ideal-otp'){if(page==='space_save'){data.days=new FormData(ev.target).getAll('days').map(Number);data.active=ev.target.elements.active.checked;}if(['notifications','debt_reminder'].includes(page))data.sms=!!ev.target.elements.sms?.checked;save({...data,type:page==='staff_membership'?'membership':page==='message_thread'?'message_send':['community','polls','notifications'].includes(page)?data.kind:page});return}
 const form=ev.target;
 const field=form.elements[otpDetails?'code':'phone'];
 const value=digits(field.value.trim());
 const invalid=otpDetails?!/^\d{6}$/.test(value):!/^09\d{9}$/.test(value);
 const name=form.elements.name;
 const badField=invalid?field:name&&!name.value.trim()?name:null;
 if(badField){
  badField.setAttribute('aria-invalid','true');badField.setAttribute('aria-describedby','ideal-otp-status');badField.focus();
  error(Error(badField===name?'نام و نام خانوادگی را وارد کنید.':otpDetails?'کد ۶ رقمی بله را وارد کنید.':'شمارهٔ موبایل را با ۰۹ و به‌صورت ۱۱ رقمی وارد کنید.'));
  return;
 }
 busy=true;
 const submit=form.querySelector('button:not([type]),button[type=submit]');
 form.setAttribute('aria-busy','true');if(submit)submit.disabled=true;
 root.querySelector('#ideal-otp-status').textContent=otpDetails?'در حال بررسی کد…':'در حال درخواست کد…';
 try{
  if(otpDetails){
   await authRequest(config.verifyCode,{...otpDetails,code:value});
   history.replaceState(null,'',location.pathname+location.search);
   location.reload();
  }else{
   const details={phone:value,invite:inviteToken,name:name?.value.trim()||''};
   if(signup)details.signup=true;
   await authRequest(config.requestCode,details);
   otpDetails=details;
   landing();
   root.querySelector('[role=alert]').textContent='اگر این شماره مجاز باشد، کد در پیام‌رسان بله به آن ارسال می‌شود.';
   root.querySelector('[name=code]')?.focus();
  }
 }catch(err){error(err)}finally{busy=false;form.removeAttribute('aria-busy');if(submit)submit.disabled=false}

});
function applyLedgerFilters(ledger){
 const filters=ledgerFilters(ledger),fund=filters.fund;
 const fundSelect=ledger.querySelector('[data-ledger-fund-filter]');
 const selectedBalance=ledger.querySelector('[data-ledger-fund-balance]');
 if(selectedBalance){
  const selected=fundSelect.selectedOptions[0];
  const label=fund&&selected?.dataset.balance?'ماندهٔ '+selected.textContent+' (همهٔ تراکنش‌ها): '+selected.dataset.balance:'';
  if(selectedBalance.textContent!==label)selectedBalance.textContent=label;
  selectedBalance.hidden=!label;
 }
 let visible=0;
 for(const entry of ledger.querySelector('[data-ledger-rows]').children){
  entry.hidden=!ledgerMatches({main:entry.dataset.ledgerFund,other:entry.dataset.ledgerOtherFund,receipt:entry.dataset.ledgerReceiptMethod,unit:entry.dataset.ledgerUnit,month:entry.dataset.ledgerMonth},filters);
  if(!entry.hidden)visible++;
 }
 ledger.querySelector('[data-ledger-empty]').hidden=visible>0;
 const download=ledger.querySelector('[data-page="export_ledger_xlsx"]');
 if(download)download.disabled=visible===0;
 const reset=ledger.querySelector('[data-page="reset_ledger_filters"]');
 if(reset)reset.hidden=!Object.values(filters).some(Boolean);
}
root.addEventListener('change',ev=>{
 const el=ev.target;
 if(page==='unit_statement'&&canManage()&&el.matches('[data-unit-statement]')){render(el.value);root.querySelector('[data-unit-statement]')?.focus();return;}
 if(page==='unit_statement'&&canManage()&&el.matches('[data-unit-account-period]')){
  const dates=root.querySelector('[data-unit-statement-dates]');
  render(root.querySelector('[data-unit-statement]')?.value||'',el.value,[dates?.dataset.from||'',dates?.dataset.to||'']);
  root.querySelector('[data-unit-account-period]')?.focus();
  return;
 }
 if(el.matches('[data-ledger-filter],[data-ledger-fund-filter],[data-ledger-unit-filter],[data-ledger-month-filter]')){
  applyLedgerFilters(el.closest('[data-cash-ledger]'));
  return;
 }
 if(el.matches('[data-recurring-kind]'))for(const panel of el.form.querySelectorAll('[data-recurring-panel]')){panel.hidden=panel.dataset.recurringPanel!==el.value;for(const field of panel.querySelectorAll('input,select,textarea'))field.disabled=panel.hidden;}
 if(el.name==='charge_method')el.form.querySelectorAll('[data-charge-rate]').forEach(label=>{label.hidden=!chargeKeys[el.value]?.includes(label.dataset.chargeRate)});
 if(el.name==='scope'&&el.form.querySelector('[data-meter-unit]')){const field=el.form.querySelector('[data-meter-unit]');field.hidden=el.value!=='unit';field.querySelector('select').disabled=field.hidden;}
 if(el.matches('[data-finance-calendar]')&&!guest){financeCalendar=el.value==='legacy'?'legacy':'jalali';render();root.querySelector('[data-finance-calendar]')?.focus();return;}
 if(el.matches('[data-finance-jyear],[data-finance-jmonth]')){
  const key=el.matches('[data-finance-jyear]')?'data-finance-jyear':'data-finance-jmonth';
  if(key==='data-finance-jyear')financeYear=Number(el.value);else financeJalaliMonth=Number(el.value);
  render();root.querySelector('['+key+']')?.focus();return;
 }
 if(el.matches('[data-finance-annual]')){financeAnnual=el.value==='year';render();return;}
 if(el.name==='direction'){
  const field=el.form.querySelector('[data-check-invoice]');
  field.hidden=el.value==='issued';
  field.querySelector('select').required=!field.hidden;
  field.querySelector('select').disabled=field.hidden;
 }
 if(el.matches('select[name=target]')&&['invoice_payment','collected_payment'].includes(page)){
  const status=el.form.querySelector('#ideal-ledger-amount-error[data-invoice-balance-error]');
  if(status){
   status.textContent='';status.removeAttribute('data-invoice-balance-error');
   const amount=el.form.elements.amount;
   amount.removeAttribute('aria-invalid');amount.removeAttribute('aria-describedby');
  }
 }
 if(el.name==='method'&&!el.form.matches('[data-unit-receipt]')){const ref=el.form.elements.reference;ref.required=el.value==='bank';ref.disabled=!ref.required;ref.parentElement.hidden=ref.disabled}
});
root.addEventListener('input',ev=>{
 if(!ev.target.form?.matches('[data-charge-confirm]'))return;
 const fields=Array.from(ev.target.form.querySelectorAll('input'));
 const values=fields.map(field=>Number(digits(field.value)));
 const valid=values.every(value=>Number.isSafeInteger(value)&&value>=0&&value<=1e12);
 let sum=0;
 values.forEach((value,i)=>{
  const net=value+Number(fields[i].dataset.delta||0);
  sum+=Math.max(0,net);
  const amount=ev.target.form.querySelector('[data-net="'+i+'"]'),carry=ev.target.form.querySelector('[data-carry="'+i+'"]');
  if(amount)amount.textContent=valid?money(Math.max(0,net)):'نامعتبر';
  if(carry)carry.textContent=valid?money(Math.max(0,-net)):'نامعتبر';
 });
 ev.target.form.querySelector('[data-charge-total]').textContent=valid?money(sum):'نامعتبر';
});
root.addEventListener('click',ev=>{
 const btn=ev.target.closest('[data-page]');
 if(!btn||busy)return;
 const {page:next,target}=btn.dataset;
 if(managerWritePageBlocked(next))return;
 const mobileShortcut=Boolean(btn.closest('.ideal-mobile-nav'));
 if(page==='agenda'&&next==='agenda_day'){
  const details=root.querySelector('#ideal-agenda-day-'+Number(target));
  if(details){details.open=true;details.querySelector('summary')?.focus();}
  return;
 }
 if(page==='agenda'&&['agenda_prev','agenda_next','agenda_today'].includes(next)){
  agendaOffset=next==='agenda_today'?0:Math.max(-120,Math.min(120,agendaOffset+(next==='agenda_prev'?-1:1)));
  render();
  root.querySelector('[data-page="'+next+'"]')?.focus();
  return;
 }
 if(next==='desktop_menu_toggle'){
  const menu=root.querySelector('#ideal-feature-menu');
  if(!menu)return;
  desktopMenuCollapsed=!desktopMenuCollapsed;
  menu.dataset.desktopCollapsed=String(desktopMenuCollapsed);
  btn.setAttribute('aria-expanded',String(!desktopMenuCollapsed));
  btn.textContent=desktopMenuCollapsed?'باز کردن منوی کناری':'جمع کردن منوی کناری';
  return;
 }
 if(next==='mobile_more'||next==='menu_toggle'){
  const menu=root.querySelector('#ideal-feature-menu'),toggle=root.querySelector('.ideal-menu-toggle');
  if(!menu||!toggle)return;
  const open=next==='mobile_more'||menu.dataset.expanded!=='true';
  menu.dataset.expanded=String(open);toggle.setAttribute('aria-expanded',String(open));
  if(next==='mobile_more')menu.querySelector('button:not(:disabled)')?.focus();
  return;
 }
 if(next==='signup'){signup=!signup;landing();root.querySelector('[name=phone]')?.focus();return;}
 if(next==='otp-reset'){otpDetails=null;landing();root.querySelector('[name=phone]')?.focus();return;}
 if(next==='privacy_request'){
  if(guest||!config.privacyRequest||!window.confirm('درخواست برای بررسی ارسال شود؟ هیچ داده‌ای در این مرحله حذف نمی‌شود.'))return;
  busy=true;btn.disabled=true;
  return authRequest(config.privacyRequest,{kind:'erasure'}).then(()=>{
   root.querySelector('[role=alert]').textContent='درخواست حذف داده‌های حساب برای بررسی ثبت شد. هنوز داده‌ای حذف نشده است.';
  }).catch(error).finally(()=>{busy=false;btn.disabled=false});
 }
 if(next==='signout'){busy=true;return authRequest(config.signout,{}).then(()=>location.reload()).catch(error).finally(()=>{busy=false})}
 if(next==='attachment_view')return showPrivateImage(target);
 if(['recurring_run','recurring_stop'].includes(next)){const period=btn.dataset.period;if(!guest&&!window.confirm(next==='recurring_run'?'اسناد بازهٔ '+financePeriodLabel(period)+' ثبت شوند؟ هزینه به معنی ثبت پرداخت انجام‌شده است.':'برنامه متوقف شود؟'))return;return save({type:next,target,...(next==='recurring_run'?{period}:{})});}
 if(next==='receipt_reject'){if(!guest&&!window.confirm('رسید رد شود؟'))return;return save({type:next,target});}
 if(next==='unit_template'){downloadUnitTemplate();return;}
 if(next==='export_xlsx'||next==='export_period_xlsx'){try{downloadWorkbook(current(),next==='export_period_xlsx'?selectedFinancePeriod():'');}catch(err){error(err)}return;}
 if(next==='ledger_unit_statement'){
  const building=current(),ledger=btn.closest('[data-cash-ledger]'),entry=btn.closest('details[data-ledger-receipt-id]');
  if(page!=='ledger'||!canManage()||!ledger||!entry||!building?.units.some(u=>u.id===target))return;
  ledgerStatementReturn={building,filters:ledgerFilters(ledger),receiptId:entry.dataset.ledgerReceiptId};
  page='unit_statement';render(target);focusWorkspaceHeading();return;
 }
 if(next==='ledger_statement_return'){
  const origin=ledgerStatementReturn;
  if(page!=='unit_statement'||!origin||origin.building!==current()||!canManage())return;
  page='ledger';render();restoreLedgerStatementOrigin(origin);return;
 }
 if(next==='unit_statement_print'&&page==='unit_statement'&&canManage()){
  const {target,period,range}=unitStatementSelection();
  if(!target)return;
  page=next;render(target,period,range);focusWorkspaceHeading();return;
 }
 if(next==='unit_statement_back'&&page==='unit_statement_print'&&canManage()){
  const view=root.querySelector('[data-unit-statement-print]');
  if(!view)return;
  const {target,period,from,to}=view.dataset;
  page='unit_statement';render(target,period,[from,to]);focusWorkspaceHeading();return;
 }
 if(['unit_statement_print','unit_statement_back'].includes(next))return;
 if(next==='export_unit_statement_xlsx'){try{downloadUnitStatement(current());}catch(err){error(err)}return;}
 if(next==='reset_ledger_filters'){
  const ledger=btn.closest('[data-cash-ledger]');
  if(page!=='ledger'||!ledger||btn.hidden)return;
  const controls=Object.values(ledgerFilterFields).map(name=>ledger.querySelector('[data-ledger-'+name+']')).filter(Boolean);
  const focus=controls.find(control=>control.value);
  for(const control of controls)control.value='';
  applyLedgerFilters(ledger);
  if(focus)focus.focus();else focusWorkspaceHeading();
  return;
 }
 if(next==='export_ledger_xlsx'){try{downloadLedger(current(),btn.closest('[data-cash-ledger]'));}catch(err){error(err)}return;}
 if(next==='download_pdf')return downloadPdf(target);
 if(next==='paper')return window.print();
 if(next==='switch'){leftGuest=guest;guest=!guest;buildings=[];return load()}
 if(next==='building_picker'){if(buildings.length>1)renderBuildingPicker();return;}
 if(next==='building_picker_back'){page='home';renderEntry();root.querySelector('[data-page=building_picker]')?.focus();return;}
 if(next==='building_open'){
  const selected=buildings.findIndex(b=>String(b.id)===target);
  if(selected<0)return;
  if(index>=0)page='home';
  index=selected;agendaOffset=0;
  renderEntry();focusWorkspaceHeading();
  return;
 }
 if(next==='retry')return load();
 if(['check_clear','check_return'].includes(next)){if(!guest&&!window.confirm('این عملیات وضعیت چک را نهایی می‌کند. ادامه می‌دهید؟'))return;return save({type:next,target});}
 if(['rental_approve','rental_reject'].includes(next)){if(!guest&&!window.confirm('وضعیت درخواست نهایی شود؟'))return;return save({type:next,target});}
 if(['space_approve','space_reject','space_cancel'].includes(next)){if(!guest&&!window.confirm('وضعیت رزرو تغییر کند؟'))return;return save({type:next,target});}
 if(['message_read','notice_read'].includes(next))return save({type:next,target});
 if(next==='message_refresh'||next==='messages'||next==='notifications'){
  page=next==='message_refresh'?'message_thread':next;
  if(guest){render(target);return;}
  busy=true;
  const building=current()?.id;
  const priorRole=workspaceRole();
  return (async()=>{
   try{
    if(adoptWorkspace(await api(),building,priorRole))render(target);
   }catch(err){
    if(!showWorkspaceSignIn(err))error(err);
   }finally{busy=false;}
  })();
 }
 if(['staff_done','guard_arrival'].includes(next)){if(!guest&&!window.confirm('ثبت نهایی شود؟'))return;return save({type:next,target});}
 if(next==='import'||next==='done')return save({type:next,target});
 page=next;render(target);if(mobileShortcut||next==='unit_statement'||(next==='ledger'&&target))focusWorkspaceHeading();
});
load();
})();
