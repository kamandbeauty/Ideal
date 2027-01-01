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
  click('مجتمع آفتاب');
  expect(screen.queryByText('مجتمع بهار')).toBeNull();
  for(const name of ['صدور شارژ','ثبت دریافت','ثبت هزینه','درخواست تعمیر','ساختمان جدید']){
   click(name);
   expect(document.querySelector('form')).toBeTruthy();
   submit();
   expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
   expect(document.querySelector('form')).toBeNull();
  }
  click('واحدها');
  fireEvent.click(document.querySelector('[data-page=floor_save][data-target=""]')!);
  const guestDialog=screen.getByRole('dialog'),floor=guestDialog.querySelector<HTMLInputElement>('[name=title]')!;
  fireEvent.input(floor,{target:{value:'طبقه جدید'}});
  fireEvent.submit(floor.form!);
  expect(guestDialog.textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
  expect(floor.value).toBe('طبقه جدید');
  const discard=vi.spyOn(window,'confirm').mockReturnValue(true);
  fireEvent.click(guestDialog.querySelector('[data-dialog-close]')!);
  expect(discard).toHaveBeenCalledTimes(1);discard.mockRestore();
  expect(document.querySelector('dialog')).toBeNull();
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
},15000);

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
  fireEvent.change(screen.getByLabelText('سال شمسی'),{target:{value:'1405'}});
  fireEvent.change(screen.getByLabelText('ماه شمسی'),{target:{value:'10'}});
  expect(screen.getByText('پرداختی واقعی').nextElementSibling?.textContent).toContain('۴۵');
  expect(screen.getByText('خالص جریان نقد').nextElementSibling?.textContent).toMatch(/[-−]۴۵/);

  expect(screen.getByRole('button',{name:'دانلود Excel دوره انتخابی'})).toBeTruthy();
  click('پیش‌نمایش PDF دوره انتخابی');
  expect(screen.getAllByText('۱۴۰۵/۱۰/۰۱ تا ۱۴۰۵/۱۰/۳۰').length).toBeGreaterThan(0);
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
  fireEvent.click(screen.getByRole('button',{name:'مجتمع آفتاب'}));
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
  expect(screen.queryByText('ساختمان فعال')).toBeNull();
  const units=()=>screen.getByRole('button',{name:'واحدها',exact:true});
  fireEvent.click(await screen.findByRole('button',{name:'واحدها',exact:true}));
  expect(screen.getByText(/70 متر مربع/)).toBeTruthy();
  expect(screen.getAllByText('طبقهٔ نمونه',{exact:true}).length).toBeGreaterThan(0);
  expect(screen.getByRole('status',{name:'وضعیت عضویت'}).textContent).toContain('عضویت را تمدید کنید');
  expect(screen.getByRole<HTMLButtonElement>('button',{name:'Excel فهرست واحدها'}).disabled).toBe(false);
  expect(screen.getByRole<HTMLButtonElement>('button',{name:'PDF فهرست واحدها'}).disabled).toBe(false);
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
  fireEvent.click(screen.getByRole('button',{name:'بازگشت به داشبورد'}));
  expect(screen.getByText('ساختمان منقضی')).toBeTruthy();
  expect(screen.queryByText('ساختمان فعال')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان فعال'}));
  expect(screen.queryByText('ساختمان منقضی')).toBeNull();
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
  const chooser=await screen.findByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'});
  expect(document.activeElement).toBe(chooser);
  expect(screen.queryByRole('heading',{name:'خانه'})).toBeNull();
  fireEvent.click(document.querySelector<HTMLButtonElement>('[data-page="building_open"]')!);
  const open=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
  const control=(name:string)=>screen.getByRole<HTMLButtonElement>('button',{name,exact:true});
  open('funds');
  const balances=screen.getByRole('region',{name:'مانده صندوق‌ها'});
  expect(balances.textContent).toContain('صندوق نمونه ·');
  expect(screen.getByText('مانده کل صندوق‌ها').nextElementSibling?.textContent).toMatch(/۱[٬,]۲۰۰/);
  expect(screen.getByRole('region',{name:'انتقال‌های ثبت‌شده'}).textContent).toContain('انتقالی ثبت نشده است.');
  for(const name of ['صندوق جدید','انتقال بین صندوق‌ها','تطبیق موجودی صندوق']){
   expect(control(name).disabled).toBe(true);
   expect(control(name).getAttribute('aria-describedby')).toBe('ideal-membership-readonly');
   fireEvent.click(control(name));
   expect(document.querySelector('form')).toBeNull();
  }
  open('checks');
  expect(screen.getByRole('region',{name:'فهرست چک‌ها'}).textContent).toContain('QA-101');
  fireEvent.click(screen.getByText(/QA-101/));
  expect(screen.getByText(/بانک نمونه/)).toBeTruthy();
  for(const name of ['ثبت چک جدید','ثبت وصول / پرداخت','ثبت برگشت']){
   expect(control(name).disabled).toBe(true);
   fireEvent.click(control(name));
  }
  expect(confirm).not.toHaveBeenCalled();
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(document.querySelectorAll<HTMLButtonElement>('[data-page="building_open"]')[1]);
  open('funds');
  expect(control('صندوق جدید').disabled).toBe(false);
  fireEvent.click(control('صندوق جدید'));
  expect(screen.getByLabelText('نام صندوق')).toBeTruthy();
  fireEvent.click(document.querySelector('dialog [data-dialog-close]')!);
  expect(screen.queryByRole('dialog')).toBeNull();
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
  const chooser=await screen.findByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'});
  expect(document.activeElement).toBe(chooser);
  expect(screen.queryByRole('heading',{name:'خانه'})).toBeNull();
  fireEvent.click(document.querySelector<HTMLButtonElement>('[data-page="building_open"]')!);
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
  fireEvent.click(document.querySelectorAll<HTMLButtonElement>('[data-page="building_open"]')[1]);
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
  const chooser=await screen.findByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'});
  expect(document.activeElement).toBe(chooser);
  expect(screen.queryByRole('heading',{name:'خانه'})).toBeNull();
  fireEvent.click(document.querySelector<HTMLButtonElement>('[data-page="building_open"]')!);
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
  fireEvent.click(document.querySelectorAll<HTMLButtonElement>('[data-page="building_open"]')[1]);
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
  await screen.findByRole('heading',{name:'خانه'});
  expect(screen.queryByRole('button',{name:'تعویض ساختمان'})).toBeNull();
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
  fireEvent.click(screen.getByRole('button',{name:'مجتمع آفتاب'}));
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
  await screen.findByRole('heading',{name:'کدام ساختمان را می‌خواهید ببینید؟'});
  const nav=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
  const names=['مجتمع آفتاب','مجتمع بهار'];
  const choose=(index:number)=>fireEvent.click(screen.getByRole('button',{name:names[index]}));
  choose(0);
  nav('finance');
  expect(screen.queryByLabelText('تقویم گزارش')).toBeNull();
  expect(document.querySelector('input[type=month]')).toBeNull();
  const y=Number((screen.getByLabelText('سال شمسی') as HTMLSelectElement).value);
  const m=Number((screen.getByLabelText('ماه شمسی') as HTMLSelectElement).value);
  for(const [index,units,floors] of [[0,24,13],[1,5,5]]){
   if(index){
    fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
    choose(index);
   }
   expect(screen.queryByText(names[1-index])).toBeNull();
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

it('shows announcements and rules in separate cards without offering members a publishing form',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,name:'ساکن'});
 const building={id:'b',name:'ساختمان',units:[],events:[
  {type:'announcement',title:'سرویس آسانسور',body:'پنجشنبه',at:'2026-12-16T08:00:00Z'},
  {type:'rule',title:'ساعت سکوت',body:'بعد از ساعت ۲۲',at:'2026-12-16T08:00:00Z'}
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'تابلو اعلانات و قوانین'}));
  const announcements=screen.getByRole('region',{name:'اعلان‌ها'});
  const rules=screen.getByRole('region',{name:'قوانین'});
  expect(announcements.querySelector('summary')?.textContent).toBe('سرویس آسانسور');
  expect(rules.querySelector('summary')?.textContent).toBe('ساعت سکوت');
  expect(screen.queryByRole('button',{name:'انتشار در این ساختمان'})).toBeNull();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('filters the manager ledger by fund and Persian month without changing the balance or writing',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const building={id:'b',name:'ساختمان',canManage:true,units:[],events:[
  {type:'fund_create',id:'bank',title:'بانک',kind:'bank',amount:0,at:'2026-11-25T10:00:00Z'},
  {type:'expense',id:'e1',title:'سرویس آسانسور',fund:'bank',amount:100,at:'2026-12-25T10:00:00Z'},
  {type:'expense',id:'e2',title:'نظافت',fund:'default',amount:200,at:'2026-12-25T10:00:00Z'}
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'گردش صندوق'}))[0]);
  const table=screen.getByRole('table',{name:'تراکنش‌های صندوق'});
  const ledger=table.closest('.ideal-ledger')!;
  const balance=ledger.querySelector('strong')?.textContent;
  fireEvent.change(ledger.querySelector('[data-ledger-filter=fund]')!,{target:{value:'bank'}});
  expect(table.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(2);
  const months=ledger.querySelector<HTMLSelectElement>('[data-ledger-filter=month]')!;
  expect(months.options).toHaveLength(3);
  fireEvent.change(months,{target:{value:months.options[1].value}});
  const shown=table.querySelectorAll('tbody tr:not([hidden])');
  expect(shown).toHaveLength(1);
  expect(shown[0].textContent).toContain('سرویس آسانسور');
  expect(ledger.querySelector('strong')?.textContent).toBe(balance);
  fireEvent.click(screen.getByRole('button',{name:'دریافت و پرداخت'}));
  const documents=screen.getByRole('table',{name:'اسناد دریافت و پرداخت'});
  expect(documents.querySelectorAll('tbody tr')).toHaveLength(2);
  const kind=documents.closest('.ideal-ledger')!.querySelector('[data-ledger-filter=type]')!;
  fireEvent.change(kind,{target:{value:'payment'}});
  expect(documents.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(0);
  fireEvent.change(kind,{target:{value:'expense'}});
  expect(documents.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(2);
  const filters=documents.closest('.ideal-ledger')!;
  const search=filters.querySelector('[data-ledger-filter=query]')!;
  fireEvent.change(search,{target:{value:'آسانسور'}});
  expect(documents.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(1);
  fireEvent.change(filters.querySelector('[data-ledger-filter=from]')!,{target:{value:'۱۴۰۵/۱۱/۰۱'}});
  expect(documents.querySelectorAll('tbody tr:not([hidden])')).toHaveLength(0);
  expect(screen.getByRole('button',{name:'اکسل نتایج'})).toBeTruthy();
  expect(screen.getByRole('button',{name:'PDF نتایج'})).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('opens a unit statement with separate owner and resident balances and clears the previous unit',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-12-16T08:00:00Z';
 const building={id:'b',name:'ساختمان',canManage:true,units:[{id:'one',number:'1'},{id:'two',number:'2'}],events:[
  {type:'invoice',id:'a',unit:'one',role:'owner',title:'هزینه مالک',amount:120000,number:1,at},
  {type:'invoice',id:'b',unit:'one',role:'resident',title:'هزینه ساکن',amount:50000,number:2,at},
  {type:'payment',id:'p',target:'a',amount:30000,number:3,method:'cash',at:'2027-01-03T08:00:00Z'}
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'کارت حساب واحد'}))[0]);
  const choose=(value:string)=>fireEvent.change(screen.getByRole('combobox',{name:/انتخاب واحد/}),{target:{value}});
  fireEvent.input(screen.getByRole('searchbox'),{target:{value:'۲'}});
  expect(document.querySelector<HTMLOptionElement>('option[value=one]')?.hidden).toBe(true);
  fireEvent.input(screen.getByRole('searchbox'),{target:{value:''}});
  choose('one');
  const owner=screen.getByRole('region',{name:'حساب مالک'});
  expect(owner.textContent).toContain('۹۰٬۰۰۰');
  const rows=owner.querySelectorAll('.ideal-statement-ledger tbody tr');
  expect(rows).toHaveLength(2);
  expect(rows[0].lastElementChild?.textContent).toBe('۱۲۰٬۰۰۰');
  expect(rows[1].querySelector('[data-label="بستانکار"]')?.textContent).toBe('۳۰٬۰۰۰');
  expect(rows[1].lastElementChild?.textContent).toBe('۹۰٬۰۰۰');
  expect(owner.textContent).not.toContain('هزینه ساکن');
  expect(screen.getByRole('region',{name:'حساب ساکن'}).textContent).toContain('۵۰٬۰۰۰');
  fireEvent.change(document.querySelector('[data-period-start]')!,{target:{value:'۱۴۰۵/۱۰/۰۱'}});
  fireEvent.click(screen.getByRole('button',{name:'اعمال بازه'}));
  expect(owner.querySelectorAll('tr[data-posted]:not([hidden])')).toHaveLength(1);
  expect(owner.querySelector('[data-period-balance]')?.textContent).toContain('۱۲۰٬۰۰۰');
  expect(owner.querySelector('[data-period-balance]')?.textContent).toContain('۹۰٬۰۰۰');
  let paper='';
  const print=vi.spyOn(window,'print').mockImplementation(()=>{
   paper=document.querySelector('.ideal-statement-paper')?.textContent||'';
  });
  fireEvent.click(owner.querySelector('[data-page=statement_print]')!);
  print.mockRestore();
  expect(paper).toContain('۱۲۰٬۰۰۰');
  expect(paper).toContain('۹۰٬۰۰۰');
  expect(paper).not.toContain('هزینه ساکن');
  expect(document.querySelector('.ideal-statement-paper')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'همه تاریخ‌ها'}));
  expect(owner.querySelectorAll('tr[data-posted]:not([hidden])')).toHaveLength(2);
  choose('two');
  expect(document.body.textContent).not.toContain('هزینه مالک');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('filters same-number units by block and floor without writing',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const building={id:'b',name:'ساختمان',canManage:true,events:[],
  floors:[{id:'f1',name:'اول'},{id:'f2',name:'دوم'}],
  units:[{id:'u1',number:'12',area:70,block:'A',floor:'f1'},{id:'u2',number:'12',area:80,block:'B',floor:'f2'}]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[building]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const shortcut=await screen.findByRole('button',{name:'مشاهده کارت حساب'});
  expect(shortcut.dataset.page).toBe('unit_statement');
  fireEvent.click(document.querySelector('[data-page=units]')!);
  fireEvent.input(document.querySelector('[data-directory-query]')!,{target:{value:'۱۲'}});
  fireEvent.change(document.querySelector('[data-directory-block]')!,{target:{value:'B'}});
  const visible=()=>document.querySelectorAll('[data-directory-list]>details:not([hidden])');
  expect(visible()).toHaveLength(1);
  expect(visible()[0].textContent).toContain('بلوک B');
  fireEvent.change(document.querySelector('[data-directory-floor]')!,{target:{value:'f1'}});
  expect(visible()).toHaveLength(0);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('filters the statement unit picker and separates historical balances, pending receipts and buildings',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-12-16T08:00:00Z';
 const b1={id:'a',name:'ساختمان الف',canManage:true,
  floors:[{id:'f1',name:'اول'},{id:'f2',name:'دوم'},{id:'lobby',name:'لابی'}],
  units:[{id:'ua',number:'12',block:'A',floor:'f1',area:70},{id:'ub',number:'12',block:'B',floor:'f2',area:80,tenant_name:'ساکن جدید'}],
  tenancy_periods:[
   {id:'old',unit:'ub',role:'resident',start:'2026-01-01',end:'2026-10-01'},
   {id:'new',unit:'ub',role:'resident',start:'2026-10-02'}
  ],
  events:[
   {type:'invoice',id:'old-bill',unit:'ub',role:'resident',tenancy:'old',title:'شارژ دوره قبل',amount:50000,number:1,at},
   {type:'payment',id:'old-payment',target:'old-bill',unit:'ub',role:'resident',tenancy:'old',amount:10000,method:'cash',number:2,at},
   {type:'financial_reverse',id:'old-reverse',reverses:'old-payment',source_type:'payment',unit:'ub',role:'resident',tenancy:'old',amount:10000,number:3,at},
   {type:'advance_deposit',id:'deposit',unit:'ub',role:'resident',tenancy:'old',amount:20000,number:4,at},
   {type:'advance_apply',id:'apply',target:'old-bill',unit:'ub',role:'resident',tenancy:'old',amount:10000,number:5,at},
   {type:'invoice',id:'new-bill',unit:'ub',role:'resident',tenancy:'new',title:'شارژ دوره جاری',amount:120000,number:6,at}
  ],
  payment_receipts:[{id:'pending',status:'pending',target:'new-bill',amount:30000,reference:'رسید جدید'}]};
 const b2={id:'b',name:'ساختمان ب',canManage:true,units:[{id:'uc',number:'12',area:60}],events:[
  {type:'invoice',id:'other-bill',unit:'uc',role:'resident',title:'شارژ ساختمان ب',amount:77000,number:1,at}
 ]};
 const api=vi.fn(async()=>({ok:true,json:async()=>[b1,b2]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان الف'}));
  fireEvent.click(await screen.findByRole('button',{name:'مشاهده کارت حساب'}));
  const select=()=>document.querySelector<HTMLSelectElement>('[data-statement-unit]')!;
  const visible=()=>Array.from(select().options).filter(o=>o.value&&!o.hidden).map(o=>o.value);
  expect(Array.from(document.querySelector<HTMLSelectElement>('[data-statement-floor]')!.options).map(o=>o.value)).not.toContain('lobby');
  fireEvent.input(document.querySelector('[data-unit-search]')!,{target:{value:'۱۲'}});
  fireEvent.change(document.querySelector('[data-statement-block]')!,{target:{value:'B'}});
  fireEvent.change(document.querySelector('[data-statement-floor]')!,{target:{value:'f2'}});
  expect(visible()).toEqual(['ub']);
  fireEvent.change(select(),{target:{value:'ub'}});
  expect(document.querySelector<HTMLSelectElement>('[data-statement-block]')?.value).toBe('B');
  expect(document.querySelector<HTMLInputElement>('[data-unit-search]')?.value).toBe('۱۲');
  const account=screen.getByRole('region',{name:'حساب ساکن'});
  expect(account.querySelector('h3')?.textContent).toContain('نام فعلی: ساکن جدید');
  const old=account.querySelector<HTMLElement>('[data-period-index="0"]')!,current=account.querySelector<HTMLElement>('[data-period-index="1"]')!;
  expect(old.querySelector('h4')?.textContent).toContain('تا');
  expect(old.textContent).toContain('۴۰٬۰۰۰');
  expect(old.textContent).toContain('۱۰٬۰۰۰');
  expect(old.textContent).toContain('برگشت');
  expect(current.textContent).toContain('۱۲۰٬۰۰۰');
  expect(current.textContent).toContain('در انتظار تأیید · ۳۰٬۰۰۰');
  expect(current.textContent).not.toContain('شارژ دوره قبل');
  fireEvent.change(account.querySelector('[data-statement-tenancy]')!,{target:{value:'1'}});
  expect(old.hidden).toBe(true);
  expect(current.hidden).toBe(false);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان ب'}));
  fireEvent.click(await screen.findByRole('button',{name:'مشاهده کارت حساب'}));
  expect(visible()).toEqual(['uc']);
  expect(document.querySelector<HTMLInputElement>('[data-unit-search]')?.value).toBe('');
  fireEvent.change(select(),{target:{value:'uc'}});
  expect(document.body.textContent).toContain('۷۷٬۰۰۰');
  expect(document.body.textContent).not.toContain('شارژ دوره قبل');
  expect(document.body.textContent).not.toContain('رسید جدید');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('clears revoked buildings, resets a changed role and drops expired sessions on refresh',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:false,requestCode:'/otp'});
 const at='2026-12-16T08:00:00Z';
 const manager={id:'a',name:'ساختمان مدیر',canManage:true,units:[{id:'u',number:'12',area:70}],events:[],
  notifications:[{id:'private',title:'اعلان خصوصی مدیر',at,read:false,page:'home'}]};
 const member={id:'b',name:'ساختمان عضو',canManage:false,units:[{id:'v',number:'12',area:70,roles:['resident']}],events:[],
  notifications:[{id:'other',title:'اعلان ساختمان عضو',at,read:false,page:'home'}]};
 let workspace:any[]=[manager,member],expired=false;
 const api=vi.fn(async(_url:string,options:RequestInit)=>expired?
  {ok:false,status:401,json:async()=>({message:'expired'})}:{ok:true,json:async()=>workspace});
 vi.stubGlobal('fetch',api);
 try {
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:manager.name}));
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  expect(screen.getByText('اعلان خصوصی مدیر')).toBeTruthy();
  expect(api).toHaveBeenCalledTimes(2);
  workspace=[{...manager,canManage:false,units:[{id:'u',number:'12',area:70,roles:['resident']}],notifications:[]},member];
  fireEvent.click(screen.getByRole('button',{name:'بازخوانی اعلان‌ها'}));
  await waitFor(()=>expect(api).toHaveBeenCalledTimes(3));
  await screen.findByText(/نقش شما در این ساختمان تغییر کرده/);
  expect(screen.queryByText('اعلان خصوصی مدیر')).toBeNull();
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  workspace=[member];
  fireEvent.click(screen.getByRole('button',{name:'بازخوانی اعلان‌ها'}));
  await screen.findByText(/دسترسی به ساختمان قبلی دیگر برقرار نیست/);
  expect(screen.queryByText('اعلان ساختمان عضو')).toBeNull();
  expect(screen.queryByText('ساختمان مدیر')).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:member.name}));
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  expect(screen.getByText('اعلان ساختمان عضو')).toBeTruthy();
  expired=true;
  fireEvent.click(screen.getByRole('button',{name:'بازخوانی اعلان‌ها'}));
  await screen.findByText(/نشست شما پایان یافته است/);
  expect(screen.queryByText('اعلان ساختمان عضو')).toBeNull();
  expect(screen.getByLabelText('شماره موبایل')).toBeTruthy();
  fireEvent.click(screen.getByRole('button',{name:'ورود مهمان'}));
  await screen.findByRole('button',{name:'مجتمع آفتاب'});
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
 }finally{vi.unstubAllGlobals()}
});

