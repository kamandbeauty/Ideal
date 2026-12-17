// @vitest-environment jsdom
import {it,expect,vi} from 'vitest';
import {fireEvent,screen,waitFor} from '@testing-library/dom';

it('opens guest manager forms without making any writes or changing sample data',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test'});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const click=(name:string)=>fireEvent.click(screen.getAllByRole('button',{name})[0]);
  const fill=(label:string,value:string)=>fireEvent.change(screen.getByLabelText(label),{target:{value}});
  const submit=()=>fireEvent.submit(document.querySelector('form')!);
  await screen.findByText('ورود مهمان');
  click('ورود مهمان');
  expect(screen.getByText('ماه شمسی · تومان · مبالغ خالص پس از برگشت')).toBeTruthy();
  expect(document.querySelectorAll('.ideal-month-column')).toHaveLength(6);
  expect(document.querySelector('.ideal-month-column summary')?.getAttribute('aria-label')).toMatch(/[آ-ی]+ [۰-۹]{4}/);
  expect(screen.getByRole('button',{name:'تعویض ساختمان'})).toBeTruthy();
  expect(screen.getByText('مجتمع آفتاب')).toBeTruthy();
  click('صدور گروهی شارژ');
  expect(document.querySelector('input[type=month]')).toBeNull();
  expect(screen.queryByText(/ماه میلادی/)).toBeNull();
  fill('عنوان شارژ','پیش‌نمایش اجاره در دمو');
  expect(screen.queryByLabelText('روش محاسبه')).toBeNull();
  screen.getByLabelText('ماه شمسی اجاره').closest('details')!.open=true;
  click('نمایش اجارهٔ شمسی');
  expect(screen.getByText(/بازهٔ اجاره: ۱۴[۰-۹]{2}\/[۰-۹]{2}\/۰۱ تا /)).toBeTruthy();
  expect(screen.getAllByText(/۲۰۰٬۰۰۰/).length).toBeGreaterThan(0);
  expect(screen.queryByRole('button',{name:'تأیید صدور گروهی'})).toBeNull();
  click('بازگشت به تنظیمات');
  for(const name of ['صدور شارژ','ثبت دریافت','ثبت هزینه','درخواست تعمیر','ساختمان جدید']){
   click(name);
   expect(document.querySelector('form')).toBeTruthy();
   submit();
   expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
   expect(document.querySelector('form')).toBeNull();
  }
  click('واحدها');
  click('افزودن طبقه');
  fill('عنوان طبقه','طبقه جدید');
  submit();
  expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
  click('نظرخواهی');
  expect(screen.getByText('زمان جلسه ساختمان')).toBeTruthy();
  submit();
  expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
  click('تعمیرات');
  fireEvent.click(screen.getByText(/سرویس آسانسور/));
  click('تکمیل درخواست');
  click('تعمیرات');
  expect(screen.getByText(/در انتظار رسیدگی/)).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(1);
  expect(api.mock.calls).toHaveLength(1);
  click('خروج از مهمان');
  await waitFor(()=>expect(screen.getByText('ورود مهمان')).toBeTruthy());
 }finally{vi.unstubAllGlobals()}
});

it('lets a member submit a repair and see status without manager completion controls',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'ساکن'});
 const building={id:'b',name:'ساختمان',units:[{id:'u',number:'1',area:70,people:[]}],events:[] as any[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const body=JSON.parse(String(options.body));
   building.events.push({...body,at:'2026-12-12T10:00:00Z'});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[building]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'درخواست تعمیر'}))[0]);
  fireEvent.change(screen.getByLabelText('عنوان'),{target:{value:'آسانسور'}});
  fireEvent.change(screen.getByLabelText('توضیحات درخواست'),{target:{value:'نیاز به سرویس'}});
  fireEvent.submit(document.querySelector('form')!);
  fireEvent.click(await screen.findByText(/آسانسور/));
  expect(screen.getByText('نیاز به سرویس')).toBeTruthy();
  expect(screen.getByText('در انتظار رسیدگی')).toBeTruthy();
  expect(screen.queryByRole('button',{name:'تکمیل درخواست'})).toBeNull();
  expect(JSON.parse(String(api.mock.calls[1][1].body))).toMatchObject({type:'repair',unit:'u',title:'آسانسور',body:'نیاز به سرویس'});
 }finally{vi.unstubAllGlobals()}
});

it('shows members their statements without manager actions',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test',manager:false,name:'ساکن'});
 vi.stubGlobal('fetch',vi.fn(async()=>({ok:true,json:async()=>[{
  id:'b',name:'ساختمان',units:[{id:'u',number:'1',area:70,people:[]}],
  events:[{id:'i',unit:'u',role:'resident',type:'invoice',title:'شارژ واحد',number:1,amount:500,at:'2026-12-12T10:00:00Z'}]
 }]})));
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText(/واحد ۱ · شارژ واحد · ساکن/);
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  expect(screen.queryByRole('button',{name:/صندوق/})).toBeNull();
  expect(screen.getByRole('button',{name:'چاپ و PDF',hidden:true})).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('opens unit setup after creating a building from an empty workspace',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const building={id:'',name:'ساختمان جدید من',floors:[],units:[],events:[],canManage:true};
 const requests=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   building.id=JSON.parse(String(options.body)).id;
   return {ok:true,json:async()=>({id:building.id,saved:true})};
  }
  return {ok:true,json:async()=>building.id?[building]:[]};
 });
 vi.stubGlobal('fetch',requests);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان جدید'}));
  fireEvent.change(screen.getByLabelText('نام ساختمان'),{target:{value:building.name}});
  fireEvent.submit(document.querySelector('form')!);
  await screen.findByRole('button',{name:'افزودن طبقه'});
  expect(JSON.parse(String(requests.mock.calls[1][1].body))).toMatchObject({type:'building_create',title:building.name});
 }finally{vi.unstubAllGlobals()}
});

