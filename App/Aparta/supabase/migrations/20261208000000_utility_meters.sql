-- Append-only submeter register and dated readings. This does not post money.
create table public.utility_meters (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null references public.buildings(id),
 unit_id uuid not null,
 utility text not null check (utility in ('water','electricity','gas')),
 serial_number text not null check (char_length(btrim(serial_number)) between 1 and 120),
 installed_on date not null,
 initial_milli bigint not null check (initial_milli between 0 and 999999999999),
 active boolean not null default true,
 created_at timestamptz not null default now(),
 created_by uuid not null default auth.uid() references auth.users(id),
 foreign key(building_id,unit_id) references public.units(building_id,id),
 unique(building_id,id)
);
create unique index utility_one_active_meter on public.utility_meters(building_id,unit_id,utility) where active;
create table public.utility_readings (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null,
 meter_id uuid not null,
 read_on date not null,
 reading_milli bigint not null check (reading_milli between 0 and 999999999999),
 created_by uuid not null default auth.uid() references auth.users(id),
 created_at timestamptz not null default now(),
 foreign key(building_id,meter_id) references public.utility_meters(building_id,id),
 unique(meter_id,read_on)
);
alter table public.utility_meters enable row level security;
alter table public.utility_readings enable row level security;
revoke all on public.utility_meters,public.utility_readings from public,anon,authenticated;
grant select on public.utility_meters,public.utility_readings to authenticated;
grant insert(building_id,unit_id,utility,serial_number,installed_on,initial_milli) on public.utility_meters to authenticated;
grant update(active) on public.utility_meters to authenticated;
grant insert(building_id,meter_id,read_on,reading_milli) on public.utility_readings to authenticated;
create policy utility_meters_read on public.utility_meters for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));
create policy utility_meters_create on public.utility_meters for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]) and created_by=auth.uid() and active and installed_on<=(now() at time zone 'Asia/Tehran')::date);
create policy utility_meters_retire on public.utility_meters for update to authenticated using(active and public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy utility_readings_read on public.utility_readings for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));
create policy utility_readings_create on public.utility_readings for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]) and created_by=auth.uid());

create function public.validate_utility_reading() returns trigger language plpgsql security invoker set search_path='' as $$
declare m public.utility_meters%rowtype; previous_date date; previous_value bigint;
begin
 if auth.uid() is null or not public.has_building_role(new.building_id,array['manager']::public.building_role[]) then raise exception 'Meter write forbidden'; end if;
 select * into m from public.utility_meters where building_id=new.building_id and id=new.meter_id for update;
 if not found or not m.active then raise exception 'Active meter not found'; end if;
 select read_on,reading_milli into previous_date,previous_value from public.utility_readings where meter_id=m.id and building_id=m.building_id order by read_on desc limit 1;
 if not found then previous_date:=m.installed_on;previous_value:=m.initial_milli;end if;
 if new.read_on<=previous_date or new.read_on>(now() at time zone 'Asia/Tehran')::date then raise exception 'Reading date must follow the previous reading and cannot be in the future';end if;
 if new.reading_milli<previous_value then raise exception 'Reading cannot decrease; retire the meter and register a replacement';end if;
 return new;
end $$;
revoke all on function public.validate_utility_reading() from public,anon,authenticated;
create trigger utility_readings_validate before insert on public.utility_readings for each row execute function public.validate_utility_reading();