it('edits the account profile from the building chooser and staff view without changing roles or building selection',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:false,profile:'/profile',name:'نام قدیمی',signout:'/signout',requestCode:'/otp'});
 const manager={id:'a',name:'مجتمع مدیر',canManage:true,units:[],events:[]};
 const guard={id:'b',name:'مجتمع نگهبان',canManage:false,units:[],events:[],staff:{roles:['guard'],bookings:[]}};
 let profile={name:'نام قدیمی',phone:'09000000001'},fail=true;
 const api=vi.fn(async(url:string,options:RequestInit)=>{
  if(url==='/workspace')return {ok:true,json:async()=>[manager,guard]};
  if(url==='/profile'&&options.method==='POST'){
   if(fail)return {ok:false,status:503,json:async()=>({message:'ذخیره ناموفق بود'})};
   const body=JSON.parse(String(options.body));profile={...profile,name:body.name};
  }
  return {ok:true,json:async()=>profile};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:manager.name});
  fireEvent.click(screen.getByRole('button',{name:'حساب کاربری'}));
  const field=await screen.findByLabelText('نام و نام خانوادگی') as HTMLInputElement;
  const phone=screen.getByLabelText('شماره موبایل ورود') as HTMLInputElement;
  expect(phone.readOnly).toBe(true);
  expect(phone.value).toBe('۰۹۰۰۰۰۰۰۰۰۱');
  fireEvent.change(field,{target:{value:'   '}});
  fireEvent.submit(field.form!);
  expect(field.getAttribute('aria-invalid')).toBe('true');
  expect(api.mock.calls.filter(([url,options])=>url==='/profile'&&options.method==='POST')).toHaveLength(0);
  fireEvent.change(field,{target:{value:'نام تازه'}});
  fireEvent.submit(field.form!);
  await screen.findByText('ذخیره ناموفق بود');
  expect(field.value).toBe('نام تازه');
  fail=false;
  fireEvent.submit(field.form!);
  await screen.findByText('نام حساب ذخیره شد.');
  expect(JSON.parse(String(api.mock.calls.filter(([url,options])=>url==='/profile'&&options.method==='POST').at(-1)?.[1].body))).toEqual({name:'نام تازه'});
  fireEvent.click(screen.getByRole('button',{name:'بازگشت',exact:true}));
  await screen.findByRole('button',{name:guard.name});
  expect(screen.queryByText(/نام تازه، خوش آمدید/)).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:guard.name}));
  expect(screen.getByText('رزروهای تأییدشده')).toBeTruthy();
  fireEvent.click(screen.getByRole('button',{name:'حساب کاربری'}));
  await screen.findByLabelText('نام و نام خانوادگی');
  fireEvent.click(screen.getByRole('button',{name:'بازگشت به داشبورد'}));
  await screen.findByText('رزروهای تأییدشده');
  expect(screen.getByText(/نام تازه، خوش آمدید/)).toBeTruthy();
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  expect(api.mock.calls.filter(([url,options])=>url==='/workspace'&&options.method==='POST')).toHaveLength(0);
 }finally{vi.unstubAllGlobals()}
});

