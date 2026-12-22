// @vitest-environment jsdom
import {afterEach,expect,it,vi} from 'vitest';
import {fireEvent,screen,waitFor,within} from '@testing-library/dom';

afterEach(()=>{
 vi.restoreAllMocks();vi.unstubAllGlobals();
 document.documentElement.style.overflow='';
 document.body.replaceChildren();
});
const fixture=(size=2)=>({id:'b',name:'ساختمان نمونه',canManage:true,
 floors:[{id:'f',name:'طبقه اول'}],
 units:Array.from({length:size},(_,i)=>({id:'u'+(i+1),number:String(i+1),floor:'f',area:80,occupants:1,people:[]})),
 events:[] as Record<string,unknown>[],structure_receipts:[] as Record<string,unknown>[],
 tenancy_periods:[{id:'period-old',unit:'u1',role:'resident',start:'2026-01-01',end:'',phone:'09000000003'}],
 payment_receipts:[{id:'r1',unit:'u1',target:'i1',amount:50000,reference:'12345',at:'2026-12-21T09:00:00Z',status:'pending'},{id:'r2',unit:'u2',target:'i2',amount:70000,reference:'54321',at:'2026-12-21T09:00:00Z',status:'pending'}],
 notifications:[{id:'notice-1',title:'اعلان آزمون',at:'2026-12-21T09:00:00Z',page:'community',target:'',read:false},{id:'notice-2',title:'اعلان دوم',at:'2026-12-21T09:00:00Z',page:'home',target:'',read:false}],
 messages:[{id:'thread',unit:'u1',role:'owner',active:true,unread:0,member:'09000000003',messages:[{id:'old',body:'پیام قبلی',side:'manager',at:'2026-12-21T09:00:00Z'}]}]
});
async function mount(building:ReturnType<typeof fixture>,mode:'normal'|'lost'|'lost-no-ack'|'lost-wrong-target'|'lost-read'|'reject'|'stale-create'='normal'){
 vi.resetModules();
 document.body.innerHTML='<div id="ideal-app"></div>';
 const writes:Record<string,unknown>[]=[];let reads=0;
 const fetcher=vi.fn(async(_url:string,options:RequestInit)=>{
  if(options.method==='POST'){
   const payload=JSON.parse(String(options.body));writes.push(payload);
   if(mode==='reject')return {ok:false,status:400,json:async()=>({message:'اطلاعات رد شد'})};
   if(payload.type==='unit_save'){
    const unit=building.units.find(u=>u.id===payload.target);
    if(unit)Object.assign(unit,{number:payload.title,area:payload.area,occupants:payload.occupants,owner_name:payload.owner_name,floor:payload.floor});
    else if(!payload.target)building.units.push({id:payload.id,number:payload.title,area:payload.area,occupants:payload.occupants,floor:payload.floor,people:[]});
    else throw Error('wrong unit target');
   }else if(payload.type==='floor_save'){
    const floor=building.floors.find(f=>f.id===payload.target);
    if(floor)floor.name=payload.title;
    else if(!payload.target)building.floors.push({id:payload.id,name:payload.title});
    else throw Error('wrong floor target');
   }else if(payload.type==='building_save')building.name=payload.title;
   else if(['receipt_approve','receipt_reject'].includes(payload.type))building.payment_receipts.find(r=>r.id===payload.target)!.status=payload.type==='receipt_approve'?'approved':'rejected';
   else if(payload.type==='notice_read')building.notifications.find(n=>n.id===payload.target)!.read=true;
   else if(payload.type==='message_read')building.messages.find(t=>t.id===payload.target)!.unread=0;
   else if(payload.type==='charge_settings_save')Object.assign(building,{charge_settings:{charge_method:payload.charge_method,rates:payload.rates,vacancy:payload.vacancy}});
   else if(payload.type==='print_profile_save')Object.assign(building,{print_profile:{issuer:payload.issuer,address:payload.address,registration:payload.registration,phone:payload.phone,footer:payload.footer}});
   else if(payload.type==='fund_reconcile')building.events.push({id:payload.id,type:'fund_reconcile',fund:payload.fund,actual:payload.actual,expected:0,difference:payload.actual,reason:payload.reason,at:'2026-12-21T09:00:00Z',number:1});
   else if(payload.type==='tenancy_change'){
    for(const period of building.tenancy_periods)if(period.unit===payload.unit&&period.role===payload.role&&!period.end)period.end='2026-12-22';
    if(payload.member)building.tenancy_periods.push({id:payload.id,unit:payload.unit,role:payload.role,start:'2026-12-22',end:'',phone:payload.member});
   }
   else if(payload.type==='message_send')building.messages[0].messages.push({id:payload.id,body:payload.body,side:'manager',at:'2026-12-21T10:00:00Z'});
   if(mode!=='lost-no-ack')building.structure_receipts.push({id:payload.id,type:payload.type,target:mode==='lost-wrong-target'?'other':payload.target||payload.id});
   if(mode.startsWith('lost'))throw new TypeError('response lost');
   return {ok:true,json:async()=>({saved:true,...((payload.type==='membership'&&payload.grant||payload.type==='tenancy_change'&&payload.member)?{invite:'https://example.test/?ideal_app=1#invite=private-test-token'}:{})})};
  }
  reads++;if(mode==='lost-read'&&reads===2)throw new TypeError('read lost');
  if(mode==='stale-create'&&reads===2){
   const stale=structuredClone(building);stale.floors=stale.floors.filter(f=>f.id!==writes[0]?.id);
   return {ok:true,json:async()=>[stale]};
  }
  return {ok:true,json:async()=>structuredClone([building])};
 });
 vi.stubGlobal('idealConfig',{url:'/test',name:'مدیر'});
 vi.stubGlobal('fetch',fetcher);
 await import('../wordpress/ideal-core/ideal.js');
 await screen.findByRole('button',{name:'واحدها',exact:true});
 return {writes,fetcher};
}
const navigate=(page:string)=>fireEvent.click(document.querySelector<HTMLButtonElement>('nav [data-page="'+page+'"]')!);
function openEdit(selector:string){
 const button=document.querySelector<HTMLButtonElement>(selector)!;
 const details=button.closest('details');if(details)details.open=true;
 fireEvent.click(button);
 return screen.getByRole('dialog');
}
it('edits a paged unit in a dialog, updates the same directory, and restores focus and expansion',async()=>{
 const b=fixture(61),{writes}=await mount(b);
 navigate('units');
 const header=document.querySelector('.ideal-workspace-header'),directory=document.querySelector('[data-unit-directory]'),list=document.querySelector('[data-directory-list]');
 fireEvent.change(document.querySelector('[data-directory-floor]')!,{target:{value:'f'}});
 fireEvent.click(screen.getByRole('button',{name:'صفحه بعد'}));
 const dialog=openEdit('[data-page=unit_save][data-target=u51]');
 expect(header?.getAttribute('inert')).not.toBeNull();
 expect(document.activeElement).toBe(dialog.querySelector('h2'));
 fireEvent.input(within(dialog).getByLabelText('متراژ'),{target:{value:'۹۵'}});
 fireEvent.submit(dialog.querySelector('form')!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[data-unit-directory]')).toBe(directory);
 expect(document.querySelector('[data-directory-list]')).toBe(list);
 expect(directory?.querySelector<HTMLSelectElement>('[data-directory-floor]')?.value).toBe('f');
 expect(document.querySelector('[data-directory-page]')?.textContent).toContain('۲');
 const card=list?.querySelector('[data-directory-unit=u51]');
 expect(card?.hasAttribute('open')).toBe(true);
 expect(card?.querySelector('summary')?.textContent).toContain('95');
 expect(document.activeElement).toBe(card?.querySelector('[data-page=unit_save]'));
 expect(header?.hasAttribute('inert')).toBe(false);
 expect(document.documentElement.style.overflow).toBe('');
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'unit_save',target:'u51',area:95});
});
it('keeps a floor edit through offline and lost-response recovery, without a second POST',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 navigate('units');
 const dialog=openEdit('[data-page=floor_save][data-target=f]');
 const field=within(dialog).getByLabelText<HTMLInputElement>('عنوان طبقه');
 const form=dialog.querySelector('form')!;
 fireEvent.input(field,{target:{value:'طبقه بازسازی شده'}});
 let online=false;
 vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 fireEvent.submit(form);
 expect(within(dialog).getByText(/اینترنت قطع است/)).toBeTruthy();
 expect(writes).toHaveLength(0);
 expect(field.value).toBe('طبقه بازسازی شده');
 online=true;window.dispatchEvent(new Event('online'));
 expect(writes).toHaveLength(0);
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(document.querySelector('[data-property-floor=f] summary')?.textContent).toBe('طبقه بازسازی شده');
 expect(screen.getByRole('alert').textContent).toBe('ثبت شد');
});
it('keeps rejected edits open, confirms discarding dirty changes, and releases background lock',async()=>{
 const b=fixture(),{writes}=await mount(b,'reject');
 navigate('units');
 const dialog=openEdit('[data-page=building_save]');
 fireEvent.input(within(dialog).getByLabelText('نام ساختمان'),{target:{value:'نام جدید'}});
 fireEvent.submit(dialog.querySelector('form')!);
 await within(dialog).findByText('اطلاعات رد شد');
 expect(writes).toHaveLength(1);
 expect(within(dialog).getByLabelText<HTMLInputElement>('نام ساختمان').value).toBe('نام جدید');
 const confirm=vi.spyOn(window,'confirm').mockReturnValue(false);
 fireEvent.click(within(dialog).getByRole('button',{name:'بستن پنجره'}));
 expect(screen.getByRole('dialog')).toBe(dialog);
 expect(confirm).toHaveBeenCalledTimes(1);
 confirm.mockReturnValue(true);
 fireEvent.keyDown(dialog,{key:'Escape'});
 expect(screen.queryByRole('dialog')).toBeNull();
 expect(document.querySelector('.ideal-building-context strong')?.textContent).toBe(b.name);
 expect(document.querySelector('.ideal-workspace-header')?.hasAttribute('inert')).toBe(false);
});
it('keeps the conversation open, updates the list in place, and preserves the next draft on refresh',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('messages');
 await screen.findByText('پیام قبلی');
 const list=document.querySelector('[data-message-list]');
 const dialog=openEdit('[data-page=message_thread][data-target=thread]');
 const composer=()=>within(dialog).getByLabelText<HTMLTextAreaElement>('متن پیام');
 fireEvent.input(composer(),{target:{value:'پیام تازه'}});
 fireEvent.submit(composer().form!);
 await within(dialog).findByText('پیام شما ارسال شد.');
 expect(screen.getByRole('dialog')).toBe(dialog);
 expect(document.querySelector('[data-message-list]')).toBe(list);
 expect(list?.textContent).toContain('پیام تازه');
 expect(composer().value).toBe('');
 expect(writes).toHaveLength(1);
 fireEvent.input(composer(),{target:{value:'پیش‌نویس بعدی'}});
 b.messages[0].messages.push({id:'incoming',body:'پیام دریافتی',side:'member',at:'2026-12-21T11:00:00Z'});
 fireEvent.click(within(dialog).getByRole('button',{name:'بازخوانی پیام‌ها'}));
 await within(dialog).findByText('پیام دریافتی');
 expect(composer().value).toBe('پیش‌نویس بعدی');
 expect(writes).toHaveLength(1);
 fireEvent.submit(composer().form!);
 await waitFor(()=>expect(writes).toHaveLength(2));
 await within(dialog).findByText('پیام شما ارسال شد.');
 expect(writes[1].id).not.toBe(writes[0].id);
 fireEvent.click(within(dialog).getByRole('button',{name:'بستن پنجره'}));
 expect(screen.queryByRole('dialog')).toBeNull();
 expect(list?.textContent).toContain('پیش‌نویس بعدی');
});

