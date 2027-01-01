-- Public-facing building code is an identifier, never an authentication token.
alter table public.buildings add column code text not null default upper(replace(gen_random_uuid()::text,'-','')),
 add column archived_at timestamptz;
alter table public.buildings add constraint buildings_code_unique unique(code);
alter table public.buildings add constraint buildings_code_format check (code ~ '^[A-F0-9]{32}$');
-- Protect generated codes and archive state against ordinary direct updates.
create function public.protect_building_identity() returns trigger language plpgsql set search_path='' as $$
begin
 if new.id<>old.id or new.code<>old.code or new.created_by<>old.created_by then raise exception 'Building identity is immutable'; end if;
 return new;
end $$;
revoke all on function public.protect_building_identity() from public,anon,authenticated;
create trigger protect_building_identity before update on public.buildings for each row execute function public.protect_building_identity();

-- Membership must remain active for residents even when the historical row is retained.
create or replace function public.has_building_role(b uuid, roles public.building_role[]) returns boolean
language sql stable security definer set search_path='' as $$
 select exists(select 1 from public.building_members m where m.building_id=b and m.user_id=auth.uid() and m.role=any(roles)
 and (m.role not in ('owner','resident') or exists(select 1 from public.unit_residents r
 where r.building_id=b and r.user_id=m.user_id and ((r.kind='owner' and m.role='owner') or (r.kind='tenant' and m.role='resident'))
 and (r.starts_on is null or r.starts_on<=(now() at time zone 'Asia/Tehran')::date)
 and (r.ends_on is null or r.ends_on>=(now() at time zone 'Asia/Tehran')::date))));
$$;
-- Delegate management only to a verified account. Never leave a building without a manager.
create or replace function public.assign_staff(b uuid,phone text,staff_role text) returns uuid language plpgsql security definer set search_path='' as $$
declare target uuid; membership uuid; role_value public.building_role; begin
 perform public.require_finance_manager(b);
 if staff_role is null or staff_role not in ('manager','accountant','maintenance') then raise exception 'Invalid staff role'; end if;
 target:=public.verified_phone_account(phone);role_value:=staff_role::public.building_role;
 perform 1 from public.buildings where id=b for update;
 insert into public.building_members(building_id,user_id,role) values(b,target,role_value) on conflict(building_id,user_id,role) do nothing returning id into membership;
 if membership is null then raise exception 'Role already assigned'; end if;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'assign','building_member',membership,jsonb_build_object('role',staff_role));
 return membership;
end $$;
create or replace function public.remove_staff(b uuid,member_id uuid) returns void language plpgsql security definer set search_path='' as $$
declare m public.building_members%rowtype; begin
 perform 1 from public.buildings where id=b for update;
 perform public.require_finance_manager(b);
 select * into m from public.building_members where id=member_id and building_id=b for update;
 if not found or m.role not in ('manager','accountant','maintenance') then raise exception 'Staff role not found'; end if;
 if m.role='manager' and (select count(*) from public.building_members where building_id=b and role='manager')<=1 then raise exception 'The building must retain at least one manager'; end if;
 delete from public.building_members where id=m.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(b,auth.uid(),'remove','building_member',m.id,jsonb_build_object('role',m.role));
end $$;
create or replace function public.list_staff(b uuid) returns table(member_id uuid,role public.building_role,phone text)
language plpgsql stable security definer set search_path='' as $$ begin
 perform public.require_finance_manager(b);
 return query select m.id,m.role,u.phone from public.building_members m join auth.users u on u.id=m.user_id where m.building_id=b and m.role in ('manager','accountant','maintenance') order by m.created_at;
end $$;
-- Prevent duplicated active associations with the same verified account and role.
create unique index unit_residents_link_unique on public.unit_residents(building_id,unit_id,user_id,kind) where user_id is not null and ends_on is null;
-- Store display names consistently and restrict updates to the audited contact RPC.
revoke update on public.unit_residents from authenticated;
-- An administrator can archive or reactivate an operational building without deleting data.
create function public.set_building_archived(b uuid, archived boolean) returns void
language plpgsql security definer set search_path='' as $$
begin
 if not public.is_app_admin() then raise exception 'Not authorized' using errcode='42501'; end if;
 update public.buildings set archived_at=case when archived then now() else null end where id=b;
 if not found then raise exception 'Building not found'; end if;