it('requests a Bale code without showing a password field',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{requestCode:'/request_code',verifyCode:'/verify_code'});
 const send=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true}));
 vi.stubGlobal('fetch',send);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const phone=screen.getByLabelText('شماره موبایل');
  expect(document.querySelector('input[type=password]')).toBeNull();
  fireEvent.change(phone,{target:{value:'۰۹۱۲۱۲۳۴۵۶۷'}});
  fireEvent.submit(phone.closest('form')!);
  await screen.findByLabelText('کد ۶ رقمی بله');
  expect(JSON.parse(String(send.mock.calls[0][1].body))).toEqual({phone:'09121234567',invite:'',name:''});
 }finally{vi.unstubAllGlobals()}
});

it('starts manager registration with a name and a Bale challenge',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{requestCode:'/request_code',verifyCode:'/verify_code'});
 const send=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true}));
 vi.stubGlobal('fetch',send);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(screen.getByRole('button',{name:'ثبت‌نام مدیر ساختمان'}));
  const phone=screen.getByLabelText('شماره موبایل');
  fireEvent.change(phone,{target:{value:'۰۹۱۲۱۲۳۴۵۶۷'}});
  fireEvent.change(screen.getByLabelText('نام و نام خانوادگی'),{target:{value:'مدیر نمونه'}});
  fireEvent.submit(phone.closest('form')!);
  await screen.findByLabelText('کد ۶ رقمی بله');
  expect(JSON.parse(String(send.mock.calls[0][1].body))).toEqual({phone:'09121234567',invite:'',name:'مدیر نمونه',signup:true});
 }finally{vi.unstubAllGlobals()}
});

it.each([false,true])('previews and confirms a batch with a legacy period when selected (%s)',async(legacy)=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const b={id:'b',name:'ساختمان',canManage:true,charge_settings:{charge_method:'fixed',rates:{fixed:100},vacancy:'include'},units:[{id:'u',number:'1',area:80,occupants:2,people:[]}],events:[] as any[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const input=JSON.parse(String(options.body));
   if(input.type==='charge_preview')return {ok:true,json:async()=>({rows:[{unit:'u',calculated:100,amount:100}]})};
   if(input.type==='charge_issue'){
    b.events.push({id:'i',number:1,type:'invoice',unit:'u',role:input.role,title:input.title,amount:input.rows[0].amount,at:'2026-12-14T10:00:00Z'});
    return {ok:true,json:async()=>({saved:true,count:1})};
   }
  }
  return {ok:true,json:async()=>[b]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'صدور گروهی شارژ'}))[0]);
  fireEvent.change(screen.getByLabelText('عنوان شارژ'),{target:{value:'شارژ دی'}});
  expect(screen.queryByLabelText('روش محاسبه')).toBeNull();
  const day=screen.getByLabelText('روز در دورهٔ قبلی اجاره (شمسی)');
  expect(document.querySelector('input[type="month"]')).toBeNull();
  if(legacy){
   fireEvent.input(day,{target:{value:'۱۴۰۵/۱۰/۲۰'}});
   expect(document.querySelector('[data-legacy-rental-range]')?.textContent).toBe('۱۴۰۵/۱۰/۱۱ تا ۱۴۰۵/۱۱/۱۱');
  }
  fireEvent.submit(document.querySelector('[data-charge-preview]')!);
  await screen.findByRole('button',{name:'تأیید صدور گروهی'});
  fireEvent.input(document.querySelector('[name=charge_0]')!,{target:{value:'150'}});
  fireEvent.submit(document.querySelector('[data-charge-confirm]')!);
  await screen.findByText(/شارژ دی · ساکن/);
  const posts=api.mock.calls.filter(([,options])=>options.method==='POST').map(([,options])=>JSON.parse(String(options.body)));
  expect(posts[0]).toMatchObject({type:'charge_preview',rates:{fixed:100},rental_period:legacy?'2027-01':''});
  expect(posts[1].rental_period).toBe(legacy?'2027-01':'');
  expect(posts[1]).not.toHaveProperty('legacy_rental_day');
  expect(posts[1]).toMatchObject({type:'charge_issue',id:posts[0].id,rows:[{unit:'u',calculated:100,amount:150}]});
 }finally{vi.unstubAllGlobals()}
});

