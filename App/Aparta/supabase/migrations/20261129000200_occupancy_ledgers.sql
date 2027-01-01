-- Each handover creates a new financial lifetime; old invoices remain in the
-- manager's history and never transfer to the incoming owner or tenant.
create table public.unit_ledger_epochs (
 building_id uuid not null, unit_id uuid not null, responsibility text not null check(responsibility in ('owner','resident')),
 epoch integer not null default 1 check(epoch>0),
 primary key(building_id,unit_id,responsibility),
 foreign key(building_id,unit_id) references public.units(building_id,id)
);
alter table public.unit_ledger_epochs enable row level security;
revoke all on public.unit_ledger_epochs from public,anon,authenticated;
alter table public.unit_residents add column ledger_epoch integer not null default 1 check(ledger_epoch>0), add column former_user_id uuid references auth.users(id);
alter table public.payment_receipts add column ledger_epoch integer not null default 1 check(ledger_epoch>0);
alter table public.checks add column ledger_epoch integer not null default 1 check(ledger_epoch>0);
alter table public.unit_charges add column ledger_epoch integer not null default 1 check(ledger_epoch>0);
alter table public.invoices add column ledger_epoch integer not null default 1 check(ledger_epoch>0);
alter table public.payments add column ledger_epoch integer not null default 1 check(ledger_epoch>0);
create function public.current_ledger_epoch(b uuid,u uuid,r text) returns integer language sql stable security definer set search_path='' as $$
 select coalesce((select e.epoch from public.unit_ledger_epochs e where e.building_id=b and e.unit_id=u and e.responsibility=r),1);
$$;
revoke all on function public.current_ledger_epoch(uuid,uuid,text) from public,anon,authenticated;

create function public.ledger_contact_active(b uuid,u uuid,r text,e integer) returns boolean language sql stable security definer set search_path='' as $$
 select exists(select 1 from public.unit_residents c where c.building_id=b and c.unit_id=u
 and c.user_id=auth.uid() and c.ledger_epoch=e and c.kind=case when r='owner' then 'owner' else 'tenant' end
 and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date)
 and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)
 and public.has_unit_finance_role(b,u,r));
$$;
revoke all on function public.ledger_contact_active(uuid,uuid,text,integer) from public,anon;
grant execute on function public.ledger_contact_active(uuid,uuid,text,integer) to authenticated;

create function public.rotate_unit_ledger(b uuid,u uuid,r text) returns integer language plpgsql security definer set search_path='' as $$
declare e integer; debt bigint; credit bigint;
begin
 perform pg_advisory_xact_lock(hashtextextended(u::text,0));
 e:=public.current_ledger_epoch(b,u,r);
 select coalesce(sum(i.principal-i.discount+i.penalty-i.paid_amount),0) into debt from public.invoices i
 where i.building_id=b and i.unit_id=u and i.responsibility=r and i.ledger_epoch=e and i.status not in ('draft','cancelled');
 select coalesce(sum(public.payment_unallocated_credit(p.id)),0) into credit from public.payments p
 where p.building_id=b and p.unit_id=u and p.responsibility=r and p.ledger_epoch=e;
 if exists(select 1 from public.checks c where c.building_id=b and c.unit_id=u and c.responsibility=r and c.ledger_epoch=e and c.status='pending') or exists(select 1 from public.payment_receipts x where x.building_id=b and x.unit_id=u and x.responsibility=r and x.ledger_epoch=e and (x.status='submitted' or (x.status='reviewed' and x.payment_id is null))) then raise exception 'Review pending receipts and checks before settlement'; end if;
 if debt<>0 or credit<>0 then raise exception 'Settle outstanding debt and credit before ending this account'; end if;
 insert into public.unit_ledger_epochs(building_id,unit_id,responsibility,epoch) values(b,u,r,e+1)
 on conflict(building_id,unit_id,responsibility) do update set epoch=excluded.epoch;
 return e+1;