it('recovers a committed message by its exact private thread and ID with only one write',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 navigate('messages');
 await screen.findByText('پیام قبلی');
 const dialog=openEdit('[data-page=message_thread][data-target=thread]');
 const composer=within(dialog).getByLabelText<HTMLTextAreaElement>('متن پیام');
 fireEvent.input(composer,{target:{value:'پیام یکتا'}});
 fireEvent.submit(composer.form!);
 await within(dialog).findByText('پیام شما ارسال شد.');
 expect(screen.getByRole('dialog')).toBe(dialog);
 expect(b.messages[0].messages.filter(m=>m.body==='پیام یکتا')).toHaveLength(1);
 expect(writes).toHaveLength(1);
 expect(within(dialog).getByLabelText<HTMLTextAreaElement>('متن پیام').value).toBe('');
});

it('opens notice details, keeps unrelated expanded cards and header mounted, and updates unread badges after acknowledgement',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('notifications');
 await waitFor(()=>expect(document.querySelector('[data-notice-list]')).not.toBeNull());
 const list=document.querySelector('[data-notice-list]'),header=document.querySelector('.ideal-header-alerts'),nav=document.querySelector('#ideal-feature-menu');
 const other=list?.querySelector<HTMLDetailsElement>('[data-notice-id=notice-2]');other!.open=true;
 const dialog=openEdit('[data-page=notice_detail][data-target=notice-1]');
 expect(within(dialog).getByText('اعلان آزمون')).toBeTruthy();
 expect(writes).toHaveLength(0);
 let online=false;
 vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 fireEvent.submit(dialog.querySelector('form')!);
 expect(within(dialog).getByText(/اینترنت قطع است/)).toBeTruthy();
 expect(writes).toHaveLength(0);
 online=true;window.dispatchEvent(new Event('online'));
 fireEvent.submit(dialog.querySelector('form')!);
 await within(dialog).findByText('وضعیت خواندن ثبت شد.');
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'notice_read',target:'notice-1'});
 expect(within(dialog).queryByRole('button',{name:'علامت‌گذاری خوانده‌شده'})).toBeNull();
 expect(document.querySelector('[data-notice-list]')).toBe(list);
 expect(document.querySelector('.ideal-header-alerts')).toBe(header);
 expect(document.querySelector('#ideal-feature-menu')).toBe(nav);
 expect(header?.getAttribute('aria-label')).toContain('۱ خوانده‌نشده');
 expect(nav?.querySelector('[data-page=notifications]')?.textContent).toContain('۱');
 expect(list?.querySelector('[data-notice-id=notice-2]')?.hasAttribute('open')).toBe(true);
 fireEvent.click(within(dialog).getByRole('button',{name:'بستن پنجره'}));
 expect(document.activeElement).toBe(list?.querySelector('[data-page=notice_detail][data-target=notice-1]'));
 const again=openEdit('[data-page=notice_detail][data-target=notice-1]');
 fireEvent.click(within(again).getByRole('button',{name:'رفتن به بخش مرتبط'}));
 expect(screen.queryByRole('dialog')).toBeNull();
 expect(screen.getByRole('heading',{name:'تابلو اعلانات و قوانین'})).toBeTruthy();
 expect(writes).toHaveLength(1);
});
it('does not show successful notice read without an exact acknowledgement or replay the request',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-no-ack');
 navigate('notifications');
 await waitFor(()=>expect(document.querySelector('[data-notice-list]')).not.toBeNull());
 const dialog=openEdit('[data-page=notice_detail][data-target=notice-1]');
 const form=dialog.querySelector('form')!;
 fireEvent.submit(form);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(writes).toHaveLength(1);
 expect(within(dialog).queryByText('وضعیت خواندن ثبت شد.')).toBeNull();
 fireEvent.submit(form);
 await waitFor(()=>expect(within(dialog).getByText(/ثبت هنوز تأیید نشده است/)).toBeTruthy());
 expect(writes).toHaveLength(1);
});