it('previews only the chosen financial period without changing the full report',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const api=vi.fn(async()=>({ok:true,json:async()=>[{
  id:'b',name:'ساختمان تست',units:[],canManage:true,
  events:[
   {id:'a',type:'expense',category:'maintenance',title:'هزینه دی‌ماه',amount:45,at:'2026-12-31T21:00:00Z'},
   {id:'b',type:'expense',category:'maintenance',title:'هزینه بهمن‌ماه',amount:75,at:'2027-02-14T12:00:00Z'},
  ]
 }]}));
 vi.stubGlobal('fetch',api);
 const click=(name:string)=>fireEvent.click(screen.getAllByRole('button',{name})[0]);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'بودجه و اسناد مالی'});
  click('بودجه و اسناد مالی');
  expect((screen.getByLabelText('تقویم گزارش') as HTMLSelectElement).value).toBe('jalali');
  fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:'1405'}});
  fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:'10'}});
  click('پیش‌نمایش PDF دوره انتخابی');
  expect(screen.getAllByText('۱۴۰۵/۱۰/۰۱ تا ۱۴۰۵/۱۰/۳۰').length).toBeGreaterThan(0);
  expect(screen.getByText('هزینه دی‌ماه')).toBeTruthy();
  expect(screen.queryByText('هزینه بهمن‌ماه')).toBeNull();
  expect(screen.getByText(/بودجه‌های میلادی به این بازه/)).toBeTruthy();
  click('بازگشت به عملکرد مالی');
  fireEvent.change(screen.getByLabelText('تقویم گزارش'),{target:{value:'legacy'}});
  const legacyAnchor=screen.getByLabelText('انتخاب روز از بازهٔ قبلی (شمسی)') as HTMLInputElement;
  expect(legacyAnchor.type).toBe('text');
  expect(document.querySelector('input[type="month"]')).toBeNull();
  fireEvent.input(legacyAnchor,{target:{value:'۱۴۰۵/۱۰/۳۱'}});
  fireEvent.submit(legacyAnchor.form!);
  expect(legacyAnchor.getAttribute('aria-invalid')).toBe('true');
  fireEvent.input(legacyAnchor,{target:{value:'۱۴۰۵/۱۰/۲۰'}});
  fireEvent.submit(legacyAnchor.form!);
  expect(document.activeElement).toBe(screen.getByRole('button',{name:'نمایش بازهٔ قبلی'}));
  expect(screen.getByRole('button',{name:'دانلود Excel دوره انتخابی'})).toBeTruthy();
  click('پیش‌نمایش PDF دوره انتخابی');
  expect(screen.getAllByText('۱۴۰۵/۱۰/۱۱ تا ۱۴۰۵/۱۱/۱۱').length).toBeGreaterThan(0);
  expect(screen.getByText('هزینه دی‌ماه')).toBeTruthy();
  expect(screen.queryByText('هزینه بهمن‌ماه')).toBeNull();
  expect(screen.getByRole('button',{name:'دانلود مستقیم PDF دوره'})).toBeTruthy();
  click('بازگشت به عملکرد مالی');
  fireEvent.change(screen.getByLabelText('نوع گزارش'),{target:{value:'year'}});
  click('پیش‌نمایش PDF دوره انتخابی');
  expect(screen.getByText('هزینه دی‌ماه')).toBeTruthy();
  expect(screen.getByText('هزینه بهمن‌ماه')).toBeTruthy();
  click('گزارش و خروجی');
  click('چاپ یا ذخیره PDF گزارش');
  expect(screen.getByText('هزینه دی‌ماه')).toBeTruthy();
  expect(screen.getByText('هزینه بهمن‌ماه')).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('offers the site and real registration entry in guest mode and after leaving, without writes', async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const cfg={siteHome:'https://apartano.example/',accountEntry:'https://apartano.example/?ideal_app=1', requestCode:'/request_code'};
 const api=vi.fn();
 vi.stubGlobal('idealConfig',cfg);
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  const links=()=>{
   expect(screen.getByRole('link',{name:'صفحهٔ اصلی آپارتانو'}).getAttribute('href')).toBe(cfg.siteHome);
   expect(screen.getByRole('link',{name:'ورود یا ثبت‌نام'}).getAttribute('href')).toBe(cfg.accountEntry);
  };
  fireEvent.click(await screen.findByRole('button',{name:'ورود مهمان'}));
  links();
  fireEvent.click(screen.getByRole('button',{name:'خروج از مهمان'}));
  links();
  fireEvent.click(screen.getByRole('button',{name:'ثبت‌نام مدیر ساختمان'}));
  expect(screen.getByLabelText('نام و نام خانوادگی')).toBeTruthy();
  expect(api).not.toHaveBeenCalled();
 } finally { vi.unstubAllGlobals(); }
});

it('opens an explicit public guest link without fetching an existing member workspace',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const original=location.pathname+location.search+location.hash;
 history.replaceState(null,'','/?ideal_app=1&mode=guest');
 vi.stubGlobal('idealConfig',{
  siteHome:'https://apartano.example/',
  accountEntry:'https://apartano.example/?ideal_app=1',
  url:'/private/workspace',manager:true
 });
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  const leave=await screen.findByRole('button',{name:'خروج از مهمان'});
  expect(screen.getByText('مجتمع آفتاب')).toBeTruthy();
  expect(screen.getByRole('link',{name:'ورود یا ثبت‌نام'}).getAttribute('href')).toBe('https://apartano.example/?ideal_app=1');
  expect(api).not.toHaveBeenCalled();
  fireEvent.click(leave);
  await waitFor(()=>expect(api).toHaveBeenCalledTimes(1));
  expect(await screen.findByRole('button',{name:'ورود مهمان'})).toBeTruthy();
 } finally {
  history.replaceState(null,'',original);
  vi.unstubAllGlobals();
 }
});