end $$;
revoke all on function public.rotate_unit_ledger(uuid,uuid,text) from public,anon,authenticated;
-- Date-ended contacts cannot cause a fresh agreement to inherit the prior ledger.
create function public.assign_contact_ledger() returns trigger language plpgsql security definer set search_path='' as $$
declare r text; e integer; today date:=(now() at time zone 'Asia/Tehran')::date;
begin
 r:=case when new.kind='owner' then 'owner' else 'resident' end;
 if tg_op='INSERT' then new.former_user_id:=null; end if;
 perform pg_advisory_xact_lock(hashtextextended(new.unit_id::text,0));
 if tg_op='UPDATE' then
  if new.building_id<>old.building_id or new.unit_id<>old.unit_id then raise exception 'Contact unit cannot be reassigned'; end if;
  if new.kind=old.kind then
   new.ledger_epoch:=old.ledger_epoch;
   if old.former_user_id is not null and new.user_id is not null then raise exception 'A closed agreement cannot be linked again'; end if;
   if new.ledger_epoch<>public.current_ledger_epoch(new.building_id,new.unit_id,r) and (new.ends_on is null or new.ends_on>=today) then raise exception 'A closed agreement cannot be reopened; register a new contact'; end if;
   return new;
  end if;
 end if;
 e:=public.current_ledger_epoch(new.building_id,new.unit_id,r);
 if new.starts_on>today and exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.unit_id and c.kind=new.kind and c.ledger_epoch=e and c.ends_on is not null and c.ends_on<new.starts_on) then raise exception 'Close the prior agreement before registering a future agreement'; end if;
 if (new.ends_on is null or new.ends_on>=today)
 and exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.unit_id and c.kind=new.kind and c.ledger_epoch=e)
 and not exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.unit_id and c.kind=new.kind and c.ledger_epoch=e and (c.ends_on is null or c.ends_on>=today)) then
  e:=public.rotate_unit_ledger(new.building_id,new.unit_id,r);
 end if;
 new.ledger_epoch:=e;
 return new;
end $$;
revoke all on function public.assign_contact_ledger() from public,anon,authenticated;
create trigger unit_residents_epoch before insert or update on public.unit_residents for each row execute function public.assign_contact_ledger();

create function public.assign_financial_epoch() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if new.unit_id is not null then
  perform pg_advisory_xact_lock(hashtextextended(new.unit_id::text,0));
  new.ledger_epoch:=public.current_ledger_epoch(new.building_id,new.unit_id,new.responsibility);
 end if;
 return new;
end $$;
revoke all on function public.assign_financial_epoch() from public,anon,authenticated;
create trigger unit_charges_epoch before insert on public.unit_charges for each row execute function public.assign_financial_epoch();
create trigger invoices_epoch before insert on public.invoices for each row execute function public.assign_financial_epoch();
create trigger payments_epoch before insert on public.payments for each row execute function public.assign_financial_epoch();
create trigger receipts_epoch before insert on public.payment_receipts for each row execute function public.assign_financial_epoch();
create trigger checks_epoch before insert on public.checks for each row execute function public.assign_financial_epoch();

-- Explicit handover ends all contacts in the current role after settlement. The
-- previous association remains stored; all future entries use a new epoch.
create function public.close_unit_occupancy(b uuid,u uuid,target_role text) returns integer language plpgsql security definer set search_path='' as $$
declare e integer; result integer; today date:=(now() at time zone 'Asia/Tehran')::date;
begin
 perform public.require_finance_manager(b);
 if target_role not in ('owner','resident') or not exists(select 1 from public.units where building_id=b and id=u) then raise exception 'Invalid unit account'; end if;
 perform pg_advisory_xact_lock(hashtextextended(u::text,0));
 e:=public.current_ledger_epoch(b,u,target_role);
 if not exists(select 1 from public.unit_residents c where c.building_id=b and c.unit_id=u and c.ledger_epoch=e and c.kind=case when target_role='owner' then 'owner' else 'tenant' end and (c.starts_on is null or c.starts_on<=today) and (c.ends_on is null or c.ends_on>=today)) then raise exception 'No active agreement'; end if;
 -- The ledger authorization uses active epoch; a same-day closing is represented by yesterday.
 update public.unit_residents c set ends_on=greatest(coalesce(c.starts_on,today-1),today-1),former_user_id=coalesce(c.user_id,c.former_user_id),user_id=null
 where c.building_id=b and c.unit_id=u and c.ledger_epoch=e and c.kind=case when target_role='owner' then 'owner' else 'tenant' end and (c.ends_on is null or c.ends_on>=today);
 result:=public.rotate_unit_ledger(b,u,target_role);
 update public.resident_invites i set revoked_at=now() where i.resident_id in (select c.id from public.unit_residents c where c.building_id=b and c.unit_id=u and c.ledger_epoch=e and c.kind=case when target_role='owner' then 'owner' else 'tenant' end) and i.revoked_at is null;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'close_occupancy','unit',u,jsonb_build_object('responsibility',target_role,'epoch',e));
 return result;
