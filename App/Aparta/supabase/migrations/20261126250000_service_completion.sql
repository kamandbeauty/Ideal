-- Keep a durable maintenance log and advance the next due date atomically.
create table public.service_completions (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null,
 schedule_id uuid not null references public.service_schedules(id),
 completed_on date not null,
 details text not null default '' check(length(details)<=2000),
 request_id uuid not null,
 performed_by uuid not null references auth.users(id),
 created_at timestamptz not null default now(),
 unique(building_id,request_id),
 unique(schedule_id,completed_on)
);
alter table public.service_completions enable row level security;
revoke all on public.service_completions from public,anon,authenticated;
grant select on public.service_completions to authenticated;
create policy service_completions_staff_read on public.service_completions for select to authenticated
 using(public.has_building_role(building_id,array['manager','maintenance']::public.building_role[]));

create function public.complete_service_schedule(b uuid,schedule_id uuid,completed_on date,details text,request_id uuid)
returns uuid language plpgsql security definer set search_path='' as $$
declare s public.service_schedules%rowtype; existing public.service_completions%rowtype; result uuid;
begin
 if auth.uid() is null or not public.has_building_role(b,array['manager','maintenance']::public.building_role[]) then
  raise exception 'Not authorized' using errcode='42501';
 end if;
 if completed_on is null or completed_on>(now() at time zone 'Asia/Tehran')::date
   or length(coalesce(details,''))>2000 or request_id is null then raise exception 'Invalid service completion'; end if;
 select * into existing from public.service_completions c where c.building_id=b and c.request_id=complete_service_schedule.request_id;
 if found then
  if existing.schedule_id<>complete_service_schedule.schedule_id or existing.completed_on<>complete_service_schedule.completed_on or existing.details<>coalesce(complete_service_schedule.details,'') then raise exception 'Request already used'; end if;
  return existing.id;
 end if;
 select * into s from public.service_schedules x where x.building_id=b and x.id=complete_service_schedule.schedule_id for update;
 if not found or not s.active then raise exception 'Service schedule is unavailable'; end if;
 insert into public.service_completions(building_id,schedule_id,completed_on,details,request_id,performed_by)
 values(b,s.id,completed_on,coalesce(details,''),request_id,auth.uid()) returning id into result;
 update public.service_schedules set next_due_on=completed_on+s.interval_days where id=s.id and building_id=b;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'complete_service','service_schedule',s.id,jsonb_build_object('completion_id',result,'completed_on',completed_on,'next_due_on',completed_on+s.interval_days));
 return result;
end $$;
revoke all on function public.complete_service_schedule(uuid,uuid,date,text,uuid) from public,anon;
grant execute on function public.complete_service_schedule(uuid,uuid,date,text,uuid) to authenticated;