it('keeps unit and floor details readable but prevents setup forms on an expired membership',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const details={canManage:true,units:[{id:'u',number:'1',floor:'f',area:70,people:[]}],floors:[{id:'f',name:'طبقهٔ نمونه'}],events:[]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[
  {...details,id:'expired',name:'ساختمان منقضی',plan:{read_only:true,status:'expired',name:'نمونه',units:1,balance:0,rate:0,total:0,period:'ماه'}},
  {...details,id:'active',name:'ساختمان فعال'}
 ]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان منقضی'}));
  const units=()=>screen.getByRole('button',{name:'واحدها',exact:true});
  fireEvent.click(await screen.findByRole('button',{name:'واحدها',exact:true}));
  expect(screen.getByText(/70 متر مربع/)).toBeTruthy();
  expect(screen.getAllByText('طبقهٔ نمونه',{exact:true}).length).toBeGreaterThan(0);
  expect(screen.getByRole('status').textContent).toContain('عضویت را تمدید کنید');
  for(const name of ['افزودن طبقه','افزودن واحد','ورود گروهی واحدها','مدیریت دسترسی واحد']){
   const action=screen.getByRole<HTMLButtonElement>('button',{name});
   expect(action.disabled).toBe(true);
   fireEvent.click(action);
   expect(document.querySelector('form')).toBeNull();
  }
  for(const page of ['unit_save','floor_save']){
   const action=document.querySelector<HTMLButtonElement>('details [data-page="'+page+'"]')!;
   expect(action.disabled).toBe(true);
   fireEvent.click(action);
   expect(document.querySelector('form')).toBeNull();
  }
  expect(api).toHaveBeenCalledTimes(1);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان فعال'}));
  fireEvent.click(units());
  const add=screen.getByRole<HTMLButtonElement>('button',{name:'افزودن طبقه'});
  expect(add.disabled).toBe(false);
  fireEvent.click(add);
  expect(screen.getByLabelText('عنوان طبقه')).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('blocks financial entry screens but keeps reports and voting available on an expired membership',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const building={id:'expired',name:'ساختمان نمونه',canManage:true,
  units:[{id:'u',number:'1',area:70,people:[]}],floors:[],events:[],
  polls:[{id:'poll',title:'زمان جلسه',eligible:['u'],options:['شنبه'],closed:false}],
  plan:{read_only:true,status:'expired',name:'نمونه',units:1,balance:0,rate:0,total:0,period:'ماه'}};
 const api=vi.fn(async(_url:string,options:RequestInit)=>({ok:true,
  json:async()=>options.method==='POST'?{saved:true}:[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const root=await screen.findByText(/مدیر نمونه، خوش آمدید/);
  expect(root).toBeTruthy();
  for(const name of ['صدور شارژ','صدور گروهی شارژ','ثبت دریافت','ثبت هزینه']){
   const controls=screen.getAllByRole<HTMLButtonElement>('button',{name,exact:true});
   expect(controls.every(control=>control.disabled)).toBe(true);
   controls.forEach(control=>fireEvent.click(control));
   expect(document.querySelector('form')).toBeNull();
  }
  fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="reports"]')!);
  expect(screen.getByRole('heading',{name:'گزارش و خروجی',exact:true})).toBeTruthy();
  fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="polls"]')!);
  fireEvent.click(screen.getByText('زمان جلسه'));
  fireEvent.submit(screen.getByRole('button',{name:'ثبت رأی'}).closest('form')!);
  await waitFor(()=>expect(api.mock.calls.some(([,opts])=>opts.body&&JSON.parse(String(opts.body)).type==='poll_vote')).toBe(true));
  const writes=api.mock.calls.filter(([,opts])=>opts.method==='POST');
  expect(writes).toHaveLength(1);
 }finally{vi.unstubAllGlobals()}
});

it('focuses invalid unit area and occupancy fields before saving and accepts Persian digits',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const building={id:'b',name:'ساختمان نمونه',canManage:true,units:[],
  floors:[{id:'floor',name:'طبقه اول'}],events:[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>({ok:true,
  json:async()=>options.method==='POST'?{saved:true}:[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'واحدها',exact:true}));
  fireEvent.click(screen.getByRole('button',{name:'افزودن واحد'}));
  const title=screen.getByLabelText<HTMLInputElement>('شماره واحد');
  const area=screen.getByLabelText<HTMLInputElement>('متراژ');
  const occupants=screen.getByLabelText<HTMLInputElement>(/تعداد ساکنان/);
  const form=area.closest('form')!;
  const enter=(node:HTMLInputElement,value:string)=>fireEvent.input(node,{target:{value}});
  enter(title,'۱۲'); enter(area,'۱e۲'); enter(occupants,'-۱');
  fireEvent.submit(form);
  expect(area.getAttribute('aria-invalid')).toBe('true');
  expect(document.activeElement).toBe(area);
  expect(screen.getByText(/متراژ را.*عدد صحیح/)).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(1);
  enter(area,'۹۵');
  fireEvent.submit(form);
  expect(area.hasAttribute('aria-invalid')).toBe(false);
  expect(document.activeElement).toBe(occupants);
  expect(title.value).toBe('۱۲');
  expect(api).toHaveBeenCalledTimes(1);
  enter(occupants,'۰');
  fireEvent.submit(form);
  await waitFor(()=>expect(api.mock.calls.some(([,opts])=>opts.method==='POST')).toBe(true));
  const post=api.mock.calls.find(([,opts])=>opts.method==='POST')!;
  expect(JSON.parse(String(post[1].body))).toMatchObject({type:'unit_save',area:95,occupants:0,floor:'floor'});
 }finally{vi.unstubAllGlobals()}
});

it('keeps funds and check history readable but blocks writes until membership is active',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const events=[
  {id:'bank',type:'fund_create',kind:'bank',title:'صندوق نمونه',amount:1200,at:'2026-12-15T10:00:00Z'},
  {id:'check',type:'check_create',direction:'issued',reference:'QA-101',bank:'بانک نمونه',party:'تأمین‌کننده نمونه',fund:'bank',amount:100,due:'2026-12-20',at:'2026-12-15T10:00:00Z'}
 ];
 const building={id:'expired',name:'ساختمان نمونه',canManage:true,units:[],floors:[],events,plan:{read_only:true,status:'expired',name:'آزمایشی',units:1,balance:0,rate:0,total:0,period:'ماه'}};
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,json:async()=>[building,{...building,id:'active',name:'ساختمان فعال',plan:{...building.plan,read_only:false,status:'active'}}]}));
 const confirm=vi.fn(()=>false);
 vi.stubGlobal('fetch',api);vi.stubGlobal('confirm',confirm);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان نمونه',exact:true}));
  const open=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
  const control=(name:string)=>screen.getByRole<HTMLButtonElement>('button',{name,exact:true});
  open('funds');
  expect(screen.getByText(/صندوق نمونه ·/)).toBeTruthy();
  for(const name of ['صندوق جدید','انتقال بین صندوق‌ها','تطبیق موجودی صندوق']){
   expect(control(name).disabled).toBe(true);
   expect(control(name).getAttribute('aria-describedby')).toBe('ideal-membership-readonly');
   fireEvent.click(control(name));
   expect(document.querySelector('form')).toBeNull();
  }
  open('checks');
  fireEvent.click(screen.getByText(/QA-101/));
  expect(screen.getByText(/بانک نمونه/)).toBeTruthy();
  for(const name of ['ثبت چک جدید','ثبت وصول / پرداخت','ثبت برگشت']){
   expect(control(name).disabled).toBe(true);
   fireEvent.click(control(name));
  }
  expect(confirm).not.toHaveBeenCalled();
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان فعال'}));
  open('funds');
  expect(control('صندوق جدید').disabled).toBe(false);
  fireEvent.click(control('صندوق جدید'));
  expect(screen.getByLabelText('نام صندوق')).toBeTruthy();
  open('checks');
  expect(control('ثبت چک جدید').disabled).toBe(false);
 }finally{vi.unstubAllGlobals()}
});