end $$;
revoke all on function public.close_unit_occupancy(uuid,uuid,text) from public,anon;
grant execute on function public.close_unit_occupancy(uuid,uuid,text) to authenticated;

-- Database-level visibility binds invoices, charges and payments to the agreement.
drop policy charges_read on public.unit_charges;
create policy charges_read on public.unit_charges for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]) or public.ledger_contact_active(building_id,unit_id,responsibility,ledger_epoch));
drop policy invoices_read on public.invoices;
create policy invoices_read on public.invoices for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]) or (status not in ('draft','cancelled') and public.ledger_contact_active(building_id,unit_id,responsibility,ledger_epoch)));
drop policy payments_read on public.payments;
create policy payments_read on public.payments for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]) or public.ledger_contact_active(building_id,unit_id,responsibility,ledger_epoch));
drop policy allocations_read on public.payment_allocations;
create policy allocations_read on public.payment_allocations for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]) or exists(select 1 from public.payments p where p.building_id=payment_allocations.building_id and p.id=payment_allocations.payment_id and public.ledger_contact_active(p.building_id,p.unit_id,p.responsibility,p.ledger_epoch)));
drop policy payment_refunds_role_read on public.payment_refunds;
create policy payment_refunds_role_read on public.payment_refunds for select to authenticated using(exists(select 1 from public.payments p where p.building_id=payment_refunds.building_id and p.id=payment_refunds.payment_id and public.ledger_contact_active(p.building_id,p.unit_id,p.responsibility,p.ledger_epoch)));

create or replace function public.issue_charge_period(p uuid) returns integer language plpgsql security definer set search_path='' as $$
declare cp public.charge_periods%rowtype; x record; c uuid; invoice_id uuid; n integer:=0; prev bigint; credit_row record; available bigint; applied bigint; remaining bigint; begin
 select * into cp from public.charge_periods where id=p for update;
 if not found then raise exception 'Period not found'; end if; perform public.require_finance_manager(cp.building_id);
 if cp.status<>'draft' then raise exception 'Period already issued'; end if;
 perform pg_advisory_xact_lock(hashtextextended(u.id::text,0)) from public.units u where u.building_id=cp.building_id order by u.id;
 perform u.id from public.units u where u.building_id=cp.building_id order by u.id for share;
 for x in select v.unit_id,coalesce(z.amount,v.amount) amount,case when z.role is null then v.metrics else jsonb_set(v.metrics,'{lines}',z.lines) end metrics,coalesce(z.role,'resident') responsibility
 from public.preview_charge_period(p) v left join lateral (select l->>'responsibility' role,sum((l->>'amount')::bigint)::bigint amount,jsonb_agg(l) lines from jsonb_array_elements(coalesce(v.metrics->'lines','[]'::jsonb)) l group by l->>'responsibility') z on true loop
  select coalesce(sum(i.principal-i.discount+i.penalty-i.paid_amount),0) into prev from public.invoices i where i.building_id=cp.building_id and i.unit_id=x.unit_id and i.responsibility=x.responsibility and i.ledger_epoch=public.current_ledger_epoch(cp.building_id,x.unit_id,x.responsibility) and i.status not in ('draft','cancelled','paid');
  insert into public.unit_charges(building_id,period_id,unit_id,amount,metrics,responsibility) values(cp.building_id,p,x.unit_id,x.amount,x.metrics,x.responsibility) returning id into c;
  insert into public.invoices(building_id,unit_id,period_id,charge_id,invoice_number,principal,previous_debt,issued_on,due_on,status,responsibility)
  values(cp.building_id,x.unit_id,p,c,'INV-'||replace(c::text,'-',''),x.amount,prev,cp.issued_on,cp.due_on,case when x.amount=0 then 'paid' else 'issued' end,x.responsibility) returning id into invoice_id;
  remaining:=x.amount;
  for credit_row in select pay.id,public.payment_unallocated_credit(pay.id) credit from public.payments pay where pay.building_id=cp.building_id and pay.unit_id=x.unit_id and pay.responsibility=x.responsibility and pay.ledger_epoch=public.current_ledger_epoch(cp.building_id,x.unit_id,x.responsibility) order by pay.paid_at,pay.id loop
   exit when remaining=0; available:=credit_row.credit; applied:=least(available,remaining);
   if applied>0 then insert into public.payment_allocations(building_id,payment_id,invoice_id,unit_id,amount) values(cp.building_id,credit_row.id,invoice_id,x.unit_id,applied);
    update public.invoices set paid_amount=paid_amount+applied,status=case when paid_amount+applied=principal-discount+penalty then 'paid' else 'partially_paid' end where id=invoice_id; remaining:=remaining-applied; end if;
  end loop;
  n:=n+1;
 end loop;
 update public.charge_periods set status='issued' where id=p;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(cp.building_id,auth.uid(),'issue','charge_period',p,jsonb_build_object('units',n)); return n;