it('keeps demo profile entirely offline and clears private account context after successful signout',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const config={url:'/workspace',manager:false,profile:'/profile',name:'نام خصوصی',signout:'/signout',requestCode:'/otp'};
 vi.stubGlobal('idealConfig',config);
 const building={id:'a',name:'ساختمان خصوصی',canManage:true,units:[],events:[]};
 let fail=true;
 const api=vi.fn(async(url:string,options:RequestInit)=>{
  if(url==='/workspace')return {ok:true,json:async()=>[building]};
  if(url==='/profile')return {ok:true,json:async()=>({name:'نام خصوصی',phone:'09000000001'})};
  return fail?{ok:false,status:503,json:async()=>({message:'خروج ناموفق بود'})}:{ok:true};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByText(/نام خصوصی، خوش آمدید/);
  fireEvent.click(screen.getByRole('button',{name:'ورود مهمان'}));
  await screen.findByRole('button',{name:'مجتمع آفتاب'});
  const before=api.mock.calls.length;
  fireEvent.click(screen.getByRole('button',{name:'حساب کاربری'}));
  const field=screen.getByLabelText('نام و نام خانوادگی') as HTMLInputElement;
  expect(field.value).toBe('آقای فلاحی');
  expect(document.body.textContent).not.toContain('نام خصوصی');
  fireEvent.change(field,{target:{value:'نام آزمایشی'}});
  fireEvent.submit(field.form!);
  expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
  expect((screen.getByLabelText('نام و نام خانوادگی') as HTMLInputElement).value).toBe('آقای فلاحی');
  expect(api.mock.calls.length).toBe(before);
  fireEvent.click(screen.getByRole('button',{name:'خروج از مهمان'}));
  await screen.findByText(/نام خصوصی، خوش آمدید/);
  fireEvent.click(screen.getByRole('button',{name:'حساب کاربری'}));
  await screen.findByLabelText('شماره موبایل ورود');
  fireEvent.click(screen.getByRole('button',{name:'خروج از حساب'}));
  await screen.findByText('خروج ناموفق بود');
  expect((screen.getByLabelText('نام و نام خانوادگی') as HTMLInputElement).value).toBe('نام خصوصی');
  fail=false;
  fireEvent.click(screen.getByRole('button',{name:'خروج از حساب'}));
  await screen.findByText('از حساب خارج شدید.');
  expect(screen.queryByLabelText('شماره موبایل ورود')).toBeNull();
  expect(document.body.textContent).not.toContain('نام خصوصی');
  expect(document.body.textContent).not.toContain('ساختمان خصوصی');
  expect(config.url).toBeUndefined();
  expect(config.profile).toBeUndefined();
 }finally{vi.unstubAllGlobals()}
});

