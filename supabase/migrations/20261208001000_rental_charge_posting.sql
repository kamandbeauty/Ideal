-- Rent is a non-cash internal transfer: charge the tenant account and credit the lessor account.
alter table public.payments drop constraint payments_method_check;
alter table public.payments add constraint payments_method_check check(method in ('cash','bank_transfer','opening_credit','rental_credit'));
alter table public.payments drop constraint payments_account_kind_check;
alter table public.payments add constraint payments_account_kind_check check((method in ('opening_credit','rental_credit') and account_id is null) or (method in ('cash','bank_transfer') and account_id is not null));
alter table public.unit_space_rentals add column renter_role text check(renter_role in ('resident','owner')),add column renter_epoch integer,add column lessor_epoch integer;
create function public.capture_rental_accounts() returns trigger language plpgsql security invoker set search_path='' as $$
begin
 if new.status='approved' and old.status='pending' then
  new.renter_role:=case when exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.requester_unit_id and c.user_id=new.requested_by and c.kind='tenant' and c.ledger_epoch=public.current_ledger_epoch(new.building_id,new.requester_unit_id,'resident') and (c.starts_on is null or c.starts_on<=current_date) and (c.ends_on is null or c.ends_on>=current_date)) then 'resident' else 'owner' end;
  new.renter_epoch:=public.current_ledger_epoch(new.building_id,new.requester_unit_id,new.renter_role);
  new.lessor_epoch:=public.current_ledger_epoch(new.building_id,new.source_unit_id,'owner');
  if not exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.requester_unit_id and c.user_id=new.requested_by and c.kind=case new.renter_role when 'owner' then 'owner' else 'tenant' end and c.ledger_epoch=new.renter_epoch and (c.starts_on is null or c.starts_on<=current_date) and (c.ends_on is null or c.ends_on>=current_date)) then raise exception 'Current renter account not found';end if;
  if not exists(select 1 from public.unit_residents c where c.building_id=new.building_id and c.unit_id=new.source_unit_id and c.kind='owner' and c.ledger_epoch=new.lessor_epoch and (c.starts_on is null or c.starts_on<=current_date) and (c.ends_on is null or c.ends_on>=current_date)) then raise exception 'Current owner account not found';end if;
 end if;return new;
end $$;
create trigger capture_rental_accounts before update of status on public.unit_space_rentals for each row execute function public.capture_rental_accounts();
revoke all on function public.capture_rental_accounts() from public,anon,authenticated;

create table public.rental_charge_postings(
 id uuid primary key default gen_random_uuid(),building_id uuid not null references public.buildings(id),
 rental_id uuid not null references public.unit_space_rentals(id),period_id uuid not null,
 month_start date not null,month_end date not null,amount bigint not null check(amount between 1 and 1000000000000),
 debit_invoice_id uuid not null,credit_payment_id uuid not null,credit_invoice_id uuid not null,
 created_by uuid not null references auth.users(id),created_at timestamptz not null default now(),
 check(month_end>=month_start),unique(rental_id,month_start),
 foreign key(building_id,period_id) references public.charge_periods(building_id,id),
 foreign key(building_id,debit_invoice_id) references public.invoices(building_id,id),
 foreign key(building_id,credit_invoice_id) references public.invoices(building_id,id),
 foreign key(building_id,credit_payment_id) references public.payments(building_id,id)
);
alter table public.rental_charge_postings enable row level security;
revoke all on public.rental_charge_postings from public,anon,authenticated;
grant select on public.rental_charge_postings to authenticated;
create policy rental_posting_staff on public.rental_charge_postings for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));