end $$;

create or replace function public.record_role_payment(b uuid, u uuid, a uuid, amount bigint, method text, request_id uuid, target_role text) returns uuid language plpgsql security definer set search_path='' as $$
declare pay public.payments%rowtype; remaining bigint; part bigint; inv record; begin
 perform public.require_finance_manager(b);
 if target_role is null or target_role not in ('owner','resident') then raise exception 'Invalid account role'; end if;
 if request_id is null or amount is null or amount<=0 or amount>1000000000000 or method not in ('cash','bank_transfer') or method is null then raise exception 'Invalid payment'; end if;
 if not exists(select 1 from public.units where building_id=b and id=u) or not exists(select 1 from public.accounts where building_id=b and id=a) then raise exception 'Invalid unit or account'; end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,1));
 select * into pay from public.payments where building_id=b and idempotency_key=request_id;
 if found then
  if pay.unit_id<>u or pay.account_id<>a or pay.amount<>amount or pay.method<>method or pay.responsibility<>target_role then raise exception 'Idempotency key already used for another payment'; end if; return pay.id;
 end if;
 perform pg_advisory_xact_lock(hashtextextended(u::text,0));
 insert into public.payments(building_id,unit_id,account_id,amount,method,idempotency_key,created_by,responsibility) values(b,u,a,amount,method,request_id,auth.uid(),target_role) returning * into pay;
 remaining:=amount;
 for inv in select * from public.invoices i where i.building_id=b and i.unit_id=u and i.responsibility=target_role and i.ledger_epoch=pay.ledger_epoch and i.status in ('issued','partially_paid','overdue') order by i.due_on,i.created_at,i.id for update loop
  exit when remaining=0; part:=least(remaining,inv.principal-inv.discount+inv.penalty-inv.paid_amount);
  if part>0 then
   insert into public.payment_allocations(building_id,payment_id,invoice_id,unit_id,amount) values(b,pay.id,inv.id,u,part);
   update public.invoices set paid_amount=paid_amount+part,status=case when paid_amount+part=principal-discount+penalty then 'paid' else 'partially_paid' end where id=inv.id;
   remaining:=remaining-part;
  end if;
 end loop;
 insert into public.financial_transactions(building_id,account_id,transaction_type,amount,document_no,description,created_by,reference_type,reference_id)
 values(b,a,'receipt',amount,'PAY-'||replace(pay.id::text,'-',''),'دریافت دستی',auth.uid(),'payment',pay.id);
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'record','payment',pay.id,jsonb_build_object('amount',amount,'unallocated_credit',remaining));
 return pay.id;
end $$;

create or replace function public.resident_invoices(b uuid,u uuid) returns table(id uuid,invoice_number text,period_title text,principal bigint,discount bigint,penalty bigint,previous_debt bigint,paid_amount bigint,issued_on date,due_on date,status text,responsibility text)
language plpgsql stable security definer set search_path='' as $$ begin
 if auth.uid() is null or not (public.has_unit_finance_role(b,u,'owner') or public.has_unit_finance_role(b,u,'resident')) then raise exception 'Not authorized' using errcode='42501'; end if;
 return query select i.id,i.invoice_number,p.title,i.principal,i.discount,i.penalty,i.previous_debt,i.paid_amount,i.issued_on,i.due_on,case when i.status='issued' and i.due_on<(now() at time zone 'Asia/Tehran')::date then 'overdue' else i.status end,i.responsibility
 from public.invoices i join public.charge_periods p on p.building_id=i.building_id and p.id=i.period_id
 where i.building_id=b and i.unit_id=u and public.ledger_contact_active(b,u,i.responsibility,i.ledger_epoch) and i.status not in ('draft','cancelled') order by i.issued_on desc,i.created_at desc,i.id;