it('selects only authorized role buildings and revalidates the choice before opening a fresh workspace',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:false,requestCode:'/otp'});
 const manager={id:'a',name:'ساختمان مدیر',canManage:true,units:[],events:[]};
 const resident={id:'b',name:'ساختمان ساکن',canManage:false,units:[{id:'u',number:'1',area:70,roles:['resident']}],events:[]};
 const owner={id:'c',name:'ساختمان مالک',canManage:false,units:[{id:'v',number:'2',area:80,roles:['owner']}],events:[]};
 const guard={id:'d',name:'ساختمان نگهبان',canManage:false,units:[],events:[],staff:{roles:['guard'],bookings:[]}};
 let workspace:any[]=[manager,resident,owner,guard];
 const api=vi.fn(async(_url:string,options:RequestInit)=>({ok:true,json:async()=>workspace}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const filter=()=>screen.getByLabelText<HTMLSelectElement>('نقش موردنظر');
  await screen.findByLabelText('نقش موردنظر');
  expect(Array.from(filter().options).map(o=>o.value)).toEqual(['','manager','owner','resident','guard']);
  fireEvent.change(filter(),{target:{value:'resident'}});
  expect(document.activeElement).toBe(filter());
  expect(screen.queryByRole('button',{name:manager.name})).toBeNull();
  expect(screen.queryByRole('button',{name:owner.name})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:resident.name}));
  await screen.findByRole('heading',{name:'خانه'});
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'انتخاب نقش'}));
  await screen.findByLabelText('نقش موردنظر');
  fireEvent.change(filter(),{target:{value:'manager'}});
  // The manager authority is revoked after the chooser is rendered.
  workspace=[{...manager,canManage:false,units:[{id:'u2',number:'3',area:70,roles:['owner']}]},resident,owner,guard];
  fireEvent.click(screen.getByRole('button',{name:manager.name}));
  await screen.findByText(/نقش انتخاب‌شده یا دسترسی به این ساختمان تغییر کرده/);
  expect(screen.queryByRole('heading',{name:'خانه'})).toBeNull();
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  expect(Array.from(filter().options).map(o=>o.value)).not.toContain('manager');
  fireEvent.change(filter(),{target:{value:'guard'}});
  expect(screen.queryByRole('button',{name:resident.name})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:guard.name}));
  await screen.findByText('رزروهای تأییدشده');
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  expect(document.querySelector('.ideal-access-tag')?.textContent).toBe('نگهبان');
  expect(api.mock.calls.every(([,options])=>options.method==='GET')).toBe(true);
 }finally{vi.unstubAllGlobals()}
});

it('requires explicit building choice for multiple member-only buildings and resets same-label unit access after refresh',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:false,requestCode:'/otp'});
 const at='2026-12-17T08:00:00Z';
 const first={id:'a',name:'ساختمان اول',canManage:false,units:[{id:'old',number:'1',area:70,roles:['resident']}],events:[],
  notifications:[{id:'old-alert',title:'اعلان واحد قبلی',at,read:false,page:'home'}]};
 const second={...first,id:'b',name:'ساختمان دوم',notifications:[]};
 let workspace:any[]=[first,second];
 const api=vi.fn(async()=>({ok:true,json:async()=>workspace}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:first.name}));
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  expect(screen.getByText('اعلان واحد قبلی')).toBeTruthy();
  workspace=[{...first,units:[{id:'new',number:'2',area:70,roles:['resident']}],notifications:[]},second];
  fireEvent.click(screen.getByRole('button',{name:'بازخوانی اعلان‌ها'}));
  await screen.findByText(/نقش شما در این ساختمان تغییر کرده/);
  expect(screen.queryByText('اعلان واحد قبلی')).toBeNull();
  expect(screen.getByRole('heading',{name:'خانه'})).toBeTruthy();
 }finally{vi.unstubAllGlobals()}
});