it('reviews a receipt only after explicit confirmation and preserves the mounted inbox',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('payment_receipts');
 const list=document.querySelector('[data-payment-receipt-list]'),header=document.querySelector('.ideal-workspace-header');
 list?.querySelector('[data-payment-receipt=r2]')?.setAttribute('open','');
 let dialog=openEdit('[data-page=receipt_approve][data-target=r1]');
 expect(within(dialog).getByLabelText('صندوق دریافت')).toBeTruthy();
 expect(writes).toHaveLength(0);
 fireEvent.click(within(dialog).getByRole('button',{name:'بستن پنجره'}));
 expect(writes).toHaveLength(0);
 dialog=openEdit('[data-page=receipt_approve][data-target=r1]');
 fireEvent.submit(dialog.querySelector('form')!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'receipt_approve',target:'r1'});
 expect(document.querySelector('[data-payment-receipt-list]')).toBe(list);
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(list?.querySelector('[data-payment-receipt=r1] [data-status=approved]')).not.toBeNull();
 expect(list?.querySelector('[data-payment-receipt=r2]')?.hasAttribute('open')).toBe(true);
 expect(document.activeElement).toBe(list?.querySelector('[data-payment-receipt=r1] > summary'));
 dialog=openEdit('[data-page=receipt_reject][data-target=r2]');
 expect(within(dialog).getByText(/آیا از رد رسید مطمئن هستید/)).toBeTruthy();
 fireEvent.submit(dialog.querySelector('form')!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(2);
 expect(writes[1]).toMatchObject({type:'receipt_reject',target:'r2'});
 expect(list?.querySelector('[data-payment-receipt=r2] [data-status=rejected]')).not.toBeNull();
});
it('does not replay ambiguous receipt approval and never marks it successful without acknowledgement',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-no-ack');
 navigate('payment_receipts');
 const dialog=openEdit('[data-page=receipt_approve][data-target=r1]');
 const form=dialog.querySelector('form')!;
 fireEvent.submit(form);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(writes).toHaveLength(1);
 fireEvent.submit(form);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(writes).toHaveLength(1);
 expect(document.querySelector('[data-payment-receipt=r1] [data-status=pending]')).not.toBeNull();
});
it('explains unavailable receipt review before opening a dialog when membership is read-only',async()=>{
 const b=Object.assign(fixture(),{plan:{read_only:true,status:'expired',name:'آزمایشی',units:2,balance:0,rate:0,total:0,period:'ماه'}}),{writes}=await mount(b);
 navigate('payment_receipts');
 expect(screen.queryByRole('button',{name:'تأیید و ثبت دریافت'})).toBeNull();
 expect(document.querySelector('[data-payment-receipt=r1]')?.textContent).toContain('برای بررسی رسید، عضویت ساختمان را تمدید کنید.');
 expect(writes).toHaveLength(0);
});