end $$;

create or replace function public.unit_balance(b uuid,u uuid) returns table(debt bigint,credit bigint,net_debt bigint)
language plpgsql stable security definer set search_path='' as $$ declare d bigint; c bigint; staff boolean; begin
 staff:=auth.uid() is not null and public.has_building_role(b,array['manager','accountant']::public.building_role[]);
 if auth.uid() is null or not (staff or public.has_unit_finance_role(b,u,'owner') or public.has_unit_finance_role(b,u,'resident')) then raise exception 'Not authorized' using errcode='42501'; end if;
 if not exists(select 1 from public.units where building_id=b and id=u) then raise exception 'Unit not found'; end if;
 select coalesce(sum(i.principal-i.discount+i.penalty-i.paid_amount),0) into d from public.invoices i where i.building_id=b and i.unit_id=u and i.status not in ('draft','cancelled','paid') and (staff or public.ledger_contact_active(b,u,i.responsibility,i.ledger_epoch));
 select coalesce(sum(public.payment_unallocated_credit(p.id)),0) into c from public.payments p where p.building_id=b and p.unit_id=u and (staff or public.ledger_contact_active(b,u,p.responsibility,p.ledger_epoch));
 return query select d,c,d-c;
end $$;

create or replace function public.invoice_charge_lines(b uuid, invoice uuid) returns jsonb
language plpgsql stable security definer set search_path='' as $$
declare i public.invoices%rowtype; c public.unit_charges%rowtype; r public.charge_rules%rowtype; begin
 select * into i from public.invoices where building_id=b and id=invoice and status not in ('draft','cancelled');
 if not found or auth.uid() is null or not (public.has_building_role(b,array['manager','accountant']::public.building_role[]) or public.ledger_contact_active(b,i.unit_id,i.responsibility,i.ledger_epoch)) then raise exception 'Not authorized' using errcode='42501'; end if;
 select * into strict c from public.unit_charges where building_id=b and id=i.charge_id;
 if c.metrics ? 'lines' then return c.metrics->'lines'; end if;
 select * into strict r from public.charge_rules where building_id=b and period_id=i.period_id;
 return jsonb_build_array(jsonb_build_object('title','شارژ دوره','category','monthly','note','','responsibility',i.responsibility,'method','mixed','total',r.total_amount,'amount',i.principal,
 'weights',jsonb_build_object('equal',r.equal_weight,'area',r.area_weight,'people',r.people_weight,'parking',r.parking_weight,'storage',r.storage_weight)));
end $$;

create function public.resident_role_balance(b uuid,u uuid,target_role text) returns table(debt bigint,credit bigint,net_debt bigint)
language plpgsql stable security definer set search_path='' as $$
declare d bigint;c bigint;begin
 if not public.has_unit_finance_role(b,u,target_role) then raise exception 'Not authorized' using errcode='42501'; end if;
 select coalesce(sum(i.principal-i.discount+i.penalty-i.paid_amount),0) into d from public.invoices i where i.building_id=b and i.unit_id=u and i.responsibility=target_role and i.status not in ('draft','cancelled') and public.ledger_contact_active(b,u,i.responsibility,i.ledger_epoch);
 select coalesce(sum(public.payment_unallocated_credit(p.id)),0) into c from public.payments p where p.building_id=b and p.unit_id=u and p.responsibility=target_role and public.ledger_contact_active(b,u,p.responsibility,p.ledger_epoch);
 return query select d,c,d-c;
end $$;
revoke all on function public.resident_role_balance(uuid,uuid,text) from public,anon;
grant execute on function public.resident_role_balance(uuid,uuid,text) to authenticated;