it('keeps recurring plans readable and disables creation, execution and stop for expired managers',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const events=[{id:'rule',type:'recurring_save',kind:'repair',title:'سرویس آسانسور',on:'2020-01-01'},
  {type:'recurring_run',target:'rule',period:'2020-01',documents:['d']}];
 const plan={read_only:true,status:'expired',name:'آزمایشی',units:1,balance:0,rate:0,total:0,period:'ماه'};
 const building={id:'expired',name:'ساختمان نمونه',canManage:true,units:[],floors:[],events,plan};
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,json:async()=>[building,{...building,id:'active',name:'ساختمان فعال',plan:{...plan,read_only:false,status:'active'}}]}));
 const confirm=vi.fn(()=>false);
 vi.stubGlobal('fetch',api);vi.stubGlobal('confirm',confirm);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان نمونه',exact:true}));
  const open=()=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="recurring"]')!);
  const control=(name:string)=>screen.getByRole<HTMLButtonElement>('button',{name,exact:true});
  open();
  fireEvent.click(screen.getByText(/سرویس آسانسور/));
  expect(screen.getByText(/دوره ۱۳۹۸\/۱۰\/۱۱ تا ۱۳۹۸\/۱۱\/۱۱/)).toBeTruthy();
  const names=['تعریف برنامه ماهانه','ثبت دوره جاری','توقف برنامه'];
  for(const name of names){
   const b=control(name);
   expect(b.disabled).toBe(true);
   expect(b.getAttribute('aria-describedby')).toBe('ideal-membership-readonly');
   fireEvent.click(b);
  }
  expect(document.querySelector('form')).toBeNull();
  expect(confirm).not.toHaveBeenCalled();
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان فعال'}));
  open();
  fireEvent.click(screen.getByText(/سرویس آسانسور/));
  for(const name of names)expect(control(name).disabled).toBe(false);
  fireEvent.click(control('ثبت دوره جاری'));
  expect(confirm).toHaveBeenCalledTimes(1);
  fireEvent.click(control('تعریف برنامه ماهانه'));
  expect(screen.getByLabelText('عنوان')).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('shows meter readings and issued bills without offering writes to an expired manager',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const events=[
  {id:'m',type:'meter_create',kind:'water',scope:'shared',title:'کنتور آب نمونه',reading:100,on:'2026-11-15'},
  {id:'r1',type:'meter_read',target:'m',reading:120,previous:100,consumption:20,on:'2026-11-25'},
  {type:'meter_bill',target:'r1',amount:1500},
  {id:'r2',type:'meter_read',target:'m',reading:131,previous:120,consumption:11,on:'2026-12-15'}
 ];
 const plan={read_only:true,status:'expired',name:'آزمایشی',units:1,balance:0,rate:0,total:0,period:'ماه'};
 const building={id:'expired',name:'ساختمان نمونه',canManage:true,units:[],floors:[],events,plan};
 const api=vi.fn(async(_url:string,_options:RequestInit)=>({ok:true,json:async()=>[building,{...building,id:'active',name:'ساختمان فعال',plan:{...plan,read_only:false,status:'active'}}]}));
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان نمونه',exact:true}));
  const open=()=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="meters"]')!);
  const control=(name:string)=>screen.getByRole<HTMLButtonElement>('button',{name,exact:true});
  const expand=()=>{
   fireEvent.click(screen.getByText(/کنتور آب نمونه/));
   fireEvent.click(screen.getByText(/۱۴۰۵\/۰۹\/۰۴ · مصرف/));
   fireEvent.click(screen.getByText(/۱۴۰۵\/۰۹\/۲۴ · مصرف/));
  };
  open();
  expand();
  expect(screen.getByText(/قبض صادر شد/)).toBeTruthy();
  expect(screen.getByText(/عدد فعلی/)).toBeTruthy();
  const names=['تعریف کنتور جدید','ثبت قرائت','تعویض کنتور','صدور قبض'];
  for(const name of names){
   const b=control(name);
   expect(b.disabled).toBe(true);
   expect(b.getAttribute('aria-describedby')).toBe('ideal-membership-readonly');
   fireEvent.click(b);
  }
  expect(document.querySelector('form')).toBeNull();
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان فعال'}));
  open();
  expand();
  for(const name of names)expect(control(name).disabled).toBe(false);
  fireEvent.click(control('صدور قبض'));
  expect(screen.getByLabelText('مبلغ یا نرخ (تومان)')).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('uses a Persian calendar for meter entry and keeps the existing ISO API payload',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر نمونه'});
 const building={id:'b1',name:'ساختمان نمونه',canManage:true,units:[],floors:[],events:[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>({ok:true,json:async()=>options.method==='POST'?{}:[building]}));
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText('ساختمان نمونه');
  fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="meters"]')!);
  fireEvent.click(screen.getByRole('button',{name:'تعریف کنتور جدید'}));
  expect(screen.getByRole('button',{name:'انتخاب تاریخ شمسی'})).toBeTruthy();
  const field=screen.getByLabelText(/تاریخ.*شمسی/) as HTMLInputElement;
  expect(field.type).toBe('text');
  fireEvent.input(screen.getByLabelText('نام کنتور'),{target:{value:'آب'}});
  fireEvent.input(screen.getByLabelText('عدد کنتور'),{target:{value:'۱۵۰'}});
  fireEvent.input(field,{target:{value:'۱۴۰۵/۰۷/۳۱'}});
  fireEvent.submit(field.form!);
  expect(field.getAttribute('aria-invalid')).toBe('true');
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
  fireEvent.input(field,{target:{value:'۱۴۰۵/۰۹/۲۴'}});
  fireEvent.submit(field.form!);
  await waitFor(()=>expect(api.mock.calls.some(([,options])=>options.method==='POST')).toBe(true));
  const post=api.mock.calls.find(([,options])=>options.method==='POST')!;
  expect(JSON.parse(String(post[1].body))).toMatchObject({type:'meter_create',reading:150,on:'2026-12-15'});
 }finally{vi.unstubAllGlobals()}
});

