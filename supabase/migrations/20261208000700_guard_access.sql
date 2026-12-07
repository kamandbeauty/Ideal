create or replace function public.assign_staff(b uuid,phone text,staff_role text) returns uuid language plpgsql security definer set search_path='' as $$
declare target uuid; membership uuid; role_value public.building_role; begin
 perform public.require_finance_manager(b);
 if staff_role is null or staff_role not in ('manager','accountant','maintenance','guard') then raise exception 'Invalid staff role'; end if;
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
 if not found or m.role not in ('manager','accountant','maintenance','guard') then raise exception 'Staff role not found'; end if;
 if m.role='manager' and (select count(*) from public.building_members where building_id=b and role='manager')<=1 then raise exception 'The building must retain at least one manager'; end if;
 delete from public.building_members where id=m.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(b,auth.uid(),'remove','building_member',m.id,jsonb_build_object('role',m.role));
end $$;
create or replace function public.list_staff(b uuid) returns table(member_id uuid,role public.building_role,phone text)
language plpgsql stable security definer set search_path='' as $$ begin
 perform public.require_finance_manager(b);
 return query select m.id,m.role,u.phone from public.building_members m join auth.users u on u.id=m.user_id where m.building_id=b and m.role in ('manager','accountant','maintenance','guard') order by m.created_at;
end $$;

-- Guard access is deliberately limited to an operational booking list.
create function public.guard_bookings(b uuid)
returns table(booking_id uuid,space_name text,unit_number text,starts_at timestamptz,ends_at timestamptz)
language plpgsql stable security definer set search_path='' as $$
begin
 if auth.uid() is null or not public.has_building_role(b,array['guard','manager']::public.building_role[]) then raise exception 'Guard access required' using errcode='42501';end if;
 return query select r.id,s.name,u.number,r.starts_at,r.ends_at
 from public.space_reservations r join public.common_spaces s on s.building_id=r.building_id and s.id=r.space_id
 join public.units u on u.building_id=r.building_id and u.id=r.unit_id
 where r.building_id=b and r.status='approved' and r.ends_at>=now() and r.starts_at<now()+interval '7 days'
 order by r.starts_at,r.id;
end $$;
revoke all on function public.guard_bookings(uuid) from public,anon;
grant execute on function public.guard_bookings(uuid) to authenticated;
-- Maintenance staff can view requests; financial records remain protected by existing policies.
alter policy maintenance_read on public.maintenance_requests using (
 public.has_building_role(building_id,array['manager','maintenance']::public.building_role[])
 or (unit_id is not null and public.is_unit_resident(building_id,unit_id))
);
