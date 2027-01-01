import {PGlite} from '@electric-sql/pglite';
import {readFile,readdir} from 'node:fs/promises';
import assert from 'node:assert/strict';

const db=new PGlite();
const building='10000000-0000-0000-0000-000000000001';
const manager='00000000-0000-0000-0000-000000000001';
const accountant='00000000-0000-0000-0000-000000000002';
const outsider='00000000-0000-0000-0000-000000000003';
const unit='20000000-0000-0000-0000-000000000001';
const cash='30000000-0000-0000-0000-000000000001';
const bank='30000000-0000-0000-0000-000000000002';
const uid=n=>`40000000-0000-0000-0000-${String(n).padStart(12,'0')}`;

try{
 await db.exec(`create role anon; create role authenticated; create schema auth; create table auth.users(id uuid primary key,phone text,phone_confirmed_at timestamptz); create function auth.uid() returns uuid language sql stable as $$ select nullif(current_setting('request.jwt.claim.sub',true),'')::uuid $$; grant usage on schema public,auth to authenticated,anon; grant execute on function auth.uid() to authenticated,anon; create schema storage; create table storage.buckets(id text primary key,name text,public boolean,file_size_limit bigint,allowed_mime_types text[]); create table storage.objects(id uuid primary key default gen_random_uuid(),bucket_id text,name text,unique(bucket_id,name)); alter table storage.objects enable row level security; grant usage on schema storage to authenticated; grant select,insert on storage.objects to authenticated;`);
 for(const name of (await readdir('supabase/migrations')).filter(n=>n.endsWith('.sql')).sort()) await db.exec((await readFile('supabase/migrations/'+name,'utf8')).replace('create extension if not exists pgcrypto;',''));
 await db.exec(`insert into auth.users(id) values ('${manager}'),('${accountant}'),('${outsider}');
  insert into public.buildings(id,name,created_by) values('${building}','صندوق تست','${manager}');
  insert into public.building_members(building_id,user_id,role) values('${building}','${manager}','manager'),('${building}','${accountant}','accountant');
  insert into public.units(id,building_id,number) values('${unit}','${building}','۱');
  insert into public.accounts(id,building_id,name,kind,created_by) values('${cash}','${building}','نقد','cash','${manager}'),('${bank}','${building}','بانک','bank','${manager}');
  set role authenticated; select set_config('request.jwt.claim.sub','${manager}',false);`);
 const q=async(sql,args=[])=> (await db.query(sql,args)).rows;

 const transferArgs=[building,cash,bank,125000,'2026-11-28','واریز به بانک',uid(1)];
 const [transfer]=await q('select public.create_account_transfer($1,$2,$3,$4,$5,$6,$7) id',transferArgs);
 const [sameTransfer]=await q('select public.create_account_transfer($1,$2,$3,$4,$5,$6,$7) id',transferArgs);
 assert.equal(transfer.id,sameTransfer.id,'same transfer request is idempotent');
 assert.equal((await q("select count(*)::int n from public.financial_transactions where reference_id=$1 and reference_type like 'account_transfer_%'",[transfer.id]))[0].n,2,'transfer produces a matched pair of ledger entries');
 const [cashBalance]=await q("select sum(case when transaction_type in ('receipt','adjustment_in','transfer_in') then amount else -amount end)::bigint balance from public.financial_transactions where account_id=$1",[cash]);
 const [bankBalance]=await q("select sum(case when transaction_type in ('receipt','adjustment_in','transfer_in') then amount else -amount end)::bigint balance from public.financial_transactions where account_id=$1",[bank]);
 assert.equal(Number(cashBalance.balance),-125000);assert.equal(Number(bankBalance.balance),125000);
 await assert.rejects(()=>q('select public.create_account_transfer($1,$2,$2,100,$3,\'\',$4)',[building,cash,'2026-11-28',uid(2)]),'same account cannot be source and destination');

 const received=[building,'received','A-101','ملت',250000,'2026-12-10',cash,unit,'owner','مالک','شارژ آبان',uid(3)];
 const [receivedCheck]=await q('select public.create_managed_check($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12) id',received);
 assert.equal((await q('select status from public.checks where id=$1',[receivedCheck.id]))[0].status,'pending');
 const [paymentBefore]=await q("select count(*)::int n from public.payments where unit_id=$1",[unit]);
 assert.equal(paymentBefore.n,0,'pending check does not affect cash or payment records');
 await q("select public.settle_managed_check($1,$2,'cleared','2026-11-28')",[building,receivedCheck.id]);
 await q("select public.settle_managed_check($1,$2,'cleared','2026-11-28')",[building,receivedCheck.id]);
 const [ownerPayment]=await q('select responsibility,amount from public.payments where unit_id=$1',[unit]);
 assert.equal(ownerPayment.responsibility,'owner');assert.equal(Number(ownerPayment.amount),250000,'cleared received check posts to the chosen owner/resident ledger');
 assert.equal((await q("select count(*)::int n from public.financial_transactions where reference_type='payment' and transaction_type='receipt'"))[0].n,1,'clearing is idempotent and creates one receipt');

 const issued=[building,'issued','C-22','صادرات',70000,'2026-11-30',cash,null,'resident','تعمیرکار','تعمیر آسانسور',uid(4)];
 const [issuedCheck]=await q('select public.create_managed_check($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12) id',issued);
 await q("select public.settle_managed_check($1,$2,'cleared','2026-11-28')",[building,issuedCheck.id]);
 assert.equal((await q("select count(*)::int n from public.financial_transactions where reference_type='expense_request' and transaction_type='expense'"))[0].n,1);
 const [expense]=await q("select amount,description from public.financial_transactions where transaction_type='expense' and description like 'پرداخت چک به%' ");
 assert.equal(Number(expense.amount),70000,'cleared issued check records a cash expense');

 const [returned]=await q('select public.create_managed_check($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12) id',
  [building,'received','A-102','ملت',30000,'2026-12-01',bank,unit,'resident','','',uid(5)]);
 await q("select public.settle_managed_check($1,$2,'returned',null)",[building,returned.id]);
 assert.equal((await q('select status from public.checks where id=$1',[returned.id]))[0].status,'returned');
 await assert.rejects(()=>q("select public.settle_managed_check($1,$2,'cleared','2026-11-28')",[building,returned.id]),'returned check cannot later be cleared');

 await q('reset role');await q('set role authenticated');await q("select set_config('request.jwt.claim.sub',$1,false)",[accountant]);
 await assert.rejects(()=>q('select public.create_account_transfer($1,$2,$3,100,$4,\'\',$5)',[building,cash,bank,'2026-11-28',uid(6)]),'accountants cannot mutate cash');
 await q('reset role');await q('set role authenticated');await q("select set_config('request.jwt.claim.sub',$1,false)",[outsider]);
 await assert.rejects(()=>q('select public.create_managed_check($1,$2,$3,$4,$5,$6,$7,$8,$9,$10,$11,$12)',received),'other buildings are protected');
 console.log('PASS: atomic/idempotent account transfers; check lifecycle, role allocation, ledger posting and authorization.');
}finally{await db.close()}