it('opens the in-app Persian calendar from the date field and supports month and year jumps',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مهمان نمونه',siteHome:'https://example.test'});
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  const guest=await screen.findByRole('button',{name:'ورود مهمان'});
  fireEvent.click(guest);
  fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="meters"]')!);
  fireEvent.click(screen.getByRole('button',{name:'تعریف کنتور جدید'}));
  const field=screen.getByLabelText(/تاریخ.*شمسی/) as HTMLInputElement;
  const toggle=screen.getByRole('button',{name:'انتخاب تاریخ شمسی'});
  const panel=document.getElementById(toggle.getAttribute('aria-controls')!)!;
  expect(panel.hidden).toBe(true);
  field.focus();
  expect(panel.hidden).toBe(false);
  expect(toggle.getAttribute('aria-expanded')).toBe('true');
  fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:'1300'}});
  fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:'2'}});
  fireEvent.click(screen.getByRole('button',{name:'ماه قبل'}));
  expect((screen.getByRole('button',{name:'ماه قبل'}) as HTMLButtonElement).disabled).toBe(true);
  expect(document.activeElement).toBe(screen.getByLabelText('ماه شمسی'));
  expect(screen.getByRole('button',{name:'۱ فروردین ۱۳۰۰'})).toBeTruthy();
  fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:'1578'}});
  fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:'11'}});
  fireEvent.click(screen.getByRole('button',{name:'ماه بعد'}));
  expect((screen.getByRole('button',{name:'ماه بعد'}) as HTMLButtonElement).disabled).toBe(true);
  expect(document.activeElement).toBe(screen.getByLabelText('ماه شمسی'));
  fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:'1403'}});
  fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:'12'}});
  fireEvent.click(screen.getByRole('button',{name:'۳۰ اسفند ۱۴۰۳'}));
  expect(field.value).toBe('۱۴۰۳/۱۲/۳۰');
  expect(panel.hidden).toBe(true);
  expect(document.activeElement).toBe(toggle);
  fireEvent.click(field);
  expect(panel.hidden).toBe(false);
  expect(panel.querySelector('[data-cal-day="1403/12/30"]')?.getAttribute('aria-pressed')).toBe('true');
  fireEvent.keyDown(field,{key:'Escape'});
  expect(panel.hidden).toBe(true);
  fireEvent.click(toggle);
  expect(panel.hidden).toBe(false);
  fireEvent.click(toggle);
  expect(panel.hidden).toBe(true);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('shows two populated guest buildings and multiple months of elevator and guard expenses',async()=>{
 vi.resetModules();
 document.body.innerHTML='<main id="ideal-app"></main>';
 const original=location.pathname+location.search+location.hash;
 history.replaceState(null,'','/?ideal_app=1&mode=guest');
 vi.stubGlobal('idealConfig',{url:'/test',siteHome:'https://example.test'});
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  expect(await screen.findByText('مجتمع آفتاب')).toBeTruthy();
  const switchBuilding=()=>fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  const nav=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
  expect(screen.queryByText('مجتمع بهار')).toBeNull();
  nav('finance');
  expect(screen.queryByLabelText('تقویم گزارش')).toBeNull();
  expect(document.querySelector('input[type=month]')).toBeNull();
  const y=Number((screen.getByLabelText('سال شمسی') as HTMLSelectElement).value);
  const m=Number((screen.getByLabelText('ماه شمسی') as HTMLSelectElement).value);
  for(const [index,units,floors] of [[0,24,13],[1,5,5]]){
   if(index===1){
    switchBuilding();
    expect(screen.getByRole('button',{name:'مجتمع آفتاب'})).toBeTruthy();
    fireEvent.click(screen.getByRole('button',{name:'مجتمع بهار'}));
    expect(screen.queryByText('مجتمع آفتاب')).toBeNull();
   }
   nav('units');
   const links=Array.from(document.querySelectorAll<HTMLButtonElement>('main details [data-page="unit_save"]'));
   expect(links).toHaveLength(units);
   expect(document.querySelectorAll('main details [data-page="floor_save"]')).toHaveLength(floors);
   if(index===0){
    expect(screen.getByText('همکف · فقط لابی و نگهبانی')).toBeTruthy();
    const counts=new Map<string,number>();
    for(const link of links){
     const label=link.closest('details')?.querySelector('summary')?.textContent||'';
     expect(label).not.toContain('همکف');
     const level=label.split(' · ').at(-1)!;
     counts.set(level,(counts.get(level)||0)+1);
    }
    expect([...counts.values()]).toEqual(Array(12).fill(2));
   }
   nav('finance');
   for(const offset of [1,2,3,4,5]){
    const ordinal=y*12+m-1-offset;
    fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:String(Math.floor(ordinal/12))}});
    fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:String(ordinal%12+1)}});
    expect(screen.getByText(new RegExp('بودجه '+(index===0?'۵٬۸۰۰٬۰۰۰':'۱٬۴۰۰٬۰۰۰')))).toBeTruthy();
    fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش PDF دوره انتخابی'}));
    for(const name of ['سرویس و نگهداری آسانسور','تعمیر آسانسور','حقوق نگهبان']){
     expect(screen.getByText(name)).toBeTruthy();
    }
    nav('finance');
   }
  }
  expect(api).not.toHaveBeenCalled();
 }finally{history.replaceState(null,'',original);vi.unstubAllGlobals()}
});