create or replace function public.post_receipt_payment(b uuid,rid uuid,a uuid) returns uuid language plpgsql security definer set search_path='' as $$
declare r public.payment_receipts%rowtype; p public.payments%rowtype; pid uuid; begin
 perform public.require_finance_manager(b);
 select * into r from public.payment_receipts where id=rid and building_id=b for update;
 if not found then raise exception 'Receipt not found'; end if;
 if r.payment_id is not null then select * into p from public.payments where id=r.payment_id and building_id=b; if not found or p.account_id<>a then raise exception 'Receipt already recorded in a different account'; end if; return r.payment_id; end if;
 perform pg_advisory_xact_lock(hashtextextended(r.unit_id::text,0));
 if r.ledger_epoch<>public.current_ledger_epoch(b,r.unit_id,r.responsibility) then raise exception 'Receipt belongs to a closed agreement'; end if;
 if r.status not in ('submitted','reviewed') then raise exception 'Receipt is not eligible for recording'; end if;
 pid:=public.record_role_payment(b,r.unit_id,a,r.amount,'bank_transfer',r.id,r.responsibility);
 update public.payment_receipts set payment_id=pid,status='reviewed',reviewed_at=coalesce(reviewed_at,now()) where id=r.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'record_payment','payment_receipt',r.id,jsonb_build_object('payment_id',pid,'responsibility',r.responsibility));
 return pid;
end $$;

create or replace function public.settle_managed_check(b uuid,check_id uuid,new_status text,cleared_on date default null)
returns uuid language plpgsql security definer set search_path='' as $$
declare item public.checks%rowtype; payment_id uuid; expense_id uuid; note_text text;
begin
 perform public.require_finance_manager(b);
 if new_status is null or new_status not in ('cleared','returned','cancelled') then raise exception 'Invalid check status'; end if;
 select * into item from public.checks c where c.building_id=b and c.id=check_id for update;
 if not found then raise exception 'Check not found'; end if;
 if item.status=new_status then return coalesce(item.settled_payment_id,item.settled_expense_id,item.id); end if;
 if item.status<>'pending' then raise exception 'Only pending checks can be settled'; end if;
 if new_status='cleared' then
  if cleared_on is null or cleared_on<'1900-01-01'::date or cleared_on>(now() at time zone 'Asia/Tehran')::date then raise exception 'Invalid clearing date'; end if;
  if item.direction='received' then
   perform pg_advisory_xact_lock(hashtextextended(item.unit_id::text,0));
   if item.ledger_epoch<>public.current_ledger_epoch(b,item.unit_id,item.responsibility) then raise exception 'Check belongs to a closed agreement'; end if;
   note_text:=left('چک '||item.number||' · '||item.bank_name||case when item.note='' then '' else ' · '||item.note end,1000);
   payment_id:=public.record_payment_details(b,item.unit_id,item.account_id,item.amount,'bank_transfer',item.id,
    case when item.responsibility='owner' then 'owner' else 'resident' end,item.counterparty,note_text,cleared_on);
   update public.checks set status='cleared',cleared_on=settle_managed_check.cleared_on,settled_payment_id=payment_id where id=item.id;
  else
   note_text:=left('چک '||item.number||' · '||item.bank_name||' · گیرنده: '||item.counterparty||case when item.note='' then '' else ' · '||item.note end,1000);
   expense_id:=public.record_expense_details(b,item.account_id,'پرداخت چک به '||item.counterparty,item.amount,item.id,'other',note_text,cleared_on);
   update public.checks set status='cleared',cleared_on=settle_managed_check.cleared_on,settled_expense_id=expense_id where id=item.id;
  end if;
 else
  update public.checks set status=new_status where id=item.id;
 end if;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'settle','check',item.id,jsonb_build_object('status',new_status,'cleared_on',cleared_on));
 return item.id;
end $$;