it('requires a separate authorized view in a multi-role building and clears the previous role on revocation',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:false,requestCode:'/otp'});
 const at='2026-12-17T08:00:00Z';
 const roles=['owner','resident','guard'];
 const base={id:'a',name:'ساختمان چندنقشی',canManage:false,view_roles:roles};
 const view=(role:string)=>({...base,view_role:role,
  units:role==='guard'?[]:[{id:'u',number:'1',area:70,roles:[role]}],
  events:[],staff:role==='guard'?{roles:['guard'],bookings:[]}:undefined,
  notifications:role==='guard'?[]:[{id:role,title:role==='owner'?'اعلان فقط مالک':'اعلان فقط ساکن',at,read:false,page:'home'}]});
 let revoked=false;
 const api=vi.fn(async(url:string,options:RequestInit)=>{
  const role=new URL(url,location.href).searchParams.get('view_role');
  if(role==='resident'&&revoked)return {ok:false,status:403,json:async()=>({code:'ideal_view_scope',message:'revoked'})};
  if(role)return {ok:true,json:async()=>[view(role)]};
  return {ok:true,json:async()=>[{...base,units:[{id:'u',number:'1',area:70,roles:['owner','resident']}],events:[],staff:{roles:['guard'],bookings:[]}}]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  const filter=()=>screen.getByLabelText<HTMLSelectElement>('نقش موردنظر');
  fireEvent.click(await screen.findByRole('button',{name:base.name}));
  await screen.findByText(/ابتدا یکی از نقش‌های مجاز/);
  fireEvent.change(filter(),{target:{value:'owner'}});
  fireEvent.click(screen.getByRole('button',{name:base.name}));
  await screen.findByRole('heading',{name:'خانه'});
  expect(document.querySelector('.ideal-access-tag')?.textContent).toBe('مالک');
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  expect(screen.getByText('اعلان فقط مالک')).toBeTruthy();
  expect(screen.queryByText('اعلان فقط ساکن')).toBeNull();
  expect(screen.queryByRole('button',{name:'ثبت دریافت'})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'انتخاب نقش'}));
  await screen.findByLabelText('نقش موردنظر');
  expect(screen.queryByText('اعلان فقط مالک')).toBeNull();
  fireEvent.change(filter(),{target:{value:'guard'}});
  fireEvent.click(screen.getByRole('button',{name:base.name}));
  await screen.findByText('رزروهای تأییدشده');
  expect(document.querySelector('.ideal-access-tag')?.textContent).toBe('نگهبان');
  expect(screen.queryByRole('button',{name:/مرکز اعلان‌ها/})).toBeNull();
  fireEvent.click(screen.getByRole('button',{name:'انتخاب نقش'}));
  await screen.findByLabelText('نقش موردنظر');
  fireEvent.change(filter(),{target:{value:'resident'}});
  fireEvent.click(screen.getByRole('button',{name:base.name}));
  await screen.findByRole('heading',{name:'خانه'});
  fireEvent.click(screen.getByRole('button',{name:/مرکز اعلان‌ها/}));
  await screen.findByRole('button',{name:'بازخوانی اعلان‌ها'});
  expect(screen.getByText('اعلان فقط ساکن')).toBeTruthy();
  expect(screen.queryByText('اعلان فقط مالک')).toBeNull();
  revoked=true;
  fireEvent.click(screen.getByRole('button',{name:'بازخوانی اعلان‌ها'}));
  await screen.findByRole('button',{name:'بازخوانی نقش‌ها'});
  expect(screen.queryByText('اعلان فقط ساکن')).toBeNull();
  expect(screen.queryByRole('heading',{name:'خانه'})).toBeNull();
  const scoped=api.mock.calls.map(([url])=>new URL(url,location.href).searchParams).filter(q=>q.has('view_role'));
  expect(scoped.map(q=>q.get('view_role'))).toEqual(['owner','owner','guard','resident','resident','resident']);
  expect(scoped.every(q=>q.get('view_building')==='a')).toBe(true);
 }finally{vi.unstubAllGlobals()}
});

it('searches open charge invoices by Persian unit number and block, and saves an optional receipt description only in the selected building',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:true});
 const at='2026-12-17T08:00:00Z';
 const invoice=(id:string,unit:string,number:number)=>({type:'invoice',id,unit,number,role:'resident',title:'شارژ ماهانه',amount:120000,at});
 const a={id:'a',name:'ساختمان الف',canManage:true,units:[
  {id:'u1',number:'12',block:'A',area:70,owner_name:'مالک اول'},
  {id:'u2',number:'12',block:'B',area:70,owner_name:'مالک دوم'},
  {id:'u3',number:'22',block:'B',area:80}
 ],events:[invoice('i1','u1',1),invoice('i2','u2',2),invoice('i3','u3',3)] as any[]};
 const b={id:'b',name:'ساختمان ب',canManage:true,units:[{id:'u4',number:'12',block:'B',area:75}],events:[invoice('foreign','u4',4)]};
 const writes:any[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const entry=JSON.parse(String(options.body));writes.push(entry);
   a.events.push({...entry,number:4+writes.length,at});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[a,b]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:a.name}));
  fireEvent.click(screen.getAllByRole('button',{name:'ثبت دریافت',exact:true})[0]);
  const search=screen.getByLabelText('جست‌وجوی واحد') as HTMLInputElement;
  const target=screen.getByLabelText('فاکتور') as HTMLSelectElement;
  const description=screen.getByLabelText('توضیحات (اختیاری)') as HTMLInputElement;
  expect(description.required).toBe(false);
  expect([...target.options].map(o=>o.value)).toEqual(['i1','i2','i3']);
  fireEvent.input(search,{target:{value:'۱۲ B'}});
  expect([...target.options].map(o=>o.value)).toEqual(['','i2']);
  expect(target.value).toBe('');
  fireEvent.input(search,{target:{value:'ناموجود'}});
  expect([...target.options].map(o=>o.value)).toEqual(['']);
  expect(screen.getByText('صورتحساب باز مطابق جست‌وجو پیدا نشد.')).toBeTruthy();
  fireEvent.input(search,{target:{value:'مالک دوم'}});
  fireEvent.change(target,{target:{value:'i2'}});
  fireEvent.change(description,{target:{value:'بابت شارژ آذرماه'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'cash'}});
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۳۰٬۰۰۰'}});
  fireEvent.submit(target.form!);
  await screen.findByText('ثبت شد');
  expect(writes[0]).toMatchObject({type:'payment',building:'a',target:'i2',amount:30000,title:'بابت شارژ آذرماه',reference:'',method:'cash'});
  expect(document.body.textContent).toContain('بابت شارژ آذرماه');
  fireEvent.click(screen.getAllByRole('button',{name:'ثبت دریافت',exact:true})[0]);
  const again=screen.getByLabelText('توضیحات (اختیاری)') as HTMLInputElement;
  fireEvent.change(screen.getByLabelText('فاکتور'),{target:{value:'i1'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'cash'}});
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value:'10000'}});
  fireEvent.submit(again.form!);
  await screen.findByText('ثبت شد');
  expect(writes[1]).toMatchObject({building:'a',target:'i1',title:'',amount:10000});
  expect(writes).toHaveLength(2);
 }finally{vi.unstubAllGlobals()}
});