-- Both preview and issue use the same validated inclusive date range.
create function public.preview_rental_charges(p uuid,first_day date,last_day date)
returns table(rental_id uuid,kind text,renter_unit uuid,lessor_unit uuid,renter_role text,amount bigint)
language plpgsql stable security definer set search_path='' as $$
declare cp public.charge_periods%rowtype;
begin
 select * into cp from public.charge_periods where id=p;
 if not found then raise exception 'Period not found';end if;
 perform public.require_finance_manager(cp.building_id);
 if cp.status<>'draft' or cp.period_kind<>'regular' or first_day is null or last_day is null or last_day-first_day not between 28 and 30 or cp.issued_on not between first_day and last_day then raise exception 'Select the billing month containing the issue date';end if;
 if exists(select 1 from public.unit_space_rentals r where r.building_id=cp.building_id and r.status='approved' and r.monthly_rent>0 and r.starts_on<=last_day and r.ends_on>=first_day and not exists(select 1 from public.rental_charge_postings x where x.rental_id=r.id and x.month_start<=last_day and x.month_end>=first_day) and (r.renter_epoch is distinct from public.current_ledger_epoch(r.building_id,r.requester_unit_id,r.renter_role) or r.lessor_epoch is distinct from public.current_ledger_epoch(r.building_id,r.source_unit_id,'owner') or r.renter_role is null)) then raise exception 'Rental account changed; review agreement before billing';end if;
 return query select r.id,r.kind,r.requester_unit_id,r.source_unit_id,r.renter_role,
 round(r.monthly_rent::numeric*(least(r.ends_on,last_day)-greatest(r.starts_on,first_day)+1)/(last_day-first_day+1))::bigint
 from public.unit_space_rentals r where r.building_id=cp.building_id and r.status='approved' and r.monthly_rent>0 and r.starts_on<=last_day and r.ends_on>=first_day
 and not exists(select 1 from public.rental_charge_postings x where x.rental_id=r.id and x.month_start<=last_day and x.month_end>=first_day)
 order by r.id;
end $$;

-- Existing issuance is preserved. Add a missing role invoice only when necessary.
create function public.ensure_rental_invoice(p uuid,u uuid,role_name text) returns uuid
language plpgsql security definer set search_path='' as $$
declare cp public.charge_periods%rowtype; i uuid;c uuid;prev bigint;
begin
 select * into strict cp from public.charge_periods where id=p;
 select id into i from public.invoices where building_id=cp.building_id and period_id=p and unit_id=u and responsibility=role_name;
 if found then return i;end if;
 select coalesce(sum(principal-discount+penalty-paid_amount),0) into prev from public.invoices where building_id=cp.building_id and unit_id=u and responsibility=role_name and ledger_epoch=public.current_ledger_epoch(cp.building_id,u,role_name) and status not in ('draft','cancelled','paid');
 insert into public.unit_charges(building_id,period_id,unit_id,amount,metrics,responsibility) values(cp.building_id,p,u,0,'{"lines":[]}',role_name) returning id into c;
 insert into public.invoices(building_id,period_id,unit_id,charge_id,invoice_number,principal,previous_debt,issued_on,due_on,status,responsibility)
 values(cp.building_id,p,u,c,'INV-'||replace(c::text,'-',''),0,prev,cp.issued_on,cp.due_on,'paid',role_name) returning id into i;
 return i;
end $$;
create function public.apply_rental_invoice_credit(i uuid) returns void language plpgsql security definer set search_path='' as $$
declare inv public.invoices%rowtype; credit_row record; applied bigint; remaining bigint;
begin
 select * into strict inv from public.invoices where id=i for update;
 remaining:=inv.principal-inv.discount+inv.penalty-inv.paid_amount;
 for credit_row in select pay.id,public.payment_unallocated_credit(pay.id) available from public.payments pay where pay.building_id=inv.building_id and pay.unit_id=inv.unit_id and pay.responsibility=inv.responsibility and pay.ledger_epoch=inv.ledger_epoch order by pay.paid_at,pay.id loop
  exit when remaining<=0;
  applied:=least(remaining,credit_row.available);
  if applied>0 then
   insert into public.payment_allocations(building_id,payment_id,invoice_id,unit_id,amount) values(inv.building_id,credit_row.id,i,inv.unit_id,applied)
   on conflict(payment_id,invoice_id) do update set amount=public.payment_allocations.amount+excluded.amount;
   update public.invoices set paid_amount=paid_amount+applied,status=case when paid_amount+applied=principal-discount+penalty then 'paid' else 'partially_paid' end where id=i;
   remaining:=remaining-applied;
  end if;
 end loop;