it('saves a Persian budget revision in the chosen month and reopens that report',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const events=[{type:'budget_save',period:'2026-12',category:'maintenance',amount:98765}];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   events.push(JSON.parse(String(options.body)));
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[{id:'b',name:'ساختمان',canManage:true,units:[],events}]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const update=(label:string,value:string)=>fireEvent.change(screen.getByLabelText(label),{target:{value}});
  fireEvent.click(await screen.findByRole('button',{name:'بودجه و اسناد مالی'}));
  fireEvent.click(screen.getByRole('button',{name:'تعیین بودجه'}));
  update('سال بودجهٔ شمسی','1404');
  update('ماه بودجهٔ شمسی','1');
  update('دسته هزینه','maintenance');
  update('بودجه (تومان)','۲۰۰');
  fireEvent.submit(document.querySelector('form')!);
  await screen.findByRole('button',{name:'پیش‌نمایش PDF دوره انتخابی'});
  const write=api.mock.calls.find(([,options])=>options.method==='POST')!;
  expect(JSON.parse(String(write[1].body))).toMatchObject({type:'budget_save',period:'j-1404-01',category:'maintenance',amount:200});
  expect((screen.getByLabelText('سال شمسی') as HTMLSelectElement).value).toBe('1404');
  expect((screen.getByLabelText('ماه شمسی') as HTMLSelectElement).value).toBe('1');
  fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش PDF دوره انتخابی'}));
  expect(screen.getByText('۱۴۰۴/۰۱/۰۱ تا ۱۴۰۴/۰۱/۳۱',{selector:'bdi'})).toBeTruthy();
  expect(screen.getAllByText('۲۰۰').length).toBeGreaterThan(0);
  expect(screen.queryByText('۹۸٬۷۶۵')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'بازگشت به عملکرد مالی'}));
  update('تقویم گزارش','legacy');
  fireEvent.click(screen.getByRole('button',{name:'تعیین بودجه'}));
  const legacyDay=screen.getByLabelText('روز در بازهٔ بودجهٔ قبلی (شمسی)') as HTMLInputElement;
  expect(legacyDay.type).toBe('text');
  expect(document.querySelector('input[type="month"]')).toBeNull();
  fireEvent.input(legacyDay,{target:{value:'۱۴۰۵/۱۰/۲۰'}});
  expect(document.querySelector('[data-legacy-budget-range]')?.textContent).toBe('۱۴۰۵/۱۰/۱۱ تا ۱۴۰۵/۱۱/۱۱');
  update('دسته هزینه','maintenance');
  update('بودجه (تومان)','۳۰۰');
  fireEvent.submit(legacyDay.form!);
  await screen.findByRole('button',{name:'پیش‌نمایش PDF دوره انتخابی'});
  const writes=api.mock.calls.filter(([,options])=>options.method==='POST');
  const legacy=JSON.parse(String(writes[1][1].body));
  expect(legacy).toMatchObject({type:'budget_save',period:'2027-01',category:'maintenance',amount:300});
  expect(legacy).not.toHaveProperty('legacy_budget_day');
  expect(events[0].amount).toBe(98765);
 }finally{vi.unstubAllGlobals()}
});

it.each([false,true])('previews a Solar Hijri rental month without issuance (transition=%s)',async(transition)=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const building={id:'b',name:'ساختمان',canManage:true,charge_settings:{charge_method:'fixed',rates:{fixed:100},vacancy:'include'},units:[{id:'u',number:'1',area:80,occupants:2,people:[]}],events:[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>options.method==='POST'
  ? {ok:true,json:async()=>({rows:[{unit:'u',calculated:100,amount:100}],rental:{preview_only:true,bounds:{start:transition?'2025-03-01':'2025-02-19',end:'2025-03-20'},rows:[{unit:'u',credit:20,debit:0,prior_credit:0}],...(transition?{transition:{period:'j-1403-12',closed_through:'2025-02-28',covered_days:20,month_days:30}}:{})}})}
  : {ok:true,json:async()=>[building]});
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'صدور گروهی شارژ'}))[0]);
  fireEvent.change(screen.getByLabelText('عنوان شارژ'),{target:{value:'آزمون اجاره'}});
  expect(screen.queryByLabelText('روش محاسبه')).toBeNull();
  const select=screen.getByLabelText('ماه شمسی اجاره');
  select.closest('details')!.open=true;
  fireEvent.change(screen.getByLabelText('سال شمسی اجاره'),{target:{value:'1403'}});
  fireEvent.change(select,{target:{value:'12'}});
  fireEvent.click(screen.getByRole('button',{name:transition?'پیش‌نمایش گذار از میلادی':'نمایش اجارهٔ شمسی'}));
  if(transition){
   await screen.findByText(/۲۰ روز از ۳۰ روز ماه شمسی/);
   expect(screen.getByText(/۱۴۰۳\/۱۲\/۱۱ تا ۱۴۰۳\/۱۲\/۳۰/)).toBeTruthy();
   expect(screen.getByText(/آخرین روزی که قبلاً.*۱۴۰۳\/۱۲\/۱۰/)).toBeTruthy();
  }else await screen.findByText(/۱۴۰۳\/۱۲\/۰۱ تا ۱۴۰۳\/۱۲\/۳۰/);
  expect(document.querySelector('[data-rental-readonly] [name=charge_0]')?.hasAttribute('readonly')).toBe(true);
  expect(screen.queryByRole('button',{name:'تأیید صدور گروهی'})).toBeNull();
  const posts=api.mock.calls.filter(([,options])=>options.method==='POST').map(([,options])=>JSON.parse(String(options.body)));
  expect(posts).toHaveLength(1);
  expect(posts[0]).toMatchObject({type:'charge_preview',rental_period:'j-1403-12'});
  expect(posts[0].rental_transition_preview).toBe(transition?true:undefined);
 }finally{vi.unstubAllGlobals()}
});