it.each(['receipt_approve','receipt_reject'] as const)('recovers %s by exact manager acknowledgement with no repeat write',async op=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 navigate('payment_receipts');
 const list=document.querySelector('[data-payment-receipt-list]');
 const dialog=openEdit('[data-page='+op+'][data-target=r1]');
 fireEvent.submit(dialog.querySelector('form')!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(list).toBe(document.querySelector('[data-payment-receipt-list]'));
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:op,target:'r1'});
 expect(list?.querySelector('[data-payment-receipt=r1] [data-status='+(op==='receipt_approve'?'approved':'rejected')+']')).not.toBeNull();
});
it('recovers an acknowledged review after the first read also loses its response, and never resends',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-read');
 navigate('payment_receipts');
 const dialog=openEdit('[data-page=receipt_approve][data-target=r1]');
 const form=dialog.querySelector('form')!;
 fireEvent.submit(form);
 await within(dialog).findByText(/اینترنت/);
 expect(writes).toHaveLength(1);
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
});
it('rejects a wrong-target acknowledgement even when the receipt status matches',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-wrong-target');
 navigate('payment_receipts');
 const dialog=openEdit('[data-page=receipt_approve][data-target=r1]');
 fireEvent.submit(dialog.querySelector('form')!);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(document.querySelector('[data-payment-receipt=r1] [data-status=pending]')).not.toBeNull();
 expect(writes).toHaveLength(1);
});
it('recovers a manager notice read and updates its unread count once',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 navigate('notifications');
 await waitFor(()=>expect(document.querySelector('[data-notice-list]')).not.toBeNull());
 const dialog=openEdit('[data-page=notice_detail][data-target=notice-1]');
 fireEvent.submit(dialog.querySelector('form')!);
 await within(dialog).findByText('وضعیت خواندن ثبت شد.');
 expect(writes).toHaveLength(1);
 expect(document.querySelector('[data-notice-count]')?.textContent).toContain('۱');
});
it('recovers manager message read without losing a composed draft',async()=>{
 const b=fixture();b.messages[0].unread=1;
 const {writes}=await mount(b,'lost');navigate('messages');
 await waitFor(()=>expect(document.querySelector('[data-message-list]')).not.toBeNull());
 const dialog=openEdit('[data-page=message_thread][data-target=thread]');
 fireEvent.input(within(dialog).getByLabelText('متن پیام'),{target:{value:'پیش‌نویس نگه داشته شود'}});
 fireEvent.submit(dialog.querySelector('[data-dialog-operation=message_read]')!);
 await within(dialog).findByText('وضعیت خواندن ثبت شد.');
 expect(within(dialog).getByLabelText<HTMLTextAreaElement>('متن پیام').value).toBe('پیش‌نویس نگه داشته شود');
 expect(writes).toHaveLength(1);
});
it.each(['charge_settings_save','print_profile_save','fund_reconcile'] as const)('recovers %s only through the exact acknowledgement',async op=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 if(op==='charge_settings_save')navigate('charge_settings');
 else if(op==='print_profile_save'){navigate('reports');fireEvent.click(document.querySelector('[data-page=print_profile_save]')!);}
 else{navigate('funds');fireEvent.click(document.querySelector('[data-page=fund_reconcile]')!);}
 const form=document.querySelector<HTMLFormElement>(op==='charge_settings_save'?'[data-charge-settings]':'dialog form')!;
 const field=op==='charge_settings_save'?form.elements.namedItem('rate_fixed'):op==='print_profile_save'?form.elements.namedItem('issuer'):form.elements.namedItem('actual');
 fireEvent.input(field!,{target:{value:op==='print_profile_save'?'عنوان آزمون':'۱۰۰۰۰'}});
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.getByRole('alert').textContent).toBe('ثبت شد'));
 expect(writes).toHaveLength(1);
 expect(writes[0].type).toBe(op);
});

