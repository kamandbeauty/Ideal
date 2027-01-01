-- Paid common-space bookings are settled directly with the building manager.
-- They never create app receipts, cash ledger entries, or charge payments.
alter table public.reservation_rules
 add column payee_name text not null default '' check(length(payee_name)<=120),
 add column bank_name text not null default '' check(length(bank_name)<=120),
 add column card_number text not null default '' check(length(card_number)<=40),
 add column iban text not null default '' check(length(iban)<=40),
 add column payment_instructions text not null default '' check(length(payment_instructions)<=500);

alter table public.space_reservations
 add column payment_reference text not null default '' check(length(payment_reference)<=120),
 add column payment_reported_at timestamptz,
 add column manager_payment_note text not null default '' check(length(manager_payment_note)<=500),
 add column payment_confirmed_at timestamptz,
 add column payment_confirmed_by uuid references auth.users(id),
 add column payee_name_snapshot text not null default '',
 add column bank_name_snapshot text not null default '',
 add column card_number_snapshot text not null default '',
 add column iban_snapshot text not null default '',
 add column payment_instructions_snapshot text not null default '';

create or replace function public.reserve_space(b uuid,s uuid,u uuid,starts timestamptz,ends timestamptz,guest_count integer) returns uuid
language plpgsql security definer set search_path='' as $$
declare r public.reservation_rules%rowtype; sid uuid; local_start timestamp; local_end timestamp;
begin
 if auth.uid() is null or not public.is_unit_resident(b,u) then raise exception 'Not authorized' using errcode='42501'; end if;
 if starts is null or ends is null or starts<=now() or ends<=starts or guest_count is null then raise exception 'Invalid reservation'; end if;
 perform pg_advisory_xact_lock(hashtextextended(s::text,3));
 if not exists(select 1 from public.common_spaces where building_id=b and id=s and status='active') then raise exception 'Space is unavailable'; end if;
 select * into r from public.reservation_rules where building_id=b and space_id=s;
 if not found then raise exception 'No reservation rules'; end if;
 if r.fee>0 and (length(btrim(r.payee_name))=0 or (length(btrim(r.card_number))=0 and length(btrim(r.iban))=0)) then
  raise exception 'Manager payment destination is incomplete';
 end if;
 local_start:=starts at time zone 'Asia/Tehran'; local_end:=ends at time zone 'Asia/Tehran';
 if local_start::date<>local_end::date or not extract(dow from local_start)::smallint=any(r.allowed_days) or local_start::time<r.opens_at or local_end::time>r.closes_at or guest_count<1 or guest_count>r.capacity then raise exception 'Reservation violates rules'; end if;
 if (select count(*) from public.space_reservations x where x.building_id=b and x.space_id=s and x.unit_id=u and x.status in ('pending','approved') and x.ends_at>now())>=r.max_active_per_unit then raise exception 'Unit reservation limit reached'; end if;
 if exists(select 1 from public.space_reservations x where x.building_id=b and x.space_id=s and x.status in ('pending','approved') and x.starts_at<ends and x.ends_at>starts) then raise exception 'Time slot is already reserved'; end if;
 insert into public.space_reservations(building_id,space_id,unit_id,requested_by,starts_at,ends_at,guests,fee_snapshot,status,
  payee_name_snapshot,bank_name_snapshot,card_number_snapshot,iban_snapshot,payment_instructions_snapshot)
 values(b,s,u,auth.uid(),starts,ends,guest_count,r.fee,
  case when r.fee>0 or r.requires_approval then 'pending' else 'approved' end,
  r.payee_name,r.bank_name,r.card_number,r.iban,r.payment_instructions) returning id into sid;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'reserve','common_space',sid,jsonb_build_object('fee',r.fee,'paid_directly_to_manager',r.fee>0));
 return sid;
end $$;

create function public.submit_space_reservation_payment(b uuid,reservation uuid,reference text) returns void
language plpgsql security definer set search_path='' as $$
declare r public.space_reservations%rowtype; clean_reference text;
begin
 if auth.uid() is null then raise exception 'Not authorized' using errcode='42501'; end if;
 select * into r from public.space_reservations where building_id=b and id=reservation for update;
 if not found or r.requested_by<>auth.uid() or not public.is_unit_resident(b,r.unit_id) then raise exception 'Not authorized' using errcode='42501'; end if;
 clean_reference:=btrim(coalesce(reference,''));
 if r.status<>'pending' or r.fee_snapshot<=0 or length(clean_reference) not between 1 and 120 then raise exception 'Invalid payment report'; end if;
 update public.space_reservations set payment_reference=clean_reference,payment_reported_at=now(),manager_payment_note='' where id=r.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'report_direct_payment','space_reservation',r.id,jsonb_build_object('fee',r.fee_snapshot));
end $$;

create or replace function public.review_reservation(b uuid,reservation uuid,decision text) returns void
language plpgsql security definer set search_path='' as $$
declare r public.space_reservations%rowtype;
begin
 perform public.require_finance_manager(b);
 if decision not in ('approved','rejected') or decision is null then raise exception 'Invalid decision'; end if;
 select * into r from public.space_reservations where building_id=b and id=reservation for update;
 if not found or r.status<>'pending' then raise exception 'Reservation is not pending'; end if;
 if decision='approved' and r.fee_snapshot>0 and (r.payment_reported_at is null or length(btrim(r.payment_reference))=0) then
  raise exception 'Resident must report the direct payment before approval';
 end if;
 update public.space_reservations set status=decision,
  payment_confirmed_at=case when decision='approved' and r.fee_snapshot>0 then now() else null end,
  payment_confirmed_by=case when decision='approved' and r.fee_snapshot>0 then auth.uid() else null end
  where id=r.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),decision,'space_reservation',r.id,jsonb_build_object('status',decision,'fee',r.fee_snapshot,'direct_payment',r.fee_snapshot>0));
end $$;

revoke all on function public.reserve_space(uuid,uuid,uuid,timestamptz,timestamptz,integer),
 public.submit_space_reservation_payment(uuid,uuid,text),public.review_reservation(uuid,uuid,text) from public,anon;
grant execute on function public.reserve_space(uuid,uuid,uuid,timestamptz,timestamptz,integer),
 public.submit_space_reservation_payment(uuid,uuid,text),public.review_reservation(uuid,uuid,text) to authenticated;