it('records independent receipts by unit and method without allocating any charge invoice',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/workspace',manager:true});
 const at='2026-12-17T08:00:00Z';
 const a={id:'a',name:'ساختمان الف',canManage:true,units:[
  {id:'u1',number:'12',block:'A',area:70,owner_name:'مالک اول'},
  {id:'u2',number:'12',block:'B',area:75,owner_name:'مالک دوم'}
 ],events:[{type:'invoice',id:'bill',unit:'u2',number:1,role:'resident',title:'شارژ ماهانه',amount:120000,at}] as any[]};
 const b={id:'b',name:'ساختمان ب',canManage:true,units:[{id:'foreign',number:'12',block:'B',area:80}],events:[]};
 const writes:any[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const entry=JSON.parse(String(options.body));writes.push(entry);
   a.events.push({...entry,at,number:2+writes.length});
   return {ok:true,json:async()=>({saved:true})};
  }
  return {ok:true,json:async()=>[a,b]};
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:a.name}));
  fireEvent.click(screen.getAllByRole('button',{name:'ثبت دریافت از واحد'})[0]);
  const search=screen.getByLabelText('جست‌وجوی واحد') as HTMLInputElement;
  const unit=screen.getByLabelText('شماره واحد') as HTMLSelectElement;
  const description=screen.getByLabelText('توضیحات (اختیاری)') as HTMLInputElement;
  const reference=screen.getByLabelText('کد رهگیری (اختیاری)') as HTMLInputElement;
  expect(description.required).toBe(false);
  expect([...unit.options].map(o=>o.value)).toEqual(['','u1','u2']);
  fireEvent.input(search,{target:{value:'۱۲ B'}});
  expect([...unit.options].map(o=>o.value)).toEqual(['','u2']);
  fireEvent.change(unit,{target:{value:'u2'}});
  fireEvent.input(search,{target:{value:'ناموجود'}});
  expect(unit.value).toBe('');
  expect(screen.getByText('واحد مطابق جست‌وجو پیدا نشد.')).toBeTruthy();
  fireEvent.input(search,{target:{value:'مالک دوم'}});
  fireEvent.change(unit,{target:{value:'u2'}});
  fireEvent.change(screen.getByLabelText('روش دریافت'),{target:{value:'pos'}});
  expect(reference.required).toBe(false);
  expect(reference.disabled).toBe(false);
  fireEvent.change(description,{target:{value:'بابت پیش‌دریافت آذر'}});
  fireEvent.change(screen.getByLabelText('مبلغ به تومان'),{target:{value:'۲۵٬۰۰۰'}});
  fireEvent.submit(unit.form!);
  await screen.findByText('ثبت شد');
  expect(writes[0]).toMatchObject({type:'advance_deposit',building:'a',unit:'u2',role:'resident',fund:'default',method:'pos',reference:'',title:'بابت پیش‌دریافت آذر',amount:25000});
  expect(writes[0]).not.toHaveProperty('target');
  expect(document.querySelector('[data-ledger-type="advance_deposit"]')?.textContent).toContain('بابت پیش‌دریافت آذر');
  expect(a.events[0].amount).toBe(120000);
  fireEvent.click(screen.getAllByRole('button',{name:'کارت حساب واحد'})[0]);
  fireEvent.change(document.querySelector('[data-statement-unit]')!,{target:{value:'u2'}});
  expect(document.body.textContent).toContain('بابت پیش‌دریافت آذر');
  expect(document.body.textContent).toContain('۱۲۰٬۰۰۰');
  expect(document.body.textContent).toContain('۲۵٬۰۰۰');
  expect(writes).toHaveLength(1);
 }finally{vi.unstubAllGlobals()}
});