it('edits the print header in place, preserving the report QR draft and restoring focus',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('reports');
 const header=document.querySelector('.ideal-workspace-header');
 const summary=document.querySelector('[data-print-profile-summary]');
 const qr=document.querySelector<HTMLInputElement>('[name=qr]')!;
 fireEvent.input(qr,{target:{value:'APARTANO:example'}});
 const trigger=document.querySelector<HTMLButtonElement>('[data-page=print_profile_save]')!;
 fireEvent.click(trigger);
 const dialog=screen.getByRole('dialog'),form=dialog.querySelector('form')!;
 expect(writes).toHaveLength(0);
 fireEvent.input(within(dialog).getByLabelText('نام مدیر یا صادرکننده'),{target:{value:'مدیر آزمون <جدید>'}});
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[data-print-profile-summary]')).toBe(summary);
 expect(summary?.textContent).toBe('صادرکننده: مدیر آزمون <جدید>');
 expect(document.querySelector('[name=qr]')).toBe(qr);
 expect(qr.value).toBe('APARTANO:example');
 expect(document.activeElement).toBe(trigger);
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'print_profile_save',issuer:'مدیر آزمون <جدید>'});
 expect(writes[0]).not.toHaveProperty('target');
 const reopened=openEdit('[data-page=print_profile_save]');
 expect(within(reopened).getByLabelText<HTMLInputElement>('نام مدیر یا صادرکننده').value).toBe('مدیر آزمون <جدید>');
});
it('keeps reconciliation offline, recovers the lost acknowledgment and updates the same fund history without changing balance',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-read');
 navigate('funds');
 const header=document.querySelector('.ideal-workspace-header'),balances=document.querySelector('[data-fund-section=balances]'),history=document.querySelector('[data-fund-section=reconciliations]'),total=document.querySelector('[data-fund-total]'),totalBefore=total?.textContent;
 balances?.querySelector('details')?.setAttribute('open','');
 const trigger=document.querySelector<HTMLButtonElement>('[data-page=fund_reconcile]')!;
 fireEvent.click(trigger);
 const dialog=screen.getByRole('dialog'),form=dialog.querySelector('form')!;
 const field=within(dialog).getByLabelText<HTMLInputElement>('موجودی واقعی به تومان');
 fireEvent.input(field,{target:{value:'-۱۰۰۰'}});
 fireEvent.input(within(dialog).getByLabelText('توضیح مغایرت'),{target:{value:'بررسی بانک'}});
 let online=false;vi.spyOn(navigator,'onLine','get').mockImplementation(()=>online);
 fireEvent.submit(form);
 expect(within(dialog).getByText(/اینترنت قطع است/)).toBeTruthy();
 expect(writes).toHaveLength(0);
 expect(field.value).toBe('-۱۰۰۰');
 online=true;window.dispatchEvent(new Event('online'));
 fireEvent.submit(form);
 await within(dialog).findByText(/اینترنت/);
 expect(writes).toHaveLength(1);
 expect(history?.textContent).toContain('تطبیقی ثبت نشده است');
 expect(field.value).toBe('-۱۰۰۰');
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'fund_reconcile',actual:-1000,reason:'بررسی بانک',fund:'default'});
 expect(writes[0]).not.toHaveProperty('target');
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[data-fund-section=reconciliations]')).toBe(history);
 expect(document.querySelector('[data-fund-section=balances]')).toBe(balances);
 expect(balances?.querySelector('details')?.hasAttribute('open')).toBe(true);
 expect(history?.querySelectorAll('[data-fund-record]')).toHaveLength(1);
 expect(history?.textContent).toContain('بررسی بانک');
 expect(total?.textContent).toBe(totalBefore);
 expect(document.activeElement).toBe(trigger);
});
it('blocks both compact manager settings on expired membership before a dialog or write',async()=>{
 const b=Object.assign(fixture(),{plan:{read_only:true,status:'expired',name:'آزمایشی',units:2,balance:0,rate:0,total:0,period:'ماه'}}),{writes}=await mount(b);
 navigate('reports');
 const print=document.querySelector<HTMLButtonElement>('[data-page=print_profile_save]')!;
 expect(print.disabled).toBe(true);
 fireEvent.click(print);
 expect(screen.queryByRole('dialog')).toBeNull();
 navigate('funds');
 const reconcile=document.querySelector<HTMLButtonElement>('[data-page=fund_reconcile]')!;
 expect(reconcile.disabled).toBe(true);
 fireEvent.click(reconcile);
 expect(screen.queryByRole('dialog')).toBeNull();
 expect(writes).toHaveLength(0);
});

