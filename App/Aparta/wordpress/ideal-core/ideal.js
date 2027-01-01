(()=>{
'use strict';
const guestWriteMessage='شما در حالت مهمان هستید و نمی‌توانید چیزی ذخیره کنید.';
const root=document.querySelector('#ideal-app');
if(!root)return;
// Decorative dashboard artwork is optional on a metered or very slow link.
const connection=globalThis.navigator?.connection;
function updateLiteMode(){
 if(connection)root.toggleAttribute('data-ideal-lite',Boolean(connection.saveData||['slow-2g','2g','3g'].includes(connection.effectiveType)));
}
updateLiteMode();
connection?.addEventListener?.('change',updateLiteMode);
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
let repeatTimer;
function startOtpWait(){
 const repeat=root.querySelector('[data-page="otp-repeat"]');
 if(!repeat?.isConnected)return;
 clearTimeout(repeatTimer);
 const deadline=Date.now()+60000;
 function refresh(){
  if(!repeat.isConnected)return;
  const seconds=Math.max(0,Math.ceil((deadline-Date.now())/1000));
  repeat.disabled=seconds>0;
  repeat.textContent=seconds?'ارسال مجدد تا '+fmt(seconds)+' ثانیه دیگر':'ارسال مجدد کد به همین شماره';
  if(seconds)repeatTimer=setTimeout(refresh,1000);
 }
 refresh();
}
function landing(){
 const fields=otpDetails
  ? '<label>کد ۶ رقمی بله<input name="code" inputmode="numeric" autocomplete="one-time-code" minlength="6" maxlength="6" required></label><button class="ideal-login-primary">تأیید و ورود</button>'+button('otp-reset','تغییر شماره یا دریافت دوباره کد')+button('otp-repeat','ارسال مجدد کد به همین شماره')+'<p>فاصلهٔ درخواست‌ها یک دقیقه است. کد تا پنج دقیقه اعتبار دارد.</p>'
  : '<label>شماره موبایل<input name="phone" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" placeholder="۰۹xxxxxxxxx" required></label>'+(inviteToken||signup?'<label>نام و نام خانوادگی<input name="name" autocomplete="name" required></label>':'')+'<button class="ideal-login-primary">دریافت کد در بله</button>';
 const login=config.requestCode?'<form id="ideal-otp" novalidate>'+fields+'</form>':'<a href="https://javiiid.ir/?ideal_app=1">ورود به آپارتانو</a>';
 const logo=config.loginLogo?'<img class="ideal-login-logo" src="'+esc(config.loginLogo)+'" width="360" height="120" alt="آپارتانو" fetchpriority="high">':'';
 const title=inviteToken?'پذیرش دعوت ساختمان':signup?'ثبت‌نام مدیر ساختمان':'ورود به آپارتانو';
 const guidance=otpDetails?'کدی که در بله دریافت کردی اینجا وارد کن.':signup?'با نام و شمارهٔ موبایل، حساب مدیریت ساختمان بساز.':'حساب ساختمان، از شارژ واحدها تا گزارش صندوق.';
 root.innerHTML='<section class="ideal-login" aria-labelledby="ideal-login-title"><div class="ideal-login-brand">'+logo+'<h1 id="ideal-login-title">'+title+'</h1><p>'+guidance+'</p></div>'+
 login+'<p id="ideal-otp-status" role="alert"></p><div class="ideal-login-actions">'+(config.requestCode&&!otpDetails&&!inviteToken?button('signup',signup?'بازگشت به ورود':'ثبت‌نام مدیر ساختمان'):'')+button('switch','ورود مهمان')+'</div>'+
 (!inviteToken?publicNavigation(leftGuest):'')+privacyPolicyLink()+'</section>';
}
const fmt=n=>typeof n==='number'&&n<0?'\u2066−'+Math.abs(n).toLocaleString('fa-IR')+'\u2069':n.toLocaleString('fa-IR');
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
let jalaliPickerSerial=0;
function enhanceDateFields(scope=root){
 for(const field of scope.querySelectorAll('input[type=date]')){
  const old=field.value;
  field.type='text';field.inputMode='numeric';field.placeholder='۱۴۰۵/۰۹/۲۳';field.dir='ltr';field.dataset.jalali='1';
  if(old&&isoToJalali(old))field.value=jalaliDisplay(old);
  const label=field.closest('label');
  attachJalaliPicker(field,label,++jalaliPickerSerial);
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
const names={invoice_payment:"ثبت دریافت برای این صورتحساب",charge_settings:"تنظیمات شارژ",receipt_history:"دریافت‌های واحدها",unit_statement_detail:"ریز گردش حساب واحد",unit_statement_print:"چاپ کارت حساب",unit_payout:'پرداخت به اهالی',receipt_batch:'دریافت گروهی از Excel',unit_receipt:'ثبت دریافت از واحد',unit_statement:'کارت حساب واحد',receipts:'پرداخت‌های آنلاین',payment_receipts:'رسیدهای واریز',polls:'نظرخواهی',community:'تابلو اعلانات و قوانین',building_create:'ساختمان جدید',building_save:'ویرایش ساختمان',dashboard_month:'گردش ماه شمسی',floor_save:'طبقه',unit_save:'واحد',settlements:'تسویه ساختمان‌ها',settlement_account:'شبای مقصد',settlement:'ثبت واریز',collected_payment:'ثبت وصول به حساب اپ',home:'خانه',invoice:'صدور شارژ',charge_batch:'صدور گروهی شارژ',payment:'ثبت دریافت',expense:'ثبت هزینه',repair:'درخواست تعمیر',list:'صورتحساب‌ها',ledger:'گردش صندوق',cash_documents:'دریافت و پرداخت',funds:'صندوق‌ها',bank_compare:'تطبیق گردش بانک',checks:'مدیریت چک‌ها',rentals:'اجاره پارکینگ و انباری',meters:'کنتورها و قبوض',finance:'بودجه و اسناد مالی',recurring:'برنامه‌های ماهانه',recurring_save:'برنامه جدید',spaces:'رزرو مشاعات',messages:'پیام‌های خصوصی',notifications:'اعلان‌ها',reports:'گزارش و خروجی',staff:'پنل کارکنان',advances:'پیش‌پرداخت واحدها',reversals:'برگشت اسناد',tenancies:'دوره‌های مالکیت و سکونت',debtors:'گزارش بدهکاران',units:'واحدها',repairs:'تعمیرات'};
const publicGuestRequested=Boolean(config.siteHome)&&!inviteToken&&new URLSearchParams(location.search).get('mode')==='guest';
let buildings=[],guest=publicGuestRequested,index=0,page='home',busy=false,requestId;
let workspaceDialog=null;
let buildingRoleFilter='',rolePickerFlow=false,activeView=null,workspaceBuildingCount=0;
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
async function networkFetch(url,options){
 try{return await fetch(url,options);}
 catch(err){if(err instanceof TypeError||isOffline())throw Object.assign(err,{networkUnavailable:true});throw err;}
}
async function api(body){
 let url=config.url,payload=body;
 if(activeView&&!guest&&!config.central){
  if(body){
   if(body.building!==activeView.building)throw Error('ابتدا ساختمان و نقش موردنظر را انتخاب کنید.');
   payload={...body,view_role:activeView.role};
  }else{
   url+=(url.includes('?')?'&':'?')+new URLSearchParams({view_building:activeView.building,view_role:activeView.role});
  }
 }
 const res=await networkFetch(url,{method:body?'POST':'GET',cache:'no-store',credentials:'same-origin',headers:{...(config.central?{'X-WP-Nonce':config.nonce}:{'X-Ideal-App':'1'}),'Content-Type':'application/json'},body:body?JSON.stringify(payload):undefined});
 const data=await res.json().catch(err=>{if(res.ok)throw err;return null;});
 if(!res.ok)throw Object.assign(Error(data?.message||'خطای ارتباط'),{httpStatus:res.status,code:data?.code});
 if(!body&&activeView&&(!Array.isArray(data)||data.length!==1||data[0].id!==activeView.building||data[0].view_role!==activeView.role)){
  throw Object.assign(Error('نمای نقش انتخاب‌شده تأیید نشد.'),{httpStatus:403,code:'ideal_view_scope'});
 }
 return data;
}
const current=()=>buildings[index];
// A workspace response replaces its event array on refresh or after a write.
// Index once per snapshot (never across buildings or role-specific responses).
const eventIndexes=new WeakMap();
function eventIndex(events){
 const cached=eventIndexes.get(events);
 if(cached&&cached.length===events.length)return cached;
 const byType=new Map(),reversals=new Map();
 for(const event of events){
  if(event.target!==undefined){
   if(!byType.has(event.type))byType.set(event.type,new Map());
   const targets=byType.get(event.type);
   if(!targets.has(event.target))targets.set(event.target,[]);
   targets.get(event.target).push(event);
  }
  if(event.type==='financial_reverse'&&!reversals.has(event.reverses))reversals.set(event.reverses,event);
 }
 const result={length:events.length,byType,reversals};
 eventIndexes.set(events,result);
 return result;
}
const targetEvents=(type,id)=>eventIndex(current().events).byType.get(type)?.get(id)||[];
const payments=id=>targetEvents('payment',id);
const total=rows=>rows.reduce((s,e)=>s+e.amount,0);
const reversalOf=id=>eventIndex(current().events).reversals.get(id);
const activePayments=id=>payments(id).filter(e=>!reversalOf(e.id));
const invoiceAdjustments=id=>targetEvents('invoice_adjust',id);
const invoiceGross=e=>e.amount+invoiceAdjustments(e.id).filter(a=>!reversalOf(a.id)).reduce((sum,a)=>sum+(a.kind==='late_fee'?a.amount:-a.amount),0);
const appliedAdvance=id=>total(targetEvents('advance_apply',id).filter(e=>!reversalOf(e.id)));
const left=e=>Math.max(0,invoiceGross(e)-total(activePayments(e.id))-appliedAdvance(e.id));
const advanceBalance=(b,unitId,role,tenancy='')=>b.events.filter(e=>e.unit===unitId&&e.role===role&&(e.tenancy||'')===tenancy).reduce((sum,e)=>sum+(e.type==='advance_deposit'?e.amount:e.type==='advance_apply'?-e.amount:e.type==='financial_reverse'&&e.source_type==='advance_deposit'?-e.amount:e.type==='financial_reverse'&&e.source_type==='advance_apply'?e.amount:0),0);
const adjustmentLabels={discount:'تخفیف',late_fee:'جریمه دیرکرد',correction:'اصلاح کاهشی'};
function adjustmentBreakdown(e){
 const adjustments=invoiceAdjustments(e.id),credit=appliedAdvance(e.id);
 const plan=targetEvents('installment_save',e.id).at(-1);
 let html=adjustments.map(a=>'<p>'+esc(adjustmentLabels[a.kind])+' · '+money(a.amount)+' · '+esc(a.reason)+(reversalOf(a.id)?' · برگشت خورده':'')+'</p>').join('');
 if(credit)html+='<p>مصرف پیش‌پرداخت: '+money(credit)+'</p>';
 html+=targetEvents('financial_reverse',e.id).map(x=>'<p>سند برگشت · '+money(x.amount)+' · '+esc(x.reason)+'</p>').join('');
 if(plan){
  let remaining=Math.max(0,total(activePayments(e.id))+credit-plan.opening_paid);
  const stale=left(e)!==Math.max(0,plan.opening_due-remaining);
  html+='<h4>برنامه اقساط</h4>'+(stale?'<p>مانده پس از تنظیم برنامه تغییر کرده است؛ نیاز به بازتنظیم دارد.</p>':'')+plan.rows.map(r=>{const applied=Math.min(r.amount,remaining);remaining-=applied;return '<p>'+jalaliDisplay(r.on)+' · '+money(r.amount)+' · مانده برنامه '+money(r.amount-applied)+'</p>';}).join('');
 }
 return html;
}
const unitLocation=(u,floor)=>'واحد '+String(u?.number||'').replace(/[0-9]/g,x=>fmt(Number(x)))+(u?.block?' · بلوک '+u.block:'')+(floor?' · '+floor:'');
const propertyIndexes=new WeakMap();
function propertyIndex(b){
 let cached=propertyIndexes.get(b);
 if(!cached||cached.units!==b.units||cached.floors!==b.floors){
  cached={units:b.units,floors:b.floors,byUnit:new Map(b.units.map(u=>[u.id,u])),byFloor:new Map((b.floors||[]).map(f=>[f.id,f.name]))};
  propertyIndexes.set(b,cached);
 }
 return cached;
}
const unit=id=>{const p=propertyIndex(current()),u=p.byUnit.get(id);return esc(unitLocation(u,p.byFloor.get(u?.floor)));};
const unitSetupPages=new Set(['building_save','floor_save','unit_save','units_bulk','membership']);
const financialEntryPages=new Set(['invoice','charge_batch','invoice_payment','payment','expense','unit_receipt','unit_payout','receipt_batch']);
const managerWriteDestinations={equipment_create:'repairs',equipment_service:'repairs',tenancy_change:'tenancies',print_profile_save:'reports',charge_settings:"home",fund_create:'funds',fund_transfer:'funds',fund_reconcile:'funds',check_create:'checks',check_clear:'checks',check_return:'checks',recurring_save:'recurring',recurring_run:'recurring',recurring_stop:'recurring',meter_create:'meters',meter_read:'meters',meter_replace:'meters',meter_bill:'meters',budget_save:'finance',purchase_doc:'finance',sale_doc:'finance',invoice_adjust:'list',installment_save:'list',advance_deposit:'advances',advance_apply:'list',financial_reverse:'reversals',receipt_approve:'payment_receipts',receipt_reject:'payment_receipts',receipt_submit:'list',staff_membership:'staff',repair_assign:'repairs',done:'repairs',rental_asset:'rentals',rental_approve:'rentals',rental_reject:'rentals',space_save:'spaces',space_approve:'spaces',space_reject:'spaces',debt_reminder:'debtors',reminder_settings:'notifications',manager:'units',manager_access:'units',collected_payment:'list',settlement:'settlements',settlement_account:'settlements'};
const sharedWriteDestinations={repair:'repairs',space_book:'spaces',space_cancel:'spaces',rental_request:'rentals',staff_done:'staff',guard_arrival:'staff'};
const managerWritePageBlocked=id=>readOnly()&&(Object.hasOwn(sharedWriteDestinations,id)||(canManage()&&(unitSetupPages.has(id)||financialEntryPages.has(id)||Object.hasOwn(managerWriteDestinations,id))));
const expiredWriteAllowed=type=>['poll_vote','attachment_read'].includes(type)||(!canManage()&&type==='receipt_submit');
const managerWriteAttributes=id=>managerWritePageBlocked(id)?' disabled aria-describedby="ideal-membership-readonly"':'';
const button=(id,label,target='')=>'<button type="button" data-page="'+id+'" data-target="'+esc(target)+'"'+
 managerWriteAttributes(id)+'>'+esc(label)+'</button>';
const row=(heading,body,scope=null)=>'<details'+(scope?' data-ledger-fund="'+esc(scope.main)+'" data-ledger-other-fund="'+esc(scope.other)+'"'+
 (scope.receiptId?' data-ledger-receipt-id="'+esc(scope.receiptId)+'"':'')+
 (scope.receipt?' data-ledger-receipt-method="'+esc(scope.receipt)+'" data-ledger-unit="'+esc(scope.unit)+'" data-ledger-month="'+esc(scope.month)+'"':''):'')+
 '><summary>'+heading+'</summary>'+body+'</details>';
const receipt=e=>'<p>رسید '+(reversalOf(e.id)?'برگشت‌خورده · ':'')+fmt(e.number)+' · '+money(e.amount)+' · '+(e.method==='bank'?'بانکی · رهگیری '+esc(e.reference):'نقدی'+(e.reference?' · شناسه رسید '+esc(e.reference):''))+'</p><p>'+date(e.at)+'</p>'+(e.title?'<p>بابت: '+esc(e.title)+'</p>':'');
const managesBuilding=b=>guest||b?.canManage===true||(b?.canManage!==false&&config.manager!==false);
const canManage=()=>managesBuilding(current());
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
 const selected=propertyIndex(b).byUnit.get(target);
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
  return '<section aria-label="'+label+'"><h3>'+label+'</h3><p>تعداد صورتحساب‌های این محدوده: '+fmt(rows.length)+'</p>'+
   (rows.map(e=>row(esc(e.title)+' · ماندهٔ صورتحساب: '+money(left(e)),
    '<p>شمارهٔ سند: '+(e.number?fmt(e.number):'—')+' · '+(e.at?date(e.at):'—')+'</p>'+
    '<p>'+esc(tenancyLabel(b,e.tenancy))+'</p><p>مبلغ اولیه: '+money(e.amount)+' · مبلغ پس از اصلاح: '+money(invoiceGross(e))+'</p>'+
    '<p>دریافت ثبت‌شده برای صورتحساب: '+money(total(activePayments(e.id)))+' · پیش‌پرداخت مصرف‌شده: '+money(appliedAdvance(e.id))+'</p>'+unitStatementPaymentHistory(byInvoice.get(e.id)||[],reversed,funds))).join('')||
    '<p>در محدودهٔ انتخابی صورتحسابی برای این حساب نیست.</p>')+
    unitStatementCreditHistory(b,creditEvents.filter(e=>hasRole(e,role)),reversed,funds)+'</section>';
 };
 return header+button('unit_statement','بازگشت به کارت حساب همین واحد',selected.id)+periodControl+dateControl+button('export_unit_statement_xlsx','اکسل کارت حساب')+button('unit_statement_print','پیش‌نمایش چاپ کارت حساب')+rangeNote+'<h3>صورتحساب‌های '+unit(selected.id)+'</h3><p>صورتحساب‌ها و سوابق پیش‌پرداخت جدا نمایش داده می‌شوند. اعتبار مصرف‌نشده از ماندهٔ صورتحساب کم نمی‌شود.</p>'+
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
 if(!b||page!=='unit_statement_detail'||!canManage())return;
 const {target,period,range}=unitStatementSelection();
 const selected=propertyIndex(b).byUnit.get(target);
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
function tenancyView(b,target){
 const selected=canManage()&&b.units.some(u=>u.id===target)?target:'';
 const periods=(b.tenancy_periods||[]).filter(p=>!selected||p.unit===selected);
 return (canManage()?button('tenancy_change','ثبت تغییر مالک یا مستأجر',selected)+(selected?'<p>'+unit(selected)+'</p>'+button('tenancies','همه دوره‌ها'):''):'')+
 '<p>تغییر دوره از امروز اعمال می‌شود. بدهی و اعتبار دوره قبلی منتقل نمی‌شود؛ مدیر سوابق قبلی را نگه می‌دارد.</p>'+
 '<section data-tenancy-list data-tenancy-unit="'+esc(selected)+'">'+tenancyRows(b,periods)+'</section>';
}
function tenancyRows(b,periods){
 return (periods.length?'<p>دوره‌های جاری: '+fmt(periods.filter(p=>!p.end).length)+' · دوره‌های پایان‌یافته: '+fmt(periods.filter(p=>p.end).length)+'</p>':'')+(periods.map(p=>row(unit(p.unit)+' · '+(p.role==='owner'?'مالک':'مستأجر')+' · '+(p.end?'پایان‌یافته':'جاری'),
 '<p>شروع: '+jalaliDisplay(p.start)+' · پایان: '+(p.end?jalaliDisplay(p.end):'ادامه دارد')+'</p>'+
 (canManage()?'<p>شماره: '+esc(p.phone||'')+'</p>':'')+
 '<p>مانده بدهی دوره: '+money(b.events.filter(e=>e.type==='invoice'&&e.tenancy===p.id).reduce((sum,e)=>sum+left(e),0))+' · اعتبار '+money(advanceBalance(b,p.unit,p.role,p.id))+'</p>').replace('<details','<details data-tenancy-period="'+esc(p.id)+'"')).join('')||'<p>هنوز دوره مشخصی ثبت نشده است.</p>');
}
function accessUnitField(b,target){
 const units=target?b.units.filter(u=>u.id===target):b.units;
 return unitLiveSearchMarkup({...b,units})+'<label>واحد<select name="unit" required>'+(!target?'<option value="">انتخاب واحد</option>':'')+units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label>';
}
function membershipForm(b,target){
 return '<form>'+accessUnitField(b,target)+'<label>شماره موبایل<input required name="member" type="tel" maxlength="20" autocomplete="off" placeholder="شماره موبایل شخص موردنظر"></label><label>نقش<select name="role"><option value="owner">مالک</option><option value="resident">ساکن / مستأجر</option></select></label><label>عملیات<select name="grant"><option value="yes">افزودن دسترسی</option><option value="no">حذف دسترسی</option></select></label><p>برای حساب دارای دوره سکونت، تغییر مالک یا مستأجر را از بخش دوره‌های سکونت انجام دهید. این عملیات دفترچه تماس یا مانده حساب را تغییر نمی‌دهد.</p><button>ثبت</button></form>';
}
function tenancyForm(b,target){
 return '<form>'+accessUnitField(b,target)+'<label>حساب<select name="role"><option value="resident">مستأجر / ساکن</option><option value="owner">مالک</option></select></label><label>شماره موبایل شخص جدید (برای پایان دوره، خالی بگذارید)<input name="member" type="tel" maxlength="20" placeholder="شماره موبایل مالک یا ساکن جدید"></label><p>از امروز دسترسی دوره قبلی لغو می‌شود. اسناد قبلی نزد مدیر باقی می‌مانند. شخص جدید باید دعوت را بپذیرد. قبل از تغییر، اجاره و رزروهای باز باید تعیین تکلیف شوند.</p><button>ثبت نهایی تغییر دوره</button></form>';
}
function advanceView(b){
 const accounts=b.units.flatMap(u=>(canManage()?['owner','resident']:(u.roles||[])).flatMap(role=>{const periods=(b.tenancy_periods||[]).filter(p=>p.unit===u.id&&p.role===role);return [...(canManage()||!periods.length?[{unit:u.id,role,tenancy:''}]:[]),...periods.map(p=>({unit:u.id,role,tenancy:p.id}))];}));
 return (canManage()?button('advance_deposit','ثبت دریافت پیش‌پرداخت'):'')+'<p>پیش‌پرداخت از شارژ کیف پیامک جداست و فقط برای حساب همان واحد و نقش قابل مصرف است. اعتبار مصرف‌نشده به‌صورت خودکار از بدهی صورتحساب کم نمی‌شود.</p>'+
 (accounts.map(a=>row(unit(a.unit)+' · '+(a.role==='owner'?'مالک':'ساکن')+' · '+money(advanceBalance(b,a.unit,a.role,a.tenancy))+' · '+esc(tenancyLabel(b,a.tenancy)),
 b.events.filter(e=>(['advance_deposit','advance_apply'].includes(e.type)||e.type==='financial_reverse'&&['advance_deposit','advance_apply'].includes(e.source_type))&&e.unit===a.unit&&e.role===a.role&&(e.tenancy||'')===a.tenancy).map(e=>'<p>'+date(e.at)+' · '+(e.type==='financial_reverse'?'برگشت':e.type==='advance_deposit'?'دریافت':'مصرف')+' · '+money(e.amount)+directReceiptDescription(e)+'</p>').join('')||'<p>هنوز دریافت، مصرف یا برگشت پیش‌پرداخت برای این حساب ثبت نشده است.</p>')).join('')||'<p>حساب واحدی وجود ندارد.</p>')+
 (!canManage()?'<h3>پرداخت‌های انجام‌شده به حساب شما</h3><p>این پرداخت‌ها از اعتبار پیش‌پرداخت و بدهی شارژ مستقل‌اند.</p>'+
 (b.events.filter(e=>isUnitPayout(e)||isPayoutReverse(e)).slice().reverse().map(e=>row(unit(e.unit)+' · '+(isPayoutReverse(e)?'برگشت پرداخت':'پرداخت به شما')+' · '+money(e.amount),'<p>'+esc(payoutLabel(e))+' · '+jalaliDisplay(financeEventDay(e))+' · سند '+fmt(e.number)+'</p>')).join('')||'<p>پرداخت مستقلی ثبت نشده است.</p>'):'');
}
const unitReceiptMethods={bank:'بانکی',cash:'نقدی',pos:'کارت‌خوان'};
const isIndependentCheckReceipt=e=>e.type==='payment'&&e.check_independent===true&&!!e.check_id&&!e.target;
const isDirectUnitReceipt=e=>e.type==='advance_deposit'&&Object.hasOwn(unitReceiptMethods,e.method);
const directReceiptDescription=e=>isDirectUnitReceipt(e)?' · '+unitReceiptMethods[e.method]+(e.title?' · بابت: '+esc(e.title):'')+(e.reference?' · رهگیری '+esc(e.reference):''):'';
const directReceiptSearchCache=new WeakMap();
const normalizeReceiptSearch=value=>digits(String(value??'')).toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک');
function directReceiptIndex(b){
 let cached=directReceiptSearchCache.get(b);
 if(cached&&cached.units===b.units&&cached.floors===b.floors)return cached.rows;
 const floors=new Map((b.floors||[]).map(f=>[f.id,f.name]));
 const rows=b.units.map(u=>{
  const label=unitLocation(u,floors.get(u.floor));
  return {id:u.id,label,search:normalizeReceiptSearch([label,u.number,u.block,floors.get(u.floor),u.owner_name,u.tenant_name,...(u.people||[]).map(p=>p.name)].join(' '))};
 });
 directReceiptSearchCache.set(b,{units:b.units,floors:b.floors,rows});
 return rows;
}
const directReceiptOptions=units=>{
 const rows=directReceiptIndex(current()),ids=new Set(units.map(u=>u.id));
 return '<option value="">انتخاب واحد</option>'+rows.filter(u=>ids.has(u.id)).map(u=>'<option value="'+esc(u.id)+'">'+esc(u.label)+'</option>').join('');
};
function unitLiveSearchMarkup(b){return '<label>جست‌وجوی واحد<input type="search" data-direct-unit-search autocomplete="off" placeholder="شماره، بلوک، طبقه یا نام" aria-describedby="ideal-direct-unit-status"></label><p id="ideal-direct-unit-status" aria-live="polite">'+fmt(b.units.length)+' واحد</p>';}
function unitReceiptForm(b){
 if(!b.units.length)return '<p>هنوز واحدی ثبت نشده است.</p>';
 return '<form data-unit-receipt><label>جست‌وجوی واحد<input type="search" data-direct-unit-search autocomplete="off" placeholder="شماره، بلوک، طبقه یا نام" aria-describedby="ideal-direct-unit-status"></label>'+
 '<p id="ideal-direct-unit-status" aria-live="polite">'+fmt(b.units.length)+' واحد</p><label>شماره واحد<select name="unit" required>'+directReceiptOptions(b.units)+'</select></label>'+
 '<label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>صندوق<select name="fund">'+fundOptions(b)+'</select></label>'+
 '<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><p id="ideal-ledger-amount-error" role="status"></p>'+
 '<label>روش دریافت<select name="method" required><option value="">انتخاب روش</option>'+Object.entries(unitReceiptMethods).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'</select></label>'+
 '<label>کد رهگیری (اختیاری)<input name="reference" maxlength="100" placeholder="شماره پیگیری تراکنش"></label><label>توضیحات (اختیاری)<input name="title" maxlength="160" placeholder="مثلاً بابت شارژ آذرماه"></label>'+imageInput(false)+
 '<p>وجه به صندوق و اعتبار همان حساب اضافه می‌شود. برای تسویهٔ صورتحساب، اعتبار را روی صورتحساب مصرف کنید.</p><button>ثبت دریافت مستقل</button></form>';
}
const payoutKinds={reimbursement:'بازپرداخت هزینه',other:'سایر پرداخت‌های هزینه‌ای'};
const isUnitPayout=e=>e.type==='expense'&&Object.hasOwn(payoutKinds,e.payout_kind);
const isPayoutReverse=e=>e.type==='financial_reverse'&&Object.hasOwn(payoutKinds,e.payout_kind);
const payoutLabel=e=>(payoutKinds[e.payout_kind]||'پرداخت به اهالی')+' · '+(e.role==='owner'?'مالک':'ساکن')+' · '+(e.party||'')+' · '+(e.title||'')+' · '+(e.reference||'');
function unitPayoutForm(b){
 if(!b.units.length)return '<p>هنوز واحدی ثبت نشده است.</p>';
 return '<form data-unit-payout><label>جست‌وجوی واحد<input type="search" data-direct-unit-search autocomplete="off" placeholder="شماره، بلوک، طبقه یا نام" aria-describedby="ideal-direct-unit-status"></label>'+
 '<p id="ideal-direct-unit-status" aria-live="polite">'+fmt(b.units.length)+' واحد</p><label>شماره واحد<select name="unit" required>'+directReceiptOptions(b.units)+'</select></label>'+
 '<label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>نام دریافت‌کننده<input name="party" required maxlength="160" autocomplete="off"></label>'+
 '<label>نوع پرداخت<select name="payout_kind"><option value="reimbursement">بازپرداخت هزینه</option><option value="other">سایر پرداخت‌های هزینه‌ای</option></select></label>'+
 '<label>دسته هزینه<select name="category">'+categoryOptions()+'</select></label><label>صندوق پرداخت<select name="fund">'+fundOptions(b)+'</select></label>'+
 '<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><p id="ideal-ledger-amount-error" role="status"></p><p data-payout-balance aria-live="polite">موجودی صندوق: '+money(fundState(b).get('default').balance)+'</p>'+
 '<label>روش پرداخت<select name="method" required><option value="cash">نقدی</option><option value="bank">بانکی</option></select></label>'+
 '<label>تاریخ پرداخت<input type="date" name="on" value="'+tehranIsoDate()+'" required></label>'+
 '<label>شناسه یکتای سند یا رهگیری<input name="reference" required maxlength="100"></label><label>شرح پرداخت<input name="title" required maxlength="160" placeholder="مثلاً بابت خرید قطعه آسانسور"></label>'+imageInput(false)+
 '<p>این ثبت فقط وجه پرداخت‌شده را از صندوق کم می‌کند و بدهی شارژ یا اعتبار پیش‌پرداخت واحد را تغییر نمی‌دهد. انتقال بانکی انجام نمی‌شود.</p>'+
 '<label class="ideal-payout-confirm"><input type="checkbox" name="confirmed" value="yes" required> پرداخت وجه خارج از برنامه انجام شده و اطلاعات را تأیید می‌کنم.</label><button>ثبت پرداخت به اهالی</button></form>';
}
function updatePayoutBalance(form){
 if(!form?.matches('[data-unit-payout]'))return;
 const fund=fundState(current()).get(form.elements.fund.value);
 const amount=Number(digits(form.elements.amount.value));
 form.querySelector('[data-payout-balance]').textContent='موجودی فعلی صندوق: '+money(fund?.balance||0)+(Number.isSafeInteger(amount)&&amount>0?' · مانده پس از پرداخت: '+money((fund?.balance||0)-amount):'');
}
const receiptSelectCache=new WeakMap();
function filterDirectReceiptUnits(input){
 const b=current(),form=input.form,select=form.elements.unit,selected=select.value;
 let state=receiptSelectCache.get(select);
 if(!state){
  const labels=new Map(directReceiptIndex(b).map(u=>[u.id,u.search]));
  const initial=Array.from(select.options),placeholder=initial.find(o=>!o.value)||new Option('انتخاب واحد','');
  const all=[placeholder,...initial.filter(o=>o.value)].map(option=>({option,search:labels.get(option.value)||''}));
  state={all,visible:initial};
  receiptSelectCache.set(select,state);
 }
 const terms=normalizeReceiptSearch(input.value.trim()).split(/\s+/).filter(Boolean);
 const visible=state.all.filter(({option,search})=>!option.value||terms.every(term=>search.includes(term))).map(x=>x.option);
 if(visible.length!==state.visible.length||visible.some((option,i)=>option!==state.visible[i])){
  select.replaceChildren(...visible);
  select.value=visible.some(option=>option.value===selected)?selected:'';
  state.visible=visible;
 }
 if(page==='invoice'&&select.value!==selected)select.dispatchEvent(new Event('change',{bubbles:true}));
 const count=visible.filter(option=>option.value).length;
 const result=form.querySelector('#ideal-direct-unit-status');
 result.textContent=count?fmt(count)+' واحد':'واحد مطابق جست‌وجو پیدا نشد.';
 showLiveUnitChoices(input,select,visible.filter(option=>option.value),result,terms.length>0);
}
function adjustmentForm(b,type,target){
 if(type==='advance_deposit')return '<form>'+unitLiveSearchMarkup(b)+'<label>واحد<select name="unit" required>'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label><label>حساب<select name="role"><option value="owner">مالک</option><option value="resident">ساکن</option></select></label><label>صندوق دریافت<select name="fund">'+fundOptions(b)+'</select></label><label>مبلغ تومان<input name="amount" inputmode="numeric" required></label><label>شناسه یکتای دریافت<input name="reference" required maxlength="100"></label><button>ثبت دریافت پیش‌پرداخت</button></form>';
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
function receiptInboxRows(b){
 const labels={pending:'در انتظار بررسی',approved:'تأیید شده',rejected:'رد شده',reversed:'برگشت‌خورده'};
 const cards=(b.payment_receipts||[]).slice().reverse().map(r=>{
  const status=Object.hasOwn(labels,r.status)?'<span class="ideal-receipt-status" data-status="'+r.status+'">'+labels[r.status]+'</span>':'';
  const review=canManage()&&r.status==='pending'
   ?(readOnly()?'<p>برای بررسی رسید، عضویت ساختمان را تمدید کنید.</p>':button('receipt_approve','تأیید و ثبت دریافت',r.id)+button('receipt_reject','رد رسید',r.id)):'';
  return row(unit(r.unit)+' · '+money(r.amount)+status,
   '<p>رهگیری '+esc(r.reference)+' · '+date(r.at)+'</p>'+button('attachment_view','مشاهده تصویر',r.id)+review).replace('<details','<details data-payment-receipt="'+esc(r.id)+'"');
 }).join('');
 return cards||'<p>هنوز رسیدی ثبت نشده است.</p>';
}
function receiptInbox(b){
 return '<p>رسیدهای بانکی پس از تأیید مدیر در حساب ثبت می‌شوند.</p>'+button('list','انتخاب صورتحساب')+
  '<section class="ideal-record-grid" data-payment-receipt-list aria-label="فهرست رسیدهای واریز">'+receiptInboxRows(b)+'</section>';
}
function receiptRejectForm(b,target){
 const r=(b.payment_receipts||[]).find(e=>e.id===target&&e.status==='pending');
 if(!r)return '<p>رسید در انتظار بررسی پیدا نشد.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+unit(r.unit)+' · '+money(r.amount)+' · '+esc(r.reference)+'</p><p>با رد این رسید، مبلغ آن در حساب واحد ثبت نمی‌شود. آیا از رد رسید مطمئن هستید؟</p><button type="submit">رد نهایی رسید</button></form>';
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
  const result=await api({type:current().block_scope?'block_attachment_read':'attachment_read',...(current().block_scope?{view_role:'block_manager'}:{}),id:crypto.randomUUID(),building:current().id,target});
  if(result.mime!=='image/webp'||typeof result.image!=='string'||!/^[A-Za-z0-9+/]+={0,2}$/.test(result.image))throw Error('تصویر نامعتبر است.');
  const dialog=document.createElement('dialog'),img=document.createElement('img'),close=document.createElement('button');
  dialog.className='ideal-private-image';img.src='data:image/webp;base64,'+result.image;img.alt='تصویر خصوصی';
  close.type='button';close.textContent='بستن';close.onclick=()=>dialog.close();dialog.addEventListener('close',()=>dialog.remove(),{once:true});
  dialog.append(img,close);root.append(dialog);dialog.showModal();
 }catch(err){if(!workspaceAccessLost(err))error(err)}finally{busy=false}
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
  html+='<h3>کارهای تعمیراتی</h3><p>در انتظار تکمیل: '+fmt(repairs.filter(r=>!r.done).length)+' · تکمیل‌شده: '+fmt(repairs.filter(r=>r.done).length)+'</p>'+(repairs.map(r=>row(staffUnit(b,r.unit)+' · '+esc(r.title),'<p>'+esc(r.body||'')+'</p><p>'+(r.done?'تکمیل شده':'در انتظار تکمیل')+'</p>'+
   (r.has_image?button('attachment_view','تصویر تعمیر',r.id):'')+
   (canManage()&&!r.done?'<p>تعمیرکار: '+esc(r.assigned||'تعیین نشده')+'</p>'+button('repair_assign','تعیین تعمیرکار',r.id):'')+
   (!r.done?button('staff_done','ثبت تکمیل کار',r.id):''))).join('')||'<p>در حال حاضر کار تعمیراتی قابل نمایش وجود ندارد.</p>');
 }
 if(roles.includes('guard')){
  const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Tehran',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
  html+='<h3>رزروهای تأییدشده</h3><p>رزروهای امروز: '+fmt((state.bookings||[]).filter(r=>r.on===today).length)+' · ثبت ورود فقط در روز رزرو امکان‌پذیر است.</p>'+((state.bookings||[]).map(r=>row(esc(r.title)+' · '+staffUnit(b,r.unit),'<p>'+jalaliDisplay(r.on)+' · '+esc(r.start)+' تا '+esc(r.end)+' · '+fmt(r.guests)+' نفر</p>'+(r.arrived?'<p>ورود ثبت شد</p>':r.on===today?button('guard_arrival','ثبت ورود',r.id):''))).join('')||'<p>رزروی ثبت نشده است.</p>');
 }
 if(roles.includes('accountant')){
  html+='<h3>نمای مالی حسابدار (فقط خواندنی)</h3><p>در این نما امکان مشاهده اسناد و موجودی صندوق‌ها وجود دارد؛ ثبت یا تغییر سند از این بخش انجام نمی‌شود.</p>'+((state.finance?.funds||[]).map(f=>row(esc(f.title),'<p>مانده '+money(f.balance)+'</p>')).join('')||'<p>صندوقی برای نمایش وجود ندارد.</p>')+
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
 if(!people.length)return '<p>برای واگذاری این درخواست، ابتدا یک تعمیرکار فعال به ساختمان اضافه کنید.</p>'+button('staff_membership','افزودن تعمیرکار');
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><label>تعمیرکار<select name="member" required>'+people.map(d=>'<option value="'+esc(d.member)+'">'+esc(d.member)+'</option>').join('')+'</select></label><button>تأیید و واگذاری تعمیر</button></form>';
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
  const independentChecks=b.events.filter(isIndependentCheckReceipt);
  if(independentChecks.length)sheets.push({name:'وصول چک مستقل',rows:[['شماره سند','طرف حساب','تاریخ شمسی','صندوق','مبلغ تومان','رهگیری','شرح'],...independentChecks.map(e=>[e.number,e.party||'',stamp(e),nameForFund(e.fund),e.amount,e.reference||'',e.title||''])]});
  sheets.push({name:'بدهکاران',rows:[['واحد','حساب','دوره سکونت','تعداد اسناد باز','مانده تومان'],...dashboardMetrics(b.events).groups.map(g=>[number(g.unit),role(g),tenancyLabel(b,g.tenancy),g.invoices.length,g.amount])]});
  sheets.push({name:'تطبیق صندوق‌ها',rows:[['صندوق','موجودی ثبت‌شده','موجودی واقعی','مغایرت','تاریخ','توضیح'],...b.events.filter(e=>e.type==='fund_reconcile').map(e=>[fundName(b,e.fund),e.expected,e.actual,e.difference,stamp(e),e.reason])]});
  sheets.push({name:'صندوق‌ها',rows:[['عنوان','نوع','مانده اولیه تومان','مانده جاری تومان'],...Array.from(fundState(b).values(),f=>[f.title,f.kind==='bank'?'بانکی':'نقدی',f.opening,f.balance])]});
  sheets.push({name:'هزینه و خرید و فروش',rows:[['نوع','عنوان','طرف حساب','صندوق','تاریخ','مبلغ تومان'],...b.events.filter(e=>['expense','purchase_doc','sale_doc'].includes(e.type)).map(e=>[{expense:'هزینه',purchase_doc:'خرید',sale_doc:'فروش'}[e.type],e.title,e.party||'',fundName(b,e.fund),e.on?jalaliDisplay(e.on):stamp(e),e.amount])]});
  const report=financeReport(b,selectedFinancePeriod());
  sheets.push({name:'بودجه و عملکرد',rows:[['دوره گزارش',financePeriodLabel(selectedFinancePeriod())],['درآمد تومان',report.income],['هزینه تومان',report.expense],['خالص تومان',report.income-report.expense],['دسته','بودجه تومان','هزینه تومان','مانده تومان'],...report.rows.map(r=>[r.label,r.budget,r.actual,r.remaining])]});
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
 return '<p>خروجی فقط شامل اطلاعات مجاز ساختمان انتخاب‌شده است. مبالغ به تومان و سلول‌های مبلغ در اکسل عددی و قابل محاسبه هستند.</p>'+button('export_xlsx','دانلود فایل Excel (.xlsx)')+
 (canManage()?button('print_profile_save','تنظیمات سربرگ چاپ')+'<p data-print-profile-summary>'+printProfileSummary(b)+'</p>':'')+button('report_print','چاپ یا ذخیره PDF گزارش')+'<p>تعداد صورتحساب: '+fmt(invoices.length)+' · مانده: '+money(invoices.reduce((sum,e)=>sum+left(e),0))+'</p>'+(!guest&&!staffOnly()&&config.url?invoiceQrLookupView():'');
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
 formProgress(form,submit,'در حال بررسی صورتحساب… لطفاً منتظر بمانید.');
 try{
  // Refresh the usual authorized workspace. The scanned ID is never sent to the server.
  const workspace=await api(),found=findAuthorizedQrInvoice(workspace,buildingId,invoiceId);
  if(!found){result.textContent='صورتحساب در دسترس ساختمان انتخابی پیدا نشد.';return;}
  buildings[index]=found.building;
  result.innerHTML='<h4>صورتحساب پیدا شد</h4><p>'+esc(found.invoice.title)+' · شماره '+fmt(found.invoice.number)+'</p>'+
    '<p>مانده: '+money(left(found.invoice))+'</p>'+button('print','باز کردن صورتحساب',found.invoice.id);
 }catch(err){
  if(!workspaceAccessLost(err)){
   if(reportFormConnection(form,err,submit,false))result.textContent='';
   else result.textContent='دسترسی به صورتحساب بررسی نشد. اتصال یا ورود به حساب را بررسی کنید.';
  }
 }finally{
  clearFormLoading(form);busy=false;submit.disabled=false;field.readOnly=false;form.removeAttribute('aria-busy');
 }
}
const printProfileSummary=b=>'صادرکننده: '+esc(b.print_profile?.issuer||'تنظیم نشده');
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
 '<table class="ideal-document-totals"><tbody><tr><th>مبلغ اولیه</th><td>'+money(e.amount)+'</td></tr><tr><th>مبلغ اصلاح‌شده</th><td>'+money(invoiceGross(e))+'</td></tr><tr><th>پرداخت ثبت‌شده</th><td>'+money(paid)+'</td></tr><tr><th>پیش‌پرداخت مصرفی</th><td>'+money(appliedAdvance(e.id))+'</td></tr><tr class="ideal-document-balance"><th>مانده</th><td>'+money(left(e))+'</td></tr></tbody></table>'+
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
// Shared, ink-conscious RTL print renderer: A4 uses the Apartano palette;
// the 80 mm receipt stays strictly monochrome. Content never leaves the device.
async function idealPdfPages(lines,{thermal=false,qr='',sample=false}={}){
 const ptWidth=thermal?226.77:595.28,ptHeight=thermal?566.93:841.89;
 const margin=thermal?12:32,bodySize=thermal?10:12,headingSize=thermal?12:15;
 const inner=ptWidth-margin*2,bottom=ptHeight-margin-23;
 const ink=thermal?'#111111':'#10221f',accent=thermal?'#111111':'#006c40',muted=thermal?'#333333':'#476158',
  rule=thermal?'#777777':'#cbded3',pale=thermal?'#ffffff':'#e5f5ed',stripe=thermal?'#ffffff':'#f4f7f9';
 const pages=[];let canvas,ctx,y,pageNumber=0,bodyTop=0,firstHeading=true;
 if(document.fonts?.load){try{await document.fonts.load('14px IdealFa','آپارتانو');await document.fonts.ready;}catch{}}
 const setFont=(size,bold=false)=>{ctx.font=(bold?'700 ':'400 ')+size+'px IdealFa, Tahoma, Arial, sans-serif';};
 const fill=(color,x,at,w,h)=>{ctx.fillStyle=color;ctx.fillRect(x,at,w,h);};
 const draw=(value,x,at,color=ink)=>{ctx.fillStyle=color;ctx.fillText(String(value),x,at);};
 const outline=(x,at,w,h,color=rule)=>{
  fill(color,x,at,w,.7);fill(color,x,at+h-.7,w,.7);fill(color,x,at,.7,h);fill(color,x+w-.7,at,.7,h);
 };
 const asText=v=>v===null||v===undefined||v===''?'—':typeof v==='number'?fmt(v):String(v);
 function begin(){
  if(pages.length>=80)throw Error('گزارش بیش از ۸۰ صفحه است.');
  canvas=document.createElement('canvas');canvas.width=Math.ceil(ptWidth*2);canvas.height=Math.ceil(ptHeight*2);
  ctx=canvas.getContext('2d',{alpha:false});if(!ctx)throw Error('ساخت PDF در این مرورگر در دسترس نیست.');
  ctx.scale(canvas.width/ptWidth,canvas.height/ptHeight);
  fill('#ffffff',0,0,ptWidth,ptHeight);
  ctx.direction='rtl';ctx.textAlign='right';ctx.textBaseline='top';
  const brandY=thermal?12:22;
  if(!thermal){fill(accent,0,0,ptWidth,6);fill(pale,margin,brandY,4,36);}
  setFont(thermal?14:22,true);draw('آپارتانو',ptWidth-margin,brandY,accent);
  setFont(thermal?9:10);draw('مدیریت ساختمان',ptWidth-margin,brandY+(thermal?19:28),muted);
  y=brandY+(thermal?36:48);
  fill(rule,margin,y,inner,.8);y+=thermal?9:15;pageNumber++;
  if(sample){
   setFont(bodySize,true);draw('نمونه آزمایشی، فاقد اعتبار مالی',ptWidth-margin,y,thermal?ink:'#a83c20');
   y+=bodySize+8;
  }
  bodyTop=y;
 }
 async function finish(){
  const footer=ptHeight-margin-15;
  fill(rule,margin,footer-5,inner,.8);
  setFont(thermal?8:9);draw('صفحه '+fmt(pageNumber),ptWidth-margin,footer,muted);
  const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',0.94));
  if(!blob)throw Error('تبدیل تصویر صفحه ناموفق بود.');
  pages.push({jpeg:new Uint8Array(await blob.arrayBuffer()),width:canvas.width,height:canvas.height,ptWidth,ptHeight});
  canvas.width=1;canvas.height=1;
 }
 async function nextPage(){await finish();begin();}
 async function ensure(height){if(y+height>bottom)await nextPage();}
 async function paragraph(entry){
  if(!String(entry.text??'').trim())return;
  const primary=entry.heading&&firstHeading,size=primary?(thermal?14:21):entry.heading?headingSize:bodySize;
  if(entry.heading)firstHeading=false;
  const padding=entry.heading&&!primary?(thermal?4:7):0,indent=padding+(padding?3:0),lineHeight=size*1.55;
  setFont(size,!!entry.heading);
  const wrapped=pdfWrap(ctx,entry.text,inner-indent*2);
  if(entry.heading)await ensure(Math.min(wrapped.length*lineHeight+padding*2+bodySize*1.6,bottom-bodyTop));
  for(let offset=0;offset<wrapped.length;){
   const slots=Math.max(0,Math.floor((bottom-y-padding*2)/lineHeight));
   if(!slots){await nextPage();continue;}
   const slice=wrapped.slice(offset,offset+slots),height=slice.length*lineHeight+padding*2;
   if(padding){fill(pale,margin,y,inner,height);fill(accent,ptWidth-margin-2,y,2,height);}
   setFont(size,!!entry.heading);
   slice.forEach((value,i)=>draw(value,ptWidth-margin-indent,y+padding+i*lineHeight,entry.heading?accent:ink));
   y+=height;offset+=slice.length;
   if(offset<wrapped.length)await nextPage();
  }
  y+=entry.heading?(primary?12:7):5;
 }
 async function metrics(items){
  const count=items.length;if(!count)return;
  // Counts/totals are explicitly labelled, with neutral print surfaces.
  const gap=thermal?5:9,w=(inner-gap*(count-1))/count,h=thermal?42:58;
  if(w<45){for(const [label,value] of items)await paragraph({text:label+': '+asText(value)});return;}
  await ensure(h);
  items.forEach(([label,value],i)=>{
   const x=ptWidth-margin-w-i*(w+gap);
   fill(pale,x,y,w,h);outline(x,y,w,h);
   setFont(thermal?8:9,true);
   const names=pdfWrap(ctx,label,w-12);
   names.slice(0,2).forEach((line,k)=>draw(line,x+w-6,y+5+k*(thermal?10:12),muted));
   setFont(thermal?12:18,true);draw(asText(value),x+w-6,y+h-(thermal?18:24),accent);
  });
  y+=h+10;
 }
 async function table(entry){
  const n=entry.headers?.length||0;
  if(!n)return;
  if(!entry.rows.length){await paragraph({text:'رکوردی ثبت نشده است.'});return;}
  // Very wide reports retain every value as a readable, labelled record
  // instead of squeezing twelve columns onto an A4 sheet.
  if(n>(thermal?3:8)){
   for(const [index,row] of entry.rows.entries()){
    await paragraph({heading:true,text:'ردیف '+fmt(index+1)});
    await paragraph({text:row.map((v,i)=>entry.headers[i]+': '+asText(v)).join(' | ')});
   }
   return;
  }
  const weights=Array.isArray(entry.weights)&&entry.weights.length===n?entry.weights:Array(n).fill(1);
  const sum=weights.reduce((a,b)=>a+b,0),widths=weights.map(w=>inner*w/sum);
  const size=thermal?9:10.5,lh=size*1.5,pad=thermal?4:6;
  const wrap=(v,i)=>pdfWrap(ctx,asText(v),Math.max(14,widths[i]-pad*2));
  setFont(size,true);
  const headerCells=entry.headers.map(wrap),headerLines=Math.max(...headerCells.map(a=>a.length),1),headerH=headerLines*lh+pad*2;
  const longest=headerH+lh+pad*2;
  // Draw only a complete header with at least one following data line.
  async function header(expectedLines=1){
   const fresh=Math.floor((bottom-bodyTop-headerH-pad*2)/lh);
   const reserve=headerH+Math.max(1,Math.min(expectedLines,fresh))*lh+pad*2;
   if(y+Math.max(longest,reserve)>bottom)await nextPage();
   paint(headerCells,0,headerLines,headerH,true,pale,accent);
  }
  function paint(cells,offset,take,height,bold,bg,color){
   fill(bg,margin,y,inner,height);
   setFont(size,bold);let right=ptWidth-margin;
   for(let i=0;i<n;i++){
    cells[i].slice(offset,offset+take).forEach((text,k)=>draw(text,right-pad,y+pad+k*lh,color));
    right-=widths[i];
    if(i<n-1)fill(rule,right,y,.45,height);
   }
   fill(rule,margin,y+height-.6,inner,.6);y+=height;
  }
  setFont(size,!!(entry.emphasisLast&&entry.rows.length===1));
  const firstLines=Math.max(1,...entry.headers.map((_,i)=>wrap(entry.rows[0][i],i).length));
  await header(firstLines);
  for(const [index,row] of entry.rows.entries()){
   const emphasized=entry.emphasisLast&&index===entry.rows.length-1;
   setFont(size,!!emphasized);
   const cells=entry.headers.map((_,i)=>wrap(row[i],i)),maxLines=Math.max(1,...cells.map(a=>a.length));
   let offset=0;
   // Keep ordinary rows together where possible; split unusually long rows
   // across pages with the same header and all their text preserved.
   const freshLines=Math.floor((bottom-bodyTop-headerH-pad*2)/lh);
   const available=()=>Math.floor((bottom-y-pad*2)/lh);
   if(maxLines>available()&&maxLines<=freshLines){await nextPage();await header(maxLines);}
   while(offset<maxLines){
    if(available()<1){await nextPage();await header();}
    const take=Math.min(maxLines-offset,available());
    paint(cells,offset,take,take*lh+pad*2,!!emphasized,emphasized?pale:index%2===0?'#ffffff':stripe,emphasized?accent:ink);
    offset+=take;
    if(offset<maxLines){await nextPage();await header();}
   }
  }
  y+=12;
 }
 async function signatures(items){
  if(thermal||!items.length)return;
  const gap=12,w=(inner-gap*(items.length-1))/items.length,h=62;
  await ensure(h);
  items.forEach((label,i)=>{
   const x=ptWidth-margin-w-i*(w+gap);outline(x,y,w,h);setFont(10,true);draw(label,x+w-9,y+8,muted);
  });
  y+=h+10;
 }
 begin();
 for(const entry of lines){
  if(entry.kind==='table')await table(entry);
  else if(entry.kind==='metrics')await metrics(entry.items);
  else if(entry.kind==='signatures')await signatures(entry.items);
  else await paragraph(entry);
 }
 if(qr&&new TextEncoder().encode(qr).length<=53){
  const matrix=idealInvoiceQr(qr),scale=thermal?3:4,side=37*scale;
  await ensure(side+20);
  setFont(thermal?9:10,true);draw('QR صورتحساب',ptWidth-margin,y,ink);y+=15;
  const x=thermal?(ptWidth-side)/2:ptWidth-margin-side;
  fill('#ffffff',x,y,side,side);
  matrix.forEach((row,j)=>row.forEach((v,i)=>{if(v)fill('#000000',x+(i+4)*scale,y+(j+4)*scale,scale,scale);}));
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
   lines=Array.from(article.querySelectorAll('header strong,h2,h3,h4,p,table,.ideal-signatures')).flatMap(el=>{
    if(el.tagName==='TABLE')return [{kind:'table',headers:['شرح','مبلغ'],rows:Array.from(el.rows,tr=>Array.from(tr.cells,c=>c.textContent.trim())),weights:[1.5,1],emphasisLast:true}];
    if(el.classList.contains('ideal-signatures'))return [{kind:'signatures',items:Array.from(el.children,c=>c.textContent.trim())}];
    const value=el.textContent.trim();
    return value?[{heading:/^H[2-4]$/.test(el.tagName)||el.tagName==='STRONG',text:value}]:[];
   });
  }else{
   lines=[{heading:true,text:isUnitStatement?'کارت حساب واحد':'گزارش مالی '+b.name+(period?' | بازهٔ گزارش '+financePeriodLabel(period)+' به وقت تهران':'')},{text:date(Date.now())}];
   const sheets=isUnitStatement?unitStatementSheets(b,selectedUnit,unitSelection.period,[unitSelection.from,unitSelection.to]):period?financePeriodSheets(b,period):exportSheets(b);
   for(const sheet of sheets){
    lines.push({heading:true,text:sheet.name});
    const [headers,...rows]=sheet.rows;
    if(!rows.length)lines.push({text:'رکوردی ثبت نشده است.'});
    else lines.push({kind:'table',headers,rows,weights:headers.map(h=>/عنوان|شرح|تاریخ|دوره/.test(h)?1.6:1)});
   }
  }
  if(lines.reduce((sum,line)=>sum+(line.kind==='table'?line.rows.length:1),0)>10000)throw Error('گزارش بیش از حد بزرگ است.');
  const pages=await idealPdfPages(lines,{thermal:page==='print_thermal',qr:invoice?'APARTANO:'+invoice.id:'',sample:guest});
  if(!validView())return;
  const blob=new Blob([idealPdfBytes(pages)],{type:'application/pdf'}),href=URL.createObjectURL(blob),a=document.createElement('a');
  a.href=href;a.download='apartano-'+(guest?'sample-':'')+(invoice?'invoice-'+String(invoice.number):isUnitStatement?'unit-statement-'+reportFileDate(''):period?'finance-'+reportFileDate(period):'report')+'.pdf';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(href),30000);
  if(status)status.textContent='فایل PDF آماده شد.';
 }catch(err){if(validView())error(err)}finally{if(isUnitStatement)unitPdfBusy=false;else busy=false;}
}
function printReport(b,period=''){
 return '<article class="ideal-print ideal-official"><header><strong>آپارتانو · گزارش مالی</strong><h2>'+esc(b.name)+'</h2></header><p>'+date(Date.now())+'</p>'+
 (period?'<p>دوره به وقت تهران: <bdi>'+financePeriodLabel(period)+'</bdi></p>':'')+(period?financePeriodSheets(b,period):exportSheets(b)).map(sheet=>'<section><h3>'+esc(sheet.name)+'</h3><table><thead><tr>'+sheet.rows[0].map(v=>'<th scope="col">'+esc(v)+'</th>').join('')+'</tr></thead><tbody>'+sheet.rows.slice(1).map(r=>'<tr>'+r.map(v=>'<td>'+esc(typeof v==='number'?fmt(v):v)+'</td>').join('')+'</tr>').join('')+'</tbody></table></section>').join('')+(guest?'<p>نمونه آزمایشی، فاقد اعتبار مالی</p>':'')+'</article>';
}
const fundIndexes=new WeakMap();
function fundState(b){
 const cached=fundIndexes.get(b.events);
 if(cached&&cached.length===b.events.length)return cached.funds;
 const funds=new Map([['default',{id:'default',title:'صندوق اصلی',kind:'cash',opening:0,balance:0}]]);
 for(const e of b.events){
  if(e.type==='fund_create')funds.set(e.id,{id:e.id,title:e.title,kind:e.kind,opening:e.amount,balance:e.amount});
  if(['payment','expense','purchase_doc','sale_doc','advance_deposit'].includes(e.type)){const f=funds.get(e.fund||'default');if(f)f.balance+=(['payment','sale_doc','advance_deposit'].includes(e.type)?1:-1)*e.amount;}
  if(e.type==='financial_reverse'&&Number.isFinite(e.cash_delta)){const f=funds.get(e.fund);if(f)f.balance+=e.cash_delta;}
  if(e.type==='fund_transfer'){const from=funds.get(e.from),to=funds.get(e.to);if(from&&to){from.balance-=e.amount;to.balance+=e.amount;}}
 }
 fundIndexes.set(b.events,{length:b.events.length,funds});
 return funds;
}
const fundOptions=b=>Array.from(fundState(b).values(),f=>'<option value="'+esc(f.id)+'">'+esc(f.title)+'</option>').join('');
const fundName=(b,id)=>fundState(b).get(id||'default')?.title||'صندوق نامشخص';
function fundForm(b,type){
 if(type==='fund_create')return '<form><label>نام صندوق<input name="title" required maxlength="160"></label><label>نوع<select name="kind"><option value="cash">نقدی</option><option value="bank">بانکی</option></select></label><label>مانده اولیه (تومان)<input name="amount" inputmode="numeric" value="0" required></label><button>ایجاد صندوق</button></form>';
 return '<form><label>صندوق مبدا<select name="from">'+fundOptions(b)+'</select></label><label>صندوق مقصد<select name="to" required><option value="">انتخاب صندوق مقصد</option>'+fundOptions(b)+'</select></label><label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><label>توضیح<input name="title" maxlength="160"></label><button>ثبت انتقال وجه</button></form>';
}
function fundReconcileForm(b){
 return '<form><label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>موجودی واقعی به تومان<input name="actual" inputmode="numeric" required></label><label>توضیح مغایرت<textarea name="reason" maxlength="500"></textarea></label><p>این گزارش موجودی ثبت‌شده را تغییر نمی‌دهد.</p><button>ثبت تطبیق حساب</button></form>';
}
// Read-only bank statement comparison. The pasted rows never leave this page.
const bankFunds=b=>Array.from(fundState(b).values()).filter(f=>f.kind==='bank');
const bankRef=value=>String(value??'').trim().replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16));
function parseBankStatement(raw,from,to,scale){
 if(typeof raw!=='string'||raw.length>100000)throw Error('حداکثر ۱۰۰ هزار نویسه وارد کنید.');
 if(![1,10].includes(scale))throw Error('واحد مبلغ نامعتبر است.');
 const lines=raw.replace(/^\uFEFF/,'').split(/\r?\n/).map((line,i)=>({line,i:i+1})).filter(x=>x.line.trim());
 if(lines.length<1||lines.length>500)throw Error('بین ۱ تا ۵۰۰ ردیف گردش بانک وارد کنید.');
 return lines.map(({line,i})=>{
  const columns=line.split('\t');
  if(columns.length!==3)throw Error('ردیف '+fmt(i)+': سه ستون جداشده با Tab لازم است.');
  let day;
  try{day=jalaliToIso(columns[0]);}catch{throw Error('ردیف '+fmt(i)+': تاریخ شمسی نامعتبر است.');}
  if(day<from||day>to)throw Error('ردیف '+fmt(i)+': تاریخ خارج از بازه است.');
  const rawAmount=bankRef(columns[1]).replace(/−/g,'-');
  if(!/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+|\d{1,3}(?:٬\d{3})+)$/.test(rawAmount))throw Error('ردیف '+fmt(i)+': مبلغ صحیح با علامت وارد کنید.');
  const amount=Number(rawAmount.replace(/[,٬]/g,''))/scale;
  if(!Number.isSafeInteger(amount)||amount===0||Math.abs(amount)>1e12)throw Error('ردیف '+fmt(i)+': مبلغ نامعتبر یا غیرصحیح به تومان است.');
  const ref=bankRef(columns[2]);
  if(ref.length>100)throw Error('ردیف '+fmt(i)+': رهگیری حداکثر ۱۰۰ نویسه است.');
  return {line:i,day,amount,ref};
 });
}
function bankLedgerRows(b,fund,from,to){
 const rows=[];let excluded=0;
 const labels={payment:'دریافت',expense:'هزینه',purchase_doc:'خرید',sale_doc:'فروش',advance_deposit:'دریافت مستقل / پیش‌پرداخت',financial_reverse:'سند معکوس',fund_transfer:'انتقال صندوق'};
 for(const e of b.events){
  let amount;
  if(e.type==='fund_transfer'){
   if(e.from===fund&&e.to!==fund)amount=-e.amount;
   else if(e.to===fund&&e.from!==fund)amount=e.amount;
   else continue;
  }else if((e.fund||'default')!==fund||!Object.hasOwn(labels,e.type))continue;
  else if(e.type==='financial_reverse')amount=e.cash_delta;
  else amount=(['expense','purchase_doc'].includes(e.type)?-1:1)*e.amount;
  const day=financeEventDay(e);
  if(!isoToJalali(day)){excluded++;continue;}
  if(day<from||day>to)continue;
  if(!Number.isSafeInteger(amount)||!amount||Math.abs(amount)>1e12){excluded++;continue;}
  rows.push({day,amount,ref:bankRef(e.reference),label:labels[e.type],number:e.number});
 }
 if(rows.length>1000)throw Error('گردش صندوق بیش از ۱۰۰۰ ردیف است؛ بازه را کوتاه‌تر کنید.');
 return {rows,excluded};
}
function compareBankRows(statement,ledger){
 const index=(rows,key)=>{const map=new Map();for(const row of rows){const k=key(row);if(!k)continue;if(!map.has(k))map.set(k,[]);map.get(k).push(row);}return map;};
 const ref=r=>r.ref, movement=r=>JSON.stringify([r.day,r.amount]);
 const stRef=index(statement,ref),lgRef=index(ledger,ref),stMovement=index(statement,movement),lgMovement=index(ledger,movement);
 const same=(a,b)=>a.day===b.day&&a.amount===b.amount;
 const paired=new Set();
 const bank=statement.map(r=>{
  const duplicates=r.ref&&((stRef.get(r.ref)||[]).length>1||(lgRef.get(r.ref)||[]).length>1);
  const corresponding=r.ref?(lgRef.get(r.ref)||[]):[];
  if(!duplicates&&corresponding.length===1&&same(r,corresponding[0])){
   paired.add(corresponding[0]);return {...r,status:'matched'};
  }
  const review=duplicates||corresponding.length>0||(lgMovement.get(movement(r))||[]).length>0||!r.ref;
  return {...r,status:review?'review':'bank_only'};
 });
 const books=ledger.map(r=>{
  if(paired.has(r))return {...r,status:'matched'};
  const review=!r.ref||(stRef.get(r.ref)||[]).length>0||(lgRef.get(r.ref)||[]).length>1||(stMovement.get(movement(r))||[]).length>0;
  return {...r,status:review?'review':'ledger_only'};
 });
 const net=rows=>rows.reduce((sum,r)=>sum+r.amount,0);
 return {bank,books,matched:paired.size,bankNet:net(statement),ledgerNet:net(ledger)};
}
const bankHeaders=['تاریخ شمسی','مبلغ علامت‌دار','کد رهگیری'];
const bankImportTokens=new WeakMap(),bankReports=new WeakMap();
function bankFileText(raw,csv){
 if(typeof raw!=='string'||raw.length>100000)throw Error('حداکثر ۱۰۰ هزار نویسه وارد کنید.');
 const lines=raw.replace(/^\uFEFF/,'').split(/\r?\n/).filter(line=>line.trim());
 if(lines.length>501)throw Error('حداکثر ۵۰۰ ردیف گردش بانک وارد کنید.');
 const rows=lines.map((line,i)=>{
  if(!csv)return line.split('\t');
  const cells=[];let pos=0;
  while(true){
   let value='';
   if(line[pos]==='"'){
    pos++;let closed=false;
    while(pos<line.length){if(line[pos]==='"'){if(line[pos+1]==='"'){value+='"';pos+=2;}else{pos++;closed=true;break;}}else value+=line[pos++];}
    if(!closed||(pos<line.length&&line[pos]!==','))throw Error('ردیف '+fmt(i+1)+': قالب CSV نامعتبر است.');
   }else{while(pos<line.length&&line[pos]!==','){if(line[pos]==='"')throw Error('ردیف '+fmt(i+1)+': قالب CSV نامعتبر است.');value+=line[pos++];}}
   cells.push(value);
   if(pos===line.length)break;
   pos++;
  }
  return cells;
 });
 if(rows[0]?.length===3&&rows[0].every((v,i)=>v.trim()===bankHeaders[i]))rows.shift();
 if(!rows.length||rows.length>500)throw Error('بین ۱ تا ۵۰۰ ردیف گردش بانک وارد کنید.');
 return rows.map((cells,i)=>{
  if(cells.length!==3||cells.some(v=>/[\t\r\n\u0000\uFFFD]/.test(v)))throw Error('ردیف '+fmt(i+1)+': سه ستون معتبر لازم است.');
  return cells.join('\t');
 }).join('\n');
}
async function readBankFile(file){
 if(!file?.size||file.size>2*1024*1024)throw Error('فایل غیرخالی حداکثر ۲ مگابایت انتخاب کنید.');
 if(/\.xlsx$/i.test(file.name))return bankFileText(await readUnitWorkbook(file,true,true),false);
 if(!/\.(csv|tsv|txt)$/i.test(file.name))throw Error('فقط فایل CSV، TSV یا XLSX مجاز است.');
 let raw;try{raw=new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer());}catch{throw Error('فایل متنی باید با کدگذاری UTF-8 ذخیره شده باشد.');}
 return bankFileText(raw,/\.csv$/i.test(file.name));
}
async function importBankFile(form,btn){
 if(page!=='bank_compare'||!canManage()||!form?.isConnected)return;
 const b=current(),file=form.elements.bank_file.files?.[0],status=form.querySelector('[data-bank-status]'),token={};
 bankImportTokens.set(form,token);
 btn.disabled=true;form.setAttribute('aria-busy','true');status.textContent='در حال خواندن فایل در دستگاه شما…';
 const isCurrent=()=>form.isConnected&&page==='bank_compare'&&current()===b&&canManage()&&bankImportTokens.get(form)===token;
 try{
  const raw=await readBankFile(file);
  if(!isCurrent())return;
  // Validate against the chosen date range and currency before replacing any input.
  const from=jalaliToIso(form.elements.from.value),to=jalaliToIso(form.elements.to.value);
  if(from>to)throw Error('بازه تاریخ نامعتبر است.');
  const rows=parseBankStatement(raw,from,to,Number(form.elements.scale.value));
  form.elements.statement.value=raw;
  bankReports.delete(form);root.querySelector('[data-bank-result]')?.replaceChildren();
  status.textContent=fmt(rows.length)+' ردیف خوانده شد؛ برای تطبیق، دکمه مقایسه را بزنید.';
 }catch(err){if(isCurrent())status.textContent=err.message||'خواندن فایل ناموفق بود.';}
 finally{btn.disabled=false;form.removeAttribute('aria-busy');}
}
function bankReportSheets(b,fund,from,to,report,excluded){
 const summary=[['ساختمان',b.name],['صندوق',fundName(b,fund)],['از تاریخ شمسی',jalaliDisplay(from)],['تا تاریخ شمسی',jalaliDisplay(to)],['واحد مبلغ','تومان'],['خالص گردش بانک',report.bankNet],['خالص گردش دفتر',report.ledgerNet],['اختلاف خالص',report.bankNet-report.ledgerNet],['جفت تطبیق دقیق',report.matched],['حرکت‌های نامعتبر کنارگذاشته‌شده',excluded],['توضیح','گزارش مقایسه محلی؛ هیچ سندی ثبت یا اصلاح نشده است.']];
 return [{name:'خلاصه تطبیق',rows:summary},{name:'گردش بانک',rows:[['ردیف','تاریخ شمسی','مبلغ تومان','رهگیری','وضعیت'],...report.bank.map(r=>[r.line,jalaliDisplay(r.day),r.amount,r.ref,bankCompareStatuses[r.status]])]},{name:'دفتر صندوق',rows:[['نوع سند','شماره سند','تاریخ شمسی','مبلغ تومان','رهگیری','وضعیت'],...report.books.map(r=>[r.label,r.number||'',jalaliDisplay(r.day),r.amount,r.ref,bankCompareStatuses[r.status]])]}];
}
function exportBankComparison(){
 const form=root.querySelector('[data-bank-compare]'),draft=bankReports.get(form);
 if(page!=='bank_compare'||!canManage()||!draft||current()!==draft.building)return;
 saveWorkbook(draft.sheets,'apartano-'+(guest?'sample-':'')+'bank-comparison-'+reportFileDate('')+'.xlsx');
}
const bankCompareStatuses={matched:'تطبیق دقیق',review:'نیازمند بررسی',bank_only:'فقط در گردش بانک',ledger_only:'فقط در دفتر صندوق'};
function bankCompareForm(b){
 const funds=bankFunds(b);
 if(!funds.length)return '<p>ابتدا یک صندوق از نوع بانکی تعریف کنید.</p>'+button('funds','بازگشت به صندوق‌ها');
 const today=tehranJalaliToday(),start=today.slice(0,8)+'01';
 return '<form data-bank-compare><label>صندوق بانکی<select name="bank_fund" required>'+funds.map(f=>'<option value="'+esc(f.id)+'">'+esc(f.title)+'</option>').join('')+'</select></label>'+
  '<label>از تاریخ شمسی<input name="from" type="date" required value="'+esc(jalaliToIso(start))+'" placeholder="۱۴۰۵/۰۹/۰۱"></label><label>تا تاریخ شمسی<input name="to" type="date" required value="'+esc(jalaliToIso(today))+'" placeholder="۱۴۰۵/۰۹/۲۹"></label>'+
  '<label>واحد مبالغ گردش بانک<select name="scale"><option value="1">تومان</option><option value="10">ریال</option></select></label>'+
  '<label>فایل گردش بانک (CSV، TSV یا XLSX)<input type="file" name="bank_file" accept=".csv,.tsv,.txt,.xlsx"></label><button type="button" data-page="bank_file_import">خواندن فایل</button> <button type="button" data-page="bank_template">دانلود قالب Excel</button>'+
  '<label>گردش بانک (کپی سه ستون از Excel)<textarea name="statement" required rows="8" maxlength="100000" autocomplete="off" spellcheck="false" dir="ltr" aria-describedby="ideal-bank-compare-help"></textarea></label>'+
  '<p id="ideal-bank-compare-help">هر ردیف: تاریخ شمسی، مبلغ علامت‌دار (واریز مثبت و برداشت منفی)، کد رهگیری. در Excel تاریخ و رهگیری را به صورت متن نگه دارید؛ در CSV از UTF-8 و سه ستون استفاده کنید. در متن کپی‌شده ستون‌ها با Tab جدا شوند. کد را در صورت نبودن خالی بگذارید. حداکثر ۵۰۰ ردیف و فایل ۲ مگابایت. داده در همین صفحه می‌ماند و به سرور ارسال نمی‌شود.</p>'+
  '<button>مقایسه گردش بانک</button><p role="status" data-bank-status></p></form><section data-bank-result aria-label="نتیجه مقایسه گردش بانک" aria-live="polite"></section>'+
  '<p>نتیجه براساس اطلاعات دریافت‌شده هنگام ورود است. برای بررسی قطعی، گردش کامل همان بازه و دفتر به‌روز لازم است. هیچ سند یا مانده‌ای تغییر نمی‌کند.</p>'+button('funds','بازگشت به صندوق‌ها');
}
function submitBankCompare(form){
 const output=root.querySelector('[data-bank-result]'),status=form.querySelector('[data-bank-status]');
 if(!output||!status)return;
 output.replaceChildren();status.textContent='';bankImportTokens.delete(form);bankReports.delete(form);
 if(page!=='bank_compare'||!current()||!canManage())return;
 try{
  const data=Object.fromEntries(new FormData(form)),fund=data.bank_fund;
  if(!bankFunds(current()).some(f=>f.id===fund))throw Error('صندوق بانکی معتبر انتخاب کنید.');
  const from=jalaliToIso(data.from),to=jalaliToIso(data.to);
  if(from>to)throw Error('بازه تاریخ نامعتبر است.');
  const statement=parseBankStatement(data.statement,from,to,Number(data.scale));
  const {rows,excluded}=bankLedgerRows(current(),fund,from,to);
  const report=compareBankRows(statement,rows);
  const difference=report.bankNet-report.ledgerNet;
  const summarize=(rows,status)=>rows.filter(r=>r.status===status).length;
  const cards=(rows,isBank)=>rows.map(r=>'<details><summary>'+esc(bankCompareStatuses[r.status])+' · '+money(r.amount)+' · '+jalaliDisplay(r.day)+'</summary><p>'+
   (isBank?'ردیف بانک '+fmt(r.line):esc(r.label)+(Number.isSafeInteger(r.number)?' · سند '+fmt(r.number):''))+'</p><p>رهگیری: <bdi>'+esc(r.ref||'ندارد')+'</bdi></p></details>').join('');
  output.innerHTML='<div class="ideal-bank-summary"><p>خالص گردش بانک <strong>'+money(report.bankNet)+'</strong></p><p>خالص گردش دفتر <strong>'+money(report.ledgerNet)+'</strong></p><p>اختلاف خالص گردش <strong>'+money(difference)+'</strong></p>'+
   '<p>تطبیق دقیق: '+fmt(report.matched)+' جفت</p><p>فقط بانک: '+fmt(summarize(report.bank,'bank_only'))+' · فقط دفتر: '+fmt(summarize(report.books,'ledger_only'))+'</p><p>نیازمند بررسی: '+fmt(summarize(report.bank,'review'))+' ردیف بانک و '+fmt(summarize(report.books,'review'))+' ردیف دفتر</p></div>'+
   (excluded?'<p role="note">هشدار: '+fmt(excluded)+' حرکت صندوق با تاریخ یا مبلغ نامعتبر کنار گذاشته شد؛ نتیجه کامل نیست.</p>':'')+
   '<h3>ردیف‌های گردش بانک</h3><section class="ideal-record-grid" aria-label="ردیف‌های گردش بانک">'+cards(report.bank,true)+'</section>'+
   '<h3>ردیف‌های دفتر صندوق</h3><section class="ideal-record-grid" aria-label="ردیف‌های دفتر صندوق">'+(cards(report.books,false)||'<p>تراکنشی در این بازه ثبت نشده است.</p>')+'</section>';
  bankReports.set(form,{building:current(),sheets:bankReportSheets(current(),fund,from,to,report,excluded)});
  output.insertAdjacentHTML('beforeend','<button type="button" data-page="bank_report_export">دانلود Excel نتیجه تطبیق</button><p>فایل شامل اطلاعات مالی است؛ آن را در جای امن نگه دارید.</p>');
  status.textContent='مقایسه انجام شد؛ اطلاعات مالی تغییر نکرد.';
 }catch(err){status.textContent=err.message||'مقایسه انجام نشد.';}
}

function fundView(b){
 const funds=Array.from(fundState(b).values());
 const balances=funds.map(f=>row(esc(f.title)+' · '+money(f.balance),
  '<p>نوع: '+(f.kind==='bank'?'بانکی':'نقدی')+'</p><p>مانده اولیه: '+money(f.opening)+'</p><p>مانده جاری: '+money(f.balance)+'</p><p>وضعیت: '+(f.balance<0?'مانده منفی':f.balance===0?'بدون موجودی':'دارای موجودی')+'</p>').replace('<details','<details data-fund-record="'+esc(f.id)+'"')).join('');
 const reconciliations=b.events.filter(e=>e.type==='fund_reconcile').reverse().map(e=>
  row(esc(fundName(b,e.fund))+' · مغایرت '+money(e.difference),
   '<p>ثبت‌شده: '+money(e.expected)+' · واقعی: '+money(e.actual)+'</p><p>'+esc(e.reason)+' · '+date(e.at)+'</p>').replace('<details','<details data-fund-record="'+esc(e.id)+'"')).join('');
 const transfers=b.events.filter(e=>e.type==='fund_transfer').reverse().map(e=>
  row(esc(fundName(b,e.from))+' به '+esc(fundName(b,e.to))+' · '+money(e.amount),
   '<p>'+esc(e.title||'')+'</p><p>'+date(e.at)+'</p>').replace('<details','<details data-fund-record="'+esc(e.id)+'"')).join('');
 return '<div class="ideal-fund-overview"><span>مانده کل صندوق‌ها</span><strong data-fund-total>'+money(funds.reduce((sum,f)=>sum+f.balance,0))+'</strong></div>'+
  button('fund_create','صندوق جدید')+button('fund_transfer','انتقال بین صندوق‌ها')+button('fund_reconcile','تطبیق موجودی صندوق')+button('bank_compare','تطبیق گردش بانک')+
  '<section class="ideal-record-grid" data-fund-section="balances" aria-label="مانده صندوق‌ها">'+balances+'</section>'+
  '<h3 id="ideal-fund-reconciliation-title">سوابق تطبیق</h3><section class="ideal-record-grid" data-fund-section="reconciliations" aria-labelledby="ideal-fund-reconciliation-title">'+
  (reconciliations||'<p>هنوز سابقه تطبیق موجودی ثبت نشده است.</p>')+'</section>'+
  '<h3 id="ideal-fund-transfers-title">انتقال‌های ثبت‌شده</h3><p>انتقال داخلی، موجودی صندوق مبدأ و مقصد را تغییر می‌دهد؛ درآمد یا هزینه جدید نیست.</p><section class="ideal-record-grid" data-fund-section="transfers" aria-labelledby="ideal-fund-transfers-title">'+
  (transfers||'<p>انتقالی ثبت نشده است.</p>')+'</section>';
}
const financeCategories={utilities:'آب، برق و گاز',maintenance:'تعمیرات',cleaning:'نظافت',staff:'حقوق و دستمزد',insurance:'بیمه',supplies:'ملزومات',other:'سایر'};
const categoryOptions=()=>Object.entries(financeCategories).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('');
let financeMonth=tehranIsoDate().slice(0,7),financeAnnual=false;
const ledgerPageSize=50;
const ledgerModels=new WeakMap();
let pendingLedgerModel=null;
function ledgerView(b,invoices,cash,documentsOnly=false){
 const funds=fundState(b),invoiceIndex=new Map(invoices.map(invoice=>[invoice.id,invoice]));
 const entries=b.events.filter(e=>documentsOnly?(['payment','expense'].includes(e.type)||isDirectUnitReceipt(e)||isPayoutReverse(e)):['payment','expense','fund_create','fund_transfer','purchase_doc','sale_doc','advance_deposit'].includes(e.type)||
  e.type==='financial_reverse'&&Number.isFinite(e.cash_delta)).reverse();
 const records=entries.map(e=>{
  const day=financeEventDay(e);
  return {e,day,month:isoToJalali(day).slice(0,7),sources:e.type==='fund_transfer'?[e.from,e.to]:[e.type==='fund_create'?e.id:e.fund||'default']};
 });
 const months=[...new Set(records.map(record=>record.month).filter(Boolean))].sort().reverse();
 const details=e=>{const when='<p>'+date(e.at)+'</p>';if(e.type==='fund_create')return row('مانده اولیه · '+esc(e.title)+' · '+money(e.amount),when);if(e.type==='fund_transfer')return row('انتقال · '+money(e.amount),'<p>'+esc(fundName(b,e.from))+' به '+esc(fundName(b,e.to))+'</p>'+when);const detail='<p>'+esc(fundName(b,e.fund))+'</p>';if(e.type==='financial_reverse')return row((isPayoutReverse(e)?'برگشت پرداخت به اهالی':'سند معکوس')+' · '+money(e.cash_delta),detail+when+'<p>'+esc(e.reason)+(isPayoutReverse(e)?' · '+unit(e.unit)+' · '+esc(e.party)+' · سند '+fmt(e.number):'')+'</p>');if(e.type==='advance_deposit')return row((isDirectUnitReceipt(e)?'دریافت مستقل':'پیش‌پرداخت')+' · '+unit(e.unit)+' · '+money(e.amount),detail+when+'<p>'+directReceiptDescription(e)+(reversalOf(e.id)?' · برگشت‌خورده':'')+'</p>'+(e.has_image&&canManage()?button('attachment_view','تصویر دریافت',e.id):''));if(['purchase_doc','sale_doc'].includes(e.type))return row((e.type==='purchase_doc'?'خرید':'فروش')+' · '+esc(e.title)+' · '+money(e.amount),detail+when);if(isUnitPayout(e))return row('پرداخت به اهالی · '+unit(e.unit)+' · '+money(e.amount),detail+'<p>'+esc(payoutLabel(e))+' · '+esc(unitReceiptMethods[e.method])+' · '+jalaliDisplay(e.on)+' · سند '+fmt(e.number)+'</p>'+(reversalOf(e.id)?'<p>برگشت‌خورده · سند '+fmt(reversalOf(e.id).number)+'</p>':canManage()?button('financial_reverse','ثبت سند معکوس',e.id):'')+(e.has_image&&canManage()?button('attachment_view','تصویر پرداخت',e.id):''));if(e.type==='expense')return row('هزینه · '+esc(e.title)+' · '+money(e.amount),detail+when+(e.has_image&&canManage()?button('attachment_view','تصویر هزینه',e.id):''));const invoice=invoiceIndex.get(e.target);return row((isIndependentCheckReceipt(e)?'دریافت مستقل چک':'دریافت')+' · '+money(e.amount),detail+receipt(e)+(isIndependentCheckReceipt(e)&&e.party?'<p>طرف حساب: '+esc(e.party)+'</p>':'')+(invoice?card(invoice):''));};
 const renderRow=({e,day,month,sources})=>{
  const invoice=invoiceIndex.get(e.target);
  const label=invoice?unit(invoice.unit)+' · '+esc(invoice.title):esc(e.title||'');
  return '<tr data-ledger-id="'+esc(e.id)+'" data-ledger-day="'+esc(day)+'" data-ledger-method="'+esc(e.method||'')+'" data-ledger-type="'+esc(e.type)+'" data-ledger-month="'+esc(month)+'" data-ledger-funds="'+esc(sources.join(' '))+'"><td>'+
   (day?jalaliDisplay(day):'—')+'</td><td>'+
   sources.map(id=>esc(fundName(b,id))).join(' ← ')+'</td><td>'+(label?'<p>'+label+'</p>':'')+details(e)+'</td></tr>';
 };
 pendingLedgerModel={records,filtered:records,renderRow,page:0};
 const rows=records.slice(0,ledgerPageSize).map(renderRow).join('');
 const actions=canManage()?'<div class="ideal-ledger-actions">'+button('payment','ثبت دریافت')+button('unit_receipt','ثبت دریافت از واحد')+button('receipt_batch','دریافت گروهی از Excel')+button('unit_payout','پرداخت به اهالی')+
  button('expense','ثبت هزینه')+button('payment_receipts','بررسی رسیدهای واریز')+button('unit_statement','کارت حساب واحد')+'</div>':'';
 return '<section class="ideal-ledger">'+(documentsOnly?'':'<p>مانده کل صندوق‌ها <strong>'+money(cash)+'</strong></p>')+actions+
  '<div class="ideal-ledger-filters"><label>صندوق<select data-ledger-filter="fund"><option value="">همه صندوق‌ها</option>'+
  [...funds.values()].map(f=>'<option value="'+esc(f.id)+'">'+esc(f.title)+'</option>').join('')+'</select></label>'+
  '<label>ماه شمسی<select data-ledger-filter="month"><option value="">همه ماه‌ها</option>'+
  months.map(m=>'<option value="'+m+'">'+m.split('/').map(part=>fmt(Number(part)).replace(/٬/g,'')).join('/')+'</option>').join('')+
  '</select></label>'+
  (documentsOnly?'<label>نوع سند<select data-ledger-filter="type"><option value="">همه اسناد</option><option value="payment">دریافت</option><option value="advance_deposit">دریافت مستقل</option><option value="unit_payout">پرداخت به اهالی</option><option value="payout_reverse">برگشت پرداخت به اهالی</option><option value="expense">پرداخت هزینه</option></select></label>':'')+
  (documentsOnly?'<label>جست‌وجوی واحد، طرف حساب یا رهگیری<input data-ledger-filter="query" type="search"></label>'+
   '<label>روش تسویه<select data-ledger-filter="method"><option value="">همه روش‌ها</option><option value="bank">بانکی</option><option value="cash">نقدی</option><option value="pos">کارت‌خوان</option></select></label>'+
   '<label>از تاریخ شمسی<input data-ledger-filter="from" placeholder="۱۴۰۵/۰۹/۰۱"></label><label>تا تاریخ شمسی<input data-ledger-filter="to" placeholder="۱۴۰۵/۰۹/۳۰"></label>':'')+
  '</div><p data-ledger-error aria-live="polite"></p>'+(documentsOnly?button('ledger_xlsx','اکسل نتایج')+button('ledger_pdf','PDF نتایج'):'')+'<p role="status" data-ledger-count>'+ledgerCount(pendingLedgerModel)+'</p>'+
  '<div class="ideal-ledger-table"><table><caption>'+(documentsOnly?'اسناد دریافت و پرداخت':'تراکنش‌های صندوق')+'</caption><thead><tr>'+
  '<th scope="col">تاریخ</th><th scope="col">صندوق</th><th scope="col">سند</th></tr></thead><tbody>'+rows+
  '</tbody></table></div><p data-ledger-empty '+(entries.length?'hidden':'')+'>تراکنشی برای این فیلترها وجود ندارد.</p>'+
  '<div class="ideal-ledger-pagination" '+(records.length>ledgerPageSize?'':'hidden')+'><button type="button" data-page="ledger_prev" disabled>صفحه قبل</button>'+
  '<button type="button" data-page="ledger_next">صفحه بعد</button></div></section>';
}
function ledgerCount(model){
 const count=model.filtered.length,start=model.page*ledgerPageSize;
 return fmt(count)+' تراکنش'+(count>ledgerPageSize?' · نمایش '+fmt(start+1)+' تا '+fmt(Math.min(count,start+ledgerPageSize)):'');
}
function renderLedgerPage(ledger,model){
 const start=model.page*ledgerPageSize;
 ledger.querySelector('tbody').innerHTML=model.filtered.slice(start,start+ledgerPageSize).map(model.renderRow).join('');
 ledger.querySelector('[data-ledger-count]').textContent=ledgerCount(model);
 ledger.querySelector('[data-ledger-empty]').hidden=model.filtered.length!==0;
 ledger.querySelector('.ideal-ledger-pagination').hidden=model.filtered.length<=ledgerPageSize;
 ledger.querySelector('[data-page=ledger_prev]').disabled=model.page===0;
 ledger.querySelector('[data-page=ledger_next]').disabled=start+ledgerPageSize>=model.filtered.length;

}
let financeCalendar='jalali';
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
// Show the exact bounds of existing accounting periods in the Persian calendar.
function periodLabel(period){
 if(!/^\d{4}(?:-(?:0[1-9]|1[0-2]))?$/.test(period))return '—';
 const [year,month]=period.split('-').map(Number);
 const first=period+(month?'-01':'-01-01');
 const last=new Date(Date.UTC(year,month||12,0)).toISOString().slice(0,10);
 return jalaliDisplay(first)+' تا '+jalaliDisplay(last);
}
function periodOptions(selected,events,annual=false){
 const current=tehranIsoDate().slice(0,7);
 const [year,month]=current.split('-').map(Number);
 const periods=new Set([current]);
 for(let offset=-12;offset<=12;offset++){
  periods.add(new Date(Date.UTC(year,month-1+offset,1)).toISOString().slice(0,7));
 }
 for(const event of events){
  const period=event.period||financeEventDay(event).slice(0,7);
  if(/^\d{4}-(0[1-9]|1[0-2])$/.test(period))periods.add(period);
 }
 if(annual){
  const years=new Set(Array.from(periods,period=>period.slice(0,4)));
  return Array.from(years).sort().reverse().map(year=>
   '<option value="'+year+'-01"'+(selected.startsWith(year)?' selected':'')+'>'+periodLabel(year)+'</option>'
  ).join('');
 }
 if(selected)periods.add(selected);
 return Array.from(periods).sort().reverse().map(period=>
  '<option value="'+esc(period)+'"'+(selected===period?' selected':'')+'>'+financePeriodLabel(period)+'</option>'
 ).join('');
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
 history.map(e=>'<p>دوره '+financePeriodLabel(e.period)+' · '+fmt(e.documents.length)+' سند</p>').join(''));}).join('')||'<p>هنوز برنامه دوره‌ای ثبت نشده است. برای شروع، «تعریف برنامه ماهانه» را انتخاب کنید.</p>');
}
function recurringForm(b){
 const options=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 return '<form><input type="hidden" name="calendar" value="persian"><p>سررسید ماهانه بر اساس تقویم شمسی است. تعریف برنامه به‌تنهایی سند مالی ایجاد نمی‌کند؛ ثبت هر دوره نیازمند تأیید مدیر است.</p><label>عنوان<input name="title" maxlength="160" required></label><label>نوع برنامه<select name="kind" data-recurring-kind><option value="charge">صدور شارژ</option><option value="expense">هزینه پرداخت‌شده دوره‌ای</option><option value="repair">درخواست سرویس</option></select></label><label>تاریخ اولین سررسید<input type="date" name="on" value="'+tehranIsoDate()+'" required></label>'+
 '<section data-recurring-panel="charge"><label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><label>روش<select name="charge_method">'+Object.entries(chargeMethods).map(([k,v])=>'<option value="'+k+'">'+esc(v)+'</option>').join('')+'</select></label><label>واحد خالی<select name="vacancy"><option value="include">طبق فرمول</option><option value="exclude">معاف</option></select></label>'+Object.entries(rateLabels).map(([k,v])=>'<label data-charge-rate="'+k+'" '+(k==='fixed'?'':'hidden')+'>'+esc(v)+'<input name="rate_'+k+'" inputmode="numeric" value="0"></label>').join('')+'</section>'+
 '<section data-recurring-panel="expense" hidden><label>مبلغ (تومان)<input name="amount" inputmode="numeric" disabled></label><label>صندوق پرداخت<select name="fund" disabled>'+fundOptions(b)+'</select></label><label>دسته<select name="category" disabled>'+categoryOptions()+'</select></label></section>'+
 '<section data-recurring-panel="repair" hidden><label>واحد مرتبط<select name="unit" disabled>'+options+'</select></label><label>شرح سرویس<textarea name="body" placeholder="مثلاً بازدید دوره‌ای آسانسور و بررسی تجهیزات" disabled></textarea></label></section><button>ثبت برنامه</button></form>';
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
 '<p>خالص جریان نقد، تفاوت دریافتی و پرداختی واقعی در همین بازه است؛ با موجودی کل صندوق‌ها یکسان نیست.</p><h3>بودجه در برابر هزینه واقعی</h3>'+(solar?'<p>'+budgetReportNote+'</p>'+(guest?'':'<p>'+legacyBudgetNote+'</p>'):'')+
 report.rows.map(r=>row(esc(r.label)+' · مانده '+(r.remaining===null?'—':money(r.remaining)),'<p>بودجه '+(r.budget===null?'ثبت نشده':money(r.budget))+' · هزینه واقعی '+money(r.actual)+'</p><p>وضعیت: '+(r.remaining===null?'بدون بودجه':r.remaining<0?'بیش از بودجه':r.remaining===0?'بودجه کامل مصرف شده':'در محدوده بودجه')+'</p>')).join('')+
 '<h3>اسناد خرید و فروش</h3><p>این فهرست شامل سوابق تمام دوره‌هاست؛ گزارش عملکرد بالا فقط مربوط به بازه انتخابی است.</p>'+(b.events.filter(e=>['purchase_doc','sale_doc'].includes(e.type)).slice().reverse().map(e=>row((e.type==='purchase_doc'?'خرید':'فروش')+' · '+esc(e.title)+' · '+money(e.amount),'<p>شماره سند '+esc(e.reference)+' · طرف حساب '+esc(e.party)+' · '+jalaliDisplay(e.on)+'</p><p>صندوق '+esc(fundName(b,e.fund))+'</p>'+e.lines.map(l=>'<p>'+esc(l.title)+' · '+fmt(l.qty)+' × '+money(l.price)+' = '+money(l.amount)+'</p>').join('')+(e.has_image&&canManage()?button('attachment_view','تصویر فاکتور خرید',e.id):''))).join('')||'<p>سندی ثبت نشده است.</p>');
}
function financeForm(b,type){
 if(type==='budget_save'){
  const controls=!guest&&financeCalendar==='legacy'?'<label>روز در بازهٔ بودجهٔ قبلی (شمسی)<input name="legacy_budget_day" type="date" value="'+esc(financeMonth)+'-01" aria-describedby="ideal-legacy-budget-range" required></label>'+
   '<p id="ideal-legacy-budget-range">بازهٔ بودجهٔ قبلی: <bdi data-legacy-budget-range aria-live="polite">'+historicalPeriodLabel(financeMonth)+'</bdi></p>':
   '<label>سال بودجهٔ شمسی<select name="budget_year">'+financeYearOptions()+'</select></label><label>ماه بودجهٔ شمسی<select name="budget_month">'+financeMonthOptions()+'</select></label>';
  return '<form>'+controls+'<label>دسته هزینه<select name="category">'+categoryOptions()+'</select></label><label>سقف بودجه (تومان)<input name="amount" inputmode="numeric" required></label><p>ثبت مجدد برای همان ماه و دسته هزینه، جایگزین بودجه جاری می‌شود و سابقه قبلی حفظ خواهد شد. بودجه به‌تنهایی سند پرداخت ایجاد نمی‌کند.</p><button>ذخیره بودجه</button></form>';
 }

 return '<form><label>عنوان سند<input name="title" maxlength="160" required></label><label>طرف حساب<input name="party" maxlength="160" required></label><label>شماره سند<input name="reference" maxlength="100" required></label><label>تاریخ سند (شمسی)<input name="on" type="date" value="'+tehranIsoDate()+'" required></label><label>دسته<select name="category">'+categoryOptions()+'</select></label><label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>اقلام (عنوان | تعداد | قیمت واحد به تومان)<textarea name="items" rows="5" required placeholder="لامپ | ۲ | ۵۰۰۰۰"></textarea></label><p>هر قلم در یک سطر. ثبت سند به معنای تسویه نقدی/بانکی است و موجودی صندوق را تغییر می‌دهد.</p>'+(type==='purchase_doc'?imageInput(false):'')+'<button>ثبت سند تسویه‌شده</button></form>';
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
function filterMeters(view){
 const field=view.querySelector('[data-meter-search]');
 if(!field)return;
 const query=normalizeUnitSearch(field.value);
 const pending=view.querySelector('[data-meter-pending]').checked;
 let count=0,unbilled=0;
 for(const item of view.querySelectorAll('[data-meter-record]')){
  const amount=Number(item.dataset.unbilled);
  item.hidden=(pending&&!amount)||!normalizeUnitSearch(item.dataset.meterRecord).includes(query);
  if(!item.hidden){count++;unbilled+=amount;}
 }
 view.querySelector('[data-meter-result]').textContent=count?fmt(count)+' کنتور · '+fmt(unbilled)+' قرائت بدون قبض':'کنتوری با این شرایط پیدا نشد.';
}
function meterView(b){
 const {meters,reads,bills}=meterState(b);
 const histories=new Map(Array.from(meters.keys(),id=>[id,{reads:[],changes:[],pending:0}]));
 let pending=0;
 for(const r of reads.values()){
  const history=histories.get(r.target);
  if(!history)continue;
  history.reads.push(r);
  if(!bills.has(r.id)){history.pending++;pending++;}
 }
 for(const e of b.events)if(e.type==='meter_replace')histories.get(e.target)?.changes.push(e);
 const filters=meters.size?'<label>جست‌وجوی نام کنتور، نوع مصرف یا واحد<input type="search" data-meter-search></label>'+
  '<label><input type="checkbox" data-meter-pending> فقط کنتورهای دارای قرائت بدون قبض</label>'+
  '<p role="status" data-meter-result>'+fmt(meters.size)+' کنتور · '+fmt(pending)+' قرائت بدون قبض</p>':'';
 return button('meter_create','تعریف کنتور جدید')+filters+(Array.from(meters.values()).map(m=>{
 const history=histories.get(m.id);
 const location=m.scope==='shared'?'مشترک':unit(m.unit);
 return '<div data-meter-record="'+esc(m.title+' '+meterKind[m.kind]+' ')+location+'" data-unbilled="'+history.pending+'">'+row(esc(m.title)+' · '+location,
 '<p>'+esc(meterKind[m.kind])+' · عدد فعلی '+fmt(m.current)+' · تاریخ '+jalaliDisplay(m.date)+'</p>'+button('meter_read','ثبت قرائت',m.id)+button('meter_replace','تعویض کنتور',m.id)+
 '<h3>سوابق قرائت و قبض</h3>'+history.reads.reverse().map(r=>{
  const bill=bills.get(r.id);
  return row(jalaliDisplay(r.on)+' · مصرف '+fmt(r.consumption),'<p>از '+fmt(r.previous)+' تا '+fmt(r.reading)+'</p>'+(bill?'<p>قبض صادر شد: '+money(bill.amount)+'</p>':button('meter_bill','صدور قبض',r.id)));
 }).join('')+history.changes.map(r=>'<p>تعویض در '+jalaliDisplay(r.on)+' · '+esc(r.title)+' · عدد جدید '+fmt(r.reading)+'</p>').join('')
 )+'</div>';}).join('')||'<p>هنوز کنتوری تعریف نشده است. برای شروع، «تعریف کنتور جدید» را انتخاب کنید.</p>');
}
function meterForm(b,type,target){
 const state=meterState(b),today=tehranIsoDate();
 const reading='<label>عدد کنتور<input name="reading" inputmode="numeric" required placeholder="عدد فعلی روی کنتور"></label><label>تاریخ (شمسی)<input name="on" type="date" required value="'+today+'"></label>';
 if(type==='meter_create')return '<form><label>نام کنتور<input data-required-meter name="title" maxlength="160" required placeholder="مثلاً کنتور آب مشاعات"></label><label>نوع مصرف<select name="kind">'+Object.entries(meterKind).map(([k,v])=>'<option value="'+k+'">'+v+'</option>').join('')+'</select></label><label>محل مصرف<select name="scope"><option value="shared">مشترک ساختمان</option><option value="unit">اختصاصی واحد</option></select></label><label data-meter-unit hidden>واحد<select name="unit" disabled>'+b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('')+'</select></label>'+reading+'<button>ثبت کنتور</button></form>';
 if(type==='meter_bill'){
  const r=state.reads.get(target);
  if(!r||state.bills.has(target))return '<p>این قرائت پیدا نشد یا قبض آن قبلاً صادر شده است.</p>';
  return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>مصرف ثبت‌شده: '+fmt(r.consumption)+'</p><label>روش صدور<select name="billing_mode"><option value="actual">مبلغ کل قبض واقعی</option><option value="rate">نرخ هر واحد مصرف</option></select></label><label>مبلغ یا نرخ (تومان)<input name="amount" inputmode="numeric" required></label><label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label><p>قبض اختصاصی برای همان واحد و قبض مشترک به‌صورت مساوی بین واحدهای ساختمان صادر می‌شود. قبل از تأیید، روش صدور و مبلغ یا نرخ را بررسی کنید.</p><button>تأیید و صدور قبض</button></form>';
 }
 const m=state.meters.get(target);
 if(!m)return '<p>کنتور پیدا نشد.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>آخرین عدد ثبت‌شده: '+fmt(m.current)+' · تاریخ: '+jalaliDisplay(m.date)+'</p>'+reading+(type==='meter_replace'?'<label>علت تعویض<input data-required-meter name="title" required maxlength="160" placeholder="مثلاً خرابی کنتور قبلی"></label>':'')+'<button>'+(type==='meter_replace'?'ثبت تعویض کنتور':'ثبت قرائت کنتور')+'</button></form>';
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
 const pending=state.bookings.filter(r=>r.status==='pending').length,approved=state.bookings.filter(r=>r.status==='approved'&&r.on>=today).length;
 return (manager?button('space_save','تعریف مشاعات'):'')+'<h3>فضاها و زمان‌بندی</h3><p>فضاهای فعال: '+fmt(state.spaces.filter(s=>s.active).length)+' · درخواست‌های در انتظار بررسی: '+fmt(pending)+' · رزروهای تأییدشده پیش رو: '+fmt(approved)+'</p>'+(state.spaces.map(s=>{
  const busy=state.busy.filter(r=>r.space===s.space_id&&r.on>=today).sort((a,b)=>(a.on+a.start).localeCompare(b.on+b.start));
  return row(esc(s.title)+' · '+(s.fee?money(s.fee):'رایگان')+' · '+(s.active?'فعال':'غیرفعال'),
   '<p>ساعت '+esc(s.opens)+' تا '+esc(s.closes)+' · ظرفیت '+fmt(s.capacity)+' نفر · سقف رزرو فعال '+fmt(s.limit)+'</p><p>'+s.days.map(d=>weekDays[d]).join('، ')+'</p>'+
   (manager?button('space_save','ویرایش فضا',s.space_id):'')+(s.active?button('space_book','درخواست رزرو',s.space_id):'')+
   '<h4>بازه‌های رزرو شده</h4><p>این فهرست شامل درخواست‌های در انتظار و رزروهای تأییدشده است.</p>'+(busy.map(r=>'<p>'+jalaliDisplay(r.on)+' · '+esc(r.start)+' تا '+esc(r.end)+'</p>').join('')||'<p>هنوز بازه رزروشده‌ای برای این فضا ثبت نشده است. برای بررسی زمان‌های قابل رزرو، تقویم همین فضا را مشاهده کنید.</p>'));
 }).join('')||'<p>هنوز فضایی برای رزرو تعریف نشده است.</p>')+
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
  return '<form><input type="hidden" name="target" value="'+esc(target||'')+'"><label>نام فضا<input name="title" maxlength="160" placeholder="مثلاً سالن اجتماعات" required value="'+esc(s?.title||'')+'"></label><label>شروع ساعت مجاز<input name="opens" type="time" required value="'+esc(s?.opens||'08:00')+'"></label><label>پایان ساعت مجاز<input name="closes" type="time" required value="'+esc(s?.closes||'22:00')+'"></label><fieldset class="ideal-space-days"><legend>روزهای مجاز</legend>'+weekDays.map((d,i)=>'<label><input type="checkbox" name="days" value="'+i+'" '+(days.includes(i)?'checked':'')+'>'+d+'</label>').join('')+'</fieldset><label>حداکثر ظرفیت (نفر)<input name="capacity" inputmode="numeric" required value="'+esc(s?.capacity??10)+'"></label><label>سقف رزرو فعال هر واحد<input name="limit" inputmode="numeric" required value="'+esc(s?.limit??2)+'"></label><label>هزینه هر رزرو (تومان؛ صفر رایگان)<input name="fee" inputmode="numeric" required value="'+esc(s?.fee??0)+'"></label><label><input type="checkbox" name="active" '+(s?.active===false?'':'checked')+'>فضا فعال باشد</label><button>ذخیره تنظیمات مشاعات</button></form>';
 }
 if(!s||!s.active)return '<p>فضای فعال پیدا نشد.</p>';
 const options=b.units.flatMap(u=>(canManage()?['owner','resident']:(u.roles||[])).map(role=>'<option value="'+esc(u.id+':'+role)+'">'+unit(u.id)+' · '+(role==='owner'?'مالک':'ساکن')+'</option>')).join('');
 if(!options)return '<p>حساب واحد برای رزرو در دسترس نیست.</p>';
 return '<form><input type="hidden" name="target" value="'+esc(target)+'"><p>'+esc(s.title)+' · '+money(s.fee)+' برای هر رزرو</p><label>حساب واحد<select name="booking_account" required>'+options+'</select></label><label>تاریخ رزرو (شمسی)<input name="on" type="date" required></label><label>ساعت شروع (تهران)<input name="start" type="time" required value="'+esc(s.opens)+'"></label><label>ساعت پایان (تهران)<input name="end" type="time" required></label><label>تعداد نفرات<input name="guests" inputmode="numeric" required value="1"></label><p>ارسال درخواست به معنی رزرو قطعی نیست. رزرو پس از تأیید مدیر قطعی می‌شود. در صورت پولی بودن، هزینه در حساب واحد ثبت می‌شود و پرداخت آنلاین لازم نیست.</p><button>ارسال درخواست رزرو</button></form>';
}
function notificationRows(b){
 return (b.notifications||[]).map(n=>row(esc(n.title)+(!n.read?'<span class="ideal-receipt-status" data-status="pending">خوانده‌نشده</span>':''),'<p>'+date(n.at)+'</p>'+button('notice_detail','مشاهده جزئیات',n.id)).replace('<details','<details data-notice-id="'+esc(n.id)+'"')).join('')||'<p>هنوز اعلانی برای شما در این ساختمان ثبت نشده است. اعلان‌های جدید این ساختمان در همین بخش نمایش داده می‌شوند.</p>';
}
function notificationDetail(b,target){
 const n=(b.notifications||[]).find(item=>item.id===target);
 if(!n)return '<p>این اعلان در دسترس نیست. به فهرست اعلان‌ها بازگردید.</p>';
 const destinations=new Set(['home','list','payment_receipts','messages','message_thread','repairs','community','polls','rentals','spaces','checks','staff','agenda','notifications','unit_statement','unit_statement_detail','invoice_detail']);
 return '<article><h3>'+esc(n.title)+'</h3><p>'+date(n.at)+'</p><p>'+ (n.read?'خوانده‌شده':'خوانده‌نشده')+'</p></article>'+
  (!n.read?'<form data-dialog-operation="notice_read"><input type="hidden" name="target" value="'+esc(n.id)+'"><button type="submit">علامت‌گذاری خوانده‌شده</button></form>':'')+
  (destinations.has(n.page)?'<button type="button" data-notice-destination data-page="'+n.page+'" data-target="'+esc(n.target||'')+'">رفتن به بخش مرتبط</button>':'');
}
function reminderSettings(b){
 if(!canManage()||readOnly())return '';
 const days=Number(b.reminder_days||0);
 return '<form><label>یادآوری خودکار بدهی<select name="days">'+[[0,'خاموش'],[7,'۷ روز پس از صدور'],[14,'۱۴ روز پس از صدور'],[30,'۳۰ روز پس از صدور']].map(([value,label])=>'<option value="'+value+'" '+(days===value?'selected':'')+'>'+label+'</option>').join('')+'</select></label><p>برای حساب‌های بدهکار، حداکثر هفته‌ای یک اعلان داخلی ثبت می‌شود. زمان اجرا به سرویس زمان‌بندی وردپرس بستگی دارد.</p><button>ذخیره تنظیم یادآوری</button></form>';
}
function reminderPanel(b){
 if(!canManage())return '';
 const days=Number(b.reminder_days||0);
 return '<p data-reminder-summary>یادآوری خودکار بدهی: '+([7,14,30].includes(days)?fmt(days)+' روز پس از صدور':'خاموش')+'</p>'+
  (!readOnly()?button('reminder_settings','تنظیم یادآوری خودکار بدهی'):'');
}
function notificationView(b){
 const notices=b.notifications||[];
 return '<p data-notice-count>اعلان‌های خوانده‌نشده: '+fmt(notices.filter(n=>!n.read).length)+'</p>'+button('notifications','بازخوانی اعلان‌ها')+
 (canManage()?button('debt_reminder','یادآوری بدهی شارژ')+'<section tabindex="-1" data-compact-origin="notifications">'+reminderPanel(b)+'</section>':'<form><input type="hidden" name="kind" value="notice_preference"><label><input type="checkbox" name="sms" '+(b.sms_consent?'checked':'')+'>رضایت دریافت پیامک یادآوری بدهی</label><button>ذخیره تنظیمات پیامک</button></form>')+
 '<section class="ideal-record-grid" data-notice-list aria-label="فهرست اعلان‌ها">'+notificationRows(b)+'</section>'+
 (canManage()?'<h3>صف آماده‌سازی پیامک</h3><p>سرویس ارسال هنوز متصل نیست؛ هیچ پیامکی ارسال نشده و اعتباری کسر نمی‌شود.</p>'+((b.sms_outbox||[]).map(x=>'<p>'+date(x.at)+' · '+fmt(x.count)+' گیرنده مجاز · در انتظار اتصال سرویس</p>').join('')||'<p>درخواستی ثبت نشده است.</p>'):'');
}
function debtReminderForm(b){
 const invoices=b.events.filter(e=>e.type==='invoice'&&left(e)>0);
 if(!invoices.length)return '<p>صورتحساب بدهکار وجود ندارد.</p>';
 return '<form><label>صورتحساب بدهکار<select name="target" required>'+invoices.map(e=>'<option value="'+esc(e.id)+'">'+unit(e.unit)+' · '+esc(e.title)+' · '+money(left(e))+'</option>').join('')+'</select></label><label><input type="checkbox" name="sms">آماده‌سازی پیامک فقط برای گیرندگانی که رضایت داده‌اند</label><p>پس از ثبت موفق، اعلان داخلی ایجاد می‌شود. پیامک تا اتصال سرویس ارسال نخواهد شد و این درخواست به معنی ارسال پیامک نیست.</p><button>ثبت یادآوری بدهی</button></form>';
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
function messageThread(b,target,dialog=false){
 const t=(b.messages||[]).find(x=>x.id===target);
 if(!t)return '<p>گفتگو در دسترس نیست.</p>'+(dialog?'':button('messages','بازگشت'));
 return (dialog?'<button type="button" data-dialog-refresh>بازخوانی پیام‌ها</button>':button('messages','بازگشت به گفتگوها')+button('message_refresh','بازخوانی پیام‌ها',t.id))+'<h3>'+esc(messageLabel(t))+'</h3>'+
 '<div class="ideal-message-history">'+(t.messages.map(m=>'<article class="ideal-message"><strong>'+(m.side==='manager'?'مدیر ساختمان':'عضو واحد')+'</strong><p>'+esc(m.body).replace(/\n/g,'<br>')+'</p><time>'+date(m.at)+'</time></article>').join('')||'<p>اولین پیام را ارسال کنید.</p>')+'</div>'+
 (t.active?(t.unread?(dialog?'<form data-dialog-operation="message_read"><input type="hidden" name="target" value="'+esc(t.id)+'"><button type="submit">علامت‌گذاری به‌عنوان خوانده‌شده</button></form>':button('message_read','علامت‌گذاری به‌عنوان خوانده‌شده',t.id)):'')+'<form'+(dialog?' data-dialog-operation="message_send"':'')+'><input type="hidden" name="target" value="'+esc(t.id)+'"><label>متن پیام<textarea name="body" maxlength="3000" rows="4" required></textarea></label><button>ارسال پیام</button></form>':'<p>ارسال پیام به حساب غیرفعال ممکن نیست.</p>');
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
 if(!b.units.length)return '<p>واحدی برای این عملیات در دسترس نیست.</p>';
 const units=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 if(type==='rental_asset')return '<form><label>نوع فضا<select name="kind"><option value="parking">پارکینگ</option><option value="storage">انباری</option></select></label><label>شماره یا عنوان فضا<input name="title" required maxlength="100"></label>'+unitLiveSearchMarkup(b)+'<label>واحد مالک<select name="unit" required>'+units+'</select></label><button>ثبت فضا</button></form>';
 const state=rentalState(b);
 if(!state.assets.length)return '<p>ابتدا مدیر باید یک فضای قابل اجاره تعریف کند.</p>';
 return '<form><label>فضای موردنظر<select name="target" required>'+state.assets.map(a=>'<option value="'+esc(a.id)+'">'+rentalKind(a)+' · '+esc(a.title)+'</option>').join('')+'</select></label>'+unitLiveSearchMarkup(b)+'<label>واحد اجاره‌گیرنده<select name="unit" required>'+units+'</select></label><label>حساب هر دو طرف<select name="role"><option value="owner">مالک</option><option value="resident">ساکن</option></select></label><label>تاریخ شروع (شمسی)<input name="start" type="date" required></label><label>تاریخ پایان (شمسی، شامل روز پایان)<input name="end" type="date" required></label><label>مبلغ اجاره ماهانه (تومان)<input name="amount" inputmode="numeric" required></label><p>مبلغ پس از تأیید مدیر، به نسبت روزهای اجاره در ماه انتخاب‌شده برای صدور گروهی اعمال می‌شود.</p><button>ارسال درخواست اجاره</button></form>';
}
function checkState(events){
 const state=new Map();
 for(const e of events){
  if(e.type==='check_create')state.set(e.id,{...e,status:'pending'});
  if(e.check_id&&state.has(e.check_id)&&['payment','expense','check_return'].includes(e.type))state.get(e.check_id).status=e.type==='check_return'?'returned':'cleared';
 }
 return state;
}
// Only reminder preferences (never financial records) live in browser storage.
// The server supplies a distinct opaque key for each authorized manager/building.
const checkReminderMemory=new Map();
function checkReminderScope(b){
 const key=!guest&&/^[a-f0-9]{32,64}$/i.test(b.check_reminder_key||'')?b.check_reminder_key:'';
 return {key:key?'apartano:check-reminder:v1:'+key:'',fallback:guest?'guest:'+b.id:'session:'+b.id};
}
function checkReminderMode(b){
 const {key,fallback}=checkReminderScope(b);
 if(checkReminderMemory.has(key||fallback))return checkReminderMemory.get(key||fallback);
 if(key){try{return window.localStorage.getItem(key)||'';}catch{/* Storage is optional. */}}
 return '';
}
function setCheckReminderMode(b,mode){
 const {key,fallback}=checkReminderScope(b);
 checkReminderMemory.set(key||fallback,mode);
 if(!key)return false;
 try{
  if(mode)window.localStorage.setItem(key,mode);else window.localStorage.removeItem(key);
  return true;
 }catch{return false;}
}
function checkReminderSummary(b,today=tehranIsoDate()){
 let due=0,overdue=0;
 for(const check of checkState(b.events).values()){
  if(check.status!=='pending'||!isoToJalali(check.due||''))continue;
  if(check.due===today)due++;
  else if(check.due<today)overdue++;
 }
 return {due,overdue};
}
function checkReminderView(b){
 if(!canManage())return '';
 const today=tehranIsoDate(),mode=checkReminderMode(b);
 if(mode==='never'||mode===today)return '';
 const {due,overdue}=checkReminderSummary(b,today);
 if(!due&&!overdue)return '';
 return '<section class="ideal-check-reminder" aria-labelledby="ideal-check-reminder-title"><h3 id="ideal-check-reminder-title">یادآوری سررسید چک</h3>'+
 '<p>'+fmt(due)+' چک سررسید امروز و '+fmt(overdue)+' چک سررسید گذشته در انتظار رسیدگی است.</p>'+
 '<div class="ideal-check-reminder-actions">'+button('checks','مشاهده چک‌ها')+button('check_reminder_today','امروز یادآوری نکن')+button('check_reminder_never','دیگر نپرس')+'</div></section>';
}
function checkReminderSettings(b){
 const mode=checkReminderMode(b),muted=mode==='never'||mode===tehranIsoDate();
 return '<section class="ideal-check-reminder-settings" aria-label="تنظیم یادآوری چک"><p>یادآوری روزانه در داشبورد: <strong>'+
 (mode==='never'?'خاموش':muted?'تا پایان امروز خاموش':'فعال')+'</strong></p><p>'+
 (guest?'این تنظیم در دمو فقط موقت است.':'این تنظیم شخصی و مخصوص همین ساختمان و مرورگر است.')+'</p>'+
 (muted?button('check_reminder_enable','فعال‌کردن یادآوری چک'):button('check_reminder_never','خاموش‌کردن یادآوری چک'))+'</section>';
}
function checkView(b){
 return checkReminderSettings(b)+button('check_create','ثبت چک جدید')+'<section class="ideal-record-grid" data-check-list aria-label="فهرست چک‌ها">'+checkRows(b)+'</section>';
}
function checkRows(b){
 const state=checkState(b.events);
 return Array.from(state.values()).reverse().map(e=>{
  const status={pending:e.direction==='received'?'در انتظار وصول':'در انتظار پرداخت',cleared:e.direction==='received'?'وصول شده':'پرداخت شده',returned:'برگشت خورده'}[e.status];
  const today=tehranIsoDate(),dueNote=e.status==='pending'?(e.due<today?' · سررسید گذشته':e.due===today?' · سررسید امروز':' · سررسید آینده'):'';
  return row(esc(e.reference)+' · '+(e.direction==='received'?'دریافتی':'پرداختی')+' · '+money(e.amount)+' · '+status,
   '<p>بانک: '+esc(e.bank)+' · طرف حساب: '+esc(e.party)+'</p><p>صندوق: '+esc(fundName(b,e.fund))+'</p><p>سررسید: '+jalaliDisplay(e.due)+dueNote+'</p>'+(e.direction==='received'?'<p>'+(e.target?'مرتبط با صورتحساب':'دریافت مستقل، بدون صورتحساب')+'</p>':'')+'<p>'+esc(e.title||'')+'</p>'+
   (e.status==='pending'?button('check_clear','ثبت وصول / پرداخت',e.id)+button('check_return','ثبت برگشت',e.id):'')).replace('<details','<details data-check-record="'+esc(e.id)+'"');
 }).join('')||'<p>چکی ثبت نشده است.</p>';
}
function checkForm(b,invoices){
 const due=invoices.filter(i=>left(i)>0);
 return '<form><label>نوع چک<select name="direction"><option value="received">دریافتی</option><option value="issued">پرداختی</option></select></label>'+
 '<div data-check-invoice><p>اتصال به صورتحساب اختیاری است؛ برای دریافت مستقل، آن را انتخاب نکنید.</p><label>جست‌وجوی واحد<input type="search" data-payment-unit-search placeholder="شماره واحد، بلوک یا نام" autocomplete="off" aria-describedby="ideal-check-search-status"></label><p id="ideal-check-search-status" data-payment-search-status aria-live="polite">'+fmt(due.length)+' صورتحساب باز</p><label>صورتحساب مرتبط (اختیاری)<select name="target">'+paymentInvoiceOptions(b,due,'',true).replace('انتخاب صورتحساب','بدون صورتحساب')+'</select></label></div>'+
 '<label>شماره چک<input name="reference" required maxlength="100" placeholder="شماره درج‌شده روی چک"></label><label>بانک<input name="bank" required maxlength="100"></label><label>طرف حساب<input name="party" maxlength="160"></label><label>سررسید (شمسی)<input name="due" type="date" required></label>'+
 '<label>صندوق<select name="fund">'+fundOptions(b)+'</select></label><label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><label>توضیح<input name="title" maxlength="160"></label><button>ثبت چک</button></form>';
}
function checkFinalizeForm(b,check,kind){
 const returning=kind==='check_return';
 return '<form><input type="hidden" name="target" value="'+esc(check.id)+'"><p><strong>'+esc(check.reference)+' · '+(check.direction==='received'?'دریافتی':'پرداختی')+' · '+money(check.amount)+'</strong></p><p>بانک: '+esc(check.bank)+' · طرف حساب: '+esc(check.party||'—')+'</p><p>صندوق: '+esc(fundName(b,check.fund))+'</p><p>سررسید: '+jalaliDisplay(check.due)+'</p><p>'+(returning?'وضعیت چک به برگشت‌خورده تغییر می‌کند؛ موجودی صندوق تغییر نمی‌کند.':check.direction==='received'?(check.target?'وصول چک، دریافت وجه برای صورتحساب مرتبط را ثبت می‌کند.':'وصول چک، دریافت مستقل در صندوق را ثبت می‌کند؛ بدهی هیچ واحدی تغییر نمی‌کند.'):'پرداخت چک، هزینه را در صندوق انتخاب‌شده ثبت می‌کند.')+' این وضعیت نهایی است.</p><button>'+(returning?'تأیید نهایی برگشت':'تأیید نهایی وصول / پرداخت')+'</button></form>';
}
function paymentInvoiceOptions(b,due,target,placeholder=false){
 return (placeholder?'<option value="">انتخاب صورتحساب</option>':'')+due.map(e=>'<option value="'+esc(e.id)+'" '+(target===e.id?'selected':'')+'>'+unit(e.unit)+' · '+esc(e.title)+' · '+(e.role==='owner'?'مالک':'ساکن')+' · شماره '+fmt(e.number)+' · مانده '+money(left(e))+'</option>').join('');
}
const paymentSearchCache=new WeakMap();
function filterPaymentUnits(input){
 const b=current(),form=input.form,select=form.elements.target,selected=select.value;
 let state=paymentSearchCache.get(select);
 if(!state){
  const labels=new Map(directReceiptIndex(b).map(u=>[u.id,u.search]));
  const unitByInvoice=new Map(b.events.filter(e=>e.type==='invoice').map(e=>[e.id,e.unit]));
  const placeholder=Array.from(select.options).find(o=>!o.value)||new Option('انتخاب صورتحساب','');
  const all=Array.from(select.options).filter(o=>o.value).map(option=>({option,search:labels.get(unitByInvoice.get(option.value))||''}));
  state={placeholder,all,visible:Array.from(select.options)};paymentSearchCache.set(select,state);
 }
 const terms=normalizeReceiptSearch(input.value.trim()).split(/\s+/).filter(Boolean);
 const matches=state.all.filter(({search})=>terms.every(term=>search.includes(term))).map(({option})=>option);
 const visible=[state.placeholder,...matches];
 if(visible.length!==state.visible.length||visible.some((option,i)=>option!==state.visible[i])){
  select.replaceChildren(...visible);select.value=matches.some(option=>option.value===selected)?selected:'';state.visible=visible;
 }
 const result=form.querySelector('[data-payment-search-status]');
 result.textContent=matches.length?fmt(matches.length)+' صورتحساب باز':'صورتحساب باز مطابق جست‌وجو پیدا نشد.';
 showLiveUnitChoices(input,select,matches,result,terms.length>0);
 const status=form.querySelector('#ideal-ledger-amount-error[data-invoice-balance-error]');
 if(status){status.textContent='';status.removeAttribute('data-invoice-balance-error');form.elements.amount.removeAttribute('aria-invalid');form.elements.amount.removeAttribute('aria-describedby');}
}
function invoiceSuggestion(b,unitId){
 const value=b.units.find(u=>u.id===unitId)?.default_charge;
 return Number.isSafeInteger(value)&&value>0?'<p>شارژ پیشنهادی: '+money(value)+'</p><button type="button" data-use-unit-charge>استفاده از مبلغ پیشنهادی</button>':'';

}
const isCashLedgerEntry=e=>(['payment','expense','fund_create','fund_transfer','purchase_doc','sale_doc','advance_deposit'].includes(e.type)||e.type==='financial_reverse'&&Number.isFinite(e.cash_delta));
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
 if(!b||!ledger||!canManage()||page!=='receipt_history')return;
 const filters=ledgerFilters(ledger),events=b.events.filter(isCashLedgerEntry).map(e=>[e,ledgerScope(e)]).filter(([,scope])=>ledgerMatches(scope,filters)).reverse();
 if(!events.length)return;
 const funds=fundState(b),name=id=>funds.get(id)?.title||'صندوق نامشخص';
 const title={payment:'دریافت صورتحساب',expense:'هزینه',fund_create:'ماندهٔ اولیه',fund_transfer:'انتقال داخلی',purchase_doc:'خرید',sale_doc:'فروش',advance_deposit:'پیش‌پرداخت',financial_reverse:'سند معکوس'};
 const reversed=new Set(b.events.filter(e=>e.type==='financial_reverse').map(e=>e.reverses));
 const units=new Map(b.units.map(u=>[u.id,u])),floorNames=new Map((b.floors||[]).map(f=>[f.id,f.name]));
 const rows=events.map(([e,{main,other,receipt,unit:unitId}])=>{
  const u=receipt?units.get(unitId):null;
  const unitLabel=receipt?(u?.number?unitLocation(u,floorNames.get(u.floor)):'واحد نامشخص'):'';
  return [e.at?date(e.at):'',receipt?'دریافت از واحد':isIndependentCheckReceipt(e)?'دریافت مستقل چک':title[e.type],e.title||'',name(main),other?name(other):'',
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
function unitReceiptDetails(e){
 const method=unitReceiptMethods[e.method];
 return (Object.hasOwn(unitReceiptMethods,e.method)?'<p>روش: '+method+'</p>':'')+
 (e.title?'<p>توضیحات: '+esc(e.title)+'</p>':'')+
 (e.reference?'<p>کد رهگیری: <bdi>'+esc(e.reference)+'</bdi></p>':'')+
 (e.has_image&&canManage()?button('attachment_view','تصویر رسید',e.id):'');
}
const receiptUnitIndexes=new WeakMap();
function receiptUnitsFor(b){
 const cached=receiptUnitIndexes.get(b.events);
 if(cached&&cached.length===b.events.length)return cached.units;
 const units=new Set(b.events.filter(isDirectUnitReceipt).map(e=>e.unit));
 receiptUnitIndexes.set(b.events,{length:b.events.length,units});
 return units;
}
function cashLedgerView(b,invoices,cash){
 const events=b.events.filter(isCashLedgerEntry).reverse().map(e=>[e,ledgerScope(e)]);
 const action=canManage()?button('unit_receipt','ثبت دریافت از واحد')+button('ledger','همه تراکنش‌های صندوق'):'';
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
  return entry((isIndependentCheckReceipt(e)?'دریافت مستقل چک':'دریافت')+' · '+money(e.amount),detail+receipt(e)+(isIndependentCheckReceipt(e)&&e.party?'<p>طرف حساب: '+esc(e.party)+'</p>':'')+(invoice?card(invoice):''));
 }).join('');
 return summary+'<section data-cash-ledger>'+fundFilter+filters+unitFilter+monthFilter+((fundFilter||filters||unitFilter||monthFilter)?'<button type="button" data-page="reset_ledger_filters" hidden>پاک کردن فیلترهای گردش صندوق</button>':'')+(canManage()?button('export_ledger_xlsx','اکسل گردش نمایش‌داده‌شده'):'')+'<p data-ledger-empty role="status" hidden>تراکنشی مطابق این فیلترها نیست.</p><div data-ledger-rows>'+rows+'</div></section>';
}
function form(b,invoices,target){
 const pay=['payment','invoice_payment','collected_payment'].includes(page),due=invoices.filter(e=>left(e)>0);
 if(pay&&!due.length)return '<p>فاکتور باز وجود ندارد.</p>'+button('invoice','صدور شارژ');
 const options=b.units.map(u=>'<option value="'+esc(u.id)+'">'+unit(u.id)+'</option>').join('');
 const fields=[
 ['invoice','repair'].includes(page)?unitLiveSearchMarkup(b)+'<label>واحد<select name="unit" required>'+options+'</select></label>':'',
 page==='invoice'?'<label>حساب<select name="role"><option value="resident">ساکن</option><option value="owner">مالک</option></select></label>':'',
 pay?'<label>جست‌وجوی واحد<input type="search" data-payment-unit-search placeholder="شماره واحد، بلوک یا نام" autocomplete="off" aria-describedby="ideal-payment-search-status"></label><p id="ideal-payment-search-status" data-payment-search-status aria-live="polite">'+fmt(due.length)+' صورتحساب باز</p><label>فاکتور<select name="target" required>'+paymentInvoiceOptions(b,due,target)+'</select></label>':'<label>عنوان<input name="title" maxlength="160" required></label>',
 ['payment','invoice_payment'].includes(page)?'<label>توضیحات (اختیاری)<input name="title" maxlength="160" placeholder="مثلاً بابت شارژ آذرماه"></label>':'',
 page==='expense'?equipmentExpenseField(b,target)+'<label>دسته هزینه<select name="category">'+categoryOptions()+'</select></label>':'',
 (pay||page==='expense')?'<label>صندوق<select name="fund">'+fundOptions(b)+'</select></label>':'',
 page!=='repair'?'<label>مبلغ به تومان<input name="amount" inputmode="numeric" required></label><p id="ideal-ledger-amount-error" role="status"></p>'+(page==='invoice'?'<div data-unit-charge-suggestion aria-live="polite">'+invoiceSuggestion(b,b.units[0]?.id)+'</div>':''):'<label>توضیحات درخواست<textarea name="body" maxlength="3000" rows="4"></textarea></label>',
 ['repair','expense'].includes(page)?imageInput(false):'',
 pay?'<label>روش دریافت<select name="method"><option value="bank">بانکی</option>'+(['payment','invoice_payment'].includes(page)?'<option value="cash">نقدی</option>':'')+'</select></label><label>کد رهگیری بانکی<input name="reference" maxlength="100" required></label>':''
 ];
 return '<form'+(page==='expense'?' data-expense-form':'')+'>'+fields.join('')+'<button>'+names[page]+'</button>'+(page==='expense'?'<p data-form-status data-expense-connection-status role="status" aria-live="polite"></p>':'')+'</form>';
}
function validateLedgerAmount(form,data){
 const status=form.querySelector('#ideal-ledger-amount-error');
 if(!status)return true;
 const field=form.elements.amount;
 const raw=String(data.amount??'').trim();
 const grouped=/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/;
 const amount=Number(digits(raw));
 const valid=(/^[0-9۰-۹٠-٩]+$/.test(raw)||grouped.test(raw))&&Number.isSafeInteger(amount)&&amount>=1&&amount<=1e12;
 const invoice=valid&&['payment','invoice_payment','collected_payment'].includes(page)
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
function chargeValue(raw,limit=1e12){
 const value=String(raw??'').trim();
 if(!/^[0-9۰-۹٠-٩]+$/.test(value)&&!/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/.test(value))return NaN;
 const amount=Number(digits(value));
 return Number.isSafeInteger(amount)&&amount<=limit?amount:NaN;
}
function guestChargeQuote(b,data){
 const quote={settings:{charge_method:data.charge_method,rates:data.rates,vacancy:data.vacancy},rows:b.units.map(u=>{
  const r=data.rates;
  if((data.vacancy==='exclude'||'people' in r||'product' in r)&&(!Number.isInteger(u.occupants)||u.occupants<0||u.occupants>1000))throw Error('تعداد ساکنان همه واحدها را تکمیل کنید.');
  if(('area' in r||'product' in r)&&(!Number.isInteger(u.area)||u.area<1||u.area>1e6))throw Error('متراژ واحد نامعتبر است.');
  const people=u.occupants??0,area=u.area??0;
  const calculated=data.vacancy==='exclude'&&people===0?0:(r.product??0)*people*area+(r.fixed??0)+(r.people??0)*people+(r.area??0)*area;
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
 }).join('')+'<p>جمع نهایی: <strong data-charge-total aria-live="polite">'+money(sum)+'</strong></p>'+(readOnly?'':'<button>تأیید صدور گروهی</button>')+button('charge_batch','بازگشت به تنظیمات')+(readOnly?'</section>':'</form>');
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
// Bulk unit import is previewed locally; the locked server still validates every row.
const unitImportDrafts=new WeakMap();
function validateUnitImportDraft(b,floor,rows){
 if(!(b.floors||[]).some(f=>String(f.id)===floor))throw Error('طبقه معتبر انتخاب کنید.');
 if(b.units.length+rows.length>500)throw Error('سقف ۵۰۰ واحد در ساختمان تکمیل است.');
 const key=(block,number)=>JSON.stringify([String(block||'').trim(),digits(number).trim().replace(/^0+/,'')]);
 const seen=new Set(b.units.filter(u=>String(u.floor)===floor).map(u=>key(u.block,u.number)));
 rows.forEach((r,i)=>{
  const k=key(r.block,r.number);
  if(seen.has(k))throw Error('شماره واحد در طبقه و بلوک تکراری است؛ ردیف '+fmt(i+1));
  seen.add(k);
  for(const name of ['owner_phone','tenant_phone'])if(r[name]&&!/^09\d{9}$/.test(r[name]))throw Error('شماره موبایل نامعتبر؛ ردیف '+fmt(i+1));
  for(const name of ['block','owner_name','tenant_name'])if(r[name]&&new TextEncoder().encode(r[name]).length>400)throw Error('اطلاعات متنی بیش از حد طولانی؛ ردیف '+fmt(i+1));
 });
 return rows;
}
function resetUnitImportDraft(form){
 unitImportDrafts.delete(form);
 const submit=form.querySelector('button[type=submit]');if(submit)submit.disabled=true;
 form.querySelector('[data-unit-import-result]')?.replaceChildren();
 const status=form.querySelector('[data-unit-import-status]');if(status)status.textContent='';
 const feedback=form.querySelector('[data-form-status]');if(feedback)feedback.textContent='';
}
function invalidateUnitImport(ev){
 const form=ev.target.form;
 if(!form?.matches?.('[data-unit-import]'))return false;
 if(!confirmedForms.has(form))resetUnitImportDraft(form);
 ev.target.removeAttribute?.('aria-invalid');
 return true;
}
async function previewUnitImport(form,btn){
 if(page!=='units_bulk'||!canManage()||readOnly()||!form?.isConnected)return;
 resetUnitImportDraft(form);
 const status=form.querySelector('[data-unit-import-status]'),output=form.querySelector('[data-unit-import-result]');
 const b=current(),floor=form.elements.floor.value,file=form.elements.unit_file.files?.[0],text=form.elements.rows.value;
 busy=true;btn.disabled=true;form.setAttribute('aria-busy','true');status.textContent='در حال بررسی ردیف‌ها…';
 try{
  if(file?.size&&text.trim())throw Error('فقط یکی از فایل یا متن Excel را وارد کنید.');
  const raw=file?.size?await readUnitWorkbook(file):text;
  if(!form.isConnected||current()?.id!==b.id||form.elements.floor.value!==floor||form.elements.unit_file.files?.[0]!==file||form.elements.rows.value!==text)throw Error('ورودی تغییر کرد؛ دوباره پیش‌نمایش بگیرید.');
  const rows=validateUnitImportDraft(b,floor,parseUnitRows(raw));
  unitImportDrafts.set(form,{building:b.id,floor,rows});
  output.innerHTML='<p><strong>'+fmt(rows.length)+' واحد آماده ثبت</strong> · '+esc((b.floors||[]).find(f=>String(f.id)===floor)?.name)+'</p><section class="ideal-record-grid" aria-label="پیش‌نمایش واحدها">'+rows.map(r=>row('واحد '+esc(r.number)+(r.block?' · بلوک '+esc(r.block):''),'<p>متراژ '+fmt(r.area)+' · ساکنان '+(r.occupants===undefined?'تعیین نشده':fmt(r.occupants))+'</p>')).join('')+'</section>';
  form.querySelector('button[type=submit]').disabled=false;
  status.textContent='پیش‌نمایش آماده است. هنوز هیچ واحدی ثبت نشده است.';
 }catch(err){resetUnitImportDraft(form);status.textContent=err.message||'پیش‌نمایش ناموفق بود.';}
 finally{busy=false;btn.disabled=false;form.removeAttribute('aria-busy');}
}

async function readUnitWorkbook(file,strictColumns=false,bankMode=false){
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
 if(rows.length>(bankMode?501:101))throw Error(bankMode?'حداکثر ۵۰۰ ردیف در هر نوبت.':'حداکثر ۱۰۰ ردیف در هر نوبت.');
 return rows.map(row=>{
  const cells=[];
  for(const c of row.getElementsByTagNameNS('*','c')){
   const address=c.getAttribute('r')||'',col=/^([A-J])\d+$/.exec(address);
   if(!col&&!strictColumns)continue;
   if(c.getElementsByTagNameNS('*','f').length)throw Error('سلول فرمولی مجاز نیست؛ مقادیر را وارد کنید.');
   const t=c.getAttribute('t'),v=c.getElementsByTagNameNS('*','v')[0]?.textContent||'';
   let value=t==='s'?strings[Number(v)]||'':t==='inlineStr'?Array.from(c.getElementsByTagNameNS('*','t'),x=>x.textContent).join(''):v;
   if(!col||(bankMode&&!['A','B','C'].includes(col[1]))){if(value)throw Error('ستون خارج از قالب Excel مجاز نیست.');continue;}
   if(bankMode&&value&&['A','C'].includes(col[1])&&!['s','inlineStr'].includes(t))throw Error('تاریخ و کد رهگیری Excel باید متن باشند تا صفرهای ابتدا حفظ شوند.');
   if(/[\t\r\n]/.test(value))throw Error('سلول چندخطی مجاز نیست.');
   cells[col[1].charCodeAt(0)-65]=value;
  }
  return Array.from({length:bankMode?3:cells.length},(_,i)=>cells[i]||'').join('\t');
 }).filter(r=>r.trim()).join('\n');
}
function downloadUnitTemplate(){
 const data=idealXlsx([{name:'واحدها',rows:[unitHeaders,['1',100,3,'A',1,1,'','','','']]}]);
 const href=URL.createObjectURL(new Blob([data],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}));
 const a=document.createElement('a');a.href=href;a.download='apartano-units.xlsx';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(href),1000);
}
// The same lightweight XLSX reader/writer is used for charge receipts.
// Only the first five columns are inputs; the rest are reference labels.
const receiptBatchHeaders=['شناسه صورتحساب','مبلغ دریافت (تومان)','روش (نقدی یا بانکی)','شناسه یکتای رسید','توضیحات (اختیاری)','واحد','حساب','عنوان صورتحساب','مانده (تومان)','دوره سکونت'];
const receiptBatchDrafts=new WeakMap();
const receiptBatchOpen=b=>b.events.filter(e=>e.type==='invoice'&&left(e)>0).slice().reverse();
const receiptBatchDigits=value=>String(value).replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16));
function parseReceiptBatchRows(raw){
 const lines=String(raw).replace(/^\uFEFF/,'').split(/\r?\n/).filter(line=>line.trim());
 if(lines[0]?.split('\t')[0].trim()===receiptBatchHeaders[0])lines.shift();
 if(!lines.length||lines.length>100)throw Error('بین یک تا ۱۰۰ ردیف از قالب Excel وارد کنید.');
 const result=[],targets=new Set(),references=new Set();
 for(const [i,line] of lines.entries()){
  const row=line.split('\t').map(v=>v.trim());
  if(row.length<2||row.length>10)throw Error('ردیف '+fmt(i+1)+': ستون‌ها باید مطابق قالب Excel باشند.');
  const [target,rawAmount='',rawMethod='',rawReference='',title='']=row;
  if(!rawAmount&&!rawMethod&&!rawReference&&!title)continue;
  const amount=Number(digits(rawAmount)),grouped=/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/;
  const method=({'نقدی':'cash','بانکی':'bank',cash:'cash',bank:'bank'})[rawMethod.toLowerCase()];
  const reference=receiptBatchDigits(rawReference);
  if(!target||!(/^[0-9۰-۹٠-٩]+$/.test(rawAmount)||grouped.test(rawAmount))||!Number.isSafeInteger(amount)||amount<1||amount>1e12||
     !['cash','bank'].includes(method)||!reference||reference.length>100||title.length>160)
   throw Error('ردیف '+fmt(i+1)+': مبلغ، روش نقدی/بانکی و شناسه یکتای رسید را بررسی کنید.');
  if(targets.has(target)||references.has(reference))throw Error('ردیف '+fmt(i+1)+': صورتحساب یا شناسه رسید تکراری است.');
  targets.add(target);references.add(reference);result.push({target,amount,method,reference,title});
 }
 if(!result.length)throw Error('حداقل یک ردیف دریافت را کامل کنید.');
 return result;
}
function receiptBatchForm(b){
 const open=receiptBatchOpen(b);
 if(!open.length)return '<p>صورتحساب باز برای دریافت گروهی وجود ندارد.</p>'+button('invoice','صدور شارژ');
 const parts=Array.from({length:Math.ceil(open.length/100)},(_,i)=>'<option value="'+i+'">'+fmt(i*100+1)+' تا '+fmt(Math.min(open.length,(i+1)*100))+'</option>').join('');
 return '<section class="ideal-receipt-batch"><form data-receipt-batch-import><p>قالب حاوی شناسهٔ صورتحساب‌های باز همین ساختمان است. فقط ستون‌های مبلغ، روش (نقدی یا بانکی)، شناسه یکتای رسید و توضیحات را تکمیل کنید. شناسه صورتحساب را تغییر ندهید. برای دریافت نقدی نیز شناسه رسید یکتا لازم است؛ ستون آن را در Excel از نوع متن قرار دهید. ردیف‌های تکمیل‌نشده ثبت نمی‌شوند.</p>'+
 '<label>بخش صورتحساب‌های باز (هر بخش حداکثر ۱۰۰)<select data-receipt-template-range>'+parts+'</select></label>'+
 button('receipt_batch_template','دانلود قالب Excel')+
 '<label>صندوق دریافت<select name="fund" required>'+fundOptions(b)+'</select></label>'+
 '<label>فایل Excel یا TSV (حداکثر ۲ مگابایت)<input type="file" name="receipt_file" accept=".xlsx,.tsv,.txt"></label>'+
 '<label>یا ردیف‌های Excel را اینجا کپی کنید<textarea name="receipt_rows" rows="5" maxlength="200000" placeholder="شناسه صورتحساب    مبلغ    روش    شناسه رسید    توضیحات"></textarea></label>'+
 '<p>فایل روی همین دستگاه خوانده می‌شود. پیش‌نمایش هیچ سندی ثبت نمی‌کند.</p><button>پیش‌نمایش دریافت‌ها</button></form><div data-receipt-batch-review></div></section>';
}
function downloadReceiptBatchTemplate(){
 const b=current(),offset=Number(root.querySelector('[data-receipt-template-range]')?.value||0)*100;
 const rows=receiptBatchOpen(b).slice(offset,offset+100).map(e=>{
  const u=b.units.find(x=>x.id===e.unit),floor=b.floors?.find(f=>f.id===u?.floor);
  return [e.id,'','','','',[u?.number,u?.block,floor?.name].filter(Boolean).join(' · '),e.role==='owner'?'مالک':'ساکن',e.title,left(e),tenancyLabel(b,e.tenancy||'')];
 });
 const href=URL.createObjectURL(new Blob([idealXlsx([{name:'دریافت شارژ',rows:[receiptBatchHeaders,...rows]}])],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}));
 const a=document.createElement('a');a.href=href;a.download='apartano-receipts-'+(offset/100+1)+'.xlsx';document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(href),1000);
}
function guestReceiptBatchQuote(b,input){
 const byId=new Map(receiptBatchOpen(b).map(e=>[e.id,e]));
 const rows=input.rows.map((row,i)=>{
  const e=byId.get(row.target),u=b.units.find(x=>x.id===e?.unit);
  if(!e||!u||row.amount>left(e)||b.events.some(x=>x.reference===row.reference))throw Error('ردیف '+fmt(i+1)+': صورتحساب، مبلغ یا شناسه رسید نامعتبر است.');
  return {...row,number:e.number,unit:u.number,block:u.block||'',floor:b.floors?.find(f=>f.id===u.floor)?.name||'',role:e.role,tenancy:e.tenancy||'',invoice:e.title,due_before:left(e),due_after:left(e)-row.amount};
 });
 return {rows,count:rows.length,total:total(rows),fund_name:fundName(b,input.fund),token:'guest-preview'};
}
function showReceiptBatchQuote(form,input,quote){
 if(!Array.isArray(quote.rows)||quote.rows.length!==input.rows.length||!quote.token)throw Error('پیش‌نمایش معتبر نیست.');
 const review=form.parentElement.querySelector('[data-receipt-batch-review]');
 const labels=['واحد و حساب','صورتحساب','مانده قبل','دریافت','مانده بعد','روش و شناسه رسید','توضیحات'];
 review.innerHTML='<form data-receipt-batch-confirm><p>صندوق: <strong>'+esc(quote.fund_name)+'</strong> · '+fmt(quote.count)+' دریافت</p><div class="ideal-batch-table"><table><caption>پیش‌نمایش دریافت‌ها (تومان)</caption><thead><tr>'+labels.map(label=>'<th scope="col">'+label+'</th>').join('')+'</tr></thead><tbody>'+
 quote.rows.map(r=>'<tr>'+[
  ['واحد و حساب',[r.unit,r.block,r.floor,r.role==='owner'?'مالک':'ساکن',tenancyLabel(current(),r.tenancy)].filter(Boolean).join(' · ')],
  ['صورتحساب',fmt(r.number)+' · '+r.invoice],['مانده قبل',fmt(r.due_before)],['دریافت',fmt(r.amount)],['مانده بعد',fmt(r.due_after)],
  ['روش و شناسه رسید',(r.method==='bank'?'بانکی':'نقدی')+' · '+r.reference],['توضیحات',r.title||'—']
 ].map(([label,value])=>'<td data-label="'+label+'">'+esc(value)+'</td>').join('')+'</tr>').join('')+
 '</tbody></table></div><p>جمع دریافت: <strong data-receipt-batch-total>'+money(quote.total)+'</strong></p>'+
 '<p>تمام دریافت‌ها در یک عملیات ثبت می‌شوند. مبالغ و حساب‌ها را بررسی کنید.</p><button>تأیید و ثبت گروهی دریافت</button>'+button('receipt_batch_edit','بازگشت و اصلاح')+'</form>';
 const confirm=review.querySelector('form');
 receiptBatchDrafts.set(confirm,{building:current().id,fund:input.fund,rows:quote.rows.map(({target,amount,method,reference,title})=>({target,amount,method,reference,title})),receipt_token:quote.token});
 form.hidden=true;form.querySelector('[data-form-status]')?.remove();confirm.querySelector('button')?.focus();
}
async function previewReceiptBatch(form,submitter){
 if(busy||!canManage()||readOnly())return;
 busy=true;form.setAttribute('aria-busy','true');if(submitter)submitter.disabled=true;
 formProgress(form,submitter,'در حال بررسی ردیف‌ها و ماندهٔ صورتحساب‌ها…');
 try{
  const data=Object.fromEntries(new FormData(form));
  const file=data.receipt_file;
  if(file?.size&&String(data.receipt_rows).trim())throw Error('فقط یکی از روش‌های فایل یا کپی ردیف را انتخاب کنید.');
  const raw=file?.size?await readUnitWorkbook(file,true):data.receipt_rows;
  const input={fund:data.fund,rows:parseReceiptBatchRows(raw)};
  const quote=guest?guestReceiptBatchQuote(current(),input):await api({...input,type:'receipt_batch_preview',building:current().id,id:requestId});
  showReceiptBatchQuote(form,input,quote);
 }catch(err){if(!workspaceAccessLost(err)&&!reportFormConnection(form,err,submitter,false))showFormStatus(form,err.message,'error',submitter);}
 finally{clearFormLoading(form);form.removeAttribute('aria-busy');if(submitter)submitter.disabled=false;busy=false;}
}
// The PHP schedule is authoritative; fallback is for standalone/demo shells only.
const fallbackMembershipPricing={period:'ماه',tiers:[{min:0,rate:0},{min:5,rate:15000},{min:10,rate:13000},{min:20,rate:10000},{min:50,rate:8000}]};
function monthlyMembershipQuote(value){
 const normalized=String(value??'').trim().replace(/[۰-۹٠-٩]/g,d=>String(d.charCodeAt(0)%16));
 if(!/^\d{1,8}$/.test(normalized))return null;
 const units=Number(normalized);
 if(units<1)return null;
 const pricing=config.pricing??fallbackMembershipPricing;
 const tiers=pricing.tiers;
 if(typeof pricing.period!=='string'||!pricing.period.trim()||!Array.isArray(tiers)||!tiers.length||tiers[0]?.min!==0||tiers[0]?.rate!==0||tiers.some((t,i)=>!Number.isSafeInteger(t.min)||t.min<0||(i>0&&t.min<=tiers[i-1].min)||(t.rate!==null&&(!Number.isSafeInteger(t.rate)||t.rate<0))))return {units,rate:null,total:null,period:''};
 const {rate}=tiers.filter(t=>units>=t.min).at(-1);
 const total=rate===null?null:units*rate;
 if(total!==null&&!Number.isSafeInteger(total))return null;
 return {units,rate,total,period:pricing.period};
}
function membershipQuoteMarkup(){
 return '<section class="ideal-membership-quote" aria-labelledby="ideal-quote-title"><h3 id="ideal-quote-title">برآورد حق عضویت</h3>'+
 '<label for="ideal-quote-units">تعداد کل واحدهای ساختمان</label><input id="ideal-quote-units" inputmode="numeric" maxlength="8" autocomplete="off" placeholder="مثلاً ۱۲" aria-describedby="ideal-quote-info">'+
 '<p id="ideal-quote-info">این تعداد فقط برای محاسبه در همین صفحه است؛ ارسال یا ذخیره نمی‌شود.</p>'+
 '<p data-ideal-quote-result role="status" aria-live="polite" aria-atomic="true"></p></section>';
}
function propertyForm(type,entry,floors){
 const isUnit=type==='unit_save';
 const label={building_create:'نام ساختمان',building_save:'نام ساختمان',floor_save:'عنوان طبقه',unit_save:'شماره واحد'}[type];
 const units=isUnit?'<label>طبقه<select name="floor" required>'+floors.map(f=>'<option value="'+esc(f.id)+'" '+(entry?.floor===f.id?'selected':'')+'>'+esc(f.name)+'</option>').join('')+'</select></label><label>متراژ<input name="area" inputmode="numeric" required value="'+esc(entry?.area)+'"></label><label>تعداد ساکنان (صفر برای واحد خالی)<input name="occupants" inputmode="numeric" value="'+esc(entry?.occupants??'')+'"></label>'+[['block','بلوک'],['parking','تعداد پارکینگ'],['storage','تعداد انباری'],['default_charge','شارژ ماهانه پیشنهادی (تومان، اختیاری)'],['owner_name','نام مالک'],['owner_phone','موبایل مالک'],['tenant_name','نام مستأجر'],['tenant_phone','موبایل مستأجر']].map(([key,label])=>'<label>'+label+'<input name="'+key+'" value="'+esc(entry?.[key]??'')+'"></label>').join(''):'';
 return '<form><input type="hidden" name="target" value="'+esc(entry?.id)+'">'+(type==='building_save'?'<input type="hidden" name="previous_title" value="'+esc(entry?.name)+'">':'')+'<label>'+label+'<input name="title" maxlength="160" required value="'+esc(entry?.name??entry?.number)+'"></label>'+units+(isUnit?'<p class="ideal-muted">شارژ پیشنهادی فقط با انتخاب مدیر در صدور شارژ تکی استفاده می‌شود. ویرایش نام یا موبایل، دسترسی حساب را تغییر نمی‌دهد؛ برای تغییر دسترسی از دوره‌های سکونت استفاده کنید.</p><p id="ideal-unit-field-error" role="status"></p>':'')+'<button>ذخیره</button></form>';
}
function validateUnitFields(form,data){
 const status=form.querySelector('#ideal-unit-field-error');
 if(!status)return true;
 const rules=[
  ['area',1,1000000,'متراژ را به صورت عدد صحیح بین ۱ تا ۱ میلیون وارد کنید.'],
  ['occupants',0,1000,'تعداد ساکنان باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.'],
  ['parking',0,1000,'تعداد پارکینگ باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.'],
  ['storage',0,1000,'تعداد انباری باید عدد صحیح بین صفر تا ۱۰۰۰ باشد.'],
  ['default_charge',0,1e12,'شارژ پیشنهادی باید عدد صحیح بین صفر تا یک تریلیون تومان باشد.']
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
// Use a single calculation for the Persian-month dashboard and its destination.
function dashboardPersianMonths(events,now=new Date(),span=6){
 const today=tehranIsoDate(now),[year,month]=isoToJalali(today).split('/').map(Number);
 const periods=new Map();
 for(let offset=(span==='all'?0:span-1);offset>=0;offset--){
  const absolute=year*12+month-1-offset,y=Math.floor(absolute/12),m=absolute%12+1;
  const key=y+'/'+String(m).padStart(2,'0');
  periods.set(key,{key,label:jalaliMonths[m-1]+' '+fmt(y),income:0,expense:0,rows:[]});
 }
 for(const e of events){
  const day=financeEventDay(e);
  if(!day||day>today)continue;
  const key=isoToJalali(day).slice(0,7),movement=financeMovement(e);
  if(span==='all'&&movement&&!periods.has(key)){
   const [y,m]=key.split('/').map(Number);
   periods.set(key,{key,label:jalaliMonths[m-1]+' '+fmt(y),income:0,expense:0,rows:[]});
  }
  const period=periods.get(key);
  if(!period||!movement)continue;
  period.income+=movement.income;period.expense+=movement.expense;
  period.rows.push({day,title:e.title||movement.label,...movement});
 }
 return [...periods.values()].sort((a,b)=>a.key.localeCompare(b.key));
}
let chartSpan=6;
function dashChart(events,span=chartSpan){
 const months=dashboardPersianMonths(events,new Date(),span);
 const max=Math.max(1,...months.flatMap(m=>[Math.abs(m.income),Math.abs(m.expense)]));
 return '<section class="ideal-dash-panel ideal-emerald-chart"><h3>وضعیت مالی ماهانه</h3><label>بازه نمودار<select data-chart-span>'+[1,3,6,12,'all'].map(n=>'<option value="'+n+'" '+(n===span?'selected':'')+'>'+(n==='all'?'همه ماه‌های دارای گردش و ماه جاری':fmt(n)+' ماه')+'</option>').join('')+'</select></label><p class="ideal-muted">دریافت و هزینهٔ خالص</p><div class="ideal-emerald-months" style="overflow-x:auto;grid-template-columns:repeat('+months.length+',minmax(48px,1fr))">'+
 months.map(m=>{
  return '<details><summary aria-label="'+esc(m.label)+'"><span class="ideal-column-pair" aria-hidden="true">'+['income','expense'].map(k=>'<i class="'+k+'" style="height:'+Math.max(3,Math.abs(m[k])*100/max).toFixed(2)+'%"></i>').join('')+'</span>'+esc(span==='all'?m.label:m.label.split(' ')[0])+'</summary><p>درآمد: '+money(m.income)+'<br>هزینه: '+money(m.expense)+'</p>'+button('dashboard_month','جزئیات همین ماه',m.key)+'</details>';
 }).join('')+'</div>'+button('finance','جزئیات بودجه و اسناد مالی')+'</section>';
}
function dashboardMonthView(b,target){
 const m=dashboardPersianMonths(b.events,new Date(),12).find(m=>m.key===target)||dashboardPersianMonths(b.events,new Date(),'all').find(m=>m.key===target);
 if(!m)return '<p>گردش این ماه در دسترس نیست.</p>'+button('home','بازگشت به داشبورد');
 return '<section class="ideal-dash-panel"><h3>'+esc(m.label)+'</h3><p>گردش خالص تا امروز به وقت تهران؛ انتقال داخلی و ماندهٔ اولیه در این گزارش نیستند.</p><dl class="ideal-finance-metrics" aria-label="خلاصه ماه شمسی">'+[['درآمد',m.income],['هزینه',m.expense],['خالص',m.income-m.expense]].map(([label,amount])=>'<div><dt>'+label+'</dt><dd>'+money(amount)+'</dd></div>').join('')+'</dl><section class="ideal-record-grid" aria-label="اسناد ماه شمسی">'+(m.rows.slice().reverse().map(e=>row(esc(e.title)+' · '+jalaliDisplay(e.day),'<p>'+esc(e.label)+' · دریافتی '+money(e.income)+' · پرداختی '+money(e.expense)+'</p>')).join('')||'<p>تراکنشی در این ماه ثبت نشده است.</p>')+'</section></section>'+button('home','بازگشت به داشبورد');
}

const debtAccountLabel=(b,g)=>unit(g.unit)+' · '+(g.role==='owner'?'مالک':'ساکن')+' · '+esc(tenancyLabel(b,g.tenancy));
function statementLedger(events,bills){
 if(!bills.length)return '';
 const invoiceIds=new Set(bills.map(bill=>bill.id));
 const postings=new Map();
 let balance=0;
 const rows=[];
 for(const event of events){
  let amount,label;
  if(event.type==='invoice'&&invoiceIds.has(event.id)){
   amount=event.amount;
   label=event.title;
  }else if(event.type==='financial_reverse'&&postings.has(event.reverses)){
   const original=postings.get(event.reverses);
   amount=-original.amount;
   label='برگشت '+original.label;
  }else if(invoiceIds.has(event.target)&&event.type==='invoice_adjust'){
   amount=event.kind==='late_fee'?event.amount:-event.amount;
   label=adjustmentLabels[event.kind]||'اصلاح صورتحساب';
  }else if(invoiceIds.has(event.target)&&['payment','advance_apply'].includes(event.type)){
   amount=-event.amount;
   label=event.type==='payment'?'دریافت':'مصرف پیش‌پرداخت';
  }else continue;
  postings.set(event.id,{amount,label});
  balance+=amount;
  const number=event.number?' · سند '+fmt(event.number):'';
  rows.push('<tr data-posted="'+esc(financeEventDay(event))+'" data-delta="'+amount+'"><td>'+esc(label)+number+'<small>'+date(event.at)+'</small></td>'+
   '<td data-label="بدهکار">'+(amount>0?fmt(amount):'—')+'</td>'+
   '<td data-label="بستانکار">'+(amount<0?fmt(-amount):'—')+'</td>'+
   '<td data-label="مانده">'+fmt(balance)+'</td></tr>');
 }
 return statementTable(rows,'invoice');
}
function statementTable(rows,kind){
 const advance=kind==='advance',payout=kind==='payout';
 return '<p data-period-balance aria-live="polite" hidden></p><table class="ideal-statement-ledger" data-statement-kind="'+kind+'"><caption>'+
  (payout?'پرداخت مستقل به اهالی · تومان':advance?'گردش اعتبار پیش‌پرداخت · تومان':'گردش صورتحساب‌ها · تومان')+'</caption>'+
  '<thead><tr><th scope="col">شرح و تاریخ</th><th scope="col">'+(payout?'پرداخت':'بدهکار')+'</th><th scope="col">'+(payout?'برگشت':'بستانکار')+'</th><th scope="col">'+(payout?'خالص پرداخت':advance?'مانده اعتبار':'مانده')+'</th></tr></thead>'+
  '<tbody>'+rows.join('')+'</tbody></table>';
}
// Credit is an independent ledger: deposits increase credit; consumption
// decreases it. Reversals undo the original posting without changing invoice debt.
function advanceStatementLedger(history){
 const postings=new Map(),rows=[];
 let balance=0;
 for(const event of history){
  let amount,label;
  if(event.type==='advance_deposit'){
   amount=event.amount;
   label=isDirectUnitReceipt(event)?'دریافت مستقل · '+unitReceiptMethods[event.method]:'واریز پیش‌پرداخت';
   if(event.title)label+=' · بابت: '+event.title;
   if(event.reference)label+=' · رهگیری '+event.reference;
  }else if(event.type==='advance_apply'){
   amount=-event.amount;
   label='مصرف پیش‌پرداخت';
  }else if(event.type==='financial_reverse'&&postings.has(event.reverses)){
   const original=postings.get(event.reverses);
   amount=-original.amount;
   label='برگشت '+original.label;
  }else continue;
  postings.set(event.id,{amount,label});
  balance+=amount;
  const number=event.number?' · سند '+fmt(event.number):'';
  rows.push('<tr data-posted="'+esc(financeEventDay(event))+'" data-delta="'+amount+'"><td>'+esc(label)+number+'<small>'+date(event.at)+'</small></td>'+
   '<td data-label="بدهکار">'+(amount<0?fmt(-amount):'—')+'</td>'+
   '<td data-label="بستانکار">'+(amount>0?fmt(amount):'—')+'</td>'+
   '<td data-label="مانده اعتبار">'+fmt(balance)+'</td></tr>');
 }
 return rows.length?statementTable(rows,'advance'):'';
}
function payoutStatementLedger(history){
 const postings=new Map(),rows=[];let balance=0;
 for(const event of history){
  let amount,label;
  if(isUnitPayout(event)){amount=event.amount;label='پرداخت به اهالی · '+payoutLabel(event);}
  else if(isPayoutReverse(event)&&postings.has(event.reverses)){amount=-event.amount;label='برگشت '+postings.get(event.reverses);}
  else continue;
  postings.set(event.id,label);balance+=amount;
  rows.push('<tr data-posted="'+esc(financeEventDay(event))+'" data-delta="'+amount+'"><td>'+esc(label)+' · سند '+fmt(event.number)+'<small>'+jalaliDisplay(financeEventDay(event))+'</small></td><td data-label="پرداخت">'+(amount>0?fmt(amount):'—')+'</td><td data-label="برگشت">'+(amount<0?fmt(-amount):'—')+'</td><td data-label="خالص پرداخت">'+fmt(balance)+'</td></tr>');
 }
 return rows.length?statementTable(rows,'payout'):'';
}
function filterStatement(reset){
 const start=root.querySelector('[data-period-start]'),end=root.querySelector('[data-period-end]');
 if(!start||!end)return;
 const status=root.querySelector('[data-period-error]');
 status.textContent='';
 if(reset){start.value='';end.value='';}
 let from='',to='';
 try{
  if(start.value.trim())from=jalaliToIso(start.value);
  if(end.value.trim())to=jalaliToIso(end.value);
  if(from&&to&&from>to)throw Error('تاریخ شروع از پایان بزرگ‌تر است.');
 }catch(err){status.textContent=err.message+' نتیجهٔ قبلی حفظ شد.';return;}
 const tables=root.querySelectorAll('.ideal-statement-ledger');
 if((from||to)&&root.querySelector('.ideal-statement-ledger tr[data-posted=""]')){
  status.textContent='سند بدون تاریخ معتبر وجود دارد. نتیجهٔ قبلی حفظ شد.';
  return;
 }
 for(const table of tables){
  const rows=table.querySelectorAll('tr[data-posted]');
  let opening=0,count=0;
  for(const row of rows){
   if(from&&row.dataset.posted<from)opening+=Number(row.dataset.delta);
   row.hidden=Boolean((from&&row.dataset.posted<from)||(to&&row.dataset.posted>to));
  }
  let balance=opening;
  for(const row of rows){
   if(row.hidden)continue;
   balance+=Number(row.dataset.delta);
   row.lastElementChild.textContent=fmt(balance);
   count++;
  }
  const summary=table.previousElementSibling;
  summary.dataset.opening=String(opening);
  summary.hidden=!from&&!to;
  const label=table.dataset.statementKind==='payout'?'خالص پرداخت':table.dataset.statementKind==='advance'?'مانده اعتبار':'مانده';
  summary.textContent=label+' ابتدای بازه '+money(opening)+' · '+fmt(count)+' سند · '+label+' پایان بازه '+money(balance);
 }
 return true;
}
async function exportStatement(block,format){
 if(busy||!block||block.hidden||!filterStatement(false))return;
 // The rendered account, not the live picker, identifies the exported unit.
 const unitLabel=root.querySelector('[data-statement-account-unit]').textContent;
 const role=block.closest('section').getAttribute('aria-label');
 const period=block.querySelector('h4').textContent;
 const from=root.querySelector('[data-period-start]').value||'ابتدا';
 const to=root.querySelector('[data-period-end]').value||'امروز';
 const title=(guest?'نمونه آزمایشی · ':'')+current().name+' · '+unitLabel+' · '+role;
 const subtitle=period+' · از '+from+' تا '+to+' · تومان'+(guest?' · نمونه آزمایشی، فاقد اعتبار مالی':'');
 const tables=Array.from(block.querySelectorAll('.ideal-statement-ledger'),table=>{
  const advance=table.dataset.statementKind==='advance',payout=table.dataset.statementKind==='payout';
  const label=payout?'خالص پرداخت':advance?'مانده اعتبار':'مانده';
  const headers=['شرح سند','تاریخ',payout?'پرداخت':'بدهکار',payout?'برگشت':'بستانکار',label];
  let balance=Number(table.previousElementSibling?.dataset.opening||0);
  const rows=[[label+' ابتدای بازه','','','',balance]];
  for(const tr of table.querySelectorAll('tr[data-posted]:not([hidden])')){
   const amount=Number(tr.dataset.delta);
   balance+=amount;
   rows.push([tr.cells[0].firstChild.textContent,tr.querySelector('small').textContent,Math.max(advance?-amount:amount,0),Math.max(advance?amount:-amount,0),balance]);
  }
  rows.push([label+' پایان بازه','','','',balance]);
  return {name:payout?'پرداخت مستقل':advance?'اعتبار پیش‌پرداخت':'کارت حساب',heading:table.caption.textContent,headers,rows};
 });
 if(!tables.length)return;
 const asText=v=>typeof v==='number'?fmt(v):String(v);
 const status=root.querySelector('[data-period-error]');
 busy=true;
 try{
  if(format==='statement_print'){
   const article=document.createElement('article');
   article.className='ideal-print ideal-statement-paper';
   article.innerHTML='<header><strong>آپارتانو · کارت حساب</strong><h2>'+esc(title)+'</h2></header><p>'+esc(subtitle)+'</p>'+tables.map(({heading,headers,rows})=>
    '<h3>'+esc(heading)+'</h3><table><thead><tr>'+headers.map(v=>'<th>'+esc(v)+'</th>').join('')+'</tr></thead><tbody>'+
    rows.map(row=>'<tr>'+row.map(v=>'<td>'+esc(asText(v))+'</td>').join('')+'</tr>').join('')+'</tbody></table>').join('');
   root.append(article);
   try{window.print();}finally{article.remove();}
   return;
  }
  let blob,extension;
  if(format==='statement_xlsx'){
   extension='xlsx';
   blob=new Blob([idealXlsx(tables.map(({name,headers,rows})=>({name,rows:[[title],[subtitle],headers,...rows]})))],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
  }else{
   extension='pdf';
   const lines=[{heading:true,text:title},{text:subtitle},...tables.flatMap(({heading,headers,rows})=>[{heading:true,text:heading},{kind:'table',headers,rows,weights:[2.2,1.3,1,1,1],emphasisLast:true}])];
   const pages=await idealPdfPages(lines,{thermal:false,qr:'',sample:guest});
   blob=new Blob([idealPdfBytes(pages)],{type:'application/pdf'});
  }
  const link=document.createElement('a'),url=URL.createObjectURL(blob);
  link.href=url;link.download='apartano-'+(guest?'sample-':'')+'statement-'+(role==='حساب مالک'?'owner':'resident')+'.'+extension;
  document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);
 }catch(err){status.textContent=err.message;}finally{busy=false;}
}
function statementUnitFilters(){
 return ['[data-unit-search]','[data-statement-block]','[data-statement-floor]'].map(selector=>[selector,root.querySelector(selector)?.value||'']);
}
function restoreStatementFilters(filters){
 for(const [selector,value] of filters){
  const field=root.querySelector(selector);
  if(field)field.value=value;
 }
 searchStatementUnits();
}
function searchStatementUnits(){
 const filters=Object.fromEntries(statementUnitFilters());
 const input=root.querySelector('[data-unit-search]'),query=normalizeReceiptSearch(filters['[data-unit-search]'].trim()).split(/\s+/).filter(Boolean);
 const block=filters['[data-statement-block]'],floor=filters['[data-statement-floor]'];
 const select=root.querySelector('[data-statement-unit]');
 if(!select)return;
 const matches=[];
 const indexed=new Map(directReceiptIndex(current()).map(u=>[u.id,u.search]));
 for(const option of select.options){
  if(!option.value)continue;
  const match=(!block||option.dataset.block===block)&&(!floor||option.dataset.floor===floor)&&query.every(term=>(indexed.get(option.value)||'').includes(term));
  option.hidden=!match;
  option.disabled=!match;
  if(match)matches.push(option);
 }
 const selected=select.selectedOptions[0],result=root.querySelector('[data-unit-matches]');
 result.textContent=(matches.length?fmt(matches.length)+' واحد یافت شد':'واحدی با این مشخصات پیدا نشد.')+
  (selected?.value&&selected.hidden?' · کارت حساب فعلی تا انتخاب واحد دیگری باز می‌ماند.':'');
 showLiveUnitChoices(input,select,matches,result,Boolean(query.length||block||floor));
}
function statementPeriodLabel(b,id){
 const period=(b.tenancy_periods||[]).find(p=>p.id===id);
 return period?tenancyLabel(b,id)+(period.end?' تا '+jalaliDisplay(period.end):' · تا امروز'):tenancyLabel(b,id);
}
function statementBalancePresentation(due,credit,hasBills){
 if(due>0)return {kind:'debt',label:credit>0?'بدهکار · دارای اعتبار مصرف‌نشده':'بدهکار'};
 if(credit>0)return {kind:'credit',label:'دارای اعتبار پیش‌پرداخت'};
 return hasBills?{kind:'settled',label:'تسویه شده'}:{kind:'empty',label:'بدون صورتحساب'};
}
function unitStatement(b,target){
 const selected=propertyIndex(b).byUnit.get(target);
 const blocks=[...new Set(b.units.map(u=>u.block).filter(Boolean))];
 const usedFloors=new Set(b.units.map(u=>String(u.floor)));
 const floors=(b.floors||[]).filter(f=>usedFloors.has(String(f.id)));
 const options=b.units.map(u=>'<option value="'+esc(u.id)+'" data-block="'+esc(u.block||'')+'" data-floor="'+esc(u.floor||'')+'" data-names="'+esc([u.owner_name,u.tenant_name].filter(Boolean).join(' '))+'" '+(u===selected?'selected':'')+'>'+unit(u.id)+'</option>').join('');
 const picker='<div class="ideal-statement-picker">'+
  '<label class="ideal-statement-wide">جست‌وجوی شماره واحد یا نام<input type="search" data-unit-search></label>'+
  '<label>بلوک<select data-statement-block><option value="">همه بلوک‌ها</option>'+blocks.map(block=>'<option value="'+esc(block)+'">'+esc(block)+'</option>').join('')+'</select></label>'+
  '<label>طبقه<select data-statement-floor><option value="">همه طبقات</option>'+floors.map(f=>'<option value="'+esc(f.id)+'">'+esc(f.name)+'</option>').join('')+'</select></label>'+
  '<p class="ideal-statement-wide" data-unit-matches aria-live="polite">'+fmt(b.units.length)+' واحد</p>'+
  '<label class="ideal-statement-wide">انتخاب واحد<select data-statement-unit><option value="">واحد را انتخاب کنید</option>'+options+'</select></label></div>';
 if(!selected)return picker+(b.units.length?'<p>برای مشاهده بدهی، اعتبار و گردش حساب مالک و ساکن، ابتدا واحد را انتخاب کنید.</p>':'<p>هنوز واحدی ثبت نشده است.</p>');
 const events=b.events.filter(e=>e.unit===target);
 const sections=['owner','resident'].map(role=>{
  const label=role==='owner'?'مالک':'ساکن';
  const name=role==='owner'?selected.owner_name:selected.tenant_name;
  const records=events.filter(e=>(e.role||'resident')===role);
  const periods=new Set(records.map(e=>e.tenancy||''));
  for(const period of b.tenancy_periods||[])if(period.unit===target&&period.role===role)periods.add(period.id);
  const selector=periods.size>1?'<label>انتخاب دوره '+label+'<select data-statement-tenancy><option value="">همه دوره‌ها</option>'+
   [...periods].map((period,index)=>'<option value="'+index+'">'+esc(statementPeriodLabel(b,period))+'</option>').join('')+'</select></label>':'';
  const blocks=[...periods].map((period,index)=>{
   const history=records.filter(e=>(e.tenancy||'')===period);
   const bills=history.filter(e=>e.type==='invoice');
   const sum=fn=>bills.reduce((amount,bill)=>amount+fn(bill),0);
   const due=sum(left),credit=advanceBalance(b,target,role,period);
   const stats=[['جمع صورتحساب‌ها پس از اصلاح',sum(invoiceGross)],['دریافت قطعی',sum(e=>total(activePayments(e.id)))],
    ['پیش‌پرداخت مصرف‌شده',sum(e=>appliedAdvance(e.id))],['مانده بدهی',due,due>0?'debt':'neutral'],['اعتبار پیش‌پرداخت',credit,credit>0?'credit':'neutral']];
   const advances=advanceStatementLedger(history),payouts=payoutStatementLedger(history);
   const pending=(b.payment_receipts||[]).filter(r=>r.status==='pending'&&bills.some(e=>e.id===r.target)).map(r=>
    '<p>در انتظار تأیید · '+money(r.amount)+' · '+esc(r.reference)+'</p>').join('');
   const state=statementBalancePresentation(due,credit,bills.length>0);
   return '<div class="ideal-account-period" data-period-index="'+index+'"><h4>'+esc(statementPeriodLabel(b,period))+'</h4><p class="ideal-account-state" data-account-state="'+state.kind+'">'+state.label+'</p><dl>'+
    stats.map(([title,value,kind])=>'<div'+(kind?' data-balance-kind="'+kind+'"':'')+'><dt>'+title+'</dt><dd>'+money(value)+'</dd></div>').join('')+'</dl>'+
    (pending?'<h5>رسیدهای در انتظار تأیید</h5><p>این رسیدها تا تأیید مدیر از بدهی کسر نمی‌شوند.</p>'+pending:'')+(bills.length||advances||payouts?'<div class="ideal-ledger-actions">'+button('statement_print','چاپ گردش')+button('statement_pdf','PDF گردش')+button('statement_xlsx','اکسل گردش')+'</div>':'')+statementLedger(b.events,bills)+advances+payouts+bills.reverse().map(card).join('')+'</div>';
  }).join('');
  return '<section class="ideal-dash-panel" aria-label="حساب '+label+'"><h3>'+label+(name?' · نام فعلی: '+esc(name):'')+'</h3>'+
   selector+(blocks||'<p>گردش مالی ثبت نشده است.</p>')+'</section>';
 }).join('');
 return picker+'<h3 data-statement-account-unit>'+unit(target)+'</h3>'+
  '<div class="ideal-ledger-filters"><label>گردش از تاریخ<input type="date" data-period-start></label>'+
  '<label>گردش تا تاریخ<input type="date" data-period-end></label></div>'+
  button('statement_filter','اعمال بازه')+button('statement_reset','همه تاریخ‌ها')+
  '<p data-period-error role="status"></p><p class="ideal-muted">بازه فقط روی جدول گردش اثر دارد. خلاصهٔ حساب و جزئیات اسناد مربوط به کل دوره‌اند.</p>'+
  '<div class="ideal-account-columns">'+sections+'</div>';
}
function debtorView(b){
 const m=dashboardMetrics(b.events);
 return '<div class="ideal-kpis">'+dashTile('کل مطالبات',money(m.due),'list')+dashTile('حساب‌های بدهکار',fmt(m.groups.length),'debtors')+'</div><p class="ideal-muted">مرتب‌شده بر اساس بیشترین مانده. حساب‌های دوره‌های مختلف جدا هستند. مانده بدهی به معنی سررسید گذشته نیست.</p>'+
 (m.groups.length?'<p>تعداد صورتحساب‌های دارای مانده: '+fmt(m.groups.reduce((sum,g)=>sum+g.invoices.length,0))+'</p>':'')+
 (m.groups.map(g=>row(debtAccountLabel(b,g)+' · '+money(g.amount),'<p>تعداد صورتحساب‌های دارای مانده: '+fmt(g.invoices.length)+'</p>'+g.invoices.map(card).join(''))).join('')||'<p>در حال حاضر هیچ حسابی با مانده بدهی وجود ندارد.</p>')+button('reports','گزارش و خروجی Excel');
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
 for(const n of b.notifications||[])if(n.at&&Number.isFinite(Date.parse(n.at)))items.push({type:'notice',label:'اعلان',detail:n.title,at:n.at});
 items.sort((a,b)=>Date.parse(b.at)-Date.parse(a.at));
 return '<section class="ideal-dash-panel ideal-emerald-activity"><h3>آخرین فعالیت‌ها</h3>'+(items.slice(0,7).map(e=>{
  const outgoing=['expense','purchase_doc'].includes(e.type);
  const incoming=['payment','sale_doc','advance_deposit'].includes(e.type);
  const routes={repair:'repairs',done:'repairs',announcement:'community',rule:'community',receipt_submit:'payment_receipts',receipt_reject:'payment_receipts',space_book:'spaces',space_approve:'spaces',rental_request:'rentals',rental_approve:'rentals',advance_deposit:'advances',advance_apply:'list',invoice_adjust:'list',financial_reverse:canManage()?'reversals':'list',fund_transfer:'ledger',meter_bill:'meters',notice:'notifications'};
  const route=routes[e.type]||(incoming||outgoing?(canManage()?'ledger':'list'):'');
  const action=e.type==='invoice'?button('print','مشاهدهٔ صورتحساب',e.id):route&&(canManage()||!['ledger','meters','reversals'].includes(route))?button(route,'مشاهدهٔ '+names[route]):'';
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
 const occupancy=manager?occupancySummary(b.units):null;
 const tiles=manager?[dashTile('مانده صندوق‌ها',money(cash),'ledger'),dashTile('کل مطالبات',money(m.due),'debtors'),dashTile('حساب‌های بدهکار',fmt(m.groups.length),'debtors'),dashTile('رسید در انتظار تأیید',fmt(pending),'payment_receipts')]:[dashTile('مانده صورتحساب‌های من',money(m.due),'list'),dashTile('صورتحساب تسویه‌شده',fmt(m.settled),'list'),dashTile('رسید در انتظار بررسی',fmt(pending),'payment_receipts'),dashTile('اعلان خوانده‌نشده',fmt(notifications),'notifications')];
 const ratio=m.count?Math.round(m.settled*100/m.count):0;
 const shortcuts=manager?[['expense','ثبت هزینه','plus'],['charge_batch','صدور شارژ','document'],['units','واحدها','building'],['reports','گزارش‌ها','chart']]:[['list','صورتحساب‌ها','document'],['repair','درخواست تعمیر','plus'],['spaces','رزرو مشاعات','building'],['reports','گزارش‌ها','chart']];
 const primary=manager?'<div class="ideal-emerald-kpis"><button class="ideal-fund-card" type="button" data-page="ledger">'+emeraldIcon('wallet')+'<span>موجودی صندوق ساختمان</span><strong>'+money(cash)+'</strong><small>'+fmt(b.units.length)+' واحد</small></button>'+
  dashTile('شارژ دریافتی',money(m.paid),'list','','coins')+dashTile('بدهی واحدها',money(m.due),'debtors','','wallet')+'</div>'+dashChart(b.events):'<div class="ideal-kpis">'+tiles.join('')+'</div>';
 let html='<div class="ideal-dashboard ideal-emerald-dashboard">'+(!guest?'<div class="ideal-quick">'+button('dashboard_refresh','به‌روزرسانی داشبورد')+'</div><p data-dashboard-refresh-status role="status" aria-live="polite"></p>':'')+(manager?checkReminderView(b):'')+primary+'<section class="ideal-emerald-shortcuts" aria-label="دسترسی سریع">'+shortcuts.map(([route,label,icon])=>'<button type="button" data-page="'+route+'" aria-label="'+label+' · دسترسی سریع"'+managerWriteAttributes(route)+'>'+emeraldIcon(icon)+'<span>'+label+'</span></button>').join('')+'</section>'+dashActivities(b)+'<section class="ideal-dash-panel ideal-settlement"><h3>وضعیت صورتحساب‌ها</h3><div class="ideal-progress" role="progressbar" aria-valuenow="'+ratio+'" aria-valuemin="0" aria-valuemax="100" aria-label="درصد صورتحساب‌های تسویه شده"><span style="width:'+ratio+'%"></span></div><p>'+fmt(m.settled)+' از '+fmt(m.count)+' صورتحساب تسویه شده · '+fmt(ratio)+'٪</p><p>مبلغ اصلاح‌شده: '+money(m.gross)+' · دریافت خالص: '+money(m.paid)+' · اعتبار مصرفی: '+money(m.credit)+'</p></section>';
 if(manager)html+=equipmentReminder(b);
 if(manager)html+='<section class="ideal-dash-panel ideal-unit-summary"><h3>حساب واحدها</h3>'+
  '<div class="ideal-quick">'+dashTile('واحدهای ساختمان',fmt(b.units.length),'units')+
  dashTile('رسیدهای در انتظار',fmt(pending),'payment_receipts')+'</div><div class="ideal-quick ideal-occupancy-summary">'+[['occupied','واحد دارای ساکن'],['vacant','واحد خالی'],['unknown','سکونت تعیین نشده']].map(([key,label])=>'<button type="button" class="ideal-kpi" data-page="units_occupancy" data-target="'+key+'"><span>'+label+'</span><strong>'+fmt(occupancy[key])+'</strong></button>').join('')+'</div>'+
  button('unit_statement','مشاهده کارت حساب')+'</section>';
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
 const completed=new Set(Array.from(checkState(building.events).values()).filter(e=>e.status!=='pending').map(e=>e.id));
 const entries=new Map();
 const labels={invoice:'صورتحساب',payment:'دریافت',repair:'درخواست تعمیر',announcement:'اعلان'};
 for(const event of building.events){
  const check=canManage()&&event.type==='check_create'&&!completed.has(event.id);
  if(!check&&!Object.hasOwn(labels,event.type))continue;
  const date=check?event.due:financeEventDay(event);
  const localDay=isoToJalali(date);
  if(!localDay)continue;
  const [ey,em,day]=localDay.split('/').map(Number);
  if(ey!==y||em!==m)continue;
  if(!entries.has(day))entries.set(day,[]);
  const route=check?'checks':({invoice:'list',payment:canManage()?'cash_documents':'list',repair:'repairs',announcement:'community'})[event.type];
  const label=check?'سررسید چک · '+(event.title||event.party||''):event.title||labels[event.type];
  entries.get(day).push({label,route});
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
  '<details id="ideal-agenda-day-'+day+'"><summary>'+fmt(day)+' '+monthLabel+' · '+fmt(items.length)+' رویداد</summary><ul>'+items.map(item=>'<li>'+esc(item.label)+' '+button(item.route,({checks:'فهرست چک‌ها',list:'صورتحساب‌ها',cash_documents:'اسناد مالی',repairs:'تعمیرات',community:'تابلو اعلانات'})[item.route])+'</li>').join('')+'</ul></details>'
 ).join('');
 return '<section class="ideal-dash-panel ideal-agenda"><div class="ideal-agenda-head">'+button('agenda_prev','ماه قبل')+
  '<h3 aria-live="polite">'+monthLabel+' '+fmt(y)+'</h3>'+button('agenda_next','ماه بعد')+'</div>'+
  button('agenda_today','بازگشت به امروز')+'<div class="ideal-agenda-grid">'+
  ['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'].map(day=>'<small>'+day+'</small>').join('')+
  '<span aria-hidden="true"></span>'.repeat(weekday)+days+'</div><h3>رویدادهای این ماه</h3>'+
  (events||'<p>رویدادی برای این ماه ثبت نشده است.</p>')+'</section>';
}
const navGroups=[
 ['نمای کلی',['home','agenda','notifications']],
 ['ساختمان',['units','tenancies','staff','funds']],
 ['عملیات',['cash_documents','receipt_history','payment','unit_receipt','receipt_batch','unit_payout','expense','payment_receipts','charge_batch','charge_settings','invoice','checks','advances','reversals','recurring','meters']],
 ['گزارشات',['unit_statement','unit_statement_detail','list','ledger','debtors','reports','finance','receipts','settlements']],
 ['امکانات',['community','polls','repair','repairs','rentals','spaces','messages']]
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
const buildingRoleLabels={manager:'مدیر ساختمان',block_manager:'مدیر بلوک',owner:'مالک',resident:'ساکن',...staffLabels,member:'عضو ساختمان'};
function buildingRoleKeys(b){
 if(!guest&&Array.isArray(b.view_roles)&&b.view_roles.length)return Object.keys(buildingRoleLabels).filter(key=>b.view_roles.includes(key));
 if(managesBuilding(b))return ['manager'];
 const roles=new Set([...(b.units||[]).flatMap(u=>u.roles||[]),...(b.staff?.roles||[])]);
 const keys=Object.keys(buildingRoleLabels).filter(key=>key!=='manager'&&key!=='member'&&roles.has(key));
 return keys.length?keys:['member'];
}
const availableBuildingRoles=()=>Object.keys(buildingRoleLabels).filter(role=>buildings.some(b=>buildingRoleKeys(b).includes(role)));
function buildingAccessLabel(b){
 return guest?'مدیر مهمان':b.view_role?buildingRoleLabels[b.view_role]:buildingRoleKeys(b).map(key=>buildingRoleLabels[key]).join(' و ');
}
function buildingAccessFingerprint(b){
 if(managesBuilding(b))return 'manager';
 const units=(b.units||[]).map(u=>[String(u.id),[...(u.roles||[])].sort()]).sort((a,b)=>a[0].localeCompare(b[0]));
 const periods=(b.tenancy_periods||[]).map(p=>[p.id,p.unit,p.role,p.start,p.end||'']).sort((a,b)=>String(a[0]).localeCompare(String(b[0])));
 return JSON.stringify([b.view_role||'',buildingRoleKeys(b),units,periods]);
}
function unitOccupancy(u){
 if(u.occupants===null||u.occupants===undefined||u.occupants==='')return 'unknown';
 const value=Number(u.occupants);
 return Number.isInteger(value)&&value>=0&&value<=1000?(value===0?'vacant':'occupied'):'unknown';
}
function occupancySummary(units){
 const counts={occupied:0,vacant:0,unknown:0};
 for(const u of units)counts[unitOccupancy(u)]++;
 return counts;
}
function unitContactHistory(u){
 const labels={owner_name:'نام مالک',owner_phone:'موبایل مالک',tenant_name:'نام مستأجر',tenant_phone:'موبایل مستأجر'};
 const history=Array.isArray(u.contact_history)?u.contact_history:[];
 return '<p>شارژ ماهانه پیشنهادی: '+(Number.isSafeInteger(u.default_charge)?money(u.default_charge):'تعیین نشده')+'</p>'+
 '<details><summary>سوابق ویرایش اطلاعات تماس ('+fmt(history.length)+')</summary>'+
 '<p>آخرین ۵۰ ویرایش دفترچه تماس؛ مستقل از دوره‌های سکونت و دسترسی.</p>'+
 (history.slice().reverse().map(h=>'<div><p>'+esc(Number.isFinite(Date.parse(h.at))?date(h.at):'تاریخ نامشخص')+'</p>'+Object.entries(h.changes||{}).filter(([key])=>Object.hasOwn(labels,key)).map(([key,v])=>'<p>'+labels[key]+': '+esc(v.before||'خالی')+' ← '+esc(v.after||'خالی')+'</p>').join('')+'</div>').join('')||'<p>هنوز ویرایشی ثبت نشده است.</p>')+'</details>';
}
const unitOccupancyLabels={occupied:'دارای ساکن',vacant:'خالی',unknown:'تعیین نشده'};
function unitDirectoryFilters(b){
 const blocks=[...new Set(b.units.map(u=>u.block).filter(Boolean))],usedFloors=new Set(b.units.map(u=>String(u.floor)));
 return '<div class="ideal-ledger-filters" data-unit-directory>'+
  '<label>جست‌وجوی واحد یا نام<input type="search" data-directory-query></label>'+
  '<label>بلوک<select data-directory-block><option value="">همه بلوک‌ها</option>'+
  blocks.map(block=>'<option value="'+esc(block)+'">'+esc(block)+'</option>').join('')+'</select></label>'+
  '<label>طبقه<select data-directory-floor><option value="">همه طبقات</option>'+
  (b.floors||[]).filter(f=>usedFloors.has(String(f.id))).map(f=>'<option value="'+esc(f.id)+'">'+esc(f.name)+'</option>').join('')+'</select></label>'+(canManage()?'<label>وضعیت سکونت<select data-directory-occupancy><option value="">همه واحدها</option><option value="occupied">دارای ساکن</option><option value="vacant">خالی</option><option value="unknown">تعیین نشده</option></select></label>':'')+
  '<p aria-live="polite" data-directory-count>'+fmt(b.units.length)+' واحد</p></div>'+
 (canManage()?'<section class="ideal-ledger-filters ideal-unit-export" aria-label="خروجی فهرست واحدها" data-unit-directory-export>'+
 '<p>خروجی شامل واحدهای منطبق با فیلترهای بالا از اطلاعات بارگیری‌شده همین ساختمان است.</p>'+
 '<label><input type="checkbox" data-directory-contacts> درج نام و شماره تماس فعلی ثبت‌شده مالک و مستأجر</label>'+
 '<label><input type="checkbox" data-directory-charge> درج شارژ ماهانه پیشنهادی</label>'+
 '<p class="ideal-muted">فایل حاوی اطلاعات تماس را فقط با افراد مجاز به اشتراک بگذارید. سوابق قبلی و گردش مالی در خروجی نیستند.</p>'+
 '<div class="ideal-unit-export-actions"><button type="button" data-page="directory_xlsx"'+(b.units.length?'':' disabled')+'>Excel فهرست واحدها</button>'+
 '<button type="button" data-page="directory_pdf"'+(b.units.length?'':' disabled')+'>PDF فهرست واحدها</button></div>'+
 '<p role="status" aria-label="وضعیت خروجی فهرست" aria-live="polite" data-directory-export-status></p></section>':'');
}
function readUnitDirectoryFilters(directory){
 return {
  query:digits(directory.querySelector('[data-directory-query]').value.trim()).toLowerCase(),
  block:directory.querySelector('[data-directory-block]').value,
  floor:directory.querySelector('[data-directory-floor]').value,
  occupancy:directory.querySelector('[data-directory-occupancy]')?.value||''
 };
}
function unitDirectoryMatches(u,{query='',block='',floor='',occupancy=''},manager){
 const names=(u.people||[]).map(person=>person.name);
 if(manager)names.push(u.owner_name,u.tenant_name);
 const text=digits([u.number,u.block,...names].join(' ')).toLowerCase();
 return !((block&&String(u.block)!==block)||(floor&&String(u.floor)!==floor)||(manager&&occupancy&&unitOccupancy(u)!==occupancy)||!text.includes(query));
}
const directoryPageSize=50,directoryViewStates=new WeakMap();
function directoryUnitCard(b,u,invoicesByUnit){
 return row(unit(u.id)+' · '+esc(u.area)+' متر مربع'+(u.floor?' · '+esc(propertyIndex(b).byFloor.get(u.floor)):''),(canManage()?'<p>تعداد ساکنان: '+esc(u.occupants??'تعیین نشده')+' · پارکینگ: '+esc(u.parking??'تعیین نشده')+' · انباری: '+esc(u.storage??'تعیین نشده')+'</p>'+[['owner','مالک'],['tenant','مستأجر']].map(([k,label])=>u[k+'_name']||u[k+'_phone']?'<p>'+label+' · '+esc(u[k+'_name']||'')+' · '+esc(u[k+'_phone']||'')+'</p>':'').join('')+unitContactHistory(u):'')+(u.people||[]).map(p=>'<p>'+(p.kind==='owner'?'مالک':'مستأجر')+' · '+esc(p.name)+'</p>').join('')+(invoicesByUnit.get(u.id)||[]).map(card).join('')+(canManage()?button('unit_statement','کارت حساب',u.id)+(receiptUnitsFor(b).has(u.id)?button('receipt_history','دریافت‌های این واحد',u.id):'')+button('tenancies','دوره‌های سکونت واحد',u.id)+button('membership','دسترسی این واحد',u.id)+button('unit_save','ویرایش واحد',u.id):'')).replace('<details','<details data-directory-unit="'+esc(u.id)+'"');
}
function filterUnitDirectory(clearStatus=false,step=0,preservePage=false){
 const directory=root.querySelector('[data-unit-directory]'),list=root.querySelector('[data-directory-list]'),b=current();
 if(!directory||!list||!b)return [];
 const filters=readUnitDirectoryFilters(directory),manager=canManage(),filterKey=JSON.stringify(filters);
 let state=directoryViewStates.get(list);
 if(!state||state.building!==b||state.units!==b.units||state.events!==b.events||state.manager!==manager){
  const invoicesByUnit=new Map();
  for(const e of b.events)if(e.type==='invoice'){
   if(!invoicesByUnit.has(e.unit))invoicesByUnit.set(e.unit,[]);
   invoicesByUnit.get(e.unit).push(e);
  }
  const previousPage=preservePage&&state?.building?.id===b.id&&state.filterKey===filterKey?state.page:0;
  state={building:b,units:b.units,events:b.events,manager,invoicesByUnit,page:previousPage,filterKey:null,visible:null,selected:[]};
  directoryViewStates.set(list,state);
 }
 if(state.filterKey!==filterKey){
  if(!preservePage||state.filterKey!==null)state.page=0;
  state.filterKey=filterKey;
  state.selected=b.units.filter(u=>unitDirectoryMatches(u,filters,manager));
 }
 const selected=state.selected,pages=Math.max(1,Math.ceil(selected.length/directoryPageSize));
 state.page=Math.max(0,Math.min(pages-1,state.page+step));
 const visible=selected.slice(state.page*directoryPageSize,(state.page+1)*directoryPageSize);
 if(!state.visible||visible.length!==state.visible.length||visible.some((u,i)=>u!==state.visible[i])){
  list.innerHTML=visible.map(u=>directoryUnitCard(b,u,state.invoicesByUnit)).join('')||'<p>'+(b.units.length?'واحدی با این مشخصات پیدا نشد.':'واحدی در دسترس نیست.')+'</p>';
  state.visible=visible;
 }
 directory.querySelector('[data-directory-count]').textContent=selected.length?fmt(selected.length)+' واحد':'واحدی با این مشخصات پیدا نشد.';
 const pager=root.querySelector('[data-directory-pager]');
 if(pager){
  pager.hidden=pages<=1;
  pager.querySelector('[data-directory-page]').textContent='صفحه '+fmt(state.page+1)+' از '+fmt(pages);
  pager.querySelector('[data-page="directory_prev"]').disabled=busy||state.page===0;
  pager.querySelector('[data-page="directory_next"]').disabled=busy||state.page>=pages-1;
 }
 const panel=root.querySelector('[data-unit-directory-export]');
 if(panel){
  for(const btn of panel.querySelectorAll('button'))btn.disabled=busy||!selected.length;
  if(clearStatus&&!busy)panel.querySelector('[data-directory-export-status]').textContent='';
 }
 return selected;
}
// Preserve unknown quantities as blank, zero as a numeric zero, identifiers
// and phone numbers as text, and never take history or ledger data into this export.
function unitDirectoryRows(b,units,{contacts=false,charge=false}={}){
 const number=v=>v===null||v===undefined||v===''?'':Number.isSafeInteger(Number(v))&&Number(v)>=0?Number(v):'';
 const label=(u,role)=>String(u[role+'_name']??(u.people||[]).filter(p=>p.kind===role).map(p=>p.name).filter(Boolean).join('، '));
 const fields=['واحد','بلوک','طبقه','متراژ (متر مربع)','تعداد ساکنان','وضعیت سکونت','پارکینگ','انباری'];
 if(contacts)fields.push('نام ثبت‌شده مالک','موبایل مالک','نام ثبت‌شده مستأجر','موبایل مستأجر');
 if(charge)fields.push('شارژ پیشنهادی (تومان)');
 const floors=new Map((b.floors||[]).map(f=>[String(f.id),f.name]));
 const rows=units.map(u=>{
  const result=[String(u.number??''),u.block||'',floors.get(String(u.floor))||'',number(u.area),
   unitOccupancy(u)==='unknown'?'':number(u.occupants),unitOccupancyLabels[unitOccupancy(u)],number(u.parking),number(u.storage)];
  if(contacts)result.push(label(u,'owner'),String(u.owner_phone??''),label(u,'tenant'),String(u.tenant_phone??''));
  if(charge)result.push(number(u.default_charge));
  return result;
 });
 return {fields,rows};
}
function unitDirectoryReport(b,units,options,now=new Date()){
 const {fields,rows}=unitDirectoryRows(b,units,options);
 const counts=occupancySummary(units),title='فهرست واحدها و اهالی · '+b.name,stamp=date(now);
 const summary=[['ساختمان',b.name],['تاریخ تهیه به وقت تهران',stamp],['تعداد واحدهای مطابق فیلتر',units.length],
  ['دارای ساکن',counts.occupied],['خالی',counts.vacant],['تعیین نشده',counts.unknown],
  ['اطلاعات تماس',options.contacts?'شامل نام و موبایل فعلی ثبت‌شده':'درج نشده'],['شارژ پیشنهادی',options.charge?'درج شده (تومان)':'درج نشده']];
 if(guest)summary.push(['نوع','نمونه آزمایشی']);
 const lines=[{heading:true,text:title},{text:stamp},
  {kind:'metrics',items:[['تعداد واحدها',units.length],['دارای ساکن',counts.occupied],['خالی',counts.vacant],['تعیین نشده',counts.unknown]]},
  {text:summary[6][0]+': '+summary[6][1]+' · '+summary[7][0]+': '+summary[7][1]},
  {heading:true,text:'مشخصات واحدها'},
  {kind:'table',headers:['واحد','بلوک','طبقه','متراژ (م²)','نفرات','وضعیت سکونت','پارکینگ','انباری'],rows:rows.map(r=>r.slice(0,8)),weights:[.8,.85,1.2,1.1,.85,1.55,1,1]}];
 if(options.contacts||options.charge){
  lines.push({heading:true,text:options.contacts?'اطلاعات تماس ثبت‌شده'+(options.charge?' و شارژ پیشنهادی':''):'شارژ پیشنهادی واحدها'},
   {kind:'table',headers:[...fields.slice(0,3),...fields.slice(8)],rows:rows.map(r=>[...r.slice(0,3),...r.slice(8)]),
    weights:[.8,.8,1,...(options.contacts?[1.6,1.65,1.6,1.65]:[]),...(options.charge?[1.45]:[])]});
 }
 return {sheets:[{name:'خلاصه',rows:[['عنوان','مقدار'],...summary]},{name:'واحدها',rows:[fields,...rows]}],lines};
}
async function exportUnitDirectory(format){
 const b=current(),panel=root.querySelector('[data-unit-directory-export]');
 if(page!=='units'||!b||!canManage()||!panel||busy||!['xlsx','pdf'].includes(format))return;
 const units=filterUnitDirectory(),status=panel.querySelector('[data-directory-export-status]');
 if(!units.length){status.textContent='واحدی برای خروجی وجود ندارد.';return;}
 const options={contacts:panel.querySelector('[data-directory-contacts]').checked,charge:panel.querySelector('[data-directory-charge]').checked};
 const controls=Array.from(root.querySelectorAll('[data-unit-directory] input,[data-unit-directory] select,[data-unit-directory-export] input')).filter(el=>!el.disabled);
 busy=true;panel.setAttribute('aria-busy','true');filterUnitDirectory();controls.forEach(el=>{el.disabled=true;});
 status.textContent='در حال ساخت فایل…';
 try{
  const report=unitDirectoryReport(b,units,options);
  const blob=format==='xlsx'
   ?new Blob([idealXlsx(report.sheets)],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'})
   :new Blob([idealPdfBytes(await idealPdfPages(report.lines,{sample:guest}))],{type:'application/pdf'});
  // Do not download if the session/building was cleared while a PDF was rendering.
  if(current()!==b||!canManage()||!panel.isConnected)return;
  const href=URL.createObjectURL(blob),link=document.createElement('a');
  link.href=href;link.download='apartano-'+(guest?'sample-':'')+'units-'+reportFileDate('')+'.'+format;
  document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(href),30000);
  status.textContent='فایل '+fmt(units.length)+' واحد آماده شد.';
 }catch(err){
  status.textContent=err.message==='گزارش بیش از ۸۰ صفحه است.'?'برای PDF فیلتر دقیق‌تری انتخاب کنید؛ یا فایل Excel همه واحدها را بگیرید.':err.message||'ساخت فایل ناموفق بود.';
 }finally{
  busy=false;panel.removeAttribute('aria-busy');controls.forEach(el=>{el.disabled=false;});if(panel.isConnected)filterUnitDirectory();
 }
}
function renderBuildingPicker(focusFilter=false){
 const back=current()?button('building_picker_back','بازگشت به داشبورد'):guest?
  button('switch','خروج از مهمان'):config.signout?button('signout','خروج از حساب'):'';
 const roles=availableBuildingRoles();
 if(!roles.includes(buildingRoleFilter))buildingRoleFilter='';
 const choices=buildings.filter(b=>!buildingRoleFilter||buildingRoleKeys(b).includes(buildingRoleFilter));
 const filter=!guest&&(roles.length>1||rolePickerFlow)?'<label class="ideal-role-filter">نقش موردنظر<select data-building-role aria-describedby="ideal-role-hint"><option value="">همهٔ نقش‌های مجاز</option>'+
  roles.map(role=>'<option value="'+role+'"'+(buildingRoleFilter===role?' selected':'')+'>'+buildingRoleLabels[role]+'</option>').join('')+
  '</select></label><p class="ideal-muted" id="ideal-role-hint">نقش موردنظر و سپس ساختمان مجاز را انتخاب کنید. در ساختمان چندنقشی ابتدا انتخاب یک نقش لازم است.</p>':'';
 root.innerHTML='<section class="ideal-login ideal-building-picker" aria-labelledby="ideal-building-picker-title">'+
  '<h1 id="ideal-building-picker-title" tabindex="-1">کدام ساختمان را می‌خواهید ببینید؟</h1>'+filter+
  '<div class="ideal-building-choices">'+(choices.map(b=>'<div class="ideal-building-choice">'+button('building_open',b.name,b.id)+'<small>'+buildingAccessLabel(b)+' · '+fmt(b.units.length)+' واحد در دسترس</small></div>').join('')||'<p>ساختمان مجازی برای انتخاب وجود ندارد.</p>')+'</div>'+
  accountButton()+(guest||config.url||config.central?button('building_create','ساختمان جدید'):'')+back+(guest?publicNavigation(true):'')+'</section><p role="alert"></p>';
 ((focusFilter?root.querySelector('[data-building-role]'):null)||root.querySelector('#ideal-building-picker-title'))?.focus();
}
async function openRolePicker(){
 if(guest||!config.url)return;
 clearWorkspaceContext();rolePickerFlow=true;
 busy=true;root.innerHTML='<section class="ideal-login" aria-busy="true"><p>در حال بررسی نقش‌ها و ساختمان‌های مجاز…</p></section>';
 try{buildings=await api();workspaceBuildingCount=buildings.length;renderBuildingPicker();}
 catch(err){if(!workspaceAccessLost(err)){root.innerHTML='<section class="ideal-login">'+button('role_picker','تلاش مجدد')+(config.signout?button('signout','خروج از حساب'):'')+'</section><p role="alert"></p>';error(err);}}
 finally{busy=false;}
}
async function openRoleBuilding(id,role){
 busy=true;clearWorkspaceContext();rolePickerFlow=true;buildingRoleFilter=role;
 root.innerHTML='<section class="ideal-login" aria-busy="true"><p>در حال بررسی دسترسی ساختمان…</p></section>';
 try{
  buildings=await api();workspaceBuildingCount=buildings.length;
  const selected=buildings.findIndex(b=>String(b.id)===id&&(!role||buildingRoleKeys(b).includes(role)));
  if(selected<0){renderBuildingPicker();error(Error('نقش انتخاب‌شده یا دسترسی به این ساختمان تغییر کرده است. دوباره انتخاب کنید.'));return;}
  const chosen=buildings[selected],supported=Array.isArray(chosen.view_roles)&&chosen.view_roles.length>0;
  if(supported&&chosen.view_roles.length>1&&!role){
   renderBuildingPicker(true);error(Error('برای این ساختمان ابتدا یکی از نقش‌های مجاز را انتخاب کنید.'));return;
  }
  if(supported&&(role||chosen.view_roles.length===1)){
   activeView={building:chosen.id,role:role||chosen.view_roles[0]};buildings=[];index=-1;
   buildings=await api();index=0;
  }else index=selected;
  buildingRoleFilter='';rolePickerFlow=false;renderEntry();focusWorkspaceHeading();
 }catch(err){
  if(!workspaceAccessLost(err)){root.innerHTML='<section class="ideal-login">'+button('role_picker','بازخوانی نقش‌ها')+(config.signout?button('signout','خروج از حساب'):'')+'</section><p role="alert"></p>';error(err);}
 }finally{busy=false;}
}
function renderEntry(){
 render();
 if(page==='receipts')root.querySelector('[role=alert]').textContent='برای بررسی نتیجه، رسید ثبت‌شده را در فهرست پرداخت‌ها ببینید.';
}
const blockActionLabels={block_register:'تعریف بلوک',block_assign:'تغییر مدیر بلوک',block_payment:'دریافت شارژ (صندوق اصلی)',block_expense:'هزینه تنخواه',block_topup:'شارژ تنخواه',block_topup_request:'درخواست شارژ تنخواه'};
const blockAmount=n=>'<bdi dir="ltr" class="'+(n<0?'ideal-block-negative':'')+'">'+(n<0?'−':'')+Math.abs(n).toLocaleString('fa-IR')+'</bdi> تومان';
const blockForm=(op,id,contents,label)=>'<form data-block-op="'+op+'"><input type="hidden" name="block_id" value="'+esc(id)+'">'+contents+'<button type="submit">'+label+'</button></form>';
const blockAmountInput='<label>مبلغ (تومان)<input required name="amount" inputmode="numeric"></label>';

function blockExpensePreview(balance,raw){
 const value=String(raw??'').trim(),grouped=/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/;
 const amount=Number(digits(value));
 if(!Number.isSafeInteger(balance)||!(/^[0-9۰-۹٠-٩]+$/.test(value)||grouped.test(value))||!Number.isSafeInteger(amount)||amount<1||amount>1e12)return null;
 return balance-amount;
}
function updateBlockExpensePreview(input){
 const scope=current()?.block_scope,preview=input.form?.querySelector('[data-block-expense-preview]');
 if(!scope||!preview||!input.form.matches('[data-block-op=block_expense]')||input.form.elements.block_id.value!==scope.id)return;
 const next=blockExpensePreview(scope.balance,input.value);
 preview.innerHTML=next===null?'مبلغ معتبر وارد کنید تا مانده بعد از هزینه نمایش داده شود.':'مانده پیش‌بینی‌شده پس از ثبت: '+blockAmount(next)+(next<0?' · تنخواه منفی خواهد بود.':'');
}
function blockScopedEvents(b){
 return (b.events||[]).filter(e=>e.block_id===b.block_scope?.id&&['block_payment','block_expense','block_topup','block_topup_request'].includes(e.block_action));
}
function blockReportSheets(b){
 const scope=b?.block_scope;if(!scope)return [];
 const invoices=(b.block_invoices||[]).filter(i=>b.units.some(u=>u.id===i.unit));
 const byUnit=new Map(b.units.map(u=>[u.id,String(u.number??'')]));
 const byInvoice=new Map(invoices.map(i=>[i.id,i]));
 const events=blockScopedEvents(b);
 return [
  {name:'خلاصه بلوک',rows:[['ساختمان','بلوک','مانده فعلی تنخواه تومان','بدهی فعلی واحدها تومان'],[b.name,scope.name,scope.balance,invoices.reduce((n,i)=>n+i.due,0)]]},
  {name:'بدهی واحدها',rows:[['واحد','عنوان صورتحساب','حساب','مانده تومان'],...invoices.filter(i=>i.due>0).map(i=>[byUnit.get(i.unit),i.title,i.role==='owner'?'مالک':'ساکن',i.due])]},
  {name:'گردش ثبت‌شده بلوک',rows:[['شماره سند','نوع عملیات','تاریخ شمسی','واحد مرتبط','شرح','مبلغ تومان','رهگیری'],...events.map(e=>[e.number??'',blockActionLabels[e.block_action],e.at?date(e.at):'',byUnit.get(byInvoice.get(e.target)?.unit)||'',e.title||'',e.amount??'',e.reference||''])]}
 ];
}
function blockHistory(events,manager=false){
 return events.slice().reverse().map(e=>row(esc(blockActionLabels[e.block_action]||e.type),'<p>'+esc(e.title||'')+' · '+date(e.at)+(e.amount!==undefined?' · '+blockAmount(e.amount):'')+'</p>'+(manager?'<p>ثبت‌کننده: '+esc(String(e.actor||'').replace(/^app:/,''))+(e.block_action==='block_assign'?' · مدیر قبلی: '+esc(e.previous_manager||'—')+' · مدیر جدید: '+esc(e.manager||'—'):'')+'</p>':'')+(e.has_image?button('attachment_view','نمایش پیوست',e.id):''))).join('')||'<p>هنوز فعالیتی ثبت نشده است.</p>';
}
function blockAdminView(b){
 const blocks=Object.values(b.blocks||{}),funds=fundState(b);
 let html='<section class="ideal-block-panel"><h2>مدیریت بلوک‌ها و تنخواه</h2>';
 if(readOnly())html+='<p>برای تغییرات، عضویت ساختمان را تمدید کنید.</p>';
 if(!readOnly()&&(config.central||b.can_assign_blocks))html+=blockForm('block_register','','<label>نام بلوک (مطابق نام بلوک در اطلاعات واحدها)<input name="title" maxlength="100" required></label>','تعریف بلوک و صندوق تنخواه');
 for(const block of blocks){
  const events=b.events.filter(e=>e.block_id===block.id);
  html+='<article><h3>'+esc(block.name)+'</h3><p>مدیر: '+esc(block.manager||'تعیین نشده')+'</p><p>مانده تنخواه: '+blockAmount(funds.get(block.id)?.balance||0)+'</p>';
  if(!readOnly()&&(config.central||b.can_assign_blocks))html+=blockForm('block_assign',block.id,'<label>موبایل حساب مدیر بلوک (خالی = لغو دسترسی)<input name="member" type="tel" dir="ltr" value="'+esc(block.manager||'')+'"></label>','ذخیره مدیر بلوک');
  if(!readOnly())html+=blockForm('block_topup',block.id,blockAmountInput+'<p>برداشت از صندوق اصلی و واریز به تنخواه همین بلوک.</p>','شارژ تنخواه');
  html+='<details><summary>گردش و درخواست‌های شارژ ('+fmt(events.length)+')</summary>'+blockHistory(events,true)+'</details></article>';
 }
 return html+'</section>';
}
function blockManagerScreen(b){
 const scope=b.block_scope,unitIndex=new Map(directReceiptIndex(b).map(u=>[u.id,u])),open=b.block_invoices.filter(i=>i.due>0&&unitIndex.has(i.unit)),dueByUnit=new Map();
 for(const invoice of b.block_invoices)if(unitIndex.has(invoice.unit))dueByUnit.set(invoice.unit,(dueByUnit.get(invoice.unit)||0)+invoice.due);
 let html='<header class="ideal-workspace-header"><strong>آپارتانو | مدیر بلوک</strong>'+button('role_picker','انتخاب ساختمان یا نقش')+button('signout','خروج از حساب')+'</header><div class="ideal-building-context"><strong>'+esc(b.name)+' · '+esc(scope.name)+'</strong></div><section class="ideal-block-panel"><h2>تنخواه بلوک</h2><div class="ideal-block-balance">'+blockAmount(scope.balance)+'</div><p>دریافت شارژ به صندوق اصلی ساختمان واریز می‌شود. هزینه‌ها فقط از تنخواه این بلوک ثبت می‌شوند.</p>'+(scope.balance<0?'<p class="ideal-block-negative">مانده تنخواه منفی است.</p>':'')+'</section>';
 if(b.plan?.read_only)html+='<p>عضویت ساختمان نیاز به تمدید دارد؛ ثبت اطلاعات غیرفعال است.</p>';
 else{
  if(open.length)html+='<section class="ideal-block-panel"><h2>دریافت شارژ</h2>'+blockForm('block_payment',scope.id,'<label>جست‌وجوی واحد<input type="search" data-block-unit-search autocomplete="off" placeholder="شماره، طبقه یا نام" aria-describedby="ideal-block-unit-status"></label><p id="ideal-block-unit-status" aria-live="polite">'+fmt(open.length)+' صورتحساب باز</p><label>صورتحساب<select name="target" required><option value="">انتخاب صورتحساب</option>'+open.map((i,k)=>'<option value="'+esc(i.id)+'"'+(k===0?' selected':'')+'>'+esc(unitIndex.get(i.unit).label)+' · '+esc(i.title)+' · '+(i.role==='owner'?'مالک':'ساکن')+' · '+money(i.due)+'</option>').join('')+'</select></label>'+blockAmountInput+'<label>روش دریافت<select name="method"><option value="bank">واریز بانکی</option><option value="cash">نقدی</option></select></label><label>کد رهگیری (برای واریز بانکی الزامی)<input name="reference"></label>','ثبت دریافت به صندوق اصلی')+'</section>';
  html+='<section class="ideal-block-panel"><h2>ثبت هزینه تنخواه</h2>'+blockForm('block_expense',scope.id,'<label>شرح هزینه<input required name="title"></label>'+blockAmountInput+imageInput(false)+'<p data-block-expense-preview role="status" aria-live="polite">مبلغ معتبر وارد کنید تا مانده بعد از هزینه نمایش داده شود.</p><p>ثبت هزینه بیش از مانده، تنخواه را منفی می‌کند.</p>','ثبت هزینه')+'</section><section class="ideal-block-panel"><h2>درخواست شارژ تنخواه</h2>'+blockForm('block_topup_request',scope.id,blockAmountInput+'<label>شرح درخواست<input name="title" required></label>','ارسال درخواست به مدیر ساختمان')+'</section>';
 }
 html+='<section class="ideal-block-panel"><h2>واحدها و بدهی‌ها</h2>'+b.units.map(u=>row('واحد '+esc(u.number),'<p>بدهی: '+money(dueByUnit.get(u.id)||0)+'</p>')).join('')+'</section><section class="ideal-block-panel"><h2>گردش بلوک</h2>'+button('block_export','دانلود گردش و بدهی‌های بلوک (Excel)')+'<p>فایل شامل گردش ثبت‌شده بلوک و مانده فعلی است؛ درخواست شارژ تنخواه به معنی واریز نیست.</p>'+blockHistory(blockScopedEvents(b))+'</section>';
 root.innerHTML=html+'<p role="alert" aria-live="assertive"></p>';
}

// Small edit forms and conversations use a single responsive dialog. The
// underlying workspace stays mounted; only its affected data sections update.
function propertySetupMarkup(b){
 return button('building_save','ویرایش نام ساختمان')+'<h3>طبقات</h3>'+
  (b.floors||[]).map(f=>row(esc(f.name),button('floor_save','ویرایش طبقه',f.id)).replace('<details','<details data-property-floor="'+esc(f.id)+'"')).join('')+
  button('floor_save','افزودن طبقه')+(b.floors?.length?button('unit_save','افزودن واحد')+button('units_bulk','ورود گروهی واحدها'):'');
}
function dialogFormFingerprint(form){
 return JSON.stringify(Array.from(new FormData(form),([key,value])=>[key,typeof value==='string'?value:[value.name,value.size,value.lastModified]]));
}
function dialogSubmitFooter(form){
 const button=form.querySelector('button:not([type]),button[type=submit]');
 if(!button)return;
 const footer=document.createElement('div');
 footer.className='ideal-dialog-actions';
 button.before(footer);footer.append(button);
}
function equipmentItems(b){
 const items=new Map();
 for(const event of b.events){
  if(event.type==='equipment_create')items.set(event.id,{...event,history:[],expenses:[],cost:0});
  if(event.type==='equipment_service'&&items.has(event.target)){
   const item=items.get(event.target);
   item.history.push(event);item.next_service=event.next_service;
  }
 }
 const reversed=eventIndex(b.events).reversals;
 for(const e of b.events){
  if(e.type!=='expense'||!items.has(e.equipment_id))continue;
  const item=items.get(e.equipment_id),voided=reversed.has(e.id);
  item.expenses.push({e,voided});
  if(!voided)item.cost+=e.amount;
 }
 return Array.from(items.values()).sort((a,b)=>a.next_service.localeCompare(b.next_service));
}
function equipmentReminder(b){
 const today=tehranIsoDate(),limit=new Date(Date.parse(today)+7*86400000).toISOString().slice(0,10);
 const upcoming=equipmentItems(b).filter(item=>item.next_service<=limit);
 if(!upcoming.length)return '';
 return '<section class="ideal-dash-panel" data-service-reminder><h3>یادآوری سرویس تجهیزات</h3>'+
  upcoming.slice(0,5).map(item=>'<p>'+esc(item.title)+' · '+esc(item.location)+' · '+(item.next_service<today?'عقب‌افتاده':item.next_service===today?'امروز':'تا هفت روز آینده')+' · '+jalaliDisplay(item.next_service)+'</p>').join('')+
  button('repairs','بررسی تجهیزات ('+fmt(upcoming.length)+')')+'</section>';
}
function equipmentExpenseField(b,target){
 const items=b.events.filter(e=>e.type==='equipment_create');
 return items.length?'<label>تجهیز مرتبط (اختیاری)<select name="equipment_id"><option value="">بدون تجهیز</option>'+
 items.map(e=>'<option value="'+esc(e.id)+'"'+(target===e.id?' selected':'')+'>'+esc(e.title)+' · '+esc(e.location)+'</option>').join('')+'</select></label>':'';
}
function equipmentExpenseDate(e){return jalaliDisplay(e.on||tehranIsoDate(new Date(e.at)));}
function equipmentWorkbook(b){
 const items=equipmentItems(b);
 saveWorkbook([
  {name:'تجهیزات',rows:[['ساختمان','تجهیز','محل نصب','موعد سرویس','جمع معتبر (تومان)'],...items.map(i=>[b.name,i.title,i.location,jalaliDisplay(i.next_service),i.cost])]},
  {name:'ریز هزینه‌ها',rows:[['تجهیز','محل نصب','شماره سند','تاریخ','عنوان','مبلغ (تومان)','وضعیت'],...items.flatMap(i=>i.expenses.map(({e,voided})=>[i.title,i.location,e.number||'',equipmentExpenseDate(e),e.title,e.amount,voided?'برگشتی':'معتبر']))]}
 ],'apartano-equipment-'+reportFileDate('')+'.xlsx');
}
function equipmentView(b){
 const ordered=equipmentItems(b),today=tehranIsoDate();
 const overdue=ordered.filter(item=>item.next_service<today).length,dueToday=ordered.filter(item=>item.next_service===today).length;
 return '<h3>تجهیزات ساختمان</h3><p>تعداد تجهیزات: '+fmt(ordered.length)+' · سرویس عقب‌افتاده: '+fmt(overdue)+' · سرویس امروز: '+fmt(dueToday)+'</p>'+button('equipment_create','افزودن تجهیز')+(ordered.length?button('equipment_xlsx','اکسل هزینه تجهیزات'):'')+
 (ordered.map(item=>{
  const due=item.next_service;
  const label=due<today?'موعد گذشته':due===today?'موعد امروز':'سرویس بعدی';
  const heading=esc(item.title)+' · '+esc(item.location)+' · '+label+' '+jalaliDisplay(due);
  const logs=item.history.reverse().map(e=>'<p>'+jalaliDisplay(e.on)+' · '+esc(e.title)+' · موعد بعدی '+jalaliDisplay(e.next_service)+'</p>').join('');
  const costs=item.expenses.slice().reverse().map(({e,voided})=>'<p>'+equipmentExpenseDate(e)+' · '+esc(e.title)+' · '+money(e.amount)+(voided?' · برگشتی':'')+'</p>').join('');
  return row(heading,button('equipment_service','ثبت سرویس یا تعمیر',item.id)+button('expense','ثبت هزینه تجهیز',item.id)+
   '<h4>مجموع هزینه معتبر: '+money(item.cost)+'</h4>'+(costs||'<p>هنوز هزینه‌ای به این تجهیز مرتبط نشده است.</p>')+'<h4>سوابق سرویس و تعمیر</h4>'+(logs||'<p>هنوز سرویسی ثبت نشده است.</p>'));
 }).join('')||'<p>برای ثبت موعد سرویس، ابتدا تجهیز را اضافه کنید.</p>');
}
function equipmentForm(b,kind,target){
 const create=kind==='equipment_create';
 const item=create?null:b.events.find(e=>e.type==='equipment_create'&&e.id===target);
 if(!create&&!item)return '';
 return '<form>'+(create?'<label>نام تجهیز<input name="title" required maxlength="120" placeholder="مثلاً آسانسور شماره ۱"></label><label>محل نصب<input name="location" required maxlength="120" placeholder="مثلاً موتورخانه یا پشت‌بام"></label>':
  '<p>'+esc(item.title)+' · '+esc(item.location)+'</p><input type="hidden" name="target" value="'+esc(target)+'"><label>تاریخ انجام (شمسی)<input type="date" name="on" value="'+tehranIsoDate()+'" required></label><label>شرح سرویس یا تعمیر<textarea name="title" maxlength="500" required></textarea></label>')+
  '<label>موعد سرویس بعدی (شمسی)<input type="date" name="next_service" required></label><p>یادآوری این موعد از هفت روز قبل در داشبورد نمایش داده می‌شود.</p><button type="submit">'+(create?'ثبت تجهیز':'ثبت سابقه')+'</button></form>';
}
const compactEditors=new Map([
 ['equipment_create',['repairs','افزودن تجهیز']],
 ['equipment_service',['repairs','ثبت سرویس یا تعمیر']],
 ['recurring_save',['recurring','تعریف برنامه ماهانه']],
 ['budget_save',['finance','تعیین بودجه']],
 ['meter_create',['meters','تعریف کنتور جدید']],
 ['meter_read',['meters','ثبت قرائت']],
 ['meter_replace',['meters','تعویض کنتور']],
 ['meter_bill',['meters','صدور قبض']],
 ['space_save',['spaces','تنظیم مشاعات']],
 ['rental_asset',['rentals','تعریف فضای قابل اجاره']],
 ['rental_request',['rentals','درخواست اجاره']],
 ['space_book',['spaces','درخواست رزرو']],
 ['purchase_doc',['finance','ثبت فاکتور خرید']],
 ['sale_doc',['finance','ثبت فاکتور فروش']],
 ['reminder_settings',['notifications','تنظیم یادآوری خودکار بدهی']]
]);
function compactEditorBody(b,kind,target){
 if(kind==='equipment_create'||kind==='equipment_service')return equipmentForm(b,kind,target);
 if(kind==='recurring_save')return recurringForm(b);
 if(['budget_save','purchase_doc','sale_doc'].includes(kind))return financeForm(b,kind);
 if(['space_save','space_book'].includes(kind))return spaceForm(b,kind,target);
 if(['rental_asset','rental_request'].includes(kind))return rentalForm(b,kind);
 if(kind==='reminder_settings')return reminderSettings(b);
 return meterForm(b,kind,target);
}
// Match the authoritative representation of each compact write; a space revision stores
// space_id instead of target, and reminder settings use a snapshot receipt rather than a ledger event.
const sharedCompactEditor=kind=>['space_book','rental_request'].includes(kind);
function compactEditorReceipt(b,kind,id,target=''){
 if(sharedCompactEditor(kind)){
  // A member's authorized projection contains only their accessible requests.
  const projected=kind==='space_book'?b?.spaces?.bookings:b?.rentals?.requests;
  const key=kind==='space_book'?'space':'asset';
  const matches=row=>row.id===id&&row.type===kind&&row[key]===target;
  return b?.events?.find(matches)||projected?.find(matches);
 }
 if(kind==='reminder_settings')return b?.structure_receipts?.find(row=>row.id===id&&row.type===kind&&row.target===id);
 return b?.events?.find(row=>row.id===id&&row.type===kind&&(kind==='space_save'?row.space_id===(target||id):(!target||row.target===target)));
}
function compactOriginBody(b,origin){
 switch(origin){
  case 'repairs':return equipmentView(b);
  case 'meters':return meterView(b);
  case 'finance':return financeView(b);
  case 'recurring':return recurringView(b);
  case 'spaces':return spaceView(b);
  case 'rentals':return rentalView(b);
  case 'notifications':return reminderPanel(b);
  default:throw Error('بخش اطلاعات در دسترس نیست.');
 }
}
function openWorkspaceDialog(kind,target,trigger){
 if(workspaceDialog||busy||!current())return;
 if(pendingLedgerWrite){error(Error('ابتدا وضعیت ثبت قبلی را مشخص کنید.'));return;}
 const b=current(),isMessage=kind==='message_thread',isNotice=kind==='notice_detail',isReceipt=['receipt_approve','receipt_reject'].includes(kind);
 const editor=compactEditors.get(kind);
 if(editor&&(page!==editor[0]||(!canManage()&&(!sharedCompactEditor(kind)||staffOnly()))||(!guest&&readOnly())))return;
 const editorBody=editor?compactEditorBody(b,kind,target):'';
 if(editor&&!editorBody&&kind==='equipment_service'){error(Error('تجهیز پیدا نشد.'));return;}
 if(editor&&!editorBody.includes('<form')){const explanation=document.createElement('template');explanation.innerHTML=editorBody;error(Error(explanation.content.textContent?.trim()||'اطلاعات این فرم دیگر در دسترس نیست.'));return;}
 const isPrintProfile=kind==='print_profile_save',isReconcile=kind==='fund_reconcile',isFundWrite=['fund_create','fund_transfer'].includes(kind),isUntargeted=isPrintProfile||isReconcile||isFundWrite;
 const isCheckCreate=kind==='check_create',isCheckFinal=['check_clear','check_return'].includes(kind);
 const isStructuralCreate=['floor_save','unit_save'].includes(kind)&&target==='';
 const isAccess=['membership','tenancy_change'].includes(kind);
 const entry=editor?b:isCheckCreate?b:isCheckFinal?Array.from(checkState(b.events).values()).find(c=>c.id===target&&c.status==='pending'):isAccess?(target?b.units.find(u=>u.id===target):b):isUntargeted?b:isMessage?b.messages?.find(t=>t.id===target):isNotice?b.notifications?.find(n=>n.id===target):isReceipt?b.payment_receipts?.find(r=>r.id===target&&r.status==='pending'):kind==='building_save'?b:kind==='floor_save'?b.floors?.find(f=>f.id===target):b.units?.find(u=>u.id===target);
 if((!entry&&!isStructuralCreate)||(isAccess&&!b.units.length)||(isStructuralCreate&&kind==='unit_save'&&!b.floors?.length)||(!isMessage&&!isNotice&&((!canManage()&&!sharedCompactEditor(kind))||(!guest&&readOnly()))))return;
 const dialog=document.createElement('dialog');
 dialog.className='ideal-workspace-dialog';
 dialog.setAttribute('aria-labelledby','ideal-dialog-title');
 dialog.setAttribute('aria-modal','true');
 const title=editor?(kind==='space_save'?(target?'ویرایش مشاعات':'تعریف مشاعات'):editor[1]):isCheckCreate?'ثبت چک جدید':isCheckFinal?(kind==='check_return'?'ثبت برگشت چک':'ثبت وصول / پرداخت چک'):isAccess?(kind==='membership'?'مدیریت دسترسی واحد':'ثبت تغییر مالک یا مستأجر'):isPrintProfile?'تنظیمات سربرگ چاپ':isReconcile?'تطبیق موجودی صندوق':isFundWrite?(kind==='fund_create'?'ایجاد صندوق':'انتقال بین صندوق‌ها'):isMessage?'گفتگوی خصوصی':isNotice?'جزئیات اعلان':isReceipt?(kind==='receipt_approve'?'بررسی رسید':'رد رسید'):kind==='building_save'?'ویرایش ساختمان':kind==='floor_save'?(isStructuralCreate?'افزودن طبقه':'ویرایش طبقه'):(isStructuralCreate?'افزودن واحد':'ویرایش واحد');
 dialog.innerHTML='<div class="ideal-dialog-header"><h2 id="ideal-dialog-title" tabindex="-1">'+title+'</h2><button type="button" data-dialog-close aria-label="بستن پنجره">بستن</button></div><div class="ideal-dialog-body">'+
  (editor?editorBody:isCheckCreate?checkForm(b,b.events.filter(e=>e.type==='invoice')):isCheckFinal?checkFinalizeForm(b,entry,kind):isAccess?(kind==='membership'?membershipForm(b,target):tenancyForm(b,target)):isPrintProfile?printProfileForm(b):isReconcile?fundReconcileForm(b):isFundWrite?fundForm(b,kind):isMessage?messageThread(b,target,true):isNotice?notificationDetail(b,target):isReceipt?(kind==='receipt_approve'?receiptApproveForm(b,target):receiptRejectForm(b,target)):propertyForm(kind,entry,b.floors||[]))+'</div>';
 if(!isMessage&&!isNotice){
  const form=dialog.querySelector('form');
  form.dataset.dialogOperation=kind;
  dialogSubmitFooter(form);
 }
 const background=Array.from(root.children).map(node=>({node,inert:node.hasAttribute('inert'),hidden:node.getAttribute('aria-hidden')}));
 const state={dialog,kind,target:kind==='building_save'?b.id:target,building:b.id,originPage:page,trigger,background,previousOverflow:document.documentElement.style.overflow,initial:new Map(),pendingForm:null};
 requestId=crypto.randomUUID();
 workspaceDialog=state;
 root.append(dialog);
 enhanceDateFields(dialog);
 if(typeof dialog.showModal==='function')dialog.showModal();
 else{dialog.setAttribute('open','');dialog.dataset.dialogFallback='true';}
 dialog.querySelector('#ideal-dialog-title').focus({preventScroll:true});
 for(const item of background){item.node.setAttribute('inert','');item.node.setAttribute('aria-hidden','true');}
 document.documentElement.style.overflow='hidden';
 for(const form of dialog.querySelectorAll('form'))state.initial.set(form,dialogFormFingerprint(form));
 dialog.addEventListener('cancel',event=>{event.preventDefault();dismissWorkspaceDialog();});
 dialog.addEventListener('close',()=>{if(workspaceDialog===state)destroyWorkspaceDialog(true);});
 dialog.addEventListener('click',event=>{
  if(event.target!==dialog)return;
  const rect=dialog.getBoundingClientRect();
  if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)dismissWorkspaceDialog();
 });
 dialog.addEventListener('keydown',event=>{
  if(event.defaultPrevented)return;
  if(event.key==='Escape'&&dialog.dataset.dialogFallback){event.preventDefault();dismissWorkspaceDialog();return;}
  if(event.key!=='Tab')return;
  const controls=Array.from(dialog.querySelectorAll('button:not(:disabled),input:not([type=hidden]):not(:disabled),textarea:not(:disabled),select:not(:disabled),a[href],[tabindex="0"]')).filter(node=>!node.closest('[hidden]'));
  if(!controls.length){event.preventDefault();dialog.querySelector('#ideal-dialog-title').focus();return;}
  if(event.shiftKey&&(document.activeElement===controls[0]||!controls.includes(document.activeElement))){event.preventDefault();controls.at(-1).focus();}
  else if(!event.shiftKey&&document.activeElement===controls.at(-1)){event.preventDefault();controls[0].focus();}
 });
}
function destroyWorkspaceDialog(restoreFocus=true){
 const state=workspaceDialog;
 if(!state)return;
 workspaceDialog=null;
 if(typeof state.dialog.close==='function'&&state.dialog.open)state.dialog.close();
 state.dialog.remove();
 for(const {node,inert,hidden} of state.background){
  node.toggleAttribute('inert',inert);
  if(hidden===null)node.removeAttribute('aria-hidden');else node.setAttribute('aria-hidden',hidden);
 }
 document.documentElement.style.overflow=state.previousOverflow;
 pendingLedgerWrite=null;
 requestId=crypto.randomUUID();
 if(restoreFocus){
  const candidates=Array.from(root.querySelectorAll('[data-page]'));
  const fallback=candidates.find(btn=>btn.dataset.page===state.kind&&((state.kind==='building_save')||btn.dataset.target===state.target));
  const receiptSummary=['receipt_approve','receipt_reject'].includes(state.kind)?Array.from(root.querySelectorAll('[data-payment-receipt]')).find(n=>n.dataset.paymentReceipt===state.target)?.querySelector('summary'):null;
  const checkSummary=['check_clear','check_return'].includes(state.kind)?Array.from(root.querySelectorAll('[data-check-record]')).find(n=>n.dataset.checkRecord===state.target)?.querySelector('summary'):null;
  const focus=state.trigger.isConnected?state.trigger:fallback||receiptSummary||checkSummary||root.querySelector('[data-directory-query],h2');
  focus?.focus({preventScroll:true});
 }
}
function dismissWorkspaceDialog(){
 const state=workspaceDialog;
 if(!state||busy)return;
 if(state.pendingForm&&confirmedForms.has(state.pendingForm)){
  showFormStatus(state.pendingForm,'ثبت انجام شده است. برای به‌روزرسانی صفحهٔ زیرین، ابتدا ادامه را بزنید.','success');
  return;
 }
 const uncertain=pendingLedgerWrite?.id===requestId;
 const dirty=Array.from(state.dialog.querySelectorAll('form')).some(form=>state.initial.get(form)!==dialogFormFingerprint(form));
 if((uncertain||dirty)&&!window.confirm(uncertain?'نتیجه ثبت هنوز مشخص نیست. با بستن پنجره اطلاعات فعلی از دست می‌رود؛ قبل از ثبت جدید وضعیت را بررسی کنید. پنجره بسته شود؟':'تغییرات ذخیره نشده‌اند. پنجره بسته شود؟'))return;
 destroyWorkspaceDialog(true);
}
function submitWorkspaceDialog(form,data,submitter){
 const state=workspaceDialog,type=form.dataset.dialogOperation;
 if(!state||current()?.id!==state.building||page!==state.originPage)return;
 if((pendingLedgerWrite||state.pendingForm&&confirmedForms.has(state.pendingForm))&&state.pendingForm!==form){
  showFormStatus(form,'ابتدا وضعیت ثبت قبلی را مشخص کنید.','connection',submitter);return;
 }
 if(state.kind==='message_thread'){
  if(!['message_send','message_read'].includes(type)||data.target!==state.target)return;
 }else if(state.kind==='notice_detail'){
  if(type!=='notice_read'||data.target!==state.target||!current().notifications?.some(n=>n.id===state.target&&!n.read))return;
 }else if(sharedCompactEditor(state.kind)){
  if(type!==state.kind||readOnly()||staffOnly())return;
  const b=current();
  if(type==='space_book'){
   if(data.target!==state.target||!spaceState(b).spaces.some(s=>s.space_id===data.target&&s.active))return;
   const [unitId,role]=String(data.booking_account||'').split(':');
   if(!b.units.some(u=>u.id===unitId&&(canManage()?['owner','resident']:(u.roles||[])).includes(role))){
    showFormStatus(form,'حساب واحد برای رزرو معتبر نیست.','error',submitter);return;
   }
  }else if(!rentalState(b).assets.some(a=>a.id===data.target)||!b.units.some(u=>u.id===data.unit&&(canManage()?['owner','resident']:(u.roles||[])).includes(data.role))){
   showFormStatus(form,'فضا یا حساب واحد برای اجاره معتبر نیست.','error',submitter);return;
  }
 }else if(state.kind==='check_create'){
  if(type!==state.kind||!canManage()||(!guest&&readOnly()))return;
 }else if(['membership','tenancy_change'].includes(state.kind)){
  if(type!==state.kind||data.target!==undefined||!canManage()||(!guest&&readOnly())||!current().units.some(u=>u.id===data.unit)||(state.target&&data.unit!==state.target)||!['owner','resident'].includes(data.role)||(type==='membership'&&!['yes','no'].includes(data.grant)))return;
 }else{
  const untargeted=['equipment_create','recurring_save','budget_save','meter_create','print_profile_save','fund_reconcile','fund_create','fund_transfer','rental_asset','purchase_doc','sale_doc','reminder_settings'].includes(state.kind);
  if(type!==state.kind||(untargeted?data.target!==undefined:data.target!==state.target)||!canManage()||(!guest&&readOnly()))return;
  if(!guest&&type==='unit_save'&&!validateUnitFields(form,data))return;
  if(type==='space_save'){
   data.days=new FormData(form).getAll('days').map(Number);
   data.active=form.elements.active.checked;
  }
  if(['receipt_approve','receipt_reject'].includes(type)&&!current().payment_receipts?.some(r=>r.id===state.target&&r.status==='pending'))return;
  if(['check_clear','check_return'].includes(type)&&checkState(current().events).get(state.target)?.status!=='pending')return;
 }
 state.pendingForm=form;
 return save({...data,type},form,submitter);
}
function refreshUnitDialogBackground(state){
 const b=current(),setup=root.querySelector('[data-property-setup]'),directory=root.querySelector('[data-unit-directory]'),list=root.querySelector('[data-directory-list]');
 if(!b||!setup||!directory||!list)throw Error('به‌روزرسانی فهرست واحدها ناموفق بود.');
 if(['floor_save','unit_save'].includes(state.kind)){
  const records=state.kind==='floor_save'?b.floors:b.units;
  if(!records?.some(item=>item.id===(state.target||requestId)))throw Error('رکورد تازه هنوز دریافت نشده است.');
 }
 const expandedUnits=new Set(Array.from(list.querySelectorAll('[data-directory-unit][open]'),node=>node.dataset.directoryUnit));
 const expandedFloors=new Set(Array.from(setup.querySelectorAll('[data-property-floor][open]'),node=>node.dataset.propertyFloor));
 const template=document.createElement('template');template.innerHTML=unitDirectoryFilters(b);
 for(const key of ['block','floor']){
  const selector='[data-directory-'+key+']',control=directory.querySelector(selector),fresh=template.content.querySelector(selector),value=control.value;
  control.replaceChildren(...Array.from(fresh.options));
  if(Array.from(control.options).some(option=>option.value===value))control.value=value;
 }
 setup.innerHTML=propertySetupMarkup(b);
 for(const node of setup.querySelectorAll('[data-property-floor]'))node.open=expandedFloors.has(node.dataset.propertyFloor);
 const context=root.querySelector('.ideal-building-context > strong');if(context)context.textContent=b.name;
 filterUnitDirectory(false,0,true);
 for(const node of list.querySelectorAll('[data-directory-unit]'))node.open=expandedUnits.has(node.dataset.directoryUnit);
}
function refreshDialogMessageList(){
 const list=root.querySelector('[data-message-list]');
 if(!list||!current())throw Error('به‌روزرسانی گفتگوها ناموفق بود.');
 const expanded=new Set(Array.from(list.querySelectorAll('details[open] [data-page=message_thread]'),node=>node.dataset.target));
 list.innerHTML=messageView(current());
 for(const btn of list.querySelectorAll('[data-page=message_thread]'))if(expanded.has(btn.dataset.target))btn.closest('details').open=true;
}
function updateMessageDialog(preserveDraft){
 const state=workspaceDialog;
 if(!state||state.kind!=='message_thread')return;
 const body=state.dialog.querySelector('.ideal-dialog-body'),draft=body.querySelector('textarea[name=body]')?.value||'',oldScroll=body.scrollTop;
 body.innerHTML=messageThread(current(),state.target,true);
 state.initial=new Map();
 for(const form of body.querySelectorAll('form'))state.initial.set(form,dialogFormFingerprint(form));
 if(preserveDraft&&body.querySelector('textarea[name=body]'))body.querySelector('textarea[name=body]').value=draft;
 body.scrollTop=preserveDraft?oldScroll:body.scrollHeight;
 state.pendingForm=null;pendingLedgerWrite=null;requestId=crypto.randomUUID();
}
function refreshNotificationBackground(){
 const b=current(),list=root.querySelector('[data-notice-list]');
 if(!b||!list)throw Error('به‌روزرسانی اعلان‌ها ناموفق بود.');
 const expanded=new Set(Array.from(list.querySelectorAll('[data-notice-id][open]'),node=>node.dataset.noticeId));
 list.innerHTML=notificationRows(b);
 for(const node of list.querySelectorAll('[data-notice-id]'))node.open=expanded.has(node.dataset.noticeId);
 const count=(b.notifications||[]).filter(n=>!n.read).length,number=root.querySelector('[data-notice-count]');
 if(number)number.textContent='اعلان‌های خوانده‌نشده: '+fmt(count);
 const header=root.querySelector('.ideal-header-alerts');
 if(header){
  header.setAttribute('aria-label','مرکز اعلان‌ها'+(count?'، '+fmt(count)+' خوانده‌نشده':''));
  header.querySelector('span')?.remove();
  if(count){const badge=document.createElement('span');badge.setAttribute('aria-hidden','true');badge.textContent=fmt(count);header.append(badge);}
 }
 const nav=root.querySelector('#ideal-feature-menu [data-page=notifications]');
 if(nav)nav.textContent=names.notifications+(count?' · '+fmt(count):'');
}
function refreshReceiptDialogBackground(state){
 const b=current(),list=root.querySelector('[data-payment-receipt-list]');
 if(!b||!list)throw Error('به‌روزرسانی فهرست رسیدها ناموفق بود.');
 const receipt=b.payment_receipts?.find(r=>r.id===state.target);
 const expected=state.kind==='receipt_approve'?['approved','reversed']:['rejected'];
 if(!receipt||!expected.includes(receipt.status))throw Error('وضعیت تازه رسید هنوز دریافت نشده است.');
 const expanded=new Set(Array.from(list.querySelectorAll('[data-payment-receipt][open]'),node=>node.dataset.paymentReceipt));
 list.innerHTML=receiptInboxRows(b);
 for(const node of list.querySelectorAll('[data-payment-receipt]'))node.open=expanded.has(node.dataset.paymentReceipt);
}
function refreshFundDialogBackground(state){
 const b=current();
 if(!b?.events.some(e=>e.type===state.kind&&e.id===requestId))throw Error('نتیجه تازه عملیات صندوق هنوز دریافت نشده است.');
 if(['fund_create','fund_transfer'].includes(state.kind)&&!b.structure_receipts?.some(r=>r.id===requestId&&r.type===state.kind&&r.target===requestId))throw Error('تأیید تازه ثبت هنوز دریافت نشده است.');
 const fresh=document.createElement('template');fresh.innerHTML=fundView(b);
 const total=root.querySelector('[data-fund-total]'),newTotal=fresh.content.querySelector('[data-fund-total]');
 const pairs=['balances','reconciliations','transfers'].map(key=>{
  const selector='[data-fund-section="'+key+'"]';
  return [root.querySelector(selector),fresh.content.querySelector(selector)];
 });
 if(!total||!newTotal||pairs.some(([before,after])=>!before||!after))throw Error('به‌روزرسانی صندوق‌ها ناموفق بود.');
 total.textContent=newTotal.textContent;
 for(const [before,after] of pairs){
  const expanded=new Set(Array.from(before.querySelectorAll('[data-fund-record][open]'),node=>node.dataset.fundRecord));
  before.replaceChildren(...after.childNodes);
  for(const node of before.querySelectorAll('[data-fund-record]'))node.open=expanded.has(node.dataset.fundRecord);
 }
}
function refreshCheckDialogBackground(state,e){
 const b=current(),list=root.querySelector('[data-check-list]');
 if(!b||!list)throw Error('به‌روزرسانی فهرست چک‌ها ناموفق بود.');
 const checks=checkState(b.events),check=checks.get(state.kind==='check_create'?requestId:state.target),event=b.events.find(x=>x.id===requestId);
 const expected=state.kind==='check_create'?'check_create':state.kind==='check_return'?'check_return':check?.direction==='received'?'payment':'expense';
 const target=e.target||requestId;
 if(!check||!event||event.type!==expected||!b.structure_receipts?.some(r=>r.id===requestId&&r.type===state.kind&&r.target===target))throw Error('نتیجه تازه عملیات چک هنوز دریافت نشده است.');
 if(state.kind==='check_create'&&(event.target||'')!==(e.target||''))throw Error('صورتحساب مرتبط چک تأیید نشد.');
 if(state.kind!=='check_create'&&(event.check_id!==state.target||check.status!==(state.kind==='check_return'?'returned':'cleared')||(state.kind==='check_clear'&&(event.amount!==check.amount||event.fund!==check.fund||(check.direction==='received'&&((event.target||'')!==(check.target||'')||(!check.target&&(event.check_independent!==true||event.unit||event.tenancy))))))))throw Error('وضعیت نهایی چک هنوز تأیید نشده است.');
 const expanded=new Set(Array.from(list.querySelectorAll('[data-check-record][open]'),node=>node.dataset.checkRecord));
 list.innerHTML=checkRows(b);
 for(const node of list.querySelectorAll('[data-check-record]'))node.open=expanded.has(node.dataset.checkRecord);
}
function refreshPrintProfileBackground(){
 const summary=root.querySelector('[data-print-profile-summary]');
 if(!summary||!current())throw Error('به‌روزرسانی سربرگ چاپ ناموفق بود.');
 summary.textContent='صادرکننده: '+(current().print_profile?.issuer||'تنظیم نشده');
}
function refreshTenancyDialogBackground(){
 const b=current(),list=root.querySelector('[data-tenancy-list]');
 if(!b||!list)throw Error('به‌روزرسانی دوره‌های سکونت ناموفق بود.');
 const selected=list.dataset.tenancyUnit;
 const expanded=new Set(Array.from(list.querySelectorAll('[data-tenancy-period][open]'),node=>node.dataset.tenancyPeriod));
 list.innerHTML=tenancyRows(b,(b.tenancy_periods||[]).filter(p=>!selected||p.unit===selected));
 for(const node of list.querySelectorAll('[data-tenancy-period]'))node.open=expanded.has(node.dataset.tenancyPeriod);
}
function finishAccessDialog(state,e,invite,recovered){
 if(!current()?.structure_receipts?.some(r=>r.id===requestId&&r.type===e.type&&r.target===requestId))throw Error('تأیید تازه ثبت هنوز دریافت نشده است.');
 if(state.kind==='tenancy_change')refreshTenancyDialogBackground();
 else refreshUnitDialogBackground(state);
 if(invite||(recovered&&e.invitePossible)){
  const body=state.dialog.querySelector('.ideal-dialog-body');
  body.innerHTML='<p role="status" data-form-status="success">اطلاعات شما ثبت شد.</p>'+
   (invite?'<p>این پیوند را خصوصی برای فرد دعوت‌شده بفرستید. اعتبار آن ۴۸ ساعت است.</p><label>پیوند دعوت<input dir="ltr" readonly autocomplete="off" value="'+esc(invite)+'"></label>':'<p>ثبت تأیید شد، اما پاسخ اولیه دریافت نشد. اگر پیوند دعوت صادر شده باشد، امکان بازیابی همان پیوند وجود ندارد. قبل از اقدام مجدد، وضعیت دسترسی را بررسی کنید.</p>')+
   '<button type="button" data-dialog-close>بستن</button>';
  state.initial=new Map();state.pendingForm=null;pendingLedgerWrite=null;
  const field=body.querySelector('input');if(field){field.focus({preventScroll:true});field.select();}
  else state.dialog.querySelector('#ideal-dialog-title').focus({preventScroll:true});
  return;
 }
 destroyWorkspaceDialog(true);
 const status=root.querySelector('[role=alert]');
 if(status){status.dataset.formStatus='success';status.textContent='ثبت شد';}
}
function finishDialogSave(e,form,invite='',recovered=false){
 const state=workspaceDialog;
 if(!state)return;
 if(['membership','tenancy_change'].includes(state.kind))return finishAccessDialog(state,e,invite,recovered);
 if(state.kind==='message_thread'){
  refreshDialogMessageList();
  updateMessageDialog(e.type!=='message_send');
  const body=state.dialog.querySelector('.ideal-dialog-body');
  const nextForm=body.querySelector('[data-dialog-operation=message_send]');
  if(nextForm)showFormStatus(nextForm,e.type==='message_send'?'پیام شما ارسال شد.':'وضعیت خواندن ثبت شد.','success');
  state.dialog.querySelector('#ideal-dialog-title').focus({preventScroll:true});
 }else if(state.kind==='notice_detail'){
  if(current().notifications?.some(n=>n.id===state.target&&!n.read))throw Error('وضعیت تازه اعلان هنوز دریافت نشده است.');
  refreshNotificationBackground();
  const body=state.dialog.querySelector('.ideal-dialog-body');
  body.innerHTML=notificationDetail(current(),state.target);
  const status=document.createElement('p');status.setAttribute('role','status');status.dataset.formStatus='success';status.textContent='وضعیت خواندن ثبت شد.';body.append(status);
  state.initial=new Map();state.pendingForm=null;pendingLedgerWrite=null;requestId=crypto.randomUUID();
  state.dialog.querySelector('#ideal-dialog-title').focus({preventScroll:true});
 }else{
  if(compactEditors.has(state.kind)){
   const view=root.querySelector('[data-compact-origin="'+state.originPage+'"]');
   if(!view||!compactEditorReceipt(current(),state.kind,requestId,e.target??state.target))throw Error('نتیجهٔ ثبت هنوز در دسترس نیست.');
   const detailKey=el=>el.querySelector('[data-page=space_save],[data-page=space_book]')?.dataset.target||el.querySelector('summary')?.textContent;
   const opened=new Set(Array.from(view.querySelectorAll('details[open]'),detailKey));
   const search=view.querySelector('[data-meter-search]')?.value||'';
   const pending=view.querySelector('[data-meter-pending]')?.checked||false;
   view.innerHTML=compactOriginBody(current(),state.originPage);
   if(state.kind==='reminder_settings')refreshNotificationBackground();
   if(state.originPage==='meters'&&view.querySelector('[data-meter-search]')){
    view.querySelector('[data-meter-search]').value=search;
    view.querySelector('[data-meter-pending]').checked=pending;
    filterMeters(view);
   }
   enhanceDateFields(view);
   for(const el of view.querySelectorAll('details'))if(opened.has(detailKey(el)))el.open=true;
   state.trigger=Array.from(view.querySelectorAll('[data-page]')).find(btn=>btn.dataset.page===state.kind&&btn.dataset.target===state.target&&!btn.closest('[hidden]'))||view;
  }
  else if(['receipt_approve','receipt_reject'].includes(state.kind))refreshReceiptDialogBackground(state);
  else if(state.kind==='print_profile_save')refreshPrintProfileBackground();
  else if(['fund_reconcile','fund_create','fund_transfer'].includes(state.kind))refreshFundDialogBackground(state);
  else if(['check_create','check_clear','check_return'].includes(state.kind))refreshCheckDialogBackground(state,e);
  else refreshUnitDialogBackground(state);
  destroyWorkspaceDialog(true);
  const status=root.querySelector('[role=alert]');
  if(status){status.dataset.formStatus='success';status.textContent='ثبت شد';}
 }
}
async function refreshDialogMessages(){
 const state=workspaceDialog;
 if(!state||state.kind!=='message_thread'||busy)return;
 if(pendingLedgerWrite||state.pendingForm&&confirmedForms.has(state.pendingForm)){
  if(state.pendingForm)showFormStatus(state.pendingForm,'ابتدا وضعیت ثبت قبلی را مشخص کنید.','connection');
  return;
 }
 const button=state.dialog.querySelector('[data-dialog-refresh]');
 if(guest){refreshDialogMessageList();updateMessageDialog(true);return;}
 const notice=document.createElement('p');notice.setAttribute('role','status');notice.textContent='در حال بازخوانی پیام‌ها…';
 button.after(notice);button.disabled=true;busy=true;
 try{
  if(isOffline())throw formConnectionError(false);
  const data=await api();
  if(adoptWorkspace(data,state.building)&&workspaceDialog===state){refreshDialogMessageList();updateMessageDialog(true);state.dialog.querySelector('[data-dialog-refresh]')?.focus({preventScroll:true});}
 }catch(err){if(!workspaceAccessLost(err))notice.textContent='بازخوانی انجام نشد؛ متن پیام محفوظ است. دوباره تلاش کنید.';}
 finally{busy=false;button.disabled=false;}
}
function render(target='',statementPeriod='',statementRange=['','']){
 destroyWorkspaceDialog(false);
 if(!['unit_statement_detail','unit_statement_print','receipt_history'].includes(page)||ledgerStatementReturn?.building!==current()||!canManage())ledgerStatementReturn=null;
 pendingLedgerModel=null;
 pendingLedgerWrite=null;
 chargeDraft=null;
 requestId=crypto.randomUUID();
 const b=current();
 if(!guest&&b?.block_scope){blockManagerScreen(b);return;}
 if(managerWritePageBlocked(page))page=unitSetupPages.has(page)?'units':managerWriteDestinations[page]||sharedWriteDestinations[page]||'home';
 const brand=config.loginLogo?'<img src="'+esc(config.loginLogo)+'" alt="آپارتانو" width="118" height="40">':'<strong>آپارتانو</strong>';
 const unreadAlerts=(b?.notifications||[]).filter(item=>!item.read).length;
 const alerts=b&&!staffOnly()?'<button type="button" class="ideal-header-alerts" data-page="notifications" aria-label="مرکز اعلان‌ها'+(unreadAlerts?'، '+fmt(unreadAlerts)+' خوانده‌نشده':'')+'">'+emeraldIcon('bell')+(unreadAlerts?'<span aria-hidden="true">'+fmt(unreadAlerts)+'</span>':'')+'</button>':'';
 let html='<header class="ideal-workspace-header"><div>'+brand+'<small>مدیریت آپارتمان</small></div><div class="ideal-header-actions">'+alerts+button('switch',guest?'خروج از مهمان':'ورود مهمان')+'</div></header>';
 if(guest)html+=publicNavigation(true);
 html+=accountButton();
 if(!guest&&config.signout)html+=button('signout','خروج از حساب');
 if(!guest&&config.privacyRequest)html+=button('privacy_request','درخواست حذف داده‌های حساب');
 html+=privacyPolicyLink();
 if(page==='home')html+='<section class="ideal-emerald-welcome"><strong>'+esc(guest?'آقای فلاحی، خوش آمدید':config.name?config.name+'، خوش آمدید':'خوش آمدید')+'</strong><time>'+date(Date.now())+'</time></section>';
 if(guest)html+='<p class="ideal-guest-notice"><strong>حالت مهمان</strong> شما در حالت مهمان هستید و نمی‌توانید چیزی ذخیره کنید.</p>';
 if(page!=='building_create'&&(guest||config.url||config.central))html+=button('building_create','ساختمان جدید');
 if(page==='building_create')html+=propertyForm(page,null,[])+membershipQuoteMarkup()+button('building_create_back','انصراف و بازگشت به ساختمان‌ها');
 else if(!b)html+='<p>برای راه‌اندازی ساختمان، «ساختمان جدید» را انتخاب کنید. اگر مالک یا مستأجر هستید، پیوند دعوت مدیر را باز کنید.</p>';
 else{
  if(staffOnly()&&!['home','staff'].includes(page))page='staff';
  const invoices=b.events.filter(e=>e.type==='invoice');
  const cash=Array.from(fundState(b).values()).reduce((sum,f)=>sum+f.balance,0);
  html+='<div class="ideal-building-context"><strong>'+esc(b.name)+'</strong><span class="ideal-access-tag">'+buildingAccessLabel(b)+'</span>'+
   (Math.max(buildings.length,workspaceBuildingCount)>1?button('building_picker','تعویض ساختمان'):'')+
   (!guest&&availableBuildingRoles().length>1?button('role_picker','انتخاب نقش'):'')+'</div>';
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
  else if(page==='tenancies')html+=tenancyView(b,target);
  else if(page==='tenancy_change'&&canManage())html+=tenancyForm(b,target);
  else if(page==='reversals'&&canManage())html+=reversalView(b);
  else if(page==='financial_reverse'&&canManage())html+=reversalForm(b,target);
  else if(['invoice_adjust','installment_save','advance_deposit','advance_apply'].includes(page)&&canManage())html+=adjustmentForm(b,page,target);
  else if(page==='unit_payout')html+=canManage()?unitPayoutForm(b):'<p>دسترسی ندارید.</p>';
  else if(page==='unit_receipt')html+=canManage()?unitReceiptForm(b):'<p>دسترسی ندارید.</p>';
  else if(page==='receipt_batch')html+=canManage()?receiptBatchForm(b):'<p>دسترسی ندارید.</p>';
  else if(page==='print_profile_save'&&canManage())html+=printProfileForm(b);
  else if(page==='staff'||(page==='home'&&staffOnly()))html+=staffView(b);
  else if(page==='staff_membership'&&canManage())html+=staffMembershipForm(b);
  else if(page==='repair_assign'&&canManage())html+=repairAssignForm(b,target);
  else if(page==='home')html+=(canManage()&&!guest&&!readOnly()&&!chargePolicy(b)?'<p>برای صدور شارژ، روش محاسبه را ذخیره کنید. '+button('charge_settings','تنظیم روش محاسبه')+'</p>':'')+dashboardView(b);
  else if(page==='agenda')html+=agendaView(b);
  else if(page==='dashboard_month'&&canManage())html+=dashboardMonthView(b,target);
  else if(page==='unit_statement'&&canManage())html+=unitStatement(b,target)+button('unit_statement_detail','ریز دریافت و پیش‌پرداخت در بازه',target);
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
   const summary=dashboardMetrics(b.events);
   html+='<dl class="ideal-finance-metrics" aria-label="خلاصه صورتحساب‌ها">'+[['مبلغ اصلاح‌شده',summary.gross],['دریافت خالص',summary.paid],['اعتبار مصرفی',summary.credit],['مانده بدهی',summary.due]].map(([label,amount])=>'<div><dt>'+label+'</dt><dd>'+money(amount)+'</dd></div>').join('')+'</dl>';
   html+=rentalCreditView(b);
   html+='<section class="ideal-record-grid" aria-label="فهرست صورتحساب‌ها">'+
    (invoices.slice().reverse().map(invoice=>
     '<div class="ideal-invoice-entry">'+card(invoice)+
     (!guest&&!canManage()&&config.payCharge&&left(invoice)>0?onlinePaymentForm('charge',left(invoice),invoice.id):'')+'</div>'
    ).join('')||'<p>هنوز صورتحساب ندارید.</p>')+'</section>';
  }
  else if(page==='units_bulk'&&canManage()&&!readOnly()){
   html+=button('unit_template','دانلود نمونه Excel')+'<form data-unit-import><label>طبقه<select name="floor" required>'+b.floors.map(f=>'<option value="'+esc(f.id)+'">'+esc(f.name)+'</option>').join('')+'</select></label>'+
    '<label>فایل Excel یا CSV<input type="file" name="unit_file" accept=".xlsx,.csv,.tsv,.txt"></label><label>یا کپی ستون‌ها از Excel<textarea name="rows" maxlength="30000" rows="8"></textarea></label>'+
    '<p>ترتیب ستون‌ها: '+unitHeaders.join('، ')+'؛ فقط شماره و متراژ اجباری است. حداکثر ۱۰۰ ردیف.</p><button type="button" data-page="unit_import_preview">پیش‌نمایش واحدها</button><p role="status" data-unit-import-status></p><section data-unit-import-result></section><button type="submit" disabled>تأیید ثبت گروهی واحدها</button></form>';
  }
  else if(page==='building_save'&&canManage())html+=propertyForm(page,b,[])+button('units','بازگشت به واحدها');
  else if(['floor_save','unit_save'].includes(page)&&canManage()){
   const entries=page==='floor_save'?b.floors:b.units;
   html+=propertyForm(page,entries?.find(item=>item.id===target),b.floors||[]);
  }
  else if(page==='units')html+=unitDirectoryFilters(b)+'<section data-directory-list class="ideal-record-grid" aria-label="واحدهای ساختمان"></section><div class="ideal-ledger-pagination" data-directory-pager hidden><button type="button" data-page="directory_prev">صفحه قبل</button><span data-directory-page role="status"></span><button type="button" data-page="directory_next">صفحه بعد</button></div>';
  else if(page==='unit_statement_detail'&&canManage()){
   if(ledgerStatementReturn)html+=button('ledger_statement_return','بازگشت به گردش صندوق');
   html+=unitStatementView(b,invoices,target,statementPeriod,statementRange);
  }
  else if(page==='unit_statement_print'&&canManage()){
   const selected=propertyIndex(b).byUnit.get(target);
   if(selected)html+=printUnitStatement(b,selected,statementPeriod,statementRange)+button('download_pdf','دانلود PDF کارت حساب')+button('paper','چاپ یا ذخیره PDF کارت حساب')+button('unit_statement_back','بازگشت به کارت حساب');
  }
  else if(page==='finance'&&canManage())html+='<div tabindex="-1" data-compact-origin="finance">'+financeView(b)+'</div>';
  else if(page==='recurring'&&canManage())html+='<div tabindex="-1" data-compact-origin="recurring">'+recurringView(b)+'</div>';
  else if(page==='recurring_save'&&canManage())html+=recurringForm(b);
  else if(['budget_save','purchase_doc','sale_doc'].includes(page)&&canManage())html+=financeForm(b,page);
  else if(page==='meters'&&canManage())html+='<div tabindex="-1" data-compact-origin="meters">'+meterView(b)+'</div>';
  else if(['meter_create','meter_read','meter_replace','meter_bill'].includes(page)&&canManage())html+=meterForm(b,page,target);
  else if(page==='notifications')html+=notificationView(b);
  else if(page==='debt_reminder'&&canManage())html+=debtReminderForm(b);
  else if(page==='messages')html+='<section data-message-list>'+messageView(b)+'</section>';
  else if(page==='message_thread')html+=messageThread(b,target);
  else if(page==='spaces')html+='<section tabindex="-1" data-compact-origin="spaces">'+spaceView(b)+'</section>';
  else if(page==='space_book'||(page==='space_save'&&canManage()))html+=spaceForm(b,page,target);
  else if(page==='rentals')html+='<section tabindex="-1" data-compact-origin="rentals">'+rentalView(b)+'</section>';
  else if(page==='rental_request'||(page==='rental_asset'&&canManage()))html+=rentalForm(b,page);
  else if(page==='funds'&&canManage())html+=fundView(b);
  else if(page==='fund_reconcile'&&canManage())html+=fundReconcileForm(b);
  else if(page==='bank_compare'&&canManage())html+=bankCompareForm(b);
  else if(['fund_create','fund_transfer'].includes(page)&&canManage())html+=fundForm(b,page);
  else if(page==='checks'&&canManage())html+=checkView(b);
  else if(page==='check_create'&&canManage())html+=checkForm(b,invoices);
  else if(page==='ledger')html+=ledgerView(b,invoices,cash);
  else if(page==='cash_documents'&&canManage())html+=ledgerView(b,invoices,cash,true);
  else if(page==='receipt_history'&&canManage())html+=cashLedgerView(b,invoices,cash);
  else if(page==='charge_settings'&&canManage())html+=chargeSettingsForm(b);
  else if(page==='charge_batch'&&canManage())html+=chargeForm(b);
  else if(page==='repair')html+=b.units.length?form(b,invoices,target):'<p>واحدی در دسترس نیست.</p>';
  else if(page==='repairs'){
   if(canManage())html+='<section tabindex="-1" data-compact-origin="repairs">'+equipmentView(b)+'</section>';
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
  else if(page==='manager'&&central())html+='<form><p>'+esc(b.name)+' · مدیر فعلی '+esc(b.app_manager||'تعیین نشده')+'</p>'+accountFields()+'<button>'+(b.app_manager?'انتقال مدیریت':'تعیین مدیر')+'</button></form>'+ (b.manager_history||[]).slice().reverse().map(h=>'<p>'+esc(jalaliDisplay(h.at.slice(0,10)))+' · از '+esc(h.previous||'بدون مدیر')+' به '+esc(h.next)+'</p>').join('');
  else if(page==='membership'&&canManage())html+=membershipForm(b,target);
  else if(canManage()&&(!settlementPages.includes(page)||central()))html+=form(b,invoices,target);
 }
 if(readOnly())html+='<p id="ideal-membership-readonly" role="status" aria-label="وضعیت عضویت">اطلاعات ساختمان قابل مشاهده است. مالک و ساکن می‌توانند رسید پرداخت خود را ارسال کنند و رأی بدهند. برای سایر تغییرات، عضویت را تمدید کنید.</p>';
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
  html+='<section data-property-setup>'+propertySetupMarkup(b)+'</section>';
 }
 if(b&&page==='units'&&canManage()&&!guest)html+=blockAdminView(b);
 if(b&&page==='units'&&canManage())html+=button('membership','مدیریت دسترسی واحد');
 if(b&&page==='units'&&config.central&&!guest)html+='<p>مدیر ساختمان: '+esc(b.app_manager||'تعیین نشده')+'</p>'+button('manager','تعیین مدیر ساختمان')+(b.app_manager?'<p>مدیران دیگر: '+esc((b.additional_managers||[]).join('، ')||'ندارد')+'</p>'+button('manager_access','مدیریت دسترسی مدیران'):'');
 root.innerHTML=html+'<p role="alert" aria-live="assertive"></p>'+(b&&page!=='building_create'?mobileNav():'');
 if(pendingLedgerModel){
  const ledger=root.querySelector('.ideal-ledger');
  if(ledger)ledgerModels.set(ledger,pendingLedgerModel);
  pendingLedgerModel=null;
 }
 if(page==='units')filterUnitDirectory();
 enhanceDateFields();
 root.querySelector('nav [data-page="'+page+'"]')?.setAttribute('aria-current','page');
 if(page==='receipt_history'&&target&&canManage()){
  const selector=root.querySelector('[data-ledger-unit-filter]');
  if(selector&&Array.from(selector.options).some(option=>option.value===target)){
   selector.value=target;
   applyLedgerFilters(selector.closest('[data-cash-ledger]'));
  }
 }
 root.querySelector('form input')?.focus();
}
function accountFields(){return '<label>شماره موبایل<input required name="member" type="tel"></label><label>نام کاربر جدید<input name="name"></label>'}
function accountButton(){return guest||config.profile?button('account_profile','حساب کاربری'):'';}
function renderAccountProfile(data=null,loading=false){
 const fields=data?'<form data-account-profile novalidate><label>نام و نام خانوادگی<input name="name" autocomplete="name" maxlength="80" required value="'+esc(data.name)+'"></label>'+
  '<label>شماره موبایل ورود<input name="phone" type="tel" dir="ltr" value="'+esc(String(data.phone).replace(/[0-9]/g,n=>'۰۱۲۳۴۵۶۷۸۹'[Number(n)]))+'" readonly aria-describedby="ideal-profile-phone-note"></label>'+
  '<p id="ideal-profile-phone-note" class="ideal-muted">شماره موبایل شناسه ورود شماست و در این صفحه تغییر نمی‌کند.</p><button class="ideal-profile-primary" type="submit">ذخیره تغییرات</button></form>':
  '<p>'+(loading?'در حال دریافت اطلاعات حساب…':'اطلاعات حساب دریافت نشد.')+'</p>'+(loading?'':button('account_profile','تلاش مجدد'));
 root.innerHTML='<section class="ideal-login ideal-account-profile" aria-labelledby="ideal-profile-title"><h1 id="ideal-profile-title" tabindex="-1">حساب کاربری</h1>'+
  (guest?'<p class="ideal-guest-notice">حالت مهمان؛ اطلاعات نمونه و بدون امکان ذخیره.</p>':'')+fields+
  '<p role="alert" id="ideal-profile-status"></p><div class="ideal-login-actions">'+button('account_back',current()?'بازگشت به داشبورد':'بازگشت')+
  (guest?button('switch','خروج از مهمان'):config.signout?button('signout','خروج از حساب'):'')+'</div>'+
  (!guest&&config.privacyRequest?button('privacy_request','درخواست حذف داده‌های حساب'):'')+privacyPolicyLink()+'</section>';
 root.querySelector('#ideal-profile-title').focus();
}
async function accountApi(body){
 const res=await networkFetch(config.profile,{method:body?'POST':'GET',cache:'no-store',credentials:'same-origin',headers:{'X-Ideal-App':'1','Content-Type':'application/json'},body:body?JSON.stringify(body):undefined});
 const data=await res.json().catch(()=>null);
 if(!res.ok)throw Object.assign(Error(data?.message||'ارتباط برقرار نشد. دوباره امتحان کنید.'),{httpStatus:res.status});
 if(typeof data?.name!=='string'||!/^09[0-9]{9}$/.test(data?.phone))throw Error('پاسخ حساب کاربری نامعتبر است.');
 return data;
}
async function openAccountProfile(){
 if(!guest&&!config.profile)return;
 page='account_profile';pendingLedgerWrite=null;chargeDraft=null;
 if(guest){renderAccountProfile({name:'آقای فلاحی',phone:'09000000000'});return;}
 busy=true;renderAccountProfile(null,true);
 try{const data=await accountApi();config.name=data.name;renderAccountProfile(data);}
 catch(err){if(!workspaceAccessLost(err)){renderAccountProfile();error(err);}}
 finally{busy=false;}
}
async function saveAccountProfile(form){
 if(page!=='account_profile')return;
 if(guest){renderAccountProfile({name:'آقای فلاحی',phone:'09000000000'});error(Error(guestWriteMessage));return;}
 if(!config.profile)return;
 const field=form.elements.name,name=field.value.trim();
 if(!name||Array.from(name).length>80){field.setAttribute('aria-invalid','true');field.setAttribute('aria-describedby','ideal-profile-status');field.focus();error(Error('نام باید بین ۱ تا ۸۰ نویسه باشد.'));return;}
 const submit=form.querySelector('button[type=submit]');
 busy=true;submit.disabled=true;form.setAttribute('aria-busy','true');
 formProgress(form,submit,'در حال ذخیرهٔ اطلاعات حساب… لطفاً منتظر بمانید.');
 try{
  const data=await accountApi({name});config.name=data.name;
  await formSuccess(form,submit);
  renderAccountProfile(data);
  const status=root.querySelector('#ideal-profile-status');status.dataset.formStatus='success';status.textContent='نام حساب ذخیره شد.';
 }catch(err){if(!workspaceAccessLost(err)&&!reportFormConnection(form,err,submit))error(err);}
 finally{clearFormLoading(form);busy=false;submit.disabled=false;form.removeAttribute('aria-busy');}
}
async function backFromAccountProfile(){
 if(page!=='account_profile')return;
 const building=current()?.id;
 if(guest){page='home';if(building)renderEntry();else renderBuildingPicker();return;}
 busy=true;
 try{
  const data=await api();
  if(building){if(adoptWorkspace(data,building)){page='home';renderEntry();focusWorkspaceHeading();}}
  else{buildings=data;page='home';index=data.length?-1:0;if(data.length)renderBuildingPicker();else renderEntry();}
 }catch(err){if(!workspaceAccessLost(err))error(err);}
 finally{busy=false;}
}
function forgetAccount(){
 clearWorkspaceContext();clearTimeout(repeatTimer);otpDetails=null;signup=false;leftGuest=false;
 for(const key of ['url','profile','name','privacyRequest','payUrl'])delete config[key];
 config.payService=false;config.payCharge=false;
}
async function signOutAccount(btn){
 if(guest||!config.signout)return;
 if(isOffline()){error(Error('اینترنت قطع است. خروج از حساب هنوز انجام نشده است.'));return;}
 busy=true;btn.disabled=true;
 try{
  await authRequest(config.signout,{});
  forgetAccount();
  landing();root.querySelector('[name=phone]')?.focus();error(Error('از حساب خارج شدید.'));
 }catch(err){if(err.httpStatus===401){forgetAccount();landing();root.querySelector('[name=phone]')?.focus();error(Error('نشست شما پایان یافته است.'));}else error(err.networkUnavailable?Error('خروج تأیید نشد. دوباره تلاش کنید.'):err);}
 finally{busy=false;btn.disabled=false;}
}
async function authRequest(url,body){
 const result=await networkFetch(url,{method:'POST',credentials:'same-origin',headers:{'X-Ideal-App':'1','Content-Type':'application/json'},body:JSON.stringify(body)});
 if(!result.ok){
  const payload=await result.json().catch(()=>null);
  throw Object.assign(Error(typeof payload?.message==='string'&&payload.message?payload.message:'ارتباط برقرار نشد. دوباره امتحان کنید.'),{httpStatus:result.status,code:payload?.code});
 }

}
function error(e){const alert=root.querySelector('[role=alert]');if(alert){if(alert.dataset)delete alert.dataset.formStatus;alert.textContent=e.message||'عملیات ناموفق بود.';alert.scrollIntoView?.({block:'nearest'});}}
function clearWorkspaceContext(){
 destroyWorkspaceDialog(false);
 checkReminderMemory.clear();
 buildings=[];index=-1;page='home';agendaOffset=0;chartSpan=6;chargeDraft=null;pendingLedgerWrite=null;buildingRoleFilter='';rolePickerFlow=false;activeView=null;workspaceBuildingCount=0;
}
function workspaceAccessLost(err,registered=false){
 if(guest||![401,403].includes(err?.httpStatus))return false;
 clearWorkspaceContext();
 if(err.code==='ideal_view_scope'){
  root.innerHTML='<section class="ideal-login">'+button('role_picker','بازخوانی نقش‌ها')+(config.signout?button('signout','خروج از حساب'):'')+'</section><p role="alert"></p>';
  error(Error('نقش انتخاب‌شده دیگر تأیید نمی‌شود. نقش مجاز را دوباره انتخاب کنید.'));return true;
 }
 if(err.httpStatus===401&&!config.central)forgetAccount();
 otpDetails=null;signup=false;
 if(config.requestCode)landing();
 else root.innerHTML='<p role="alert"></p>'+button('retry','بازخوانی دسترسی')+button('switch','ورود مهمان');
 error(Error((registered?'ثبت شد. ':'')+(err.httpStatus===401?'دسترسی به حساب تأیید نشد؛ نشست شما پایان یافته است. دوباره وارد شوید.':'دسترسی به حساب تأیید نشد. دوباره وارد شوید.')));
 return true;
}
function adoptWorkspace(data,buildingId,registered=false){
 if(!Array.isArray(data))throw Error('پاسخ اطلاعات ساختمان نامعتبر است.');
 const previous=current();
 const before=previous?.id===buildingId?buildingAccessFingerprint(previous):null;
 buildings=data;index=buildings.findIndex(b=>b.id===buildingId);
 if(index>=0&&(!before||before===buildingAccessFingerprint(current())))return true;
 page='home';agendaOffset=0;chartSpan=6;chargeDraft=null;pendingLedgerWrite=null;
 if(index<0&&buildings.length)renderBuildingPicker();
 else {render();focusWorkspaceHeading();}
 error(Error((registered?'ثبت شد. ':'')+(index<0?(buildings.length?'دسترسی به ساختمان قبلی دیگر برقرار نیست. ساختمان مجاز را انتخاب کنید.':'هیچ ساختمان مجازی در دسترس نیست.'):'نقش شما در این ساختمان تغییر کرده است. صفحهٔ اصلی به‌روز شد.')));
 return false;
}
async function refreshDashboard(btn){
 if(guest||page!=='home'||!current())return;
 const status=root.querySelector('[data-dashboard-refresh-status]');
 if(!status)return;
 if(isOffline()){status.textContent='اینترنت قطع است. اطلاعات نمایش‌داده‌شده آخرین اطلاعات دریافت‌شده است.';return;}
 const id=current().id;
 busy=true;btn.disabled=true;status.textContent='در حال به‌روزرسانی اطلاعات…';
 try{
  const fresh=await api();
  if(adoptWorkspace(fresh,id)){
   render();root.querySelector('[data-dashboard-refresh-status]').textContent='اطلاعات داشبورد به‌روز شد.';
   root.querySelector('[data-page=dashboard_refresh]')?.focus();
  }
 }catch(err){
  if(!workspaceAccessLost(err))status.textContent='به‌روزرسانی انجام نشد. اطلاعات قبلی نمایش داده می‌شود. دوباره تلاش کنید.';
 }finally{busy=false;btn.disabled=false;}
}
async function load(){
 activeView=null;workspaceBuildingCount=0;ledgerStatementReturn=null;
 if(!guest&&config.requestCode&&inviteToken){landing();return}
 if(!guest&&!config.url){landing();return}
 busy=true;
 root.innerHTML='<p>در حال دریافت اطلاعات…</p>';
 try{
  const data=guest?sample():await api();if(!Array.isArray(data))throw Error('پاسخ دریافت اطلاعات معتبر نیست.');buildings=data;workspaceBuildingCount=buildings.length;
  page=!guest&&new URLSearchParams(location.search).has('payment_result')?'receipts':'home';
  const ask=buildings.length>1||(!guest&&!config.central&&buildings.some(b=>(b.view_roles||[]).length>1));
  index=ask?-1:0;
  if(ask)renderBuildingPicker();else renderEntry();
 }
 catch(e){if(!workspaceAccessLost(e)){root.innerHTML='<p role="alert"></p>'+button('retry','تلاش مجدد')+button('switch','ورود مهمان');error(e)}}
 finally{busy=false}
}
// A lost response is not proof of failure. Re-read the same building before
// telling the manager to retry, without ever issuing a second POST here.
let pendingLedgerWrite=null;
const uncertainForms=new WeakSet();
const confirmedForms=new WeakMap();
const formSubmitter=(form,submitter)=>submitter?.form===form?submitter:form?.querySelector('button:not([type]),button[type=submit],input[type=submit]');
const formConnectionMessage=(uncertain=false,expense=false)=>uncertain
 ?'ارتباط اینترنت قطع یا ناپایدار است. نتیجهٔ ثبت مشخص نیست؛ هنوز ثبت '+(expense?'هزینه':'اطلاعات')+' تأیید نشده است. اطلاعات فرم محفوظ است. پس از اتصال، لطفاً دوباره سعی کنید.'
 :'اینترنت قطع است. '+(expense?'هزینه هنوز ثبت نشده است.':'اطلاعات هنوز ثبت نشده است.')+' اطلاعات فرم محفوظ است. پس از اتصال، لطفاً دوباره سعی کنید.';
const isOffline=()=>globalThis.navigator?.onLine===false;
const connectionFailure=err=>!err?.httpStatus&&(err?.formConnectionNotice||err?.networkUnavailable||isOffline());
const formConnectionError=uncertain=>Object.assign(Error(formConnectionMessage(uncertain)),{formConnectionNotice:true,uncertain});
function showFormStatus(form,message,kind='connection',submitter=null){
 if(!form?.isConnected)return false;
 const button=formSubmitter(form,submitter);
 if(!button)return false;
 let notice=form.querySelector('[data-form-status]');
 if(!notice){notice=document.createElement('p');notice.setAttribute('role','status');notice.setAttribute('aria-live','polite');}
 if(notice.previousElementSibling!==button)button.after(notice);
 notice.dataset.formStatus=kind;
 const alert=root.querySelector('[role=alert]');
 if(alert){alert.textContent='';delete alert.dataset.formStatus;}
 notice.textContent=message;
 if(message)notice.scrollIntoView?.({block:'nearest'});
 return true;
}
function offlineForm(form,submitter){
 if(guest||!isOffline())return false;
 const confirmed=confirmedForms.has(form);
 return showFormStatus(form,confirmed?'اطلاعات شما ثبت شد. اینترنت قطع است؛ پس از اتصال برای ادامه دوباره سعی کنید.':formConnectionMessage(uncertainForms.has(form)||!!pendingLedgerWrite&&pendingLedgerWrite.id===requestId,form.matches('[data-expense-form]')),confirmed?'success':'connection',submitter);
}
function reportFormConnection(form,err,submitter,uncertain=true){
 if(!form||!connectionFailure(err))return false;
 const unknown=err?.formConnectionNotice?err.uncertain:uncertain;
 if(unknown)uncertainForms.add(form);
 return showFormStatus(form,formConnectionMessage(unknown,form.matches('[data-expense-form]')),'connection',submitter);
}
function formProgress(form,submitter,message='در حال ثبت اطلاعات… لطفاً منتظر بمانید.'){
 if(!showFormStatus(form,message,'loading',submitter)){
  const status=root.querySelector('[role=alert]');if(status)status.textContent=message;
 }
}
function clearFormLoading(form){
 const notice=form?.querySelector('[data-form-status=loading]');
 if(notice)notice.textContent='';
}
async function formSuccess(form,submitter,message='اطلاعات شما ثبت شد.'){
 if(showFormStatus(form,message,'success',submitter))await new Promise(resolve=>setTimeout(resolve,500));
}
async function saveWorkspaceEntry(entry){
 const sameForm=!!pendingLedgerWrite&&pendingLedgerWrite.id===entry.id;
 if(isOffline())throw formConnectionError(sameForm);
 if(entry.type==='receipt_batch_issue')return saveReceiptBatchEntry(entry);
 const editorWrite=compactEditors.has(entry.type)&&(canManage()||sharedCompactEditor(entry.type));
 const managerReceipt=canManage()&&['print_profile_save','charge_settings_save','receipt_approve','receipt_reject','fund_reconcile','fund_create','fund_transfer','check_create','check_clear','check_return','notice_read','message_read','membership','tenancy_change'].includes(entry.type);
 if(editorWrite||managerReceipt||['building_create','building_save','floor_save','unit_save','units_bulk','message_send'].includes(entry.type)){
  const fingerprint=JSON.stringify(entry);
  if(sameForm&&pendingLedgerWrite.fingerprint!==fingerprint)throw Error('ابتدا وضعیت ثبت قبلی را بررسی کنید.');
  if(!sameForm){
   try{
    const saved=await api(entry);
    if(saved?.saved!==true||(entry.type==='building_create'&&saved.id!==entry.id))throw Error('پاسخ ثبت تأیید نشد.');
    if(!editorWrite)return {saved,workspace:null};
    pendingLedgerWrite={id:entry.id,fingerprint};
   }
   catch(err){
    if(err.httpStatus&&err.httpStatus<500&&err.httpStatus!==409)throw err;
    pendingLedgerWrite={id:entry.id,fingerprint};
   }
  }
  if(isOffline())throw formConnectionError(true);
  let workspace;
  try{workspace=await api();}catch(err){
   if([401,403].includes(err.httpStatus))throw err;
   throw formConnectionError(true);
  }
  const building=Array.isArray(workspace)?workspace.find(b=>b.id===(entry.type==='building_create'?entry.id:entry.building)):null;
  const receipt=editorWrite
   ?compactEditorReceipt(building,entry.type,entry.id,entry.target)
   :entry.type==='message_send'
   ?building?.messages?.find(thread=>thread.id===entry.target)?.messages?.find(m=>m.id===entry.id&&m.body===entry.body.trim()&&m.side===(canManage()?'manager':'member'))
   :building?.structure_receipts?.find(r=>r.id===entry.id&&r.type===entry.type&&r.target===(entry.target||entry.id));
  if(!receipt)throw Error('ثبت هنوز تأیید نشده است؛ برای جلوگیری از ثبت تکراری، وضعیت اطلاعات را بررسی کنید.');
  pendingLedgerWrite=null;
  return {saved:{saved:true,id:entry.id,recovered:true},workspace};
 }
 if(!['invoice','payment','expense','advance_deposit','unit_payout','block_register','block_assign','block_payment','block_expense','block_topup','block_topup_request'].includes(entry.type)){
  // Without a type-specific reconciliation contract, never replay an ambiguous write.
  if(sameForm)throw Error('نتیجهٔ ثبت قبلی نامشخص است. برای جلوگیری از ثبت تکراری، ابتدا وضعیت اطلاعات را بررسی کنید.');
  try{
   const saved=await api(entry);
   if(['message_read','notice_read','receipt_approve','receipt_reject'].includes(entry.type)&&saved?.saved!==true)throw Error('پاسخ ثبت تأیید نشد.');
   return {saved,workspace:null};
  }
  catch(err){
   if(err.httpStatus&&err.httpStatus<500&&err.httpStatus!==409)throw err;
   pendingLedgerWrite={id:entry.id,fingerprint:JSON.stringify(entry)};
   if(connectionFailure(err))throw formConnectionError(true);
   throw Error('نتیجهٔ ثبت مشخص نیست؛ برای جلوگیری از ثبت تکراری، وضعیت اطلاعات را بررسی کنید.');
  }
 }
 const fingerprint=JSON.stringify(entry);
 if(sameForm&&pendingLedgerWrite.fingerprint!==fingerprint)throw Error('نتیجهٔ ثبت قبلی هنوز مشخص نیست. در همین فرم با اطلاعات قبلی دوباره تلاش کنید یا دفتر مالی را بررسی کنید.');
 try{
  const saved=await api(entry);
  pendingLedgerWrite=null;
  return {saved,workspace:null};
 }
 catch(err){
  if(err.httpStatus&&err.httpStatus<500&&err.httpStatus!==409)throw err;
  pendingLedgerWrite={id:entry.id,fingerprint};
  if(isOffline())throw formConnectionError(true);
  let workspace;
  try{workspace=await api();}catch(readError){
   if([401,403].includes(readError.httpStatus))throw readError;
   if(connectionFailure(err)||connectionFailure(readError))throw formConnectionError(true);
   throw Error('نتیجهٔ ثبت مشخص نیست. وقتی اینترنت وصل شد، از همین فرم دوباره تلاش کنید.');
  }
  const building=Array.isArray(workspace)?workspace.find(b=>b.id===entry.building):null;
  if(!building)throw Error('نتیجهٔ ثبت مشخص نیست؛ برای بررسی، دسترسی به همین ساختمان لازم است.');
  const document=building.events?.find(e=>e.id===entry.id);
  if(!document){
   if(err.httpStatus===409)throw err;
   if(connectionFailure(err))throw formConnectionError(true);
   throw Error('ثبت این سند هنوز تأیید نشده. از همین فرم دوباره تلاش کنید.');
  }
  if(entry.type.startsWith('block_')){
   const scope=(entry.type==='block_register'?entry.id:entry.block_id);
   const matches=document.block_action===entry.type&&document.block_id===scope&&
    (entry.amount===undefined||document.amount===entry.amount)&&
    (entry.type!=='block_payment'||(document.target===entry.target&&document.method===entry.method&&document.reference===(entry.reference||'')))&&
    (entry.type!=='block_expense'||(document.title===entry.title.trim()&&!!document.has_image===!!entry.image))&&
    (entry.type!=='block_topup_request'||document.title===entry.title.trim())&&
    (entry.type!=='block_assign'||document.manager===entry.member)&&
    (entry.type!=='block_register'||document.title==='تنخواه بلوک '+entry.title.trim());
   if(!matches)throw Error('اطلاعات ثبت قبلی متفاوت است؛ گردش بلوک را بررسی کنید.');
   pendingLedgerWrite=null;return {saved:{saved:true},workspace};
  }
  const fields={invoice:['unit','role','title'],payment:['target','method','reference','fund','title'],expense:['title','fund','category','equipment_id'],advance_deposit:['unit','role','fund','method','reference','title'],unit_payout:['unit','role','tenancy','fund','method','reference','title','party','category','on','payout_kind']}[entry.type];
  const matches=document.type===(entry.type==='unit_payout'?'expense':entry.type)&&document.amount===entry.amount&&fields.every(key=>key==='title'?(document[key]??'')===(entry[key]??'').trim():(document[key]??'')===(entry[key]??''))
   &&(!['expense','advance_deposit','unit_payout'].includes(entry.type)||!!document.has_image===!!entry.image);
  if(!matches)throw Error('سند قبلی با همین شناسه ثبت شده، اما با اطلاعات فعلی فرق دارد. قبل از ثبت سند جدید، دفتر مالی را بررسی کنید.');
  pendingLedgerWrite=null;
  return {saved:{saved:true},workspace};
 }
}
async function saveReceiptBatchEntry(entry){
 const fingerprint=JSON.stringify(entry);
 if(pendingLedgerWrite?.id===entry.id&&pendingLedgerWrite.fingerprint!==fingerprint)throw Error('نتیجهٔ بسته قبلی نامشخص است؛ ابتدا همان بسته را بررسی کنید.');
 try{
  const saved=await api(entry);pendingLedgerWrite=null;return {saved,workspace:null};
 }catch(err){
  if(err.httpStatus&&err.httpStatus<500){pendingLedgerWrite=null;throw err;}
  pendingLedgerWrite={id:entry.id,fingerprint};
  if(isOffline())throw formConnectionError(true);
  let workspace;
  try{workspace=await api();}catch(readError){
   if([401,403].includes(readError.httpStatus))throw readError;
   throw formConnectionError(true);
  }
  const building=Array.isArray(workspace)?workspace.find(b=>b.id===entry.building):null;
  const posted=building?.events?.filter(e=>e.receipt_batch_id===entry.id)||[];
  if(posted.length!==entry.rows.length||!entry.rows.every((row,i)=>posted[i]?.type==='payment'&&posted[i].fund===entry.fund&&Object.entries(row).every(([k,v])=>posted[i][k]===v)))throw formConnectionError(true);
  pendingLedgerWrite=null;
  return {saved:{saved:true},workspace};
 }
}
async function saveButtonAction(btn,event){
 if(busy||btn.disabled)return;
 if(guest)return save(event);
 let status=btn.nextElementSibling;
 if(!status?.matches('[data-action-status]')){
  status=document.createElement('span');
  status.dataset.actionStatus='';
  status.setAttribute('role','status');
  btn.after(status);
 }
 if(isOffline()){
  status.textContent='اینترنت قطع است. بعد از اتصال دوباره دکمه را بزنید.';
  return;
 }
 btn.disabled=true;
 btn.setAttribute('aria-busy','true');
 status.textContent='در حال ثبت و دریافت تأیید…';
 try{await save(event);}
 finally{
  btn.disabled=false;
  btn.removeAttribute('aria-busy');
  status.remove();
 }
}
async function save(e,form=null,submitter=null){
 if(busy)return;
 if(guest){
  if(workspaceDialog?.dialog.contains(form)){showFormStatus(form,guestWriteMessage,'connection',submitter);return;}
  page='home';render();
  root.querySelector('[role=alert]').textContent=guestWriteMessage;
  return;
 }
 busy=true;
 const activeForm=form;
 if(activeForm)showFormStatus(activeForm,'','connection',submitter);
 const submitters=Array.from(activeForm?.querySelectorAll('button:not([type]),button[type=submit]')||[]).filter(btn=>!btn.disabled);
 activeForm?.setAttribute('aria-busy','true');
 submitters.forEach(btn=>{btn.disabled=true;});
 formProgress(activeForm,submitter);
 try{
  const b=current();
  if(e.type!=='import'){
   e.id=requestId;
   if(e.type!=='building_create'){
    if(readOnly()&&!expiredWriteAllowed(e.type))throw Error('برای ثبت تغییرات، عضویت را تمدید کنید.');
    e.building=b.id;
   }
   if(['fund_create','fund_transfer','check_create'].includes(e.type)){
    const raw=String(e.amount??'').trim();
    if(!/^[0-9۰-۹٠-٩]+$/.test(raw)&&!(/^[0-9۰-۹٠-٩]{1,3}([,٬])[0-9۰-۹٠-٩]{3}(?:\1[0-9۰-۹٠-٩]{3})*$/.test(raw)))throw Error('مبلغ نامعتبر است');
    const funds=fundState(b);
    if(e.type==='check_create'){
     e.reference=String(e.reference??'').trim();e.bank=String(e.bank??'').trim();
     if(!e.reference||!e.bank||!['received','issued'].includes(e.direction)||!funds.has(e.fund))throw Error('اطلاعات چک نامعتبر است.');
     if(e.direction==='issued'||!e.target)delete e.target;
     else if(!b.events.some(x=>x.type==='invoice'&&x.id===e.target&&left(x)>0))throw Error('صورتحساب باز مرتبط را انتخاب کنید.');
     if(pendingLedgerWrite?.id!==e.id&&Array.from(checkState(b.events).values()).some(c=>c.direction===e.direction&&c.reference===e.reference&&c.bank===e.bank))throw Error('چک تکراری است.');
    }
    if(e.type==='fund_transfer'&&(!funds.has(e.from)||!funds.has(e.to)||e.from===e.to))throw Error('صندوق مبدأ و مقصد باید متفاوت و معتبر باشند.');
    if(e.type==='fund_create'){
     e.title=String(e.title??'').trim();
     if(!e.title||!['cash','bank'].includes(e.kind))throw Error('نام یا نوع صندوق نامعتبر است.');
     if(pendingLedgerWrite?.id!==e.id&&Array.from(funds.values()).some(f=>f.title===e.title))throw Error('نام صندوق تکراری است.');
    }
   }
   if(e.amount!==undefined){
    e.amount=Number(digits(e.amount));
    if(!Number.isSafeInteger(e.amount)||e.amount<(['fund_create','budget_save'].includes(e.type)?0:1)||e.amount>1e12)throw Error('مبلغ نامعتبر است');
   }
   if(e.title!==undefined&&!e.title.trim()&&!['fund_transfer','check_create','payment','advance_deposit'].includes(e.type))throw Error('عنوان را وارد کنید');
   if(['payment','collected_payment'].includes(e.type)){
    const invoice=b.events.find(x=>x.id===e.target&&x.type==='invoice');
    if(!invoice||left(invoice)<=0)throw Error('صورتحساب باز را انتخاب کنید.');
    if(e.type==='payment')e.title=(e.title||'').trim();
    if(e.amount>left(invoice))throw Error('مبلغ بیشتر از مانده است');
    e.reference=e.method==='bank'?digits(e.reference.trim()):'';
    if(e.method==='bank'&&!e.reference)throw Error('رهگیری لازم است');
    if(e.reference&&b.events.some(x=>x.reference===e.reference))throw Error('رهگیری تکراری است');
   }
  }
  if(!canManage()&&!((b?.block_scope)&&['block_payment','block_expense','block_topup_request'].includes(e.type))&&!['building_create','poll_vote','repair','rental_request','space_book','space_cancel','message_send','message_read','notice_read','notice_preference','receipt_submit'].includes(e.type)&&!(e.type==='staff_done'&&staffRoles().includes('technician'))&&!(e.type==='guard_arrival'&&staffRoles().includes('guard')))throw Error('دسترسی به این عملیات ندارید');
  if(e.type==='equipment_service'&&(e.on>tehranIsoDate()||e.next_service<=e.on))throw Error('تاریخ انجام نباید در آینده باشد و موعد بعدی باید پس از آن باشد.');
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
  if(e.type==='manager'&&central()&&b.app_manager){
   if(!/^09\d{9}$/.test(e.member)||e.member===b.app_manager)throw Error('شمارهٔ مدیر جدید معتبر و متفاوت باشد.');
   if(!window.confirm('مدیریت '+b.name+' از '+b.app_manager+' به '+e.member+' منتقل شود؟ دسترسی مدیریتی قبلی لغو می‌شود.'))return;
   e.expected_manager=b.app_manager;e.manager_revision=b.manager_revision||'';e.confirmed=true;
  }
  if(e.type==='settlement_account')e.iban=digits(e.iban).replace(/\s/g,'').toUpperCase();
  if(['membership','manager_access'].includes(e.type))e.grant=e.grant==='yes';
  if(e.type==='units_bulk'){
   if(!Array.isArray(e.rows))throw Error('ابتدا پیش‌نمایش واحدها را تأیید کنید.');
   delete e.unit_file;
  }
  if(e.type==='unit_save'){
   e.area=Number(digits(e.area));
   if(e.occupants?.trim()){e.occupants=Number(digits(e.occupants));if(!Number.isInteger(e.occupants)||e.occupants<0||e.occupants>1000)throw Error('تعداد ساکنان نامعتبر است');}
   else delete e.occupants;
   for(const key of ['parking','storage']){if(e[key]?.trim()){const n=digits(e[key].trim());if(!/^\d+$/.test(n)||Number(n)>1000)throw Error('تعداد پارکینگ یا انباری نامعتبر است.');e[key]=Number(n);}else delete e[key];}
   if(e.default_charge!==undefined){const raw=digits(e.default_charge.trim());e.default_charge=raw===''?'':Number(raw);if(e.default_charge!==''&&(!/^\d+$/.test(raw)||!Number.isSafeInteger(e.default_charge)||e.default_charge>1e12))throw Error('شارژ پیشنهادی نامعتبر است.');}
   for(const key of ['owner_phone','tenant_phone'])if(e[key])e[key]=digits(e[key].trim());
  }
  if(e.type==='installment_save'){
   e.rows=e.installments.trim().split(/\r?\n/).filter(v=>v.trim()).map(line=>{const parts=line.split('|').map(v=>digits(v.trim()));if(parts.length!==2||!/^\d+$/.test(parts[1]))throw Error('تاریخ و مبلغ قسط نامعتبر است.');return {on:jalaliToIso(parts[0]),amount:Number(parts[1])};});
   delete e.installments;
  }
  if(e.type==='unit_payout'){
   const period=(b.tenancy_periods||[]).find(p=>p.unit===e.unit&&p.role===e.role&&!p.end);
   e.tenancy=period?.id||'';e.reference=receiptBatchDigits(e.reference.trim());e.party=e.party.trim();e.title=e.title.trim();e.confirmed=e.confirmed==='yes';
   if(!e.confirmed||!e.party||!e.title||!e.reference||!b.units.some(u=>u.id===e.unit))throw Error('واحد، دریافت‌کننده، شرح و تأیید پرداخت لازم است.');
   if(e.amount> (fundState(b).get(e.fund)?.balance??-1))throw Error('موجودی صندوق برای پرداخت کافی نیست.');
  }
  if(e.type==='advance_deposit'){
   e.reference=digits((e.reference||'').trim());
   if('method' in e){
    if(!Object.hasOwn(unitReceiptMethods,e.method)||!b.units.some(u=>u.id===e.unit))throw Error('واحد و روش دریافت را انتخاب کنید.');
    e.title=(e.title||'').trim();
    if(!e.title)delete e.title;
   }
  }
  if(e.type==='tenancy_change'&&pendingLedgerWrite?.id!==e.id&&!window.confirm('تغییر دوره سکونت و لغو دسترسی قبلی را تأیید می‌کنید؟'))return;
  if(e.type==='membership'&&activeForm?.dataset.dialogOperation==='membership'&&!e.grant&&pendingLedgerWrite?.id!==e.id&&!window.confirm('لغو دسترسی این حساب به واحد انتخاب‌شده را تأیید می‌کنید؟'))return;
  if(e.type==='fund_reconcile'){const raw=digits(e.actual.trim());if(!/^-?\d+$/.test(raw)||Math.abs(Number(raw))>1e12)throw Error('موجودی واقعی نامعتبر است.');e.actual=Number(raw);}
  if(e.type==='block_assign')e.member=digits(e.member.trim());
  if(e.type==='block_payment'){e.reference=e.method==='bank'?digits(e.reference.trim()):'';if(e.method==='bank'&&!e.reference)throw Error('رهگیری لازم است');}
  if(b?.block_scope)e.view_role='block_manager';
  if('image' in e){
   const image=await encodePrivateImage(e.image);
   if(image)e.image=image;else delete e.image;
  }
  if(e.type==='receipt_submit'){
   e.reference=digits(e.reference.trim());
   if(!e.image||!e.reference)throw Error('تصویر و شماره رهگیری لازم است.');
  }
  const {saved,workspace}=await saveWorkspaceEntry(e);
  const completion={e:{type:e.type,target:e.target,role:e.role,method:e.method,invitePossible:(e.type==='membership'&&e.grant===true)||(e.type==='tenancy_change'&&!!e.member)},invite:saved.invite||'',recovered:!!saved.recovered,workspace,buildingId:e.type==='building_create'?saved.id:b?.id};
  await continueSavedForm(activeForm,submitter,completion);

 }catch(err){
  if(workspaceAccessLost(err))return;
  if(!reportFormConnection(activeForm,err,submitter)){
   if(!showFormStatus(activeForm,err.message||'عملیات ناموفق بود.','error',submitter))error(err);
  }
 }finally{clearFormLoading(activeForm);busy=false;activeForm?.removeAttribute('aria-busy');submitters.forEach(btn=>{btn.disabled=false;});if(page==='units'&&activeForm?.dataset.dialogOperation&&!workspaceDialog)filterUnitDirectory();}
}
// Once a write is acknowledged, retrying continuation may only read; never POST again.
async function continueSavedForm(form,submitter,completion){
 const {e,invite,recovered,workspace,buildingId}=completion;
 if(form)confirmedForms.set(form,completion);
 const visible=formSuccess(form,submitter,'اطلاعات شما ثبت شد. در حال آماده‌سازی صفحهٔ بعد…');
 try{
  if(!workspace&&isOffline())throw formConnectionError(false);
  const authorized=workspace??await api();
  // Consume the recovered snapshot once; a continuation after a stale read must fetch again.
  completion.workspace=null;
  await visible;
  if(!adoptWorkspace(authorized,buildingId,true))return;
  if(workspaceDialog?.dialog.contains(form))finishDialogSave(e,form,invite,recovered);
  else finishSavedNavigation(e,invite,recovered);
  if(form)confirmedForms.delete(form);
 }catch(err){
  if(workspaceAccessLost(err,true))return;
  if(form?.isConnected){
   const button=formSubmitter(form,submitter);
   for(const field of form.querySelectorAll('input,select,textarea'))field.disabled=true;
   if(button)button.textContent='ادامه';
   showFormStatus(form,connectionFailure(err)?'اطلاعات شما ثبت شد. اینترنت قطع یا ناپایدار است؛ پس از اتصال برای ادامه دوباره سعی کنید.':'اطلاعات شما ثبت شد. برای دریافت اطلاعات تازه و ادامه دوباره سعی کنید.','success',button);
   return;
  }
  clearWorkspaceContext();root.innerHTML='<p>ثبت شد. دریافت مجدد ناموفق بود.</p>'+button('retry','بازخوانی');
  return;
 }
}
function finishSavedNavigation(e,invite,recovered=false){
 page=({charge_settings_save:'charge_batch',block_register:'units',block_assign:'units',block_topup:'units',recurring_save:'recurring',recurring_run:'recurring',recurring_stop:'recurring',tenancy_change:'tenancies',fund_reconcile:'funds',financial_reverse:'reversals',invoice_adjust:'list',installment_save:'list',advance_apply:'list',advance_deposit:'advances',repair_assign:'staff',staff_done:'staff',guard_arrival:'staff',receipt_submit:'payment_receipts',receipt_approve:'payment_receipts',receipt_reject:'payment_receipts',print_profile_save:'reports',notice_read:'notifications',notice_preference:'notifications',debt_reminder:'notifications',reminder_settings:'notifications',message_send:'message_thread',message_read:'message_thread',poll_create:'polls',poll_vote:'polls',poll_publish:'polls',units_bulk:'units',manager_access:'units',announcement:'community',rule:'community',building_create:'units',building_save:'units',floor_save:'units',unit_save:'units',settlement:'settlements',settlement_account:'settlements',collected_payment:'settlements',charge_issue:'list',receipt_batch_issue:'cash_documents',unit_payout:'cash_documents',fund_create:'funds',fund_transfer:'funds',check_create:'checks',check_clear:'checks',check_return:'checks',rental_asset:'rentals',rental_request:'rentals',rental_approve:'rentals',rental_reject:'rentals',meter_create:'meters',meter_read:'meters',meter_replace:'meters',meter_bill:'meters',budget_save:'finance',purchase_doc:'finance',sale_doc:'finance',space_save:'spaces',space_book:'spaces',space_approve:'spaces',space_reject:'spaces',space_cancel:'spaces',invoice:'list',payment:'list',expense:'ledger',repair:'repairs',done:'repairs'})[e.type]||'home';
 if(e.type==='advance_deposit'&&e.method)page='cash_documents';
 if(e.type==='membership'&&['accountant','guard','technician'].includes(e.role))page='staff';
 render(['message_send','message_read'].includes(e.type)?e.target:'');
 if(invite){
  root.querySelector('[role=alert]').innerHTML='<p>این پیوند را خصوصی برای فرد دعوت‌شده بفرستید. اعتبار آن ۴۸ ساعت است.</p><label>پیوند دعوت<input dir="ltr" readonly value="'+esc(invite)+'"></label>';
  root.querySelector('[role=alert] input').select();
  return;
 }
 const status=root.querySelector('[role=alert]');status.dataset.formStatus='success';status.textContent=recovered&&e.invitePossible?'ثبت تأیید شد، اما پاسخ اولیه دریافت نشد. اگر پیوند دعوت صادر شده باشد، امکان بازیابی همان پیوند وجود ندارد. قبل از اقدام مجدد، وضعیت دسترسی را بررسی کنید.':'ثبت شد';
}
async function resumeConfirmedForm(form,submitter){
 if(busy)return;
 const completion=confirmedForms.get(form);
 if(!completion)return;
 busy=true;
 const button=formSubmitter(form,submitter);
 if(button)button.disabled=true;
 form.setAttribute('aria-busy','true');
 try{await continueSavedForm(form,button,completion);}
 finally{busy=false;form.removeAttribute('aria-busy');if(button)button.disabled=false;if(page==='units'&&form.dataset.dialogOperation&&!workspaceDialog)filterUnitDirectory();}
}
root.addEventListener('invalid',ev=>{const el=ev.target;if(el.matches('input,select,textarea'))el.setAttribute('aria-invalid','true');},true);
function clearBankComparison(ev){
 if(!ev.target.form?.matches?.('[data-bank-compare]'))return false;
 bankImportTokens.delete(ev.target.form);bankReports.delete(ev.target.form);
 ev.target.removeAttribute?.('aria-invalid');
 root.querySelector('[data-bank-result]')?.replaceChildren();
 const status=ev.target.form.querySelector('[data-bank-status]');if(status)status.textContent='';
 return true;
}
// Live, scoped choices reuse the already authorized snapshot and native select.
// Only a small number of buttons is mounted; the native selector retains every match.
const liveUnitChoiceStates=new WeakMap(),liveUnitChoicePanels=new WeakMap();
let unitChoiceSerial=0;
function showLiveUnitChoices(input,select,matches,status,enabled){
 if(!input||!status)return;
 let state=liveUnitChoiceStates.get(input);
 if(!state){
  const panel=document.createElement('div');
  panel.className='ideal-live-unit-choices ideal-statement-wide';
  panel.dataset.unitLiveResults='';
  panel.id='ideal-unit-choices-'+(++unitChoiceSerial);
  panel.setAttribute('role','group');panel.setAttribute('aria-label','نتایج جست‌وجوی واحد');
  input.setAttribute('aria-controls',panel.id);
  status.after(panel);state={panel,select,signature:null};liveUnitChoiceStates.set(input,state);liveUnitChoicePanels.set(panel,{input,select});
 }
 const options=enabled?matches.slice(0,8):[],signature=JSON.stringify([options.map(o=>[o.value,o.textContent]),enabled?matches.length:0]);
 state.panel.hidden=!options.length;
 if(state.signature===signature)return;
 state.signature=signature;state.panel.replaceChildren();
 for(const option of options){
  const button=document.createElement('button');
  button.type='button';button.dataset.unitChoice=option.value;button.textContent=option.textContent;
  state.panel.append(button);
 }
 if(enabled&&matches.length>options.length){
  const note=document.createElement('p');note.textContent='نمایش '+fmt(options.length)+' نتیجه اول؛ برای نتیجه‌های بیشتر از فهرست انتخاب استفاده کنید.';state.panel.append(note);
 }
}
function selectLiveUnitChoice(button){
 const panel=button.closest('[data-unit-live-results]'),state=liveUnitChoicePanels.get(panel);
 if(!state||!state.select.isConnected||busy)return;
 const {select}=state,value=button.dataset.unitChoice;
 if(!Array.from(select.options).some(o=>o.value===value&&!o.disabled&&!o.hidden))return;
 select.value=value;panel.hidden=true;
 select.dispatchEvent(new Event('change',{bubbles:true}));
 if(select.isConnected)select.focus({preventScroll:true});
}
const unitSearchOptions=new WeakMap(), directReceiptSearchOptions=new WeakMap(),blockInvoiceSearchOptions=new WeakMap();
const normalizeUnitSearch=value=>digits(value).replace(/ي/g,'ی').replace(/ك/g,'ک').trim().toLowerCase();
function filterBlockInvoiceUnits(input){
 const b=current(),form=input.form,select=form?.elements.target,status=form?.querySelector('#ideal-block-unit-status');
 if(!b?.block_scope||!form?.matches('[data-block-op=block_payment]')||!select||!status)return;
 let state=blockInvoiceSearchOptions.get(select);
 if(!state){
  const search=new Map(directReceiptIndex(b).map(u=>[u.id,u.search])),invoices=new Map(b.block_invoices.map(i=>[i.id,i.unit]));
  const visible=Array.from(select.options);
  state={all:visible.map(option=>({option,label:normalizeUnitSearch(option.textContent+' '+(search.get(invoices.get(option.value))||''))})),visible};
  blockInvoiceSearchOptions.set(select,state);
 }
 const terms=normalizeUnitSearch(input.value).split(/\s+/).filter(Boolean),selected=select.value;
 const visible=state.all.filter(({option,label})=>!option.value||terms.every(term=>label.includes(term))).map(({option})=>option);
 if(visible.length!==state.visible.length||visible.some((o,i)=>o!==state.visible[i])){
  select.replaceChildren(...visible);select.value=visible.some(o=>o.value===selected)?selected:'';state.visible=visible;
 }
 const matches=visible.filter(o=>o.value),message=matches.length?fmt(matches.length)+' صورتحساب پیدا شد.':'صورتحسابی با این جست‌وجو پیدا نشد.';
 if(status.textContent!==message)status.textContent=message;
 showLiveUnitChoices(input,select,matches,status,terms.length>0);
}
root.addEventListener('input',ev=>{
 if(clearBankComparison(ev)||invalidateUnitImport(ev))return;
 if(ev.target.dataset?.meterSearch!==undefined||ev.target.dataset?.meterPending!==undefined)return filterMeters(ev.target.closest('[data-compact-origin]'));
 if(ev.target.dataset?.blockUnitSearch!==undefined)return filterBlockInvoiceUnits(ev.target);
 if(ev.target.name==='amount'&&ev.target.form?.matches('[data-block-op=block_expense]'))return updateBlockExpensePreview(ev.target);
 if(ev.target.dataset?.directUnitSearch!==undefined)return filterDirectReceiptUnits(ev.target);
 if(ev.target.form?.matches('[data-unit-payout]'))updatePayoutBalance(ev.target.form);
 if(ev.target.dataset?.paymentUnitSearch!==undefined)return filterPaymentUnits(ev.target);
 if(ev.target.dataset?.directoryQuery!==undefined)return filterUnitDirectory(true);
 if(ev.target.dataset?.unitSearch!==undefined)return searchStatementUnits(ev);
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
  showLiveUnitChoices(el,select,visible.filter(o=>o.value),result,terms.length>0);
  return;
 }
 if(page==='unit_statement_detail'&&canManage()&&el.matches('[data-unit-statement-search]')){
  const select=root.querySelector('[data-unit-statement]');
  const result=root.querySelector('[data-unit-statement-search-result]');
  if(!select||!result)return;
  let state=unitSearchOptions.get(select);
  if(!state){
   const initial=Array.from(select.options),indexed=new Map(directReceiptIndex(current()).map(u=>[u.id,u.search]));
   state={all:initial.map(option=>({option,label:indexed.get(option.value)||normalizeUnitSearch(option.textContent)})),visible:initial};
   unitSearchOptions.set(select,state);
  }
  const terms=normalizeUnitSearch(el.value).split(/\s+/).filter(Boolean);
  const selected=select.value;
  const matches=state.all.filter(({option,label})=>option.value&&terms.every(term=>label.includes(term))).map(({option})=>option);
  const matched=new Set(matches);
  const visible=state.all.filter(({option})=>!option.value||matched.has(option)||option.value===selected).map(({option})=>option);
  if(visible.length!==state.visible.length||visible.some((option,i)=>option!==state.visible[i])){
   select.replaceChildren(...visible);
   select.value=selected;
   state.visible=visible;
  }
  const message=terms.length?(matches.length?fmt(matches.length)+' واحد پیدا شد.':'واحدی با این جست‌وجو پیدا نشد.'):'';
  if(result.textContent!==message)result.textContent=message;
  showLiveUnitChoices(el,select,matches,result,terms.length>0);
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
 el.removeAttribute?.('aria-invalid');
 output.textContent=quote.rate===null?'تعرفه برای این تعداد واحد تعیین نشده است.':quote.rate>0
  ? 'نرخ هر واحد: '+money(quote.rate)+' در هر '+quote.period+'؛ جمع اشتراک '+fmt(quote.units)+' واحد: '+money(quote.total)+' در هر '+quote.period
  : 'اشتراک برای '+fmt(quote.units)+' واحد رایگان است.';
});
// Enter in a unit search narrows the selection, never submits a financial form.
root.addEventListener('keydown',ev=>{
 if(ev.isComposing||!ev.target.matches('[data-direct-unit-search],[data-payment-unit-search],[data-direct-receipt-search],[data-unit-statement-search],[data-unit-search],[data-block-unit-search]'))return;
 const live=liveUnitChoiceStates.get(ev.target);
 if(ev.key==='Escape'&&live){live.panel.hidden=true;return;}
 if(ev.key==='ArrowDown'&&live&&!live.panel.hidden){ev.preventDefault();live.panel.querySelector('button')?.focus();return;}
 if(ev.key!=='Enter')return;
 ev.preventDefault();
 const select=live?.select||ev.target.form?.elements.unit||ev.target.form?.elements.target||root.querySelector('[data-unit-statement],[data-statement-unit]');
 if(select&&Array.from(select.options).some(o=>o.value&&!o.disabled&&!o.hidden))select.focus();
});
root.addEventListener('submit',async ev=>{
 ev.preventDefault();
 if(busy)return;
 if(ev.target.matches('[data-bank-compare]'))return submitBankCompare(ev.target);
 const submitter=formSubmitter(ev.target,ev.submitter);
 if(!ev.target.matches('[data-unit-statement-dates],[data-legacy-report-period]')&&offlineForm(ev.target,submitter))return;
 if(confirmedForms.has(ev.target))return resumeConfirmedForm(ev.target,submitter);
 showFormStatus(ev.target,'','connection',submitter);
 if(ev.target.matches('[data-unit-import]')){
  const draft=unitImportDrafts.get(ev.target);
  if(!draft||draft.building!==current()?.id||!canManage()||readOnly())return error(Error('ابتدا پیش‌نمایش معتبر واحدها را آماده کنید.'));
  return save({type:'units_bulk',floor:draft.floor,rows:draft.rows},ev.target,submitter);
 }
 if(ev.target.matches('[data-invoice-qr]'))return submitInvoiceQr(ev.target);
 if(ev.target.matches('[data-account-profile]'))return saveAccountProfile(ev.target);
 if(ev.target.matches('[data-receipt-batch-import]'))return previewReceiptBatch(ev.target,submitter);
 if(ev.target.matches('[data-receipt-batch-confirm]')){
  const draft=receiptBatchDrafts.get(ev.target);
  if(!draft||draft.building!==current()?.id||!canManage()||readOnly())return error(Error('پیش‌نمایش دریافت معتبر نیست.'));
  return save({...draft,type:'receipt_batch_issue'},ev.target,submitter);
 }
 let data;
 const ignoresLegacy=ev.target.matches('[data-charge-preview]')&&ev.submitter?.matches('[data-rental-persian],[data-rental-transition]');
 try{data=normalizeDateFields(ev.target,Object.fromEntries(new FormData(ev.target)),ignoresLegacy?'legacy_rental_day':null);}catch(err){if(!workspaceDialog?.dialog.contains(ev.target)||!showFormStatus(ev.target,err.message||'تاریخ نامعتبر است.','error',submitter))error(err);return;}
 if(ev.target.matches('[data-unit-statement-dates]')){
  if(page!=='unit_statement_detail'||!canManage())return;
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
 if((ev.target.dataset?.dialogOperation||page)==='budget_save'&&data.budget_year){
  data.period='j-'+data.budget_year+'-'+String(data.budget_month).padStart(2,'0');
  if(!financeJalaliBounds(data.period)){showFormStatus(ev.target,'ماه بودجه نامعتبر است.','error',submitter);return;}
  delete data.budget_year;delete data.budget_month;
 }
 if((ev.target.dataset?.dialogOperation||page)==='budget_save'&&data.legacy_budget_day){
  data.period=data.legacy_budget_day.slice(0,7);
  delete data.legacy_budget_day;
 }
 if(workspaceDialog?.dialog.contains(ev.target))return submitWorkspaceDialog(ev.target,data,submitter);
 if(!guest&&page==='unit_save'&&!validateUnitFields(ev.target,data))return;
 if(!guest&&!validateLedgerAmount(ev.target,data))return;
 if(ev.target.matches('[data-block-op]')){const type=ev.target.dataset.blockOp;if(type==='block_expense'&&Number(digits(data.amount))>(current().block_scope?.balance??0)&&!window.confirm('این هزینه مانده تنخواه را منفی می‌کند. ثبت شود؟'))return;return save({...data,type},ev.target,submitter);}
 if(ev.target.matches('[data-unit-receipt]'))return save({...data,type:'advance_deposit'},ev.target,submitter);
 if(ev.target.matches('[data-charge-settings]')){
  try{
   const keys=Object.hasOwn(chargeKeys,data.charge_method)?chargeKeys[data.charge_method]:null;
   if(!keys)throw Error('روش محاسبه معتبر نیست.');
   const rates=Object.fromEntries(keys.map(key=>{
    const raw=chargeValue(data['rate_'+key],1e9);
    if(!Number.isFinite(raw))throw Error('نرخ شارژ نامعتبر است.');
    return [key,Number(raw)];
   }));
   return await save({type:'charge_settings_save',charge_method:data.charge_method,rates,vacancy:data.vacancy},ev.target,submitter);
  }catch(err){error(err);return;}
 }
 if(ev.target.matches('[data-charge-preview]')){
  busy=true;ev.target.setAttribute('aria-busy','true');if(submitter)submitter.disabled=true;
  formProgress(ev.target,submitter,'در حال محاسبهٔ پیش‌نمایش شارژ… لطفاً منتظر بمانید.');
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
  }catch(err){if(!workspaceAccessLost(err)&&!reportFormConnection(ev.target,err,submitter,false))error(err)}finally{clearFormLoading(ev.target);ev.target.removeAttribute('aria-busy');if(submitter)submitter.disabled=false;busy=false}
  return;
 }
 if(ev.target.matches('[data-charge-confirm]')){
  if(!chargeDraft||chargeDraft.building!==current()?.id)return error(Error('پیش‌نمایش معتبر نیست.'));
  try{
   const rows=chargeDraft.rows.map((item,i)=>{
    const raw=chargeValue(data['charge_'+i]);
    if(!Number.isFinite(raw))throw Error('مبلغ نهایی نامعتبر است.');
    return {...item,amount:Number(raw)};
   });
   await save({...chargeDraft,type:'charge_issue',rows},ev.target,submitter);
  }catch(err){error(err)}
  return;
 }
 if(ev.target.matches('[data-online-payment]')){
  if(guest){page='home';render();root.querySelector('[role=alert]').textContent=guestWriteMessage;return;}
  busy=true;ev.target.setAttribute('aria-busy','true');if(submitter)submitter.disabled=true;
  formProgress(ev.target,submitter,'در حال آماده‌سازی انتقال به درگاه… لطفاً منتظر بمانید.');
  try{
   const amount=Number(digits(data.amount));
   if(!Number.isSafeInteger(amount)||amount<100||amount>50000000)throw Error('مبلغ باید بین ۱۰۰ تا ۵۰ میلیون تومان باشد.');
   const result=await networkFetch(config.payUrl,{method:'POST',credentials:'same-origin',headers:{'X-Ideal-App':'1','Content-Type':'application/json'},
    body:JSON.stringify({building:current().id,purpose:data.purpose,target:data.target,amount})});
   const reply=await result.json();
   if(!result.ok)throw Error(reply.message||'خطا در اتصال به درگاه');
   const url=new URL(reply.url);
   if(url.origin!=='https://panel.aqayepardakht.ir'||!url.pathname.startsWith('/startpay/'))throw Error('نشانی درگاه نامعتبر است.');
   location.assign(url.href);
  }catch(err){if(!reportFormConnection(ev.target,err,submitter))error(err)}finally{clearFormLoading(ev.target);ev.target.removeAttribute('aria-busy');if(submitter)submitter.disabled=false;busy=false}
  return;
 }
 if(ev.target.id!=='ideal-otp'){if(page==='space_save'){data.days=new FormData(ev.target).getAll('days').map(Number);data.active=ev.target.elements.active.checked;}if(['notifications','debt_reminder'].includes(page))data.sms=!!ev.target.elements.sms?.checked;save({...data,type:page==='invoice_payment'?'payment':page==='staff_membership'?'membership':page==='message_thread'?'message_send':['community','polls','notifications'].includes(page)?data.kind:page},ev.target,submitter);return}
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
 formProgress(form,submit,otpDetails?'در حال بررسی کد… لطفاً منتظر بمانید.':'در حال درخواست کد… لطفاً منتظر بمانید.');
 try{
  if(otpDetails){
   await authRequest(config.verifyCode,{...otpDetails,code:value});
   await formSuccess(form,submit,'ورود شما تأیید شد.');
   history.replaceState(null,'',location.pathname+location.search);
   location.reload();
  }else{
   const details={phone:value,invite:inviteToken,name:name?.value.trim()||''};
   if(signup)details.signup=true;
   await authRequest(config.requestCode,details);
   otpDetails=details;
   landing();startOtpWait();
   const notice=root.querySelector('[role=alert]');if(notice.dataset)notice.dataset.formStatus='success';notice.textContent='اگر این شماره مجاز باشد، کد در پیام‌رسان بله به آن ارسال می‌شود.';
   root.querySelector('[name=code]')?.focus();
  }
 }catch(err){if(!reportFormConnection(form,err,submit))error(err)}finally{clearFormLoading(form);busy=false;form.removeAttribute('aria-busy');if(submit)submit.disabled=false}

});
function filterLedger(ledger,keepPage=false,step=0){
 const model=ledgerModels.get(ledger);
 if(!model)return false;
 const value=key=>ledger.querySelector('[data-ledger-filter='+key+']')?.value.trim()||'';
 const fund=value('fund'),month=value('month'),type=value('type'),method=value('method');
 const query=digits(value('query')).toLocaleLowerCase('fa');
 const status=ledger.querySelector('[data-ledger-error]');
 if(status)status.textContent='';
 let from='',to='';
 try{
  if(value('from'))from=jalaliToIso(value('from'));
  if(value('to'))to=jalaliToIso(value('to'));
  if(from&&to&&from>to)throw Error('تاریخ شروع باید پیش از تاریخ پایان باشد.');
 }catch(err){if(status)status.textContent=err.message;return false;}
 model.filtered=model.records.filter(record=>{
  const {e,day,sources}=record;
  if((fund&&!sources.includes(fund))||(month&&record.month!==month)||(type&&type!==(isUnitPayout(e)?'unit_payout':isPayoutReverse(e)?'payout_reverse':e.type))||(method&&e.method!==method)||
   (from&&(!day||day<from))||(to&&(!day||day>to)))return false;
  if(!query)return true;
  // Preserve the previous text search semantics, but parse off-screen only
  // as needed; do not mount the complete private history in the DOM.
  if(record.searchText===undefined){
   const scratch=document.createElement('tbody');
   scratch.innerHTML=model.renderRow(record);
   record.searchText=digits(scratch.textContent).toLocaleLowerCase('fa');
  }
  return record.searchText.includes(query);
 });
 model.page=keepPage?Math.max(0,Math.min(Math.ceil(model.filtered.length/ledgerPageSize)-1,model.page+step)):0;
 renderLedgerPage(ledger,model);
 return true;
}
async function exportLedger(format){
 const b=current(),ledger=root.querySelector('.ideal-ledger');
 if(!b||!ledger||!canManage()||busy||!filterLedger(ledger,true))return;
 const ids=new Set(ledgerModels.get(ledger).filtered.map(({e})=>e.id));
 const invoices=new Map(b.events.filter(e=>e.type==='invoice').map(e=>[e.id,e]));
 const headers=['تاریخ شمسی','نوع سند','صندوق','واحد / شرح','مبلغ تومان','روش','رهگیری','وضعیت'];
 const entries=b.events.filter(e=>ids.has(e.id)).reverse().map(e=>{
  const invoice=invoices.get(e.target);
  const directUnit=(isDirectUnitReceipt(e)||isUnitPayout(e)||isPayoutReverse(e))?b.units.find(u=>u.id===e.unit):null;
  const description=invoice?(b.units.find(u=>u.id===invoice.unit)?.number||'')+' · '+invoice.title:directUnit?[directUnit.number,directUnit.block,isUnitPayout(e)||isPayoutReverse(e)?payoutLabel(e):e.title].filter(Boolean).join(' · '):e.title||'';
  return [jalaliDisplay(financeEventDay(e)),isIndependentCheckReceipt(e)?'دریافت مستقل چک':e.type==='payment'?'دریافت':isDirectUnitReceipt(e)?'دریافت مستقل':isUnitPayout(e)?'پرداخت به اهالی':isPayoutReverse(e)?'برگشت پرداخت به اهالی':'پرداخت هزینه',fundName(b,e.fund||'default'),
   description,e.amount,Object.hasOwn(unitReceiptMethods,e.method)?unitReceiptMethods[e.method]:'',e.reference||'',reversalOf(e.id)?'برگشت‌خورده':'فعال'];
 });
 const title='دریافت و پرداخت '+b.name,status=ledger.querySelector('[data-ledger-error]');
 busy=true;
 try{
  let blob;
  if(format==='xlsx')blob=new Blob([idealXlsx([{name:'دریافت و پرداخت',rows:[headers,...entries]}])],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'});
  else{
   if(entries.length>9999)throw Error('برای خروجی PDF بازهٔ کوتاه‌تری انتخاب کنید.');
   const lines=[{heading:true,text:title},{text:date(Date.now())+' · '+fmt(entries.length)+' سند'},{kind:'table',headers,rows:entries,weights:[1.25,1.2,1.1,1.8,1.3,.8,1.3,.9]}];
   blob=new Blob([idealPdfBytes(await idealPdfPages(lines,{sample:guest}))],{type:'application/pdf'});
  }
  const link=document.createElement('a'),href=URL.createObjectURL(blob);
  link.href=href;link.download='apartano-'+(guest?'sample-':'')+'cash-documents.'+format;
  document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(href),30000);
 }catch(err){status.textContent=err.message;}finally{busy=false;}

}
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
 if(ev.target.matches?.('[data-chart-span]')&&canManage()){
  const span=ev.target.value==='all'?'all':Number(ev.target.value);
  if([1,3,6,12,'all'].includes(span)){
   chartSpan=span;
   ev.target.closest('.ideal-emerald-chart').outerHTML=dashChart(current().events,span);
   root.querySelector('[data-chart-span]')?.focus();
  }
  return;
 }
 if(clearBankComparison(ev)||invalidateUnitImport(ev))return;
 const el=ev.target;
 if(page==='invoice'&&el.matches('select[name="unit"]')){
  const form=el.form,panel=form.querySelector('[data-unit-charge-suggestion]');
  if(form.dataset.appliedUnitCharge&&form.elements.amount.value===form.dataset.appliedUnitCharge){form.elements.amount.value='';form.elements.amount.dispatchEvent(new Event('input',{bubbles:true}));}
  delete form.dataset.appliedUnitCharge;
  if(panel)panel.innerHTML=invoiceSuggestion(current(),el.value);
 }
 if(el.matches('[data-building-role]')){
  if(busy||guest)return;
  buildingRoleFilter=availableBuildingRoles().includes(el.value)?el.value:'';
  rolePickerFlow=true;renderBuildingPicker(true);return;
 }
 if(el.matches('[data-directory-block],[data-directory-floor],[data-directory-occupancy],[data-directory-contacts],[data-directory-charge]'))return filterUnitDirectory(true);
 if(el.matches('[data-statement-block],[data-statement-floor]'))return searchStatementUnits();
 if(el.matches('[data-statement-tenancy]')){
  for(const block of el.closest('section').querySelectorAll('[data-period-index]')){
   block.hidden=el.value!==''&&block.dataset.periodIndex!==el.value;
  }
  return;
 }
 if(el.matches('[data-statement-unit]')&&page==='unit_statement'&&canManage()){
  const filters=statementUnitFilters();
  render(el.value);
  restoreStatementFilters(filters);
  root.querySelector('[data-statement-unit]')?.focus();
  return;
 }
 if(el.closest('.ideal-ledger')&&el.matches('[data-ledger-filter]'))filterLedger(el.closest('.ideal-ledger'));

 if(page==='unit_statement_detail'&&canManage()&&el.matches('[data-unit-statement]')){render(el.value);root.querySelector('[data-unit-statement]')?.focus();return;}
 if(page==='unit_statement_detail'&&canManage()&&el.matches('[data-unit-account-period]')){
  const dates=root.querySelector('[data-unit-statement-dates]');
  render(root.querySelector('[data-unit-statement]')?.value||'',el.value,[dates?.dataset.from||'',dates?.dataset.to||'']);
  root.querySelector('[data-unit-account-period]')?.focus();
  return;
 }
 if(el.closest('[data-cash-ledger]')&&el.matches('[data-ledger-filter],[data-ledger-fund-filter],[data-ledger-unit-filter],[data-ledger-month-filter]')){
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
  const field=el.form?.querySelector('[data-check-invoice]');
  if(field){field.hidden=el.value==='issued';
   field.querySelector('select').required=false;
   for(const input of field.querySelectorAll('input,select'))input.disabled=field.hidden;
  }
 }
 if(el.matches('select[name=target]')&&['payment','invoice_payment','collected_payment'].includes(page)){
  const status=el.form.querySelector('#ideal-ledger-amount-error[data-invoice-balance-error]');
  if(status){
   status.textContent='';status.removeAttribute('data-invoice-balance-error');
   const amount=el.form.elements.amount;
   amount.removeAttribute('aria-invalid');amount.removeAttribute('aria-describedby');
  }
 }
 if(el.form?.matches('[data-unit-payout]'))updatePayoutBalance(el.form);
 if(el.name==='method'&&!el.form.matches('[data-unit-receipt],[data-unit-payout]')){const ref=el.form.elements.reference;ref.required=el.value==='bank';ref.disabled=!ref.required;ref.parentElement.hidden=ref.disabled}
});
root.addEventListener('input',ev=>{
 if(!ev.target.form?.matches('[data-charge-confirm]'))return;
 const fields=Array.from(ev.target.form.querySelectorAll('input'));
 const values=fields.map(field=>chargeValue(field.value));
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
 if(workspaceDialog){
  if(ev.target.closest?.('[data-dialog-close]')){dismissWorkspaceDialog();return;}
  if(ev.target.closest?.('[data-dialog-refresh]')){refreshDialogMessages();return;}
  if(!workspaceDialog.dialog.contains(ev.target))return;
  if(ev.target.closest?.('[data-notice-destination]')){
   if(busy||workspaceDialog.kind!=='notice_detail'||pendingLedgerWrite||workspaceDialog.pendingForm&&confirmedForms.has(workspaceDialog.pendingForm))return;
   destroyWorkspaceDialog(false);
  }
 }
 const choice=ev.target.closest?.('[data-unit-choice]');
 if(choice){selectLiveUnitChoice(choice);return;}
 const suggestion=ev.target.closest?.('[data-use-unit-charge]');
 if(suggestion&&page==='invoice'&&!busy&&canManage()){
  const form=suggestion.form,value=current().units.find(u=>u.id===form.elements.unit.value)?.default_charge;
  if(Number.isSafeInteger(value)&&value>0){form.elements.amount.value=String(value);form.elements.amount.dispatchEvent(new Event('input',{bubbles:true}));form.dataset.appliedUnitCharge=String(value);form.elements.amount.focus();}
  return;
 }
 if(!busy&&isOffline()){
  const submit=ev.target.closest?.('button:not([type]),button[type=submit],input[type=submit]');
  if(submit?.form&&!submit.form.matches('[data-bank-compare]')&&offlineForm(submit.form,submit)){ev.preventDefault();return;}
 }
 const btn=ev.target.closest('[data-page]');
 if(!btn||busy)return;
 const {page:next,target}=btn.dataset;
 if(next==='block_export'){const b=current();if(!guest&&b?.block_scope)try{saveWorkbook(blockReportSheets(b),'apartano-block-'+reportFileDate('')+'.xlsx');}catch(err){error(err)}return;}
 if(managerWritePageBlocked(next))return;
 if(compactEditors.get(next)?.[0]===page)return openWorkspaceDialog(next,target,btn);
 if(page==='units'&&canManage()&&['building_save','floor_save','unit_save'].includes(next)){
  return openWorkspaceDialog(next,target,btn);
 }
 if(canManage()&&((page==='units'&&next==='membership')||(page==='tenancies'&&next==='tenancy_change')))return openWorkspaceDialog(next,target,btn);
 if(page==='messages'&&next==='message_thread'&&target)return openWorkspaceDialog(next,target,btn);
 if(page==='notifications'&&next==='notice_detail'&&target)return openWorkspaceDialog(next,target,btn);
 if(page==='payment_receipts'&&canManage()&&['receipt_approve','receipt_reject'].includes(next)&&target)return openWorkspaceDialog(next,target,btn);
 if(canManage()&&((page==='reports'&&next==='print_profile_save')||(page==='funds'&&['fund_reconcile','fund_create','fund_transfer'].includes(next))||(page==='checks'&&['check_create','check_clear','check_return'].includes(next))))return openWorkspaceDialog(next,target,btn);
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
 if(page==='units'&&['directory_prev','directory_next'].includes(next)){
  filterUnitDirectory(false,next==='directory_next'?1:-1);
  if(btn.disabled){const label=root.querySelector('[data-directory-page]');label?.setAttribute('tabindex','-1');label?.focus();}
  return;
 }
 if(next==='units_occupancy'&&canManage()&&['occupied','vacant','unknown'].includes(target)){
  page='units';render();const select=root.querySelector('[data-directory-occupancy]');if(select){select.value=target;filterUnitDirectory();}focusWorkspaceHeading();return;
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
 if(next==='otp-repeat'&&otpDetails){
  const form=btn.form;
  if(btn.disabled||offlineForm(form,btn))return;
  let sent=false;
  busy=true;btn.disabled=true;
  formProgress(form,btn,'در حال درخواست کد جدید…');
  authRequest(config.requestCode,otpDetails).then(()=>{
   sent=true;form.elements.code.value='';
   form.elements.code.focus();
   const notice=root.querySelector('#ideal-otp-status');
   notice.textContent='اگر این شماره مجاز باشد، کد جدید در بله ارسال می‌شود.';
   notice.dataset.formStatus='success';
  }).catch(err=>{if(!reportFormConnection(form,err,btn))error(err)}).finally(()=>{
   clearFormLoading(form);busy=false;btn.disabled=false;if(sent)startOtpWait();
  });
  return;
 }
 if(next==='otp-reset'){clearTimeout(repeatTimer);otpDetails=null;landing();root.querySelector('[name=phone]')?.focus();return;}
 if(next==='privacy_request'){
  if(guest||!config.privacyRequest||!window.confirm('درخواست برای بررسی ارسال شود؟ هیچ داده‌ای در این مرحله حذف نمی‌شود.'))return;
  busy=true;btn.disabled=true;
  return authRequest(config.privacyRequest,{kind:'erasure'}).then(()=>{
   root.querySelector('[role=alert]').textContent='درخواست حذف داده‌های حساب برای بررسی ثبت شد. هنوز داده‌ای حذف نشده است.';
  }).catch(error).finally(()=>{busy=false;btn.disabled=false});
 }
 if(next==='account_profile')return openAccountProfile();
 if(next==='account_back')return backFromAccountProfile();
 if(next==='signout')return signOutAccount(btn);
 if(next==='dashboard_refresh')return refreshDashboard(btn);
 if(next==='attachment_view')return showPrivateImage(target);
 if(['recurring_run','recurring_stop'].includes(next)){const period=btn.dataset.period;if(!guest&&!window.confirm(next==='recurring_run'?'اسناد بازهٔ '+financePeriodLabel(period)+' ثبت شوند؟ هزینه به معنی ثبت پرداخت انجام‌شده است.':'برنامه متوقف شود؟'))return;return saveButtonAction(btn,{type:next,target,...(next==='recurring_run'?{period}:{})});}
 if(next==='receipt_reject'){if(!guest&&!window.confirm('رسید رد شود؟'))return;return saveButtonAction(btn,{type:next,target});}
 if(next==='receipt_batch_template'&&page==='receipt_batch'&&canManage()){try{downloadReceiptBatchTemplate();}catch(err){error(err)}return;}
 if(next==='receipt_batch_edit'&&page==='receipt_batch'&&canManage()){
  const form=btn.form;
  if(confirmedForms.has(form)||pendingLedgerWrite?.id===requestId){showFormStatus(form,'برای تعیین وضعیت ثبت قبلی، ابتدا از همین فرم دوباره تلاش کنید.','connection');return;}
  const source=root.querySelector('[data-receipt-batch-import]');
  root.querySelector('[data-receipt-batch-review]').replaceChildren();source.hidden=false;source.querySelector('textarea')?.focus();
  return;
 }
 if(next==='bank_file_import')return importBankFile(btn.form,btn);
 if(next==='equipment_xlsx'&&page==='repairs'&&canManage()){try{equipmentWorkbook(current());}catch(err){error(err)}return;}
 if(next==='bank_template'&&page==='bank_compare'&&canManage()){try{saveWorkbook([{name:'گردش بانک',rows:[bankHeaders]}],'apartano-bank-template.xlsx');}catch(err){error(err)}return;}
 if(next==='bank_report_export'){try{exportBankComparison();}catch(err){error(err)}return;}
 if(next==='unit_import_preview')return previewUnitImport(btn.form,btn);
 if(next==='unit_template'){downloadUnitTemplate();return;}
 if(next==='export_xlsx'||next==='export_period_xlsx'){try{downloadWorkbook(current(),next==='export_period_xlsx'?selectedFinancePeriod():'');}catch(err){error(err)}return;}
 if(next==='ledger_unit_statement'){
  const building=current(),ledger=btn.closest('[data-cash-ledger]'),entry=btn.closest('details[data-ledger-receipt-id]');
  if(page!=='receipt_history'||!canManage()||!ledger||!entry||!building?.units.some(u=>u.id===target))return;
  ledgerStatementReturn={building,filters:ledgerFilters(ledger),receiptId:entry.dataset.ledgerReceiptId};
  page='unit_statement_detail';render(target);focusWorkspaceHeading();return;
 }
 if(next==='ledger_statement_return'){
  const origin=ledgerStatementReturn;
  if(page!=='unit_statement_detail'||!origin||origin.building!==current()||!canManage())return;
  page='receipt_history';render();restoreLedgerStatementOrigin(origin);return;
 }
 if(next==='unit_statement_print'&&page==='unit_statement_detail'&&canManage()){
  const {target,period,range}=unitStatementSelection();
  if(!target)return;
  page=next;render(target,period,range);focusWorkspaceHeading();return;
 }
 if(next==='unit_statement_back'&&page==='unit_statement_print'&&canManage()){
  const view=root.querySelector('[data-unit-statement-print]');
  if(!view)return;
  const {target,period,from,to}=view.dataset;
  page='unit_statement_detail';render(target,period,[from,to]);focusWorkspaceHeading();return;
 }
 if(['unit_statement_print','unit_statement_back'].includes(next))return;
 if(next==='export_unit_statement_xlsx'){try{downloadUnitStatement(current());}catch(err){error(err)}return;}
 if(next==='reset_ledger_filters'){
  const ledger=btn.closest('[data-cash-ledger]');
  if(page!=='receipt_history'||!ledger||btn.hidden)return;
  const controls=Object.values(ledgerFilterFields).map(name=>ledger.querySelector('[data-ledger-'+name+']')).filter(Boolean);
  const focus=controls.find(control=>control.value);
  for(const control of controls)control.value='';
  applyLedgerFilters(ledger);
  if(focus)focus.focus();else focusWorkspaceHeading();
  return;
 }
 if(next==='export_ledger_xlsx'){try{downloadLedger(current(),btn.closest('[data-cash-ledger]'));}catch(err){error(err)}return;}
 if(page==='unit_statement'&&canManage()&&['statement_print','statement_xlsx','statement_pdf'].includes(next))return exportStatement(btn.closest('.ideal-account-period'),next);
 if(page==='unit_statement'&&canManage()&&['statement_filter','statement_reset'].includes(next))return filterStatement(next==='statement_reset');
 if(['ledger_prev','ledger_next'].includes(next)){
  const ledger=btn.closest('.ideal-ledger');
  if(ledger&&filterLedger(ledger,true,next==='ledger_next'?1:-1)&&btn.disabled){
   ledger.querySelector('[data-page="'+(next==='ledger_next'?'ledger_prev':'ledger_next')+'"]:not([disabled])')?.focus();
  }
  return;
 }
 if(next==='directory_xlsx'||next==='directory_pdf')return exportUnitDirectory(next==='directory_xlsx'?'xlsx':'pdf');
 if(next==='ledger_xlsx'||next==='ledger_pdf')return exportLedger(next==='ledger_xlsx'?'xlsx':'pdf');
 if(next==='download_pdf')return downloadPdf(target);
 if(next==='paper')return window.print();
 if(next==='switch'){leftGuest=guest;guest=!guest;clearWorkspaceContext();otpDetails=null;signup=false;return load()}
 if(next==='role_picker')return openRolePicker();
 if(next==='building_create'){if(activeView)clearWorkspaceContext();page='building_create';render();return;}
 if(next==='building_create_back'&&page==='building_create'){
  if(guest){page='home';renderBuildingPicker();return;}
  if(config.central){page='home';if(buildings.length>1)renderBuildingPicker();else renderEntry();return;}
  return openRolePicker();
 }
 if(next==='building_picker'){if(activeView)return openRolePicker();buildingRoleFilter='';rolePickerFlow=false;if(buildings.length>1)renderBuildingPicker();return;}
 if(next==='building_picker_back'){buildingRoleFilter='';rolePickerFlow=false;page='home';render();const back=root.querySelector('[data-page=building_picker]');if(back)back.focus();else focusWorkspaceHeading();return;}
 if(next==='building_open'){
  if(!guest&&(rolePickerFlow||buildingRoleFilter||buildings.some(b=>String(b.id)===target&&(b.view_roles||[]).length>0)))return openRoleBuilding(target,buildingRoleFilter);
  const selected=buildings.findIndex(b=>String(b.id)===target);
  if(selected<0)return;
  if(index>=0)page='home';
  index=selected;agendaOffset=0;chartSpan=6;
  renderEntry();focusWorkspaceHeading();
  return;
 }
 if(next==='retry')return load();
 if(['check_reminder_today','check_reminder_never','check_reminder_enable'].includes(next)){
  if(!['home','checks'].includes(page)||!current()||!canManage())return;
  const mode=next==='check_reminder_today'?tehranIsoDate():next==='check_reminder_never'?'never':'';
  const stored=setCheckReminderMode(current(),mode);
  render();focusWorkspaceHeading();
  if(!stored&&!guest){
   const alert=root.querySelector('[role=alert]');
   if(alert)alert.textContent='تنظیم یادآوری در این نشست اعمال شد؛ ذخیره در مرورگر در دسترس نیست.';
  }
  return;
 }
 if(['check_clear','check_return'].includes(next)){if(!guest&&!window.confirm('این عملیات وضعیت چک را نهایی می‌کند. ادامه می‌دهید؟'))return;return saveButtonAction(btn,{type:next,target});}
 if(['rental_approve','rental_reject'].includes(next)){if(!guest&&!window.confirm('وضعیت درخواست نهایی شود؟'))return;return saveButtonAction(btn,{type:next,target});}
 if(['space_approve','space_reject','space_cancel'].includes(next)){if(!guest&&!window.confirm('وضعیت رزرو تغییر کند؟'))return;return saveButtonAction(btn,{type:next,target});}
 if(['message_read','notice_read'].includes(next))return saveButtonAction(btn,{type:next,target});
 if(next==='message_refresh'||next==='messages'||next==='notifications'){
  page=next==='message_refresh'?'message_thread':next;
  if(guest){render(target);return;}
  busy=true;
  const building=current()?.id;
  return (async()=>{
   try{const data=await api();if(adoptWorkspace(data,building))render(target);}
   catch(err){if(!workspaceAccessLost(err))error(err);}
   finally{busy=false;}
  })();
 }
 if(['staff_done','guard_arrival'].includes(next)){if(!guest&&!window.confirm('ثبت نهایی شود؟'))return;return saveButtonAction(btn,{type:next,target});}
 if(next==='done'&&!guest&&!window.confirm('درخواست تعمیر به‌عنوان تکمیل‌شده ثبت شود؟'))return;
 if(next==='import'||next==='done')return saveButtonAction(btn,{type:next,target});
 page=next;render(target);if(mobileShortcut||next==='unit_statement'||(['ledger','receipt_history','unit_statement_detail'].includes(next)&&target))focusWorkspaceHeading();
});
load();
})();