it('exports independent advance credits and consumption reversals within each account period',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const stamp=(day:number)=>'2026-03-'+day+'T08:00:00Z';
 const entry=(id:string,type:string,amount:number,day:number,extra:Record<string,unknown>={})=>({id,type,amount,at:stamp(day),unit:'u',role:'owner',number:day,...extra});
 const building={id:'b',name:'ساختمان',canManage:true,units:[{id:'u',number:'1'},{id:'v',number:'2'}],events:[
  entry('deposit','advance_deposit',100000,21,{method:'cash',title:'پیش‌دریافت مستقل'}),
  entry('deposit2','advance_deposit',25000,22,{method:'pos',title:'بابت ذخیره'}),
  entry('reverse','financial_reverse',25000,23,{reverses:'deposit2',source_type:'advance_deposit',cash_delta:-25000}),
  entry('resident','advance_deposit',77000,22,{role:'resident'}),
  entry('other','advance_deposit',88000,22,{unit:'v'})
 ]};
 let workspace=[building];
 const api=vi.fn(async()=>({ok:true,json:async()=>workspace}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'کارت حساب واحد'}))[0]);
  fireEvent.change(document.querySelector('[data-statement-unit]')!,{target:{value:'u'}});
  const owner=screen.getByRole('region',{name:'حساب مالک'});
  const ledger=owner.querySelector('[data-statement-kind=advance]')!;
  expect(owner.querySelector('[data-statement-kind=invoice]')).toBeNull();
  const rows=Array.from(ledger.querySelectorAll('tr[data-delta]'));
  expect(rows.map(r=>r.lastElementChild?.textContent)).toEqual(['۱۰۰٬۰۰۰','۱۲۵٬۰۰۰','۱۰۰٬۰۰۰']);
  expect(rows[1].querySelector('[data-label="بستانکار"]')?.textContent).toBe('۲۵٬۰۰۰');
  expect(rows[2].querySelector('[data-label="بدهکار"]')?.textContent).toBe('۲۵٬۰۰۰');
  expect(owner.textContent).not.toContain('۷۷٬۰۰۰');
  expect(owner.textContent).not.toContain('۸۸٬۰۰۰');
  for(const field of document.querySelectorAll('[data-period-start],[data-period-end]'))fireEvent.change(field,{target:{value:'۱۴۰۵/۰۱/۰۲'}});
  fireEvent.click(screen.getByRole('button',{name:'اعمال بازه'}));
  expect(ledger.querySelectorAll('tr[data-posted]:not([hidden])')).toHaveLength(1);
  expect(ledger.previousElementSibling?.textContent).toContain('۱۰۰٬۰۰۰');
  expect(ledger.previousElementSibling?.textContent).toContain('۱۲۵٬۰۰۰');
  let paper='';
  const print=vi.spyOn(window,'print').mockImplementation(()=>{paper=document.querySelector('.ideal-statement-paper')?.textContent||''});
  fireEvent.click(owner.querySelector('[data-page=statement_print]')!);
  print.mockRestore();
  expect(paper).toContain('گردش اعتبار پیش‌پرداخت');
  expect(paper).toContain('۱۲۵٬۰۰۰');
  expect(paper).not.toContain('برگشت');
  expect(paper).not.toContain('۷۷٬۰۰۰');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('keeps debt and advance credit distinct and correctly indexed across workspace changes',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-03-21T08:00:00Z';
 const events=[
  {id:'invoice',type:'invoice',unit:'u',role:'resident',title:'شارژ',amount:120000,number:1,at},
  {id:'deposit',type:'advance_deposit',unit:'u',role:'resident',amount:90000,number:2,at},
  {id:'apply',type:'advance_apply',unit:'u',role:'resident',target:'invoice',amount:40000,number:3,at},
  {id:'reverse',type:'financial_reverse',unit:'u',role:'resident',target:'invoice',source_type:'advance_apply',reverses:'apply',amount:40000,number:4,at},
  {id:'pay',type:'payment',unit:'u',role:'resident',target:'invoice',amount:30000,number:5,at}
 ];
 const b=(id:string,name:string,rows:typeof events)=>({id,name,canManage:true,units:[{id:'u',number:'1'}],events:rows});
 const api=vi.fn(async()=>({ok:true,json:async()=>[b('a','ساختمان الف',events),b('b','ساختمان ب',[{...events[0],amount:50000}])]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ساختمان الف'}));
  const open=async()=>{
   fireEvent.click((await screen.findAllByRole('button',{name:'کارت حساب واحد'}))[0]);
   fireEvent.change(document.querySelector('[data-statement-unit]')!,{target:{value:'u'}});
   return screen.getByRole('region',{name:'حساب ساکن'});
  };
  const a=await open();
  const values=(table:Element|null)=>Array.from(table!.querySelectorAll('tr[data-delta]')).map(r=>r.lastElementChild?.textContent);
  expect(values(a.querySelector('[data-statement-kind=invoice]'))).toEqual(['۱۲۰٬۰۰۰','۸۰٬۰۰۰','۱۲۰٬۰۰۰','۹۰٬۰۰۰']);
  expect(values(a.querySelector('[data-statement-kind=advance]'))).toEqual(['۹۰٬۰۰۰','۵۰٬۰۰۰','۹۰٬۰۰۰']);
  let tables:string[][]=[];
  const print=vi.spyOn(window,'print').mockImplementation(()=>{tables=Array.from(document.querySelectorAll('.ideal-statement-paper table'),table=>Array.from(table.querySelectorAll('tbody tr'),row=>row.lastElementChild?.textContent||''))});
  fireEvent.click(a.querySelector('[data-page=statement_print]')!);
  print.mockRestore();
  expect(tables.map(rows=>rows.at(-1))).toEqual(['۹۰٬۰۰۰','۹۰٬۰۰۰']);
  fireEvent.click(screen.getByRole('button',{name:'تعویض ساختمان'}));
  fireEvent.click(screen.getByRole('button',{name:'ساختمان ب'}));
  const other=await open();
  expect(values(other.querySelector('[data-statement-kind=invoice]'))).toEqual(['۵۰٬۰۰۰']);
  expect(other.querySelector('[data-statement-kind=advance]')).toBeNull();
 }finally{vi.unstubAllGlobals()}
});

it('keeps financial history lookups bounded for a large building while preserving the totals',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-03-21T08:00:00Z';
 let typeReads=0;
 const units=Array.from({length:100},(_,i)=>({id:'u'+i,number:String(i+1),area:70}));
 const events=units.flatMap((u,i)=>[
  {id:'i'+i,type:'invoice',unit:u.id,role:'resident',title:'شارژ '+i,amount:120000,number:3*i+1,at},
  {id:'p'+i,type:'payment',unit:u.id,role:'resident',target:'i'+i,amount:30000,number:3*i+2,method:'cash',at},
  {id:'a'+i,type:'invoice_adjust',unit:u.id,role:'resident',target:'i'+i,kind:'discount',amount:10000,number:3*i+3,at}
 ]).map(event=>new Proxy(event,{get(target,key,receiver){if(key==='type')typeReads++;return Reflect.get(target,key,receiver)}}));
 const api=vi.fn(async()=>({ok:true,json:async()=>[{id:'large',name:'ساختمان بزرگ',canManage:true,units,events}]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'مشاهده کارت حساب'});
  typeReads=0;
  fireEvent.click(document.querySelector('[data-page=cash_documents]')!);
  expect(document.querySelectorAll('tr[data-ledger-id]')).toHaveLength(50);
  expect(document.querySelector('[data-ledger-count]')?.textContent).toContain('۱۰۰');
  expect(document.querySelector('tr[data-ledger-id]')?.textContent).toContain('مانده ۸۰٬۰۰۰');
  // A structural budget, not a fragile wall-clock threshold. Repeated full
  // scans for each document formerly exceeded hundreds of thousands of reads.
  console.info('Large-building ledger type reads:',typeReads,'for',events.length,'events');
  expect(typeReads).toBeLessThan(events.length*30);
  const previous=screen.getByRole('button',{name:'صفحه قبل'}) as HTMLButtonElement;
  const next=screen.getByRole('button',{name:'صفحه بعد'}) as HTMLButtonElement;
  expect(previous.disabled).toBe(true);
  fireEvent.click(next);
  expect(document.querySelectorAll('tr[data-ledger-id]')).toHaveLength(50);
  expect(document.querySelector('tr[data-ledger-id="p99"]')).toBeNull();
  expect(document.querySelector('tr[data-ledger-id="p0"]')).toBeTruthy();
  expect(next.disabled).toBe(true);
  fireEvent.click(previous);
  const query=document.querySelector('[data-ledger-filter=query]')!;
  fireEvent.change(query,{target:{value:'شارژ 0'}});
  expect(document.querySelectorAll('tr[data-ledger-id]')).toHaveLength(1);
  expect(document.querySelector('tr[data-ledger-id="p0"]')).toBeTruthy();
  expect(document.querySelector('[data-ledger-count]')?.textContent).toContain('۱ تراکنش');
  fireEvent.change(query,{target:{value:''}});
  expect(document.querySelectorAll('tr[data-ledger-id]')).toHaveLength(50);
  expect(previous.disabled).toBe(true);
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('uses data-saving artwork mode without interrupting the manager workflow',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const connection=Object.assign(new EventTarget(),{saveData:true,effectiveType:'4g'});
 const original=Object.getOwnPropertyDescriptor(navigator,'connection');
 Object.defineProperty(navigator,'connection',{configurable:true,value:connection});
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const api=vi.fn(async()=>({ok:true,json:async()=>[{id:'b',name:'ساختمان',canManage:true,units:[],events:[]}]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  await screen.findByRole('button',{name:'مشاهده کارت حساب'});
  expect(document.querySelector('#ideal-app')?.hasAttribute('data-ideal-lite')).toBe(true);
  fireEvent.click(document.querySelector('[data-page=expense]')!);
  fireEvent.change(screen.getByLabelText('عنوان'),{target:{value:'سرویس آسانسور'}});
  connection.saveData=false;connection.dispatchEvent(new Event('change'));
  expect(document.querySelector('#ideal-app')?.hasAttribute('data-ideal-lite')).toBe(false);
  expect((screen.getByLabelText('عنوان') as HTMLInputElement).value).toBe('سرویس آسانسور');
  connection.effectiveType='2g';connection.dispatchEvent(new Event('change'));
  expect(document.querySelector('#ideal-app')?.hasAttribute('data-ideal-lite')).toBe(true);
  expect((screen.getByLabelText('عنوان') as HTMLInputElement).value).toBe('سرویس آسانسور');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{
  if(original)Object.defineProperty(navigator,'connection',original);
  else Reflect.deleteProperty(navigator,'connection');
  vi.unstubAllGlobals();
 }
});

it('previews imported Excel charge receipts, preserves rows, then confirms only once',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-12-16T08:00:00Z';
 const building={id:'b',name:'ساختمان',canManage:true,units:[{id:'u',number:'12',block:'A'},{id:'v',number:'12',block:'B'}],
   events:[{id:'invoice-a',type:'invoice',unit:'u',role:'resident',title:'آذر',amount:100000,number:1,at},
           {id:'invoice-b',type:'invoice',unit:'v',role:'owner',title:'تعمیر',amount:70000,number:2,at}] as any[]};
 const calls:any[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='GET')return {ok:true,json:async()=>[building]};
  const data=JSON.parse(String(options.body));calls.push(data);
  if(data.type==='receipt_batch_preview')return {ok:true,json:async()=>({
   token:'preview-token',fund_name:'صندوق اصلی',count:2,total:85000,rows:data.rows.map((row:any,i:number)=>({...row,unit:'12',block:i?'B':'A',floor:'',role:i?'owner':'resident',number:i+1,invoice:i?'تعمیر':'آذر',tenancy:'',due_before:i?70000:100000,due_after:i?35000:50000}))
  })};
  if(data.type==='receipt_batch_issue'){
   building.events.push(...data.rows.map((row:any,i:number)=>({...row,type:'payment',id:i?'second':data.id,receipt_batch_id:data.id,fund:data.fund,number:3+i,at})));
   return {ok:true,json:async()=>({saved:true,count:2,total:85000})};
  }
  throw Error('unexpected operation');
 });
 vi.stubGlobal('fetch',api);
 let online=true;
 const original=Object.getOwnPropertyDescriptor(navigator,'onLine');
 Object.defineProperty(navigator,'onLine',{configurable:true,get:()=>online});
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'دریافت گروهی از Excel'}))[0]);
  const input=screen.getByLabelText(/ردیف‌های Excel را اینجا/);
  const valid='invoice-a\t۵۰٬۰۰۰\tنقدی\t۰۰۱\tبابت آذر\ninvoice-b\t۳۵۰۰۰\tبانکی\tB-002\tتعمیر';
  const preview=screen.getByRole('button',{name:'پیش‌نمایش دریافت‌ها'});
  fireEvent.change(input,{target:{value:valid+'\ninvoice-a\t۱\tنقدی\tC-003'}});
  fireEvent.click(preview);
  await screen.findByText(/صورتحساب یا شناسه رسید تکراری/);
  expect(calls).toHaveLength(0);
  fireEvent.change(input,{target:{value:valid}});
  fireEvent.click(preview);
  const confirm=await screen.findByRole('button',{name:'تأیید و ثبت گروهی دریافت'});
  expect(document.querySelector('[data-receipt-batch-total]')?.textContent).toContain('۸۵٬۰۰۰');
  expect(document.querySelector('[data-receipt-batch-confirm]')?.textContent).toContain('مالک');
  expect(calls).toHaveLength(1);
  expect(calls[0].rows[0]).toMatchObject({amount:50000,method:'cash',reference:'001',title:'بابت آذر'});
  expect(building.events).toHaveLength(2);
  fireEvent.click(screen.getByRole('button',{name:'بازگشت و اصلاح'}));
  expect((input as HTMLTextAreaElement).value).toBe(valid);
  fireEvent.click(preview);
  const confirmed=await screen.findByRole('button',{name:'تأیید و ثبت گروهی دریافت'});
  online=false;fireEvent.click(confirmed);
  await screen.findByText(/اینترنت قطع است/);
  expect(calls).toHaveLength(2);
  expect(building.events).toHaveLength(2);
  online=true;
  fireEvent.click(confirmed);
  await screen.findByText('ثبت شد');
  expect(calls.map(c=>c.type)).toEqual(['receipt_batch_preview','receipt_batch_preview','receipt_batch_issue']);
  expect(calls[2]).toMatchObject({building:'b',receipt_token:'preview-token',fund:'default',id:calls[0].id});
  expect(building.events).toHaveLength(4);
  expect(document.querySelector('[data-ledger-id]')?.textContent).toContain('B-002');
 }finally{
  if(original)Object.defineProperty(navigator,'onLine',original);else Reflect.deleteProperty(navigator,'onLine');
  vi.unstubAllGlobals();
 }
});

