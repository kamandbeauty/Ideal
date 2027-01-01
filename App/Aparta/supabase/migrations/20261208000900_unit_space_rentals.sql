-- Private parking/storage allocation between units. Financial settlement is separate.
create table public.unit_space_rentals (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null references public.buildings(id),
 requester_unit_id uuid not null,
 source_unit_id uuid,
 kind text not null check(kind in ('parking','storage')),
 slot integer check(slot>0),
 starts_on date not null,ends_on date not null,
 monthly_rent bigint not null default 0 check(monthly_rent between 0 and 1000000000000),
 request_note text not null default '' check(length(request_note)<=1000),
 manager_note text not null default '' check(length(manager_note)<=1000),
 owner_consent boolean not null default false,
 status text not null default 'pending' check(status in ('pending','approved','rejected','cancelled')),
 requested_by uuid not null references auth.users(id),
 decided_by uuid references auth.users(id),
 created_at timestamptz not null default now(),decided_at timestamptz,
 check(ends_on>=starts_on),check(source_unit_id is distinct from requester_unit_id),
 check(status<>'approved' or (source_unit_id is not null and slot is not null and owner_consent)),
 foreign key(building_id,requester_unit_id) references public.units(building_id,id),
 foreign key(building_id,source_unit_id) references public.units(building_id,id)
);
alter table public.unit_space_rentals enable row level security;
revoke all on public.unit_space_rentals from public,anon,authenticated;
grant select on public.unit_space_rentals to authenticated;
create policy rentals_read on public.unit_space_rentals for select to authenticated using(
 public.has_building_role(building_id,array['manager']::public.building_role[])
 or (requested_by=auth.uid() and public.is_unit_resident(building_id,requester_unit_id))
);
create index rentals_overlap on public.unit_space_rentals(building_id,source_unit_id,kind,slot,starts_on,ends_on) where status='approved';
create function public.request_unit_space_rental(b uuid,u uuid,k text,begin_on date,end_on date,memo text)
returns uuid language plpgsql security definer set search_path='' as $$
declare result uuid;
begin
 if auth.uid() is null or not public.is_unit_resident(b,u) then raise exception 'Unit access required';end if;
 if k not in ('parking','storage') or begin_on is null or end_on is null or begin_on<(now() at time zone 'Asia/Tehran')::date or end_on<begin_on or end_on>begin_on+interval '5 years' then raise exception 'Invalid rental period';end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||u::text||k,91));
 if exists(select 1 from public.unit_space_rentals where building_id=b and requester_unit_id=u and kind=k and status='pending' and starts_on=begin_on and ends_on=end_on) then raise exception 'Request already pending';end if;
 insert into public.unit_space_rentals(building_id,requester_unit_id,kind,starts_on,ends_on,request_note,requested_by) values(b,u,k,begin_on,end_on,coalesce(memo,''),auth.uid()) returning id into result;
 return result;
end $$;
create function public.decide_unit_space_rental(b uuid,rental uuid,decision text,source uuid,slot_no integer,rent bigint,consent boolean,memo text)
returns void language plpgsql security definer set search_path='' as $$
declare r public.unit_space_rentals%rowtype; available integer;
begin
 perform public.require_finance_manager(b);
 select * into r from public.unit_space_rentals where building_id=b and id=rental for update;
 if not found or r.status<>'pending' or decision not in ('approved','rejected') then raise exception 'Invalid pending request';end if;
 if decision='approved' then
  if source is null or source=r.requester_unit_id or slot_no is null or slot_no<1 or rent is null or rent not between 0 and 1000000000000 or consent is distinct from true or length(btrim(coalesce(memo,'')))=0 or r.ends_on<(now() at time zone 'Asia/Tehran')::date then raise exception 'Source, slot, owner consent and valid terms required';end if;
  if not exists(select 1 from public.unit_residents c where c.building_id=b and c.unit_id=r.requester_unit_id and c.user_id=r.requested_by and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date) and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)) then raise exception 'Requester no longer linked to unit';end if;
  select case when r.kind='parking' then u.parking else u.storage end into available from public.units u where u.id=source and u.building_id=b for update;
  if not found or slot_no>available then raise exception 'Asset unavailable';end if;
  if exists(select 1 from public.unit_space_rentals x where x.building_id=b and x.source_unit_id=source and x.kind=r.kind and x.slot=slot_no and x.status='approved' and x.starts_on<=r.ends_on and x.ends_on>=r.starts_on) then raise exception 'Asset already rented during this period';end if;
  update public.unit_space_rentals set status=decision,source_unit_id=source,slot=slot_no,monthly_rent=rent,owner_consent=true,manager_note=memo,decided_by=auth.uid(),decided_at=now() where id=r.id;
 else
  update public.unit_space_rentals set status='rejected',manager_note=coalesce(memo,''),decided_by=auth.uid(),decided_at=now() where id=r.id;
 end if;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),decision,'unit_space_rental',r.id,jsonb_build_object('source',source,'slot',slot_no));
end $$;
create function public.cancel_unit_space_rental(b uuid,rental uuid,memo text)
returns void language plpgsql security definer set search_path='' as $$
declare r public.unit_space_rentals%rowtype;
begin
 select * into r from public.unit_space_rentals where building_id=b and id=rental for update;
 if not found or auth.uid() is null or not (public.has_building_role(b,array['manager']::public.building_role[]) or (r.status='pending' and r.requested_by=auth.uid() and public.is_unit_resident(b,r.requester_unit_id))) then raise exception 'Not authorized';end if;
 if r.status not in ('pending','approved') then raise exception 'Rental unavailable';end if;
 if r.status='approved' and (r.starts_on<=(now() at time zone 'Asia/Tehran')::date or length(btrim(coalesce(memo,'')))=0) then raise exception 'Active rental requires a separate termination agreement';end if;
 update public.unit_space_rentals set status='cancelled',manager_note=coalesce(memo,''),decided_by=auth.uid(),decided_at=now() where id=r.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'cancel','unit_space_rental',r.id,'{}');
end $$;
revoke all on function public.request_unit_space_rental(uuid,uuid,text,date,date,text),public.decide_unit_space_rental(uuid,uuid,text,uuid,integer,bigint,boolean,text),public.cancel_unit_space_rental(uuid,uuid,text) from public,anon;
grant execute on function public.request_unit_space_rental(uuid,uuid,text,date,date,text),public.decide_unit_space_rental(uuid,uuid,text,uuid,integer,bigint,boolean,text),public.cancel_unit_space_rental(uuid,uuid,text) to authenticated;
