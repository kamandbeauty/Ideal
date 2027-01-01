-- Scheduled classes and events share the same space lock as ordinary reservations.
create table public.building_activities (
 id uuid primary key default gen_random_uuid(),building_id uuid not null references public.buildings(id),
 space_id uuid not null,kind text not null check(kind in ('class','event','pool_session')),
 title text not null check(length(btrim(title)) between 1 and 150),
 description text not null default '' check(length(description)<=2000),
 starts_at timestamptz not null,ends_at timestamptz not null,
 capacity integer not null check(capacity between 1 and 10000),
 reserved_seats integer not null default 0 check(reserved_seats between 0 and capacity),
 status text not null default 'active' check(status in ('active','cancelled')),
 created_by uuid not null references auth.users(id),created_at timestamptz not null default now(),
 check(starts_at<ends_at),unique(building_id,id),
 foreign key(building_id,space_id) references public.common_spaces(building_id,id)
);
create table public.activity_registrations (
 id uuid primary key default gen_random_uuid(),building_id uuid not null,activity_id uuid not null,unit_id uuid not null,
 requested_by uuid not null references auth.users(id),seats integer not null check(seats between 1 and 10000),
 status text not null default 'registered' check(status in ('registered','cancelled')),
 created_at timestamptz not null default now(),unique(activity_id,unit_id),
 foreign key(building_id,activity_id) references public.building_activities(building_id,id),
 foreign key(building_id,unit_id) references public.units(building_id,id)
);
alter table public.building_activities enable row level security;
alter table public.activity_registrations enable row level security;
revoke all on public.building_activities,public.activity_registrations from public,anon,authenticated;
grant select on public.building_activities,public.activity_registrations to authenticated;
create policy activities_read on public.building_activities for select to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[]) or public.has_active_unit(building_id));
create policy registrations_read on public.activity_registrations for select to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[]) or public.is_unit_resident(building_id,unit_id));
create index activities_space_time on public.building_activities(building_id,space_id,starts_at,ends_at) where status='active';

create function public.reject_activity_overlap() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if new.status in ('pending','approved') then
  perform pg_advisory_xact_lock(hashtextextended(new.space_id::text,3));
  if exists(select 1 from public.building_activities a where a.building_id=new.building_id and a.space_id=new.space_id and a.status='active' and a.starts_at<new.ends_at and a.ends_at>new.starts_at) then raise exception 'Time slot reserved for a building activity'; end if;
 end if;
 return new;
end $$;
revoke all on function public.reject_activity_overlap() from public,anon,authenticated;
create trigger reject_activity_overlap before insert or update of status,starts_at,ends_at,space_id on public.space_reservations for each row execute function public.reject_activity_overlap();

create function public.create_building_activity(b uuid,s uuid,activity_kind text,heading text,details text,local_date date,start_time time,end_time time,max_seats integer)
returns uuid language plpgsql security definer set search_path='' as $$
declare start_at timestamptz;end_at timestamptz;result uuid;
begin
 if auth.uid() is null or not public.has_building_role(b,array['manager']::public.building_role[]) then raise exception 'Manager required';end if;
 start_at:=(local_date+start_time) at time zone 'Asia/Tehran';end_at:=(local_date+end_time) at time zone 'Asia/Tehran';
 if start_at is null or end_at is null or start_at<=now() or end_at<=start_at then raise exception 'Invalid time';end if;
 perform pg_advisory_xact_lock(hashtextextended(s::text,3));
 if not exists(select 1 from public.common_spaces where building_id=b and id=s and status='active') then raise exception 'Space unavailable';end if;
 if exists(select 1 from public.reservation_rules r where r.building_id=b and r.space_id=s and (max_seats>r.capacity or not extract(dow from local_date)::smallint=any(r.allowed_days) or start_time<r.opens_at or end_time>r.closes_at)) then raise exception 'Activity violates reservation rules';end if;
 if exists(select 1 from public.space_reservations x where x.building_id=b and x.space_id=s and x.status in ('pending','approved') and x.starts_at<end_at and x.ends_at>start_at) or exists(select 1 from public.building_activities x where x.building_id=b and x.space_id=s and x.status='active' and x.starts_at<end_at and x.ends_at>start_at) then raise exception 'Time slot already reserved';end if;
 insert into public.building_activities(building_id,space_id,kind,title,description,starts_at,ends_at,capacity,created_by) values(b,s,activity_kind,btrim(heading),coalesce(details,''),start_at,end_at,max_seats,auth.uid()) returning id into result;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(b,auth.uid(),'create','building_activity',result);
 return result;
end $$;
create function public.change_activity_registration(b uuid,activity uuid,u uuid,seat_count integer,cancel boolean default false)
returns uuid language plpgsql security definer set search_path='' as $$
declare a public.building_activities%rowtype;r public.activity_registrations%rowtype;previous_seats integer:=0;new_seats integer;result uuid;
begin
 if auth.uid() is null or not public.is_unit_resident(b,u) then raise exception 'Unit access required';end if;
 select * into a from public.building_activities where building_id=b and id=activity for update;
 if not found or a.status<>'active' or a.starts_at<=now() then raise exception 'Activity unavailable';end if;
 select * into r from public.activity_registrations where building_id=b and activity_id=activity and unit_id=u for update;
 if found and r.status='registered' then previous_seats:=r.seats;end if;
 if cancel then
  if previous_seats=0 then return r.id;end if;
  new_seats:=0;
 else
  if seat_count is null or seat_count<1 or seat_count>a.capacity then raise exception 'Invalid seats';end if;
  new_seats:=seat_count;
 end if;
 if a.reserved_seats-previous_seats+new_seats>a.capacity then raise exception 'Activity full';end if;
 if cancel then update public.activity_registrations set status='cancelled' where id=r.id returning id into result;
 else insert into public.activity_registrations(building_id,activity_id,unit_id,requested_by,seats) values(b,activity,u,auth.uid(),seat_count) on conflict(activity_id,unit_id) do update set seats=excluded.seats,requested_by=excluded.requested_by,status='registered' returning id into result;
 end if;
 update public.building_activities set reserved_seats=reserved_seats-previous_seats+new_seats where id=a.id;
 return result;
end $$;
create function public.cancel_building_activity(b uuid,activity uuid) returns void language plpgsql security definer set search_path='' as $$
begin
 if auth.uid() is null or not public.has_building_role(b,array['manager']::public.building_role[]) then raise exception 'Manager required';end if;
 update public.building_activities set status='cancelled',reserved_seats=0 where building_id=b and id=activity and status='active' and starts_at>now();
 if not found then raise exception 'Activity unavailable';end if;
 update public.activity_registrations set status='cancelled' where building_id=b and activity_id=activity and status='registered';
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(b,auth.uid(),'cancel','building_activity',activity);
end $$;
revoke all on function public.create_building_activity(uuid,uuid,text,text,text,date,time,time,integer),public.change_activity_registration(uuid,uuid,uuid,integer,boolean),public.cancel_building_activity(uuid,uuid) from public,anon;
grant execute on function public.create_building_activity(uuid,uuid,text,text,text,date,time,time,integer),public.change_activity_registration(uuid,uuid,uuid,integer,boolean),public.cancel_building_activity(uuid,uuid) to authenticated;