it('adds a floor in the current directory and waits for the exact newly created record before closing',async()=>{
 const b=fixture(61),{writes}=await mount(b,'stale-create');
 navigate('units');
 const header=document.querySelector('.ideal-workspace-header'),directory=document.querySelector('[data-unit-directory]'),list=document.querySelector('[data-directory-list]'),setup=document.querySelector('[data-property-setup]');
 fireEvent.change(document.querySelector('[data-directory-floor]')!,{target:{value:'f'}});
 fireEvent.click(screen.getByRole('button',{name:'صفحه بعد'}));
 setup?.querySelector('[data-property-floor=f]')?.setAttribute('open','');
 list?.querySelector('[data-directory-unit=u51]')?.setAttribute('open','');
 const dialog=openEdit('[data-page=floor_save][data-target=""]');
 expect(within(dialog).getByRole('heading',{name:'افزودن طبقه'})).toBeTruthy();
 const field=within(dialog).getByLabelText<HTMLInputElement>('عنوان طبقه');
 fireEvent.input(field,{target:{value:'طبقه دوم'}});
 const form=field.form!;
 // A tampered hidden target must not convert create into edit.
 const target=form.elements.namedItem('target') as HTMLInputElement;
 target.value='f';fireEvent.submit(form);expect(writes).toHaveLength(0);
 target.value='';fireEvent.submit(form);
 await within(dialog).findByRole('button',{name:'ادامه'});
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'floor_save',title:'طبقه دوم',target:''});
 expect(field.disabled).toBe(true);
 expect(setup?.textContent).not.toContain('طبقه دوم');
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[data-unit-directory]')).toBe(directory);
 expect(document.querySelector('[data-directory-list]')).toBe(list);
 expect(document.querySelector('[data-property-setup]')).toBe(setup);
 expect(directory?.querySelector<HTMLSelectElement>('[data-directory-floor]')?.value).toBe('f');
 expect(document.querySelector('[data-directory-page]')?.textContent).toContain('۲');
 expect(setup?.querySelector('[data-property-floor=f]')?.hasAttribute('open')).toBe(true);
 expect(list?.querySelector('[data-directory-unit=u51]')?.hasAttribute('open')).toBe(true);
 expect(setup?.querySelector('[data-property-floor="'+writes[0].id+'"] summary')?.textContent).toBe('طبقه دوم');
 expect(document.activeElement).toBe(setup?.querySelector('[data-page=floor_save][data-target=""]'));
});
it('adds one unit from an empty directory, preserving the original page and recovering an ambiguous write once',async()=>{
 const b=fixture(0),{writes}=await mount(b,'lost-read');
 navigate('units');
 const header=document.querySelector('.ideal-workspace-header'),list=document.querySelector('[data-directory-list]'),filter=document.querySelector<HTMLSelectElement>('[data-directory-floor]');
 const dialog=openEdit('[data-page=unit_save][data-target=""]');
 expect(within(dialog).getByRole('heading',{name:'افزودن واحد'})).toBeTruthy();
 const number=within(dialog).getByLabelText<HTMLInputElement>('شماره واحد');
 const area=within(dialog).getByLabelText<HTMLInputElement>('متراژ');
 fireEvent.input(number,{target:{value:'۱۲'}});
 fireEvent.input(area,{target:{value:'۹۵'}});
 fireEvent.submit(number.form!);
 await within(dialog).findByText(/نتیجهٔ ثبت مشخص نیست/);
 expect(writes).toHaveLength(1);expect(number.value).toBe('۱۲');expect(area.value).toBe('۹۵');
 fireEvent.submit(number.form!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'unit_save',target:'',title:'۱۲',floor:'f',area:95});
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[data-directory-list]')).toBe(list);
 expect(document.querySelector('[data-directory-floor]')).toBe(filter);
 expect(Array.from(filter!.options).some(o=>o.value==='f')).toBe(true);
 expect(list?.querySelector('[data-directory-unit="'+writes[0].id+'"]')).toBeTruthy();
 expect(document.activeElement).toBe(document.querySelector('[data-page=unit_save][data-target=""]'));
});
it('renames the building without replacing the directory, losing filters, or changing the active building',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('units');
 const header=document.querySelector('.ideal-workspace-header'),context=document.querySelector('.ideal-building-context > strong'),list=document.querySelector('[data-directory-list]');
 const query=document.querySelector<HTMLInputElement>('[data-directory-query]')!;
 fireEvent.input(query,{target:{value:'1'}});
 const dialog=openEdit('[data-page=building_save]');
 fireEvent.input(within(dialog).getByLabelText('نام ساختمان'),{target:{value:'ساختمان جدید <آزمون>'}});
 fireEvent.submit(dialog.querySelector('form')!);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'building_save',target:'b',building:'b',previous_title:'ساختمان نمونه',title:'ساختمان جدید <آزمون>'});
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('.ideal-building-context > strong')).toBe(context);
 expect(context?.textContent).toBe('ساختمان جدید <آزمون>');
 expect(document.querySelector('[data-directory-list]')).toBe(list);
 expect(document.querySelector('[data-directory-query]')).toBe(query);
 expect(query.value).toBe('1');
 expect(document.activeElement).toBe(document.querySelector('[data-page=building_save]'));
});