create or replace function public.adjust_invoice(b uuid, invoice_id uuid, new_discount bigint, new_penalty bigint, reason text, request_id uuid) returns uuid
language plpgsql security definer set search_path='' as $$
declare i public.invoices%rowtype; old public.invoice_adjustments%rowtype; adjustment uuid; total bigint; new_status text; begin
 perform public.require_finance_manager(b);
 if new_discount is null or new_discount<0 or new_penalty is null or new_penalty<0 or length(btrim(coalesce(reason,''))) not between 1 and 500 or request_id is null then raise exception 'Invalid invoice adjustment'; end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,37));
 select * into old from public.invoice_adjustments x where x.building_id=b and x.request_id=adjust_invoice.request_id;
 if found then
  if old.invoice_id<>adjust_invoice.invoice_id or old.after_discount<>new_discount or old.after_penalty<>new_penalty or old.reason<>btrim(reason) then raise exception 'Request already used for a different invoice adjustment'; end if;
  return old.id;
 end if;
 perform pg_advisory_xact_lock(hashtextextended(x.unit_id::text,0)) from public.invoices x where x.building_id=b and x.id=adjust_invoice.invoice_id;
 select * into i from public.invoices x where x.building_id=b and x.id=adjust_invoice.invoice_id for update;
 if not found or i.status in ('draft','cancelled') then raise exception 'Invoice cannot be adjusted'; end if;
 if i.ledger_epoch<>public.current_ledger_epoch(b,i.unit_id,i.responsibility) then raise exception 'Invoice belongs to a closed agreement'; end if;
 total:=i.principal-new_discount+new_penalty;
 if new_discount>i.principal or total>1000000000000 or total<i.paid_amount then raise exception 'Adjustment cannot reduce amount below payments already allocated'; end if;
 if i.discount=new_discount and i.penalty=new_penalty then raise exception 'Adjustment does not change the invoice'; end if;
 new_status:=case when total=i.paid_amount then 'paid' when i.paid_amount>0 then 'partially_paid' when i.due_on<current_date then 'overdue' else 'issued' end;
 adjustment:=gen_random_uuid();
 update public.invoices set discount=new_discount,penalty=new_penalty,status=new_status where id=i.id and building_id=b;
 insert into public.invoice_adjustments(id,building_id,invoice_id,unit_id,before_discount,after_discount,before_penalty,after_penalty,reason,request_id,created_by)
 values(adjustment,b,i.id,i.unit_id,i.discount,new_discount,i.penalty,new_penalty,btrim(reason),request_id,auth.uid());
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'adjust','invoice',i.id,jsonb_build_object('adjustment_id',adjustment,'before_discount',i.discount,'after_discount',new_discount,'before_penalty',i.penalty,'after_penalty',new_penalty,'reason',btrim(reason)));
 return adjustment;
end $$;

create or replace function public.refund_payment(b uuid,payment_id uuid,amount bigint,reason text,request_id uuid) returns uuid
language plpgsql security definer set search_path='' as $$
declare pay public.payments%rowtype; old public.payment_refunds%rowtype; original public.financial_transactions%rowtype; refund_id uuid; remaining bigint; credit bigint; part bigint; item record; available bigint; new_paid bigint; new_total bigint; begin
 perform public.require_finance_manager(b);
 if amount is null or amount not between 1 and 1000000000000 or length(btrim(coalesce(reason,''))) not between 1 and 500 or request_id is null then raise exception 'Invalid payment refund'; end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,38));
 select * into old from public.payment_refunds r where r.building_id=b and r.request_id=refund_payment.request_id;
 if found then
  if old.payment_id<>refund_payment.payment_id or old.amount<>refund_payment.amount or old.reason<>btrim(reason) then raise exception 'Request already used for a different refund'; end if;
  return old.id;
 end if;
 perform pg_advisory_xact_lock(hashtextextended(p.unit_id::text,0)) from public.payments p where p.building_id=b and p.id=refund_payment.payment_id;
 select * into pay from public.payments p where p.building_id=b and p.id=refund_payment.payment_id for update;
 if not found or pay.account_id is null or pay.method='opening_credit' then raise exception 'Payment is not refundable through a cash account'; end if;
 if pay.ledger_epoch<>public.current_ledger_epoch(b,pay.unit_id,pay.responsibility) then raise exception 'Payment belongs to a closed agreement'; end if;
 if not exists(select 1 from public.accounts a where a.building_id=b and a.id=pay.account_id) then raise exception 'Payment account not found'; end if;
 select * into original from public.financial_transactions t where t.building_id=b and t.reference_type='payment' and t.reference_id=pay.id and t.transaction_type='receipt';
 if not found then raise exception 'Original receipt transaction not found'; end if;
 if amount>pay.amount-coalesce((select sum(r.amount) from public.payment_refunds r where r.payment_id=pay.id),0) then raise exception 'Refund exceeds remaining payment amount'; end if;
 credit:=public.payment_unallocated_credit(pay.id);
 refund_id:=gen_random_uuid();
 insert into public.payment_refunds(id,building_id,payment_id,account_id,amount,reason,request_id,created_by) values(refund_id,b,pay.id,pay.account_id,amount,btrim(reason),request_id,auth.uid());
 remaining:=greatest(amount-credit,0);
 for item in select a.id,a.invoice_id,a.amount-coalesce((select sum(v.amount) from public.payment_allocation_reversals v where v.payment_id=pay.id and v.invoice_id=a.invoice_id),0) available,
  i.paid_amount,i.principal,i.discount,i.penalty,i.due_on,i.unit_id
  from public.payment_allocations a join public.invoices i on i.building_id=a.building_id and i.id=a.invoice_id
  where a.building_id=b and a.payment_id=pay.id order by i.due_on desc,i.issued_on desc,i.created_at desc,a.created_at desc,i.id desc,a.id desc for update of i loop
  exit when remaining=0;
  available:=item.available; part:=least(available,remaining);
  if part>0 then
   if part>item.paid_amount then raise exception 'Payment allocation ledger is inconsistent'; end if;
   insert into public.payment_allocation_reversals(building_id,payment_id,invoice_id,unit_id,payment_refund_id,amount) values(b,pay.id,item.invoice_id,item.unit_id,refund_id,part);
   new_paid:=item.paid_amount-part; new_total:=item.principal-item.discount+item.penalty;
   update public.invoices set paid_amount=new_paid,status=case when new_paid=new_total then 'paid' when new_paid>0 then 'partially_paid' when item.due_on<current_date then 'overdue' else 'issued' end where id=item.invoice_id and building_id=b;
   remaining:=remaining-part;
  end if;
 end loop;
 if remaining>0 then raise exception 'Refund could not be fully matched to the payment ledger'; end if;
 insert into public.financial_transactions(id,building_id,account_id,transaction_type,amount,document_no,description,created_by,reference_type,reference_id)
 values(refund_id,b,pay.account_id,'adjustment_out',amount,'REF-'||replace(refund_id::text,'-',''),'برگشت دریافت: '||btrim(reason),auth.uid(),'payment_refund',refund_id);
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'refund','payment',pay.id,jsonb_build_object('refund_id',refund_id,'amount',amount,'reason',btrim(reason)));
 return refund_id;