it('recovers a committed receipt batch after the network drops its response without a second write',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-12-16T08:00:00Z';
 const building={id:'b',name:'ساختمان',canManage:true,units:[{id:'u',number:'1'}],
  events:[{id:'i',type:'invoice',unit:'u',role:'resident',title:'شارژ',amount:100000,number:1,at}] as any[]};
 let posts=0;
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='GET')return {ok:true,json:async()=>[building]};
  const data=JSON.parse(String(options.body));
  if(data.type==='receipt_batch_preview')return {ok:true,json:async()=>({token:'t',fund_name:'صندوق اصلی',count:1,total:10000,
   rows:[{...data.rows[0],unit:'1',number:1,role:'resident',invoice:'شارژ',due_before:100000,due_after:90000}]})};
  posts++;
  building.events.push({...data.rows[0],type:'payment',id:data.id,receipt_batch_id:data.id,fund:data.fund,number:2,at});
  throw new TypeError('Failed to fetch');
 });
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'دریافت گروهی از Excel'}))[0]);
  fireEvent.change(screen.getByLabelText(/ردیف‌های Excel را اینجا/),{target:{value:'i\t10000\tbank\tQA123'}});
  fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش دریافت‌ها'}));
  fireEvent.click(await screen.findByRole('button',{name:'تأیید و ثبت گروهی دریافت'}));
  await screen.findByText('ثبت شد');
  expect(posts).toBe(1);
  expect(building.events).toHaveLength(2);
 }finally{vi.unstubAllGlobals()}
});


it('previews a guest Excel receipt locally and never saves it to the server',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',nonce:'test'});
 const api=vi.fn(async()=>({ok:true,json:async()=>[]}));
 vi.stubGlobal('fetch',api);
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click(await screen.findByRole('button',{name:'ورود مهمان'}));
  fireEvent.click(screen.getByRole('button',{name:'مجتمع آفتاب'}));
  fireEvent.click((await screen.findAllByRole('button',{name:'ثبت دریافت'}))[0]);
  const target=Array.from(document.querySelectorAll<HTMLOptionElement>('select[name=target] option')).find(o=>o.value)?.value;
  expect(target).toBeTruthy();
  fireEvent.click((await screen.findAllByRole('button',{name:'دریافت گروهی از Excel'}))[0]);
  fireEvent.change(screen.getByLabelText(/ردیف‌های Excel را اینجا/),{target:{value:target+'\t1\tنقدی\tQA-GUEST'}});
  fireEvent.click(screen.getByRole('button',{name:'پیش‌نمایش دریافت‌ها'}));
  const confirm=await screen.findByRole('button',{name:'تأیید و ثبت گروهی دریافت'});
  expect(api).toHaveBeenCalledTimes(1);
  fireEvent.click(confirm);
  expect(screen.getByRole('alert').textContent).toContain('نمی‌توانید چیزی ذخیره کنید');
  expect(api).toHaveBeenCalledTimes(1);
 }finally{vi.unstubAllGlobals()}
});

it('records an independent payout without losing the form offline and reconciles a lost response',async()=>{
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 vi.stubGlobal('idealConfig',{url:'/test',manager:true});
 const at='2026-03-21T08:00:00Z';
 const building={id:'b',name:'ساختمان',canManage:true,units:[{id:'u',number:'12',block:'A'},{id:'v',number:'12',block:'B'}],
  events:[{id:'f',type:'fund_create',title:'بانک',kind:'bank',amount:90000,at},{id:'i',type:'invoice',unit:'u',role:'resident',title:'شارژ',amount:100000,number:2,at}] as any[]};
 const posts:any[]=[];
 const api=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='GET')return {ok:true,json:async()=>[building]};
  const data=JSON.parse(String(options.body));posts.push(data);
  building.events.push({...data,type:'expense',number:3,at});
  throw new TypeError('Failed to fetch');
 });
 vi.stubGlobal('fetch',api);
 let online=true;
 const original=Object.getOwnPropertyDescriptor(navigator,'onLine');
 Object.defineProperty(navigator,'onLine',{configurable:true,get:()=>online});
 try{
  await import('../wordpress/ideal-core/ideal.js');
  fireEvent.click((await screen.findAllByRole('button',{name:'پرداخت به اهالی'}))[0]);
  const form=document.querySelector<HTMLFormElement>('[data-unit-payout]')!;
  const change=(name:string,value:string)=>fireEvent.change(form.elements.namedItem(name) as HTMLElement,{target:{value}});
  fireEvent.input(screen.getByLabelText('جست‌وجوی واحد'),{target:{value:'12 A'}});
  expect(Array.from((form.elements.namedItem('unit') as HTMLSelectElement).options).map(o=>o.value)).toEqual(['','u']);
  change('unit','u');change('fund','f');change('party','ساکن نمونه');change('amount','۲۰٬۰۰۰');
  change('title','بابت تعمیر آسانسور');change('reference','QA-۱۲');change('method','bank');
  change('category','maintenance');fireEvent.click(form.elements.namedItem('confirmed') as HTMLElement);
  expect(form.querySelector('[data-payout-balance]')?.textContent).toContain('۷۰٬۰۰۰');
  const submit=screen.getByRole('button',{name:'ثبت پرداخت به اهالی'});
  online=false;fireEvent.click(submit);
  await screen.findByText(/اینترنت قطع است/);
  expect(posts).toHaveLength(0);
  expect((form.elements.namedItem('title') as HTMLInputElement).value).toBe('بابت تعمیر آسانسور');
  online=true;fireEvent.click(submit);
  await screen.findByText('ثبت شد');
  expect(posts).toHaveLength(1);
  expect(posts[0]).toMatchObject({type:'unit_payout',unit:'u',role:'resident',tenancy:'',fund:'f',amount:20000,reference:'QA-12',confirmed:true});
  expect(document.querySelector('[data-ledger-id]')?.textContent).toContain('ساکن نمونه');
  fireEvent.change(document.querySelector('[data-ledger-filter=type]')!,{target:{value:'unit_payout'}});
  expect(document.querySelectorAll('[data-ledger-id]')).toHaveLength(1);
  fireEvent.click((await screen.findAllByRole('button',{name:'کارت حساب واحد'}))[0]);
  fireEvent.change(document.querySelector('[data-statement-unit]')!,{target:{value:'u'}});
  const account=screen.getByRole('region',{name:'حساب ساکن'});
  expect(account.querySelector('[data-statement-kind=invoice] tr[data-delta]')?.lastElementChild?.textContent).toBe('۱۰۰٬۰۰۰');
  expect(account.querySelector('[data-statement-kind=payout] tr[data-delta]')?.lastElementChild?.textContent).toBe('۲۰٬۰۰۰');
 }finally{
  if(original)Object.defineProperty(navigator,'onLine',original);else Reflect.deleteProperty(navigator,'onLine');
  vi.unstubAllGlobals();
 }
});