it('grants access from a searched unit, keeps the directory and shows the one-time invite only inside the dialog',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('units');
 const list=document.querySelector('[data-directory-list]'),header=document.querySelector('.ideal-workspace-header');
 const trigger=document.querySelector<HTMLButtonElement>('[data-page=membership][data-target=""]')!;
 fireEvent.click(trigger);
 const dialog=screen.getByRole('dialog');
 fireEvent.input(within(dialog).getByLabelText('جست‌وجوی واحد'),{target:{value:'۲ طبقه اول'}});
 const choices=within(dialog).getByRole('group',{name:'نتایج جست‌وجوی واحد'});
 expect(within(choices).getAllByRole('button')).toHaveLength(1);
 fireEvent.click(within(choices).getByRole('button'));
 expect(within(dialog).getByLabelText<HTMLSelectElement>('واحد').value).toBe('u2');
 const phone=within(dialog).getByLabelText<HTMLInputElement>('شماره موبایل');
 fireEvent.input(phone,{target:{value:'۰۹۰۰۰۰۰۰۰۰۵'}});
 fireEvent.submit(phone.form!);
 const link=await within(dialog).findByLabelText<HTMLInputElement>('پیوند دعوت');
 expect(link.value).toBe('https://example.test/?ideal_app=1#invite=private-test-token');
 expect(link.readOnly).toBe(true);
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'membership',unit:'u2',role:'owner',member:'09000000005',grant:true});
 expect(document.querySelector('[data-directory-list]')).toBe(list);
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(document.querySelector('[role=alert]')?.textContent).not.toContain('private-test-token');
 expect(b.structure_receipts[0]).toEqual({id:writes[0].id,type:'membership',target:writes[0].id});
 expect(dialog.querySelector('form')).toBeNull();
 fireEvent.click(dialog.querySelector('[data-dialog-close]')!);
 expect(screen.queryByRole('dialog')).toBeNull();
 expect(document.activeElement).toBe(trigger);
 expect(document.body.innerHTML).not.toContain('private-test-token');
});
it('pins a unit-specific access form, confirms revocation, and reconciles a lost response without a second write',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-read');
 navigate('units');
 const trigger=document.querySelector<HTMLButtonElement>('[data-page=membership][data-target=u1]')!;
 trigger.closest('details')!.open=true;fireEvent.click(trigger);
 const dialog=screen.getByRole('dialog');
 const select=within(dialog).getByLabelText<HTMLSelectElement>('واحد');
 expect([...select.options].map(o=>o.value)).toEqual(['u1']);
 const form=dialog.querySelector('form')!;
 fireEvent.input(within(dialog).getByLabelText('شماره موبایل'),{target:{value:'09000000003'}});
 fireEvent.change(within(dialog).getByLabelText('عملیات'),{target:{value:'no'}});
 select.append(new Option('واحد دیگر','u2'));select.value='u2';
 fireEvent.submit(form);expect(writes).toHaveLength(0);
 select.value='u1';
 const confirm=vi.spyOn(window,'confirm').mockReturnValue(false);
 fireEvent.submit(form);expect(writes).toHaveLength(0);
 confirm.mockReturnValue(true);
 fireEvent.submit(form);
 await within(dialog).findByText(/نتیجهٔ ثبت مشخص نیست/);
 expect(writes).toHaveLength(1);
 fireEvent.submit(form);
 await waitFor(()=>expect(screen.queryByRole('dialog')).toBeNull());
 expect(writes).toHaveLength(1);
 expect(confirm).toHaveBeenCalledTimes(2);
 expect(writes[0]).toMatchObject({type:'membership',unit:'u1',grant:false});
 expect(screen.queryByLabelText('پیوند دعوت')).toBeNull();
 expect(document.activeElement).toBe(document.querySelector('[data-page=membership][data-target=u1]'));
});
it('changes a tenancy in place, retains its filtered history and displays the actual returned invite',async()=>{
 const b=fixture(),{writes}=await mount(b);
 navigate('units');
 const card=document.querySelector<HTMLDetailsElement>('[data-directory-unit=u1]')!;
 card.open=true;fireEvent.click(card.querySelector('[data-page=tenancies]')!);
 const list=document.querySelector('[data-tenancy-list]')!,header=document.querySelector('.ideal-workspace-header');
 const row=list.querySelector<HTMLDetailsElement>('[data-tenancy-period=period-old]')!;row.open=true;
 const trigger=document.querySelector<HTMLButtonElement>('[data-page=tenancy_change][data-target=u1]')!;
 fireEvent.click(trigger);
 const dialog=screen.getByRole('dialog');
 expect(within(dialog).getByLabelText<HTMLSelectElement>('واحد').value).toBe('u1');
 const phone=within(dialog).getByLabelText<HTMLInputElement>(/شماره موبایل شخص جدید/);
 fireEvent.input(phone,{target:{value:'09000000005'}});
 const confirm=vi.spyOn(window,'confirm').mockReturnValue(true);
 fireEvent.submit(phone.form!);
 await within(dialog).findByLabelText('پیوند دعوت');
 expect(confirm).toHaveBeenCalledTimes(1);
 expect(writes).toHaveLength(1);
 expect(writes[0]).toMatchObject({type:'tenancy_change',unit:'u1',role:'resident',member:'09000000005'});
 expect(document.querySelector('[data-tenancy-list]')).toBe(list);
 expect(document.querySelector('.ideal-workspace-header')).toBe(header);
 expect(list.getAttribute('data-tenancy-unit')).toBe('u1');
 expect(list.querySelector('[data-tenancy-period=period-old]')?.hasAttribute('open')).toBe(true);
 expect(list.querySelector('[data-tenancy-period=period-old] summary')?.textContent).toContain('پایان‌یافته');
 expect(list.querySelector('[data-tenancy-period="'+writes[0].id+'"] summary')?.textContent).toContain('جاری');
 expect(b.events).toHaveLength(0);
 fireEvent.click(dialog.querySelector('[data-dialog-close]')!);
 expect(document.activeElement).toBe(trigger);
 expect(document.body.innerHTML).not.toContain('private-test-token');
});
it('blocks missing acknowledgments for access changes and never replays an ambiguous POST',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost-no-ack');
 navigate('units');const dialog=openEdit('[data-page=membership][data-target=u1]');
 const phone=within(dialog).getByLabelText<HTMLInputElement>('شماره موبایل');
 fireEvent.input(phone,{target:{value:'09000000005'}});
 fireEvent.submit(phone.form!);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(phone.value).toBe('09000000005');
 fireEvent.submit(phone.form!);
 await within(dialog).findByText(/ثبت هنوز تأیید نشده است/);
 expect(writes).toHaveLength(1);
 expect(within(dialog).queryByLabelText('پیوند دعوت')).toBeNull();
});