end $$;

create or replace function public.submit_receipt(rid uuid) returns void language plpgsql security definer set search_path='' as $$
declare r public.payment_receipts%rowtype; begin
 select * into r from public.payment_receipts where id=rid for update;
 if not found or r.submitted_by<>auth.uid() or not public.is_unit_resident(r.building_id,r.unit_id) then raise exception 'Not authorized' using errcode='42501'; end if;
 if r.status='submitted' then return; end if;
 perform pg_advisory_xact_lock(hashtextextended(r.unit_id::text,0));
 if r.ledger_epoch<>public.current_ledger_epoch(r.building_id,r.unit_id,r.responsibility) or not public.ledger_contact_active(r.building_id,r.unit_id,r.responsibility,r.ledger_epoch) then raise exception 'Not authorized'; end if;
 if r.status<>'uploading' or not exists(select 1 from storage.objects o where o.bucket_id='apartment-yar-receipts' and o.name=r.object_path) then raise exception 'Uploaded image not found'; end if;
 update public.payment_receipts set status='submitted',submitted_at=now() where id=rid;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(r.building_id,auth.uid(),'submit','payment_receipt',rid);
end $$;

drop policy receipts_read on public.payment_receipts;
create policy receipts_read on public.payment_receipts for select to authenticated using(
 (status<>'uploading' and public.has_building_role(building_id,array['manager']::public.building_role[])) or
 (submitted_by=auth.uid() and public.ledger_contact_active(building_id,unit_id,responsibility,ledger_epoch)));
drop policy apartment_receipt_upload on storage.objects;
create policy apartment_receipt_upload on storage.objects for insert to authenticated with check(
 bucket_id='apartment-yar-receipts' and exists(select 1 from public.payment_receipts r where r.object_path=name and r.status='uploading' and r.submitted_by=auth.uid() and public.ledger_contact_active(r.building_id,r.unit_id,r.responsibility,r.ledger_epoch)));
drop policy apartment_receipt_download on storage.objects;
create policy apartment_receipt_download on storage.objects for select to authenticated using(
 bucket_id='apartment-yar-receipts' and exists(select 1 from public.payment_receipts r where r.object_path=name and
 ((r.submitted_by=auth.uid() and public.ledger_contact_active(r.building_id,r.unit_id,r.responsibility,r.ledger_epoch)) or (r.status<>'uploading' and public.has_building_role(r.building_id,array['manager']::public.building_role[])))));