end $$;
revoke all on function public.set_building_archived(uuid,boolean) from public,anon;
grant execute on function public.set_building_archived(uuid,boolean) to authenticated;

revoke update on public.buildings from authenticated;
grant update(name,address) on public.buildings to authenticated;
drop function public.app_admin_buildings(text,integer);
create function public.app_admin_buildings(search_text text,page_offset integer)
returns table(id uuid,name text,created_at timestamptz,unit_count bigint,manager_count bigint,code text,archived_at timestamptz)
language plpgsql stable security definer set search_path='' as $$ begin
 if not public.is_app_admin() then raise exception 'Not authorized' using errcode='42501'; end if;
 if search_text is null or length(search_text)>100 or page_offset is null or page_offset<0 or page_offset>100000 then raise exception 'Invalid search or offset'; end if;
 return query select b.id,b.name,b.created_at,(select count(*) from public.units u where u.building_id=b.id),(select count(*) from public.building_members m where m.building_id=b.id and m.role='manager'),b.code,b.archived_at
 from public.buildings b where strpos(lower(b.name||' '||b.code),lower(btrim(search_text)))>0 order by b.created_at desc,b.id desc limit 21 offset page_offset;
end $$;
revoke all on function public.app_admin_buildings(text,integer) from public,anon;
grant execute on function public.app_admin_buildings(text,integer) to authenticated;
create or replace function public.app_admin_active_buildings(search_text text,page_offset integer)
returns table(id uuid,name text,created_at timestamptz,unit_count bigint,manager_count bigint)
language plpgsql stable security definer set search_path='' as $$ begin
 if not public.is_app_admin() then raise exception 'Not authorized' using errcode='42501'; end if;
 if search_text is null or length(search_text)>100 or page_offset is null or page_offset<0 or page_offset>100000 then raise exception 'Invalid search or offset'; end if;
 return query select b.id,b.name,b.created_at,(select count(*) from public.units u where u.building_id=b.id),(select count(*) from public.building_members m where m.building_id=b.id and m.role='manager')
 from public.buildings b where b.archived_at is null and strpos(lower(b.name),lower(btrim(search_text)))>0 order by b.created_at desc,b.id desc limit 21 offset page_offset;
end $$;

create or replace function public.is_unit_resident(b uuid, u uuid) returns boolean
language sql stable security definer set search_path='' as $$
 select exists(select 1 from public.unit_residents r join public.building_members m
 on m.building_id=r.building_id and m.user_id=r.user_id
 and ((r.kind='owner' and m.role='owner') or (r.kind='tenant' and m.role='resident'))
 where r.building_id=b and r.unit_id=u and r.user_id=auth.uid()
 and (r.starts_on is null or r.starts_on<=(now() at time zone 'Asia/Tehran')::date) and (r.ends_on is null or r.ends_on>=(now() at time zone 'Asia/Tehran')::date));
$$;

create or replace function public.my_resident_units() returns table(building_id uuid,building_name text,unit_id uuid,unit_number text,kind text)
language sql stable security definer set search_path='' as $$
 select distinct r.building_id,b.name,r.unit_id,u.number,r.kind from public.unit_residents r
 join public.buildings b on b.id=r.building_id join public.units u on u.building_id=r.building_id and u.id=r.unit_id
 join public.building_members m on m.building_id=r.building_id and m.user_id=r.user_id and ((r.kind='owner' and m.role='owner') or (r.kind='tenant' and m.role='resident'))
 where auth.uid() is not null and r.user_id=auth.uid()
 and (r.starts_on is null or r.starts_on<=(now() at time zone 'Asia/Tehran')::date) and (r.ends_on is null or r.ends_on>=(now() at time zone 'Asia/Tehran')::date)
 order by b.name,u.number,r.kind;
$$;