it('acknowledges a lost tenancy invite without inventing or replaying the private link',async()=>{
 const b=fixture(),{writes}=await mount(b,'lost');
 navigate('tenancies');
 const dialog=openEdit('[data-page=tenancy_change]');
 fireEvent.change(within(dialog).getByLabelText('واحد'),{target:{value:'u1'}});
 const confirm=vi.spyOn(window,'confirm').mockReturnValue(true);
 const phone=within(dialog).getByLabelText<HTMLInputElement>(/شماره موبایل شخص جدید/);
 fireEvent.input(phone,{target:{value:'09000000005'}});
 fireEvent.submit(phone.form!);
 await within(dialog).findByText(/امکان بازیابی همان پیوند وجود ندارد/);
 expect(writes).toHaveLength(1);
 expect(confirm).toHaveBeenCalledTimes(1);
 expect(within(dialog).queryByLabelText('پیوند دعوت')).toBeNull();
 expect(document.querySelector('[data-tenancy-period="'+writes[0].id+'"]')).toBeTruthy();
 expect(dialog.querySelector('form')).toBeNull();
});

it('keeps occupancy history readable but blocks both access and tenancy changes when membership expires',async()=>{
 const b=Object.assign(fixture(),{plan:{read_only:true,status:'expired',name:'آزمایشی',units:2,balance:0,rate:0,total:0,period:'ماه'}});
 const {writes}=await mount(b);
 navigate('units');
 const access=document.querySelector<HTMLButtonElement>('[data-page=membership][data-target=u1]')!;
 expect(access.disabled).toBe(true);
 fireEvent.click(access);expect(screen.queryByRole('dialog')).toBeNull();
 navigate('tenancies');
 const change=document.querySelector<HTMLButtonElement>('[data-page=tenancy_change]')!;
 expect(change.disabled).toBe(true);
 expect(document.querySelector('[data-tenancy-period=period-old]')).toBeTruthy();
 fireEvent.click(change);expect(screen.queryByRole('dialog')).toBeNull();
 expect(writes).toHaveLength(0);
});
