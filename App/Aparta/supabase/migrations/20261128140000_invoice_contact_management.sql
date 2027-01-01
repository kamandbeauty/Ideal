create function public.update_unit_resident(
 p_resident_id uuid,
 p_full_name text,
 p_phone text,
 p_kind text,
 p_starts_on date,
 p_ends_on date
) returns void
language plpgsql security definer set search_path='' as $$
declare r public.unit_residents%rowtype; clean_name text; clean_phone text;
begin
 if auth.uid() is null then raise exception 'Not authorized' using errcode='42501'; end if;
 select * into r from public.unit_residents where id=p_resident_id for update;
 if not found then raise exception 'Contact not found'; end if;
 if not public.has_building_role(r.building_id,array['manager']::public.building_role[]) then
  raise exception 'Not authorized' using errcode='42501';
 end if;

 clean_name:=btrim(coalesce(p_full_name,''));
 clean_phone:=btrim(coalesce(p_phone,''));
 if length(clean_name) not between 1 and 120 then raise exception 'Name must contain 1 to 120 characters'; end if;
 if length(clean_phone)>30 then raise exception 'Phone number is too long'; end if;
 if p_kind is null or p_kind not in ('owner','tenant') then raise exception 'Invalid contact kind'; end if;
 if p_starts_on is not null and p_ends_on is not null and p_ends_on<p_starts_on then raise exception 'End date cannot precede start date'; end if;
 if r.user_id is not null and (clean_phone is distinct from r.phone or p_kind is distinct from r.kind) then
  raise exception 'Disconnect the linked account before changing its phone or role';
 end if;

 if clean_phone is distinct from r.phone then
  update public.resident_invites set revoked_at=now()
   where resident_id=r.id and revoked_at is null and claimed_at is null;
 end if;
 update public.unit_residents set full_name=clean_name,phone=clean_phone,kind=p_kind,starts_on=p_starts_on,ends_on=p_ends_on where id=r.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(r.building_id,auth.uid(),'update','unit_resident',r.id,jsonb_build_object('kind',p_kind,'dates_changed',p_starts_on is distinct from r.starts_on or p_ends_on is distinct from r.ends_on));
end $$;

revoke all on function public.update_unit_resident(uuid,text,text,text,date,date) from public,anon;
grant execute on function public.update_unit_resident(uuid,text,text,text,date,date) to authenticated;
