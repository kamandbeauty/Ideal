import {PGlite} from '@electric-sql/pglite';
import {readFile,readdir} from 'node:fs/promises';
import assert from 'node:assert/strict';

const db=new PGlite();
const managerA='00000000-0000-0000-0000-000000000011';
const residentA='00000000-0000-0000-0000-000000000012';
const managerB='00000000-0000-0000-0000-000000000021';
const residentB='00000000-0000-0000-0000-000000000022';
const buildingA='10000000-0000-0000-0000-000000000011';
const buildingB='10000000-0000-0000-0000-000000000021';
const unitA1='20000000-0000-0000-0000-000000000011';
const unitB1='20000000-0000-0000-0000-000000000021';

try{
 await db.exec(`create role anon;create role authenticated;create schema auth;
  create table auth.users(id uuid primary key,phone text,phone_confirmed_at timestamptz);
  create function auth.uid() returns uuid language sql stable as $$ select nullif(current_setting('request.jwt.claim.sub',true),'')::uuid $$;
  grant usage on schema public,auth to authenticated,anon;grant execute on function auth.uid() to authenticated,anon;
  create schema storage;create table storage.buckets(id text primary key,name text,public boolean,file_size_limit bigint,allowed_mime_types text[]);
  create table storage.objects(id uuid primary key default gen_random_uuid(),bucket_id text,name text,unique(bucket_id,name));
  alter table storage.objects enable row level security;grant usage on schema storage to authenticated;grant select,insert on storage.objects to authenticated;`);
 for(const name of (await readdir('supabase/migrations')).filter(n=>n.endsWith('.sql')).sort())
  await db.exec((await readFile('supabase/migrations/'+name,'utf8')).replace('create extension if not exists pgcrypto;',''));
 await db.exec(`insert into auth.users(id) values
  ('${managerA}'),('${residentA}'),('${managerB}'),('${residentB}');
  insert into public.buildings(id,name,address,created_by) values
  ('${buildingA}','DEMO-A · ساختمان آفتاب','آدرس آزمایشی الف','${managerA}'),
  ('${buildingB}','DEMO-B · ساختمان باران','آدرس آزمایشی ب','${managerB}');
  insert into public.building_members(building_id,user_id,role) values
  ('${buildingA}','${managerA}','manager'),('${buildingA}','${residentA}','resident'),
  ('${buildingB}','${managerB}','manager'),('${buildingB}','${residentB}','resident');
  insert into public.units(id,building_id,number,block,floor,area,occupants,parking,storage) values
  ('${unitA1}','${buildingA}','A-01','A','۱',61,2,1,1),
  ('20000000-0000-0000-0000-000000000012','${buildingA}','A-02','A','۱',74,3,1,0),
  ('20000000-0000-0000-0000-000000000013','${buildingA}','A-03','A','۲',83,2,1,1),
  ('20000000-0000-0000-0000-000000000014','${buildingA}','A-04','A','۲',91,4,2,1),
  ('20000000-0000-0000-0000-000000000015','${buildingA}','A-05','A','۳',102,3,2,1),
  ('${unitB1}','${buildingB}','B-01','B','۱',58,2,1,0),
  ('20000000-0000-0000-0000-000000000022','${buildingB}','B-02','B','۱',69,2,1,1),
  ('20000000-0000-0000-0000-000000000023','${buildingB}','B-03','B','۲',80,3,1,1),
  ('20000000-0000-0000-0000-000000000024','${buildingB}','B-04','B','۲',95,4,2,1),
  ('20000000-0000-0000-0000-000000000025','${buildingB}','B-05','B','۳',110,3,2,1);
  insert into public.unit_residents(building_id,unit_id,user_id,full_name,phone,kind) values
  ('${buildingA}','${unitA1}','${residentA}','ساکن آزمایشی آفتاب','00000000000','tenant'),
  ('${buildingB}','${unitB1}','${residentB}','ساکن آزمایشی باران','00000000000','tenant');
  insert into public.accounts(building_id,name,kind,created_by) values
  ('${buildingA}','صندوق آزمایشی آفتاب','cash','${managerA}'),
  ('${buildingB}','صندوق آزمایشی باران','bank','${managerB}');
  insert into public.common_spaces(building_id,name,description) values
  ('${buildingA}','سالن اجتماعات آفتاب','نمونه دمو'),
  ('${buildingB}','سالن اجتماعات باران','نمونه دمو');
  insert into public.assets(building_id,name,category,status) values
  ('${buildingA}','آسانسور آفتاب','تأسیسات','active'),
  ('${buildingB}','آسانسور باران','تأسیسات','active');
  insert into public.contractors(building_id,name,specialty,phone) values
  ('${buildingA}','پیمانکار نمونه آفتاب','آسانسور','00000000000'),
  ('${buildingB}','پیمانکار نمونه باران','آسانسور','00000000000');`);

 const q=async(sql,params=[])=> (await db.query(sql,params)).rows;
 const as=async(user)=>q("select set_config('request.jwt.claim.sub',$1,false)",[user]);
 await db.exec('set role authenticated');

 await as(managerA);
 assert.deepEqual((await q('select id,name from public.buildings order by name')).map(x=>x.id),[buildingA]);
 assert.equal((await q('select * from public.units')).length,5);
 assert.equal((await q('select * from public.accounts')).length,1);
 assert.equal((await q('select * from public.common_spaces')).length,1);
 assert.equal((await q('select * from public.assets')).length,1);
 assert.equal((await q('select * from public.contractors')).length,1);
 const periodA=(await q("select public.create_charge_period($1,'شارژ آزمایشی آفتاب','2026-11-01','2026-11-30',5000000,100,0,0,0,0) id",[buildingA]))[0].id;
 assert.equal((await q('select public.issue_charge_period($1)',[periodA]))[0].issue_charge_period,5);
 const accountA=(await q('select id from public.accounts where building_id=$1',[buildingA]))[0].id;
 await q('select public.record_manual_payment($1,$2,$3,100000,\'bank_transfer\',gen_random_uuid())',[buildingA,unitA1,accountA]);
 const spaceA=(await q('select id from public.common_spaces where building_id=$1',[buildingA]))[0].id;
 await q(`insert into public.reservation_rules(building_id,space_id,allowed_days,opens_at,closes_at,capacity,fee,max_active_per_unit,requires_approval,payee_name,card_number)
  values($1,$2,array[0,1,2,3,4,5,6]::smallint[],'08:00','22:00',40,20000,3,true,'مدیر آزمایشی آفتاب','0000000000000000')`,[buildingA,spaceA]);
 await assert.rejects(()=>q('select public.create_account($1,$2,$3)',[buildingB,'دسترسی نامجاز','cash']));
 const announcementA=(await q("select public.publish_announcement($1,null,'خبر آزمایشی آفتاب','فقط ساختمان الف') id",[buildingA]))[0].id;
 await assert.rejects(()=>q("select public.publish_announcement($1,null,'خبر غیرمجاز','نباید ثبت شود')",[buildingB]));
 const pollA=(await q("select public.create_building_poll($1,'نظرخواهی آفتاب','نمونه دمو','[\"بله\",\"خیر\"]'::jsonb) id",[buildingA]))[0].id;
 await assert.rejects(()=>q("select public.create_building_poll($1,'نظرخواهی غیرمجاز','','[\"بله\",\"خیر\"]'::jsonb)",[buildingB]));

 const meterA=(await q("insert into public.utility_meters(building_id,unit_id,utility,serial_number,installed_on,initial_milli) values($1,$2,'water','TEST-A','2026-01-01',1000) returning id",[buildingA,unitA1]))[0].id;
 await q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-02',1500)",[buildingA,meterA]);
 await assert.rejects(()=>q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-03',1400)",[buildingA,meterA]));
 await assert.rejects(()=>q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-02',1600)",[buildingA,meterA]));
 await assert.rejects(()=>q("insert into public.utility_meters(building_id,unit_id,utility,serial_number,installed_on,initial_milli) values($1,$2,'water','TEST-B','2026-01-01',0)",[buildingA,unitB1]));
 const sharedMeter=(await q("insert into public.utility_meters(building_id,unit_id,scope,utility,serial_number,installed_on,initial_milli) values($1,null,'shared','water','SHARED-A','2026-01-01',1000) returning id",[buildingA]))[0].id;
 await q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-02',2500)",[buildingA,sharedMeter]);
 await assert.rejects(()=>q("insert into public.utility_meters(building_id,unit_id,scope,utility,serial_number,installed_on,initial_milli) values($1,$2,'shared','water','INVALID','2026-01-01',0)",[buildingA,unitA1]));
 await assert.rejects(()=>q("insert into public.utility_meters(building_id,unit_id,scope,utility,serial_number,installed_on,initial_milli) values($1,null,'unit','gas','INVALID','2026-01-01',0)",[buildingA]));
 await as(managerB);
 assert.equal((await q('select id from public.utility_meters where id=$1',[sharedMeter])).length,0);
 assert.equal((await q('select id from public.utility_meters where id=$1',[meterA])).length,0);
 await assert.rejects(()=>q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-04',2000)",[buildingA,meterA]));
 await as(managerA);
 await q("update public.utility_meters set active=false where id=$1",[meterA]);
 await assert.rejects(()=>q("insert into public.utility_readings(building_id,meter_id,read_on,reading_milli) values($1,$2,'2026-01-04',2000)",[buildingA,meterA]));
 assert.equal((await q('select id from public.utility_readings where meter_id=$1',[meterA])).length,1);
 await q("insert into public.utility_meters(building_id,unit_id,utility,serial_number,installed_on,initial_milli) values($1,$2,'water','TEST-A2','2026-01-03',0)",[buildingA,unitA1]);
 await q("insert into public.building_budgets(building_id,persian_year,category,amount) values($1,1405,'water',500000)",[buildingA]);
 const tpl=(await q("insert into public.finance_templates(building_id,kind,title,category,amount,next_on) values($1,'charge','شارژ ماهانه تست','monthly',20000,'2026-10-01') returning id",[buildingA]))[0].id;
 const firstRun=(await q("select public.run_finance_template($1,$2,'2026-10-01','2026-10-31',false) id",[buildingA,tpl]))[0].id;
 assert.equal((await q("select public.run_finance_template($1,$2,'2026-10-01','2026-10-31',false) id",[buildingA,tpl]))[0].id,firstRun);
 assert.equal((await q('select count(*)::int n from public.finance_template_runs where template_id=$1',[tpl]))[0].n,1);
 assert.equal((await q('select status from public.charge_periods where id=$1',[firstRun]))[0].status,'draft');
 const expenseTpl=(await q("insert into public.finance_templates(building_id,kind,title,category,amount,next_on,account_id) values($1,'expense','نظافت تست','cleaning',1000,'2026-10-01',$2) returning id",[buildingA,accountA]))[0].id;
 await assert.rejects(()=>q("select public.run_finance_template($1,$2,'2026-10-01','2026-10-31',false)",[buildingA,expenseTpl]));
 await as(managerB);
 assert.equal((await q('select id from public.finance_templates where id=$1',[tpl])).length,0);
 assert.equal((await q('select * from public.building_budgets where building_id=$1',[buildingA])).length,0);
 await assert.rejects(()=>q("select public.run_finance_template($1,$2,'2026-10-01','2026-10-31',false)",[buildingA,tpl]));
 await as(managerA);
 const tradeRequest='40000000-0000-0000-0000-000000000011';
 const tradeArgs=[buildingA,tradeRequest,'purchase','TEST-001','Fixture supplier','2026-01-02',JSON.stringify([{title:'Fixture item',quantity:2,unit_price:1500}]),100];
 const cashBefore=(await q('select count(*)::int n from public.financial_transactions'))[0].n;
 const trade=(await q("select public.create_trade_invoice($1,$2,$3,$4,$5,$6,$7::jsonb,$8,'') id",tradeArgs))[0].id;
 assert.equal(Number((await q('select total from public.trade_invoices where id=$1',[trade]))[0].total),2900);
 assert.equal((await q("select public.create_trade_invoice($1,$2,$3,$4,$5,$6,$7::jsonb,$8,'') id",tradeArgs))[0].id,trade);
 assert.equal((await q('select count(*)::int n from public.financial_transactions'))[0].n,cashBefore);
 const activity=(await q("select public.create_building_activity($1,$2,'class','Fixture class','','2030-01-02','10:00','11:00',3) id",[buildingA,spaceA]))[0].id;
 await assert.rejects(()=>q("select public.create_building_activity($1,$2,'event','Overlap','','2030-01-02','10:30','11:30',3)",[buildingA,spaceA]));
 assert.equal((await q('select * from public.preview_balance_sms($1)',[buildingA])).length,0);
 await as(managerB);
 assert.equal((await q('select * from public.trade_invoices where id=$1',[trade])).length,0);
 assert.equal((await q('select * from public.building_activities where id=$1',[activity])).length,0);
 await assert.rejects(()=>q('select * from public.preview_balance_sms($1)',[buildingA]));
 await as(residentA);
 assert.equal((await q('select * from public.trade_invoices')).length,0);
 await assert.rejects(()=>q('select * from public.preview_balance_sms($1)',[buildingA]));
 await q('select public.change_activity_registration($1,$2,$3,2,false)',[buildingA,activity,unitA1]);
 assert.equal((await q('select reserved_seats from public.building_activities where id=$1',[activity]))[0].reserved_seats,2);
 await q('select public.change_activity_registration($1,$2,$3,3,false)',[buildingA,activity,unitA1]);
 assert.equal((await q('select reserved_seats from public.building_activities where id=$1',[activity]))[0].reserved_seats,3);
 await assert.rejects(()=>q('select public.change_activity_registration($1,$2,$3,4,false)',[buildingA,activity,unitA1]));
 await assert.rejects(()=>q("select public.reserve_space_local($1,$2,$3,'2030-01-02','10:15','10:45',1)",[buildingA,spaceA,unitA1]));
 await q('select public.change_activity_registration($1,$2,$3,0,true)',[buildingA,activity,unitA1]);
 assert.equal((await q('select reserved_seats from public.building_activities where id=$1',[activity]))[0].reserved_seats,0);
 assert.equal((await q('select id from public.utility_meters')).length,0);
 assert.equal((await q('select * from public.finance_templates')).length,0);
 assert.equal((await q('select * from public.building_budgets')).length,0);
 assert.deepEqual((await q('select building_id,unit_id from public.my_resident_units()')).map(x=>[x.building_id,x.unit_id]),[[buildingA,unitA1]]);
 assert.deepEqual((await q('select id from public.units')).map(x=>x.id),[unitA1]);
 assert.equal((await q('select * from public.invoices')).length,1);
 assert.equal((await q('select * from public.payments')).length,1);
 assert.equal((await q('select * from public.invoices where building_id=$1',[buildingB])).length,0);
 assert.equal((await q('select * from public.charge_periods')).length,0);
 assert.deepEqual((await q('select building_id from public.announcements')).map(x=>x.building_id),[buildingA]);
 assert.deepEqual((await q('select building_id from public.building_polls')).map(x=>x.building_id),[buildingA]);
 const optionA=(await q('select id from public.building_poll_options where poll_id=$1 order by position',[pollA]))[0].id;
 await q('select public.vote_building_poll($1,$2)',[pollA,optionA]);
 assert.equal((await q('select voter_id from public.building_poll_votes')).length,1);
 await assert.rejects(()=>q('select * from public.building_poll_results($1)',[pollA]));
 const conversationA=(await q('select public.open_resident_conversation($1,$2) id',[buildingA,unitA1]))[0].id;
 await q("select public.send_conversation_message($1,$2,'گفتگوی آزمایشی')",[buildingA,conversationA]);
 await q("select public.create_maintenance_request($1,$2,'خرابی آزمایشی آسانسور','elevator','درخواست نمونه برای دمو','normal')",[buildingA,unitA1]);
 const reservationA=(await q("select public.reserve_space_local($1,$2,$3,'2030-01-01','10:00','11:00',4) id",[buildingA,spaceA,unitA1]))[0].id;
 await q('select public.submit_space_reservation_payment($1,$2,\'DEMO-TRANSFER-A\')',[buildingA,reservationA]);
 assert.equal((await q('select * from public.space_reservations')).length,1);
 assert.equal((await q('select * from public.maintenance_requests')).length,1);
 assert.equal((await q('select * from public.payments')).length,1,'paid amenity bookings must not become app charge payments');
 assert.equal((await q('select * from public.messages')).length,1);
	assert.equal((await q('select * from public.messages where building_id=$1',[buildingB])).length,0);

 await as(managerB);
 assert.deepEqual((await q('select id,name from public.buildings order by name')).map(x=>x.id),[buildingB]);
 assert.deepEqual((await q('select id from public.units order by number')).map(x=>x.id),[
  unitB1,'20000000-0000-0000-0000-000000000022','20000000-0000-0000-0000-000000000023','20000000-0000-0000-0000-000000000024','20000000-0000-0000-0000-000000000025'
 ]);
 assert.equal((await q('select * from public.accounts')).length,1);
 assert.equal((await q('select * from public.payments')).length,0);
 assert.equal((await q('select * from public.space_reservations')).length,0);
 assert.equal((await q('select * from public.maintenance_requests')).length,0);
 const periodB=(await q("select public.create_charge_period($1,'شارژ آزمایشی باران','2026-11-01','2026-11-30',6000000,100,0,0,0,0) id",[buildingB]))[0].id;
 assert.equal((await q('select public.issue_charge_period($1)',[periodB]))[0].issue_charge_period,5);
 await q("select public.publish_announcement($1,null,'خبر آزمایشی باران','فقط ساختمان ب')",[buildingB]);
 const pollB=(await q("select public.create_building_poll($1,'نظرخواهی باران','نمونه دمو','[\"بله\",\"خیر\"]'::jsonb) id",[buildingB]))[0].id;
 assert.deepEqual((await q('select building_id from public.announcements')).map(x=>x.building_id),[buildingB]);
 assert.deepEqual((await q('select building_id from public.building_polls')).map(x=>x.building_id),[buildingB]);
 assert.equal((await q('select * from public.messages')).length,0);
 assert.equal((await q('select * from public.payments')).length,0);
 assert.equal((await q('select * from public.invoices')).length,5);
 assert.equal((await q('select * from public.invoices where building_id=$1',[buildingA])).length,0);
 const [managerBHiddenVote]=await q('select * from public.building_poll_votes');
 assert.equal(managerBHiddenVote,undefined);
 await assert.rejects(()=>q('select public.building_subscription_status($1)',[buildingA]));

 await as(residentB);
 assert.deepEqual((await q('select building_id,unit_id from public.my_resident_units()')).map(x=>[x.building_id,x.unit_id]),[[buildingB,unitB1]]);
 assert.deepEqual((await q('select id from public.units')).map(x=>x.id),[unitB1]);
 assert.equal((await q('select * from public.invoices')).length,1);
 assert.equal((await q('select * from public.announcements')).length,1);
 assert.equal((await q('select * from public.building_polls')).length,1);
 assert.equal((await q('select * from public.invoices')).length,1);
 assert.equal((await q('select * from public.payments')).length,0);
 assert.equal((await q('select * from public.space_reservations')).length,0);
 assert.equal((await q('select * from public.maintenance_requests')).length,0);
 assert.equal((await q('select * from public.messages')).length,0);
 await assert.rejects(()=>q('select public.open_resident_conversation($1,$2)',[buildingA,unitA1]));

 await as(managerA);
 await q('select public.review_building_poll($1,$2,$3)',[buildingA,pollA,'close']);
 await as(residentA);
 await assert.rejects(()=>q('select * from public.building_poll_results($1)',[pollA]));
 await as(managerA);
 await q('select public.review_building_poll($1,$2,$3)',[buildingA,pollA,'publish']);
 await as(residentA);
 assert.equal((await q('select * from public.building_poll_results($1)',[pollA])).length,2);
 await assert.rejects(()=>q('select * from public.building_poll_results($1)',[pollB]));


 // Manager cannot end an unpaid agreement. Settlement closes the previous role,
 // and the incoming occupant sees no previous person's invoice/payment history.
 await as(managerA);
 assert.equal((await q('select code from public.buildings')).length,1);
 await assert.rejects(()=>q("select public.close_unit_occupancy($1,$2,'resident')",[buildingA,unitA1]));
 await q("select public.record_manual_payment($1,$2,$3,900000,'cash',gen_random_uuid())",[buildingA,unitA1,accountA]);
 await q("select public.close_unit_occupancy($1,$2,'resident')",[buildingA,unitA1]);
 assert.equal((await q('select * from public.invoices where unit_id=$1',[unitA1])).length,1);
 await as(residentA);
 assert.equal((await q('select * from public.my_resident_units()')).length,0);
 assert.equal((await q('select * from public.invoices')).length,0);
 await db.exec('reset role');
 const incoming='00000000-0000-0000-0000-000000000099';
 await q('insert into auth.users(id) values($1)',[incoming]);
 await q("insert into public.building_members(building_id,user_id,role) values($1,$2,'resident')",[buildingA,incoming]);
 await q("insert into public.unit_residents(building_id,unit_id,user_id,full_name,kind) values($1,$2,$3,'ساکن جدید','tenant')",[buildingA,unitA1,incoming]);
 await db.exec('set role authenticated');
 await as(incoming);
 assert.equal((await q('select * from public.my_resident_units()')).length,1);
 assert.equal((await q('select * from public.invoices')).length,0);
 assert.equal((await q('select * from public.payments')).length,0);
 assert.equal(Number((await q("select * from public.resident_role_balance($1,$2,'resident')",[buildingA,unitA1]))[0].net_debt),0);
 await as(managerA);
 const nextPeriod=(await q("select public.create_charge_period($1,'شارژ جدید','2026-12-01','2026-12-30',5000000,100,0,0,0,0) id",[buildingA]))[0].id;
 await q('select public.issue_charge_period($1)',[nextPeriod]);
 await as(incoming);
 assert.equal((await q('select * from public.invoices')).length,1);
 assert.equal(Number((await q("select * from public.resident_role_balance($1,$2,'resident')",[buildingA,unitA1]))[0].net_debt),1000000);

 // In-app notifications are personal and never cross the building membership.
 const personalNotifications=await q('select building_id,user_id,event_type from public.notification_events');
 assert.ok(personalNotifications.length>0);
 assert.ok(personalNotifications.every(n=>n.building_id===buildingA&&n.user_id===incoming));
 const ownDevice='30000000-0000-0000-0000-000000000011';
 const otherDevice='30000000-0000-0000-0000-000000000021';
 await assert.rejects(()=>q("select public.register_push_device($1,'android',$2,null)",[ownDevice,'a'.repeat(29)]));
 await assert.rejects(()=>q("select public.register_push_device($1,'android',$2,null)",[ownDevice,'a'.repeat(4097)]));
 await q("select public.register_push_device($1,'android',$2,null)",[ownDevice,'fixture-token-incoming-00000000001']);
 await as(managerB);
 await q("select public.register_push_device($1,'android',$2,null)",[otherDevice,'fixture-token-manager-b-00000000002']);
 await as(incoming);
 await assert.rejects(()=>q('select public.request_notification_test($1,$2)',[buildingB,ownDevice]));
 assert.equal((await q('select public.request_notification_test($1,$2) status',[buildingA,otherDevice]))[0].status,'device_missing');
 assert.equal((await q('select public.request_notification_test($1,$2) status',[buildingA,ownDevice]))[0].status,'queued');
 assert.equal((await q('select public.request_notification_test($1,$2) status',[buildingA,ownDevice]))[0].status,'recent');
 assert.equal((await q("select * from public.notification_events where event_type='device_test'")).length,1);
 await as(managerB);
 assert.equal((await q("select * from public.notification_events where event_type='device_test'")).length,0);
 await db.exec('reset role');
 assert.equal((await q("select * from public.claim_notification_deliveries(10) where endpoint='fixture-token-incoming-00000000001'")).length,1);
 assert.equal((await q("select count(*)::int total from public.notification_deliveries d join public.notification_events e on e.id=d.event_id where e.event_type='device_test'"))[0].total,1);

 // Rental postings: a paired non-cash entry must balance and remain unique.
 await db.exec('reset role');
 const rentalBuilding='10000000-0000-0000-0000-000000000099', renter='20000000-0000-0000-0000-000000000091', lessor='20000000-0000-0000-0000-000000000092', renterUser='00000000-0000-0000-0000-000000000091', ownerUser='00000000-0000-0000-0000-000000000092';
 await q('insert into auth.users(id) values($1),($2)',[renterUser,ownerUser]);
 await q("insert into public.buildings(id,name,address,created_by) values($1,'Rental fixture','',$2)",[rentalBuilding,managerA]);
 await q("insert into public.building_members(building_id,user_id,role) values($1,$2,'manager'),($1,$3,'resident'),($1,$4,'owner')",[rentalBuilding,managerA,renterUser,ownerUser]);
 await q("insert into public.units(id,building_id,number,parking) values($1,$3,'R1',0),($2,$3,'R2',1)",[renter,lessor,rentalBuilding]);
 await q("insert into public.unit_residents(building_id,unit_id,user_id,full_name,kind) values($1,$2,$3,'Renter','tenant'),($1,$4,$5,'Owner','owner')",[rentalBuilding,renter,renterUser,lessor,ownerUser]);
 await db.exec('set role authenticated');
 await as(renterUser);
 const rental=(await q("select public.request_unit_space_rental($1,$2,'parking','2035-06-01','2035-07-31','Fixture') id",[rentalBuilding,renter]))[0].id;
 await as(managerA);
 await q("select public.decide_unit_space_rental($1,$2,'approved',$3,1,700000,true,'Owner consent confirmed')",[rentalBuilding,rental,lessor]);
 const rentItems=JSON.stringify([{title:'Resident base',category:'monthly',note:'',responsibility:'resident',method:'equal',amount:1000000,units:[renter]},{title:'Owner base',category:'monthly',note:'',responsibility:'owner',method:'equal',amount:500000,units:[lessor]}]);
 const rp=(await q("select public.create_detailed_charge_period($1,'Rental test','2035-06-01','2035-06-20',$2::jsonb,gen_random_uuid()) id",[rentalBuilding,rentItems]))[0].id;
 const rentPreview=(await q("select coalesce(jsonb_agg(to_jsonb(x) order by x.rental_id),'[]'::jsonb) data from public.preview_rental_charges($1,'2035-06-01','2035-06-30') x",[rp]))[0].data;
 assert.equal(rentPreview.length,1);assert.equal(Number(rentPreview[0].amount),700000);
 await q("select public.issue_charge_period_with_rentals($1,'2035-06-01','2035-06-30',$2::jsonb)",[rp,JSON.stringify(rentPreview)]);
 const deb=(await q('select principal from public.invoices where period_id=$1 and unit_id=$2 and responsibility=\'resident\'',[rp,renter]))[0];
 const cred=(await q('select principal,paid_amount from public.invoices where period_id=$1 and unit_id=$2 and responsibility=\'owner\'',[rp,lessor]))[0];
 assert.equal(Number(deb.principal),1700000);
 assert.equal(Number(cred.principal),500000);assert.equal(Number(cred.paid_amount),500000);
 const bal=(await q("select * from public.report_role_balances($1) where unit_id=$2 and responsibility='owner'",[rentalBuilding,lessor]))[0];
 assert.equal(Number(bal.net_debt),-200000);
 assert.equal((await q('select id from public.financial_transactions where building_id=$1',[rentalBuilding])).length,0);
 const rp2=(await q("select public.create_detailed_charge_period($1,'Duplicate month','2035-06-01','2035-06-20',$2::jsonb,gen_random_uuid()) id",[rentalBuilding,rentItems]))[0].id;
 assert.equal((await q("select * from public.preview_rental_charges($1,'2035-06-01','2035-06-30')",[rp2])).length,0);
 await as(managerB);
 assert.equal((await q('select id from public.rental_charge_postings where building_id=$1',[rentalBuilding])).length,0);

 // Print settings and document notes must follow the same building and invoice access rules.
 await as(managerA);
 const ownInvoice=(await q("select id from public.invoices where building_id=$1 and period_id=$2 and unit_id=$3 and responsibility='resident'",[buildingA,nextPeriod,unitA1]))[0].id;
 await q("insert into public.building_print_profiles(building_id,phone,notes,show_qr) values($1,'02100000000','Fixture print note',true)",[buildingA]);
 await q("insert into public.invoice_print_notes(building_id,invoice_id,notes) values($1,$2,'Fixture invoice override')",[buildingA,ownInvoice]);
 await as(incoming);
 assert.equal((await q("select notes from public.building_print_profiles where building_id=$1",[buildingA]))[0].notes,'Fixture print note');
 assert.equal((await q("select notes from public.invoice_print_notes where invoice_id=$1",[ownInvoice]))[0].notes,'Fixture invoice override');
 assert.equal((await q("update public.building_print_profiles set notes='Unauthorized' where building_id=$1 returning building_id",[buildingA])).length,0);
 assert.equal((await q("update public.invoice_print_notes set notes='Unauthorized' where invoice_id=$1 returning invoice_id",[ownInvoice])).length,0);
 await as(managerB);
 assert.equal((await q("select * from public.building_print_profiles where building_id=$1",[buildingA])).length,0);
 assert.equal((await q("select * from public.invoice_print_notes where invoice_id=$1",[ownInvoice])).length,0);
 assert.equal((await q("select id from public.invoices where id=$1",[ownInvoice])).length,0);

 // Anonymous readers can only access the explicitly fictional catalog, never production tables.
 await db.exec('reset role');await db.exec('set role anon');
 const catalog=(await q('select public.list_demo_buildings() as data'))[0].data;
 assert.equal(catalog.length,2);assert.ok(catalog.every(b=>b.units.length===5));
 const [demoA,demoB]=catalog;
 const managerDemo=(await q("select public.read_demo_building($1,'manager',null) as data",[demoA.id]))[0].data;
 assert.equal(managerDemo.units.length,5);assert.equal(managerDemo.records.length,60);
 assert.ok(managerDemo.records.every(r=>r.building_id===demoA.id));
 const residentDemo=(await q("select public.read_demo_building($1,'resident',$2) as data",[demoB.id,demoB.units[0].id]))[0].data;
 assert.equal(residentDemo.units.length,1);
 assert.ok(residentDemo.records.every(r=>r.building_id===demoB.id&&r.audience!=='manager'&&(r.unit_id===null||r.unit_id===demoB.units[0].id)&&(r.responsibility===null||r.responsibility==='resident')));
 await assert.rejects(()=>q("select public.read_demo_building($1,'resident',$2)",[demoA.id,demoB.units[0].id]));
 await assert.rejects(()=>q('select * from public.demo_records'));
 console.log('PASS: fictional demo catalog, role-scoped demo snapshots and personal notification inbox.');
 console.log('PASS: 2 isolated buildings, 5 units each, manager/resident separation, announcements, messages, facilities, accounting and private poll votes/results.');
}finally{await db.close()}