it('saves a buildings charge formula in settings, then opens group issuance without asking again',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const building={id:'setup',name:'ساختمان تنظیمات',canManage:true,charge_settings:null as any,units:[{id:'u',number:'1',area:80,occupants:2,people:[]}],events:[]};
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const data=JSON.parse(String(options.body));
   if(data.type==='charge_settings_save'){building.charge_settings={charge_method:data.charge_method,rates:data.rates,vacancy:data.vacancy};}
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[building]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const group=()=>screen.getAllByRole('button',{name:'صدور گروهی شارژ'})[0];
  fireEvent.click((await screen.findAllByRole('button',{name:'صدور گروهی شارژ'}))[0]);
  expect(document.querySelector('[data-charge-preview]')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'رفتن به تنظیمات شارژ'}));
  fireEvent.change(screen.getByLabelText('روش محاسبه'),{target:{value:'area'}});
  fireEvent.change(screen.getByLabelText('نرخ هر متر مربع (تومان)'),{target:{value:'۲۵۰۰'}});
  fireEvent.submit(document.querySelector('[data-charge-settings]')!);
  await screen.findByText('ثبت شد');
  fireEvent.click(group());
  expect(screen.getByText('شارژ متراژی')).toBeTruthy();
  expect(screen.queryByLabelText('روش محاسبه')).toBeNull();
  expect(screen.queryByLabelText('نرخ هر متر مربع (تومان)')).toBeNull();
  expect(document.querySelector('[data-charge-preview]')).toBeTruthy();
  expect(api.mock.calls.filter(([,options])=>options.method==='POST').map(([,options])=>JSON.parse(String(options.body)))).toEqual([
   expect.objectContaining({building:'setup',type:'charge_settings_save',charge_method:'area',rates:{area:2500},vacancy:'include'})
  ]);
 }finally{vi.unstubAllGlobals()}
});

it('searches and unambiguously selects the receiving unit with optional description for a standalone manual receipt',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'مدیر'});
 const building={id:'a',name:'ساختمان دریافت',canManage:true,units:[
  {id:'one',number:'012',block:'A',area:70,people:[]},
  {id:'two',number:'012',block:'B',area:75,people:[]},
  {id:'three',number:'25',block:'B',area:80,people:[]}
 ],events:[] as any[]};
 const writes:any[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const data=JSON.parse(String(options.body));writes.push(data);
   building.events.push({...data,number:writes.length,at:'2026-12-17T08:00:00Z'});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[building]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText('ساختمان دریافت');
  fireEvent.click(document.querySelector('[data-page=payment]')!);
  const form=document.querySelector<HTMLFormElement>('[data-unit-receipt]')!;
  expect(form).toBeTruthy();
  const search=screen.getByLabelText('جست‌وجوی واحد') as HTMLInputElement;
  const unit=screen.getByLabelText('شماره واحد') as HTMLSelectElement;
  const description=screen.getByLabelText('توضیحات (اختیاری)') as HTMLInputElement;
  expect(description.required).toBe(false);
  fireEvent.input(search,{target:{value:'۰۱۲ B'}});
  expect([...unit.options].map(o=>o.value)).toEqual(['','two']);
  fireEvent.change(unit,{target:{value:'two'}});
  fireEvent.input(search,{target:{value:'ناموجود'}});
  expect(unit.value).toBe('');
  expect(screen.getByText('واحدی با این جست‌وجو پیدا نشد.')).toBeTruthy();
  fireEvent.input(search,{target:{value:'٠١٢ B'}});
  fireEvent.change(unit,{target:{value:'two'}});
  fireEvent.change(description,{target:{value:'بابت شارژ آذرماه'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'cash'}});
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۳۰۰۰۰'}});
  fireEvent.submit(form);
  await screen.findByText('ثبت شد');
  expect(writes[0]).toMatchObject({type:'advance_deposit',building:'a',unit:'two',amount:30000,title:'بابت شارژ آذرماه',method:'cash',role:'resident'});
  expect(writes[0].target).toBeUndefined();
  expect(document.body.textContent).toContain('بابت شارژ آذرماه');
  fireEvent.click(screen.getByRole('button',{name:'ثبت دریافت از واحد'}));
  const next=document.querySelector<HTMLFormElement>('[data-unit-receipt]')!;
  fireEvent.change(screen.getByLabelText('شماره واحد'),{target:{value:'one'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'pos'}});
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value:'10000'}});
  fireEvent.submit(next);
  await screen.findByText('ثبت شد');
  expect(writes[1]).toMatchObject({unit:'one',amount:10000,method:'pos'});
  expect(writes[1].title).toBeUndefined();
  expect(writes).toHaveLength(2);
 }finally{vi.unstubAllGlobals()}
});