end $$;
create function public.issue_charge_period_with_rentals(p uuid,first_day date,last_day date,expected jsonb)
returns integer language plpgsql security definer set search_path='' as $$
declare cp public.charge_periods%rowtype; data jsonb; r record; debit uuid; credit uuid; pay uuid; count_issued integer; c public.unit_charges%rowtype; rule public.charge_rules%rowtype; lines jsonb;
begin
 select * into cp from public.charge_periods where id=p for update;
 if not found then raise exception 'Period not found';end if;
 perform public.require_finance_manager(cp.building_id);
 perform pg_advisory_xact_lock(hashtextextended(u.id::text,0)) from public.units u where u.building_id=cp.building_id order by u.id;
 -- Serialize approvals and issuance; no changed agreement can silently change the preview.
 perform 1 from public.unit_space_rentals where building_id=cp.building_id order by id for update;
 select coalesce(jsonb_agg(to_jsonb(x) order by x.rental_id),'[]'::jsonb) into data from public.preview_rental_charges(p,first_day,last_day) x;
 if data is distinct from expected then raise exception 'Rental preview changed; refresh before issuance';end if;
 count_issued:=public.issue_charge_period(p);
 for r in select * from jsonb_to_recordset(data) as x(rental_id uuid,kind text,renter_unit uuid,lessor_unit uuid,renter_role text,amount bigint) where x.amount>0 loop
  debit:=public.ensure_rental_invoice(p,r.renter_unit,r.renter_role);
  credit:=public.ensure_rental_invoice(p,r.lessor_unit,'owner');
  select uc.* into strict c from public.unit_charges uc join public.invoices i on i.charge_id=uc.id where i.id=debit;
  lines:=c.metrics->'lines';
  if lines is null then
   select * into strict rule from public.charge_rules where period_id=p;
   lines:=jsonb_build_array(jsonb_build_object('title','شارژ دوره','category','monthly','note','','responsibility',r.renter_role,'method','mixed','total',rule.total_amount,'amount',c.amount));
  end if;
  lines:=lines||jsonb_build_array(jsonb_build_object('title',case r.kind when 'parking' then 'اجاره پارکینگ' else 'اجاره انباری' end,'category','other','note','اجاره انتقالی بین واحدها','responsibility',r.renter_role,'method','equal','total',r.amount,'amount',r.amount));
  update public.unit_charges set amount=amount+r.amount,metrics=jsonb_set(metrics,'{lines}',lines) where id=c.id;
  update public.invoices set principal=principal+r.amount,status=case when paid_amount>0 then 'partially_paid' else 'issued' end where id=debit;
  perform public.apply_rental_invoice_credit(debit);
  insert into public.payments(building_id,unit_id,account_id,amount,method,idempotency_key,created_by,responsibility)
  values(cp.building_id,r.lessor_unit,null,r.amount,'rental_credit',gen_random_uuid(),auth.uid(),'owner') returning id into pay;
  perform public.apply_rental_invoice_credit(credit);
  insert into public.rental_charge_postings(building_id,rental_id,period_id,month_start,month_end,amount,debit_invoice_id,credit_payment_id,credit_invoice_id,created_by)
  values(cp.building_id,r.rental_id,p,first_day,last_day,r.amount,debit,pay,credit,auth.uid());
  insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(cp.building_id,auth.uid(),'post','rental_charge',r.rental_id,jsonb_build_object('period',p,'amount',r.amount,'debit_invoice',debit,'credit_payment',pay));
 end loop;
 return count_issued;
end $$;
create function public.invoice_rental_credits(b uuid,invoice uuid) returns table(kind text,amount bigint,applied bigint)
language plpgsql stable security definer set search_path='' as $$
declare i public.invoices%rowtype;
begin
 select * into i from public.invoices where building_id=b and id=invoice and status not in ('draft','cancelled');
 if not found or auth.uid() is null or not (public.has_building_role(b,array['manager','accountant']::public.building_role[]) or public.ledger_contact_active(b,i.unit_id,i.responsibility,i.ledger_epoch)) then raise exception 'Not authorized';end if;
 return query select r.kind,x.amount,coalesce((select sum(a.amount)::bigint from public.payment_allocations a where a.payment_id=x.credit_payment_id and a.invoice_id=i.id),0)
 from public.rental_charge_postings x join public.unit_space_rentals r on r.id=x.rental_id where x.building_id=b and x.credit_invoice_id=i.id;
end $$;
revoke all on function public.ensure_rental_invoice(uuid,uuid,text),public.apply_rental_invoice_credit(uuid) from public,anon,authenticated;
revoke all on function public.preview_rental_charges(uuid,date,date),public.issue_charge_period_with_rentals(uuid,date,date,jsonb),public.invoice_rental_credits(uuid,uuid) from public,anon;
grant execute on function public.preview_rental_charges(uuid,date,date),public.issue_charge_period_with_rentals(uuid,date,date,jsonb),public.invoice_rental_credits(uuid,uuid) to authenticated;
