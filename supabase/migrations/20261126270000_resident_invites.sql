-- A manager may invite a stored contact. Only an OTP-verified matching phone
-- can claim the one-time, short-lived token and become linked to that unit.
create table public.resident_invites (
 id uuid primary key default gen_random_uuid(),
 resident_id uuid not null references public.unit_residents(id) on delete cascade,
 token_hash text not null unique,
 expires_at timestamptz not null,
 revoked_at timestamptz,
 claimed_at timestamptz,
 created_by uuid not null references auth.users(id),
 created_at timestamptz not null default now()
);
create index resident_invites_resident_active_idx on public.resident_invites(resident_id) where claimed_at is null and revoked_at is null;
alter table public.resident_invites enable row level security;
revoke all on public.resident_invites from public,anon,authenticated;

create function public.issue_resident_invite(resident_id uuid) returns text
language plpgsql security definer set search_path='' as $$
declare r public.unit_residents%rowtype; token text; normalized text;
begin
 select * into r from public.unit_residents where id=resident_id for update;
 if not found then raise exception 'Contact not found'; end if;
 if not public.has_building_role(r.building_id,array['manager']::public.building_role[]) then raise exception 'Not authorized' using errcode='42501'; end if;
 if r.user_id is not null then raise exception 'Resident account is already linked'; end if;
 normalized:=regexp_replace(translate(r.phone,'۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩','01234567890123456789'),'[^0-9+]','','g');
 if normalized ~ '^0[0-9]{10}$' then normalized:='+98'||substr(normalized,2);
 elsif normalized ~ '^98[0-9]{10}$' then normalized:='+'||normalized;
 elsif normalized ~ '^[0-9]{8,15}$' then normalized:='+'||normalized;
 end if;
 if normalized !~ '^\+[1-9][0-9]{7,14}$' then raise exception 'Contact phone must be in international format'; end if;
 update public.resident_invites set revoked_at=now() where resident_invites.resident_id=r.id and revoked_at is null and claimed_at is null;
 token:=replace(gen_random_uuid()::text,'-','')||replace(gen_random_uuid()::text,'-','');
 insert into public.resident_invites(resident_id,token_hash,expires_at,created_by)
 values(r.id,encode(sha256(convert_to(token,'UTF8')),'hex'),now()+interval '7 days',auth.uid());
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(r.building_id,auth.uid(),'issue_invite','unit_resident',r.id);
 return token;
end $$;

create function public.revoke_resident_invites(resident_id uuid) returns void
language plpgsql security definer set search_path='' as $$
declare r public.unit_residents%rowtype;
begin
 select * into r from public.unit_residents where id=resident_id for update;
 if not found then raise exception 'Contact not found'; end if;
 if not public.has_building_role(r.building_id,array['manager']::public.building_role[]) then raise exception 'Not authorized' using errcode='42501'; end if;
 update public.resident_invites set revoked_at=now() where resident_invites.resident_id=r.id and revoked_at is null and claimed_at is null;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(r.building_id,auth.uid(),'revoke_invites','unit_resident',r.id);
end $$;

create function public.claim_resident_invite(token text) returns table(building_id uuid,unit_id uuid,kind text)
language plpgsql security definer set search_path='' as $$
declare invite public.resident_invites%rowtype; r public.unit_residents%rowtype; normalized text; verified_phone text; role_value public.building_role; local_today date;
begin
 if auth.uid() is null or token is null or token !~ '^[0-9a-f]{64}$' then raise exception 'Invalid or expired invite' using errcode='42501'; end if;
 select * into invite from public.resident_invites i where i.token_hash=encode(sha256(convert_to(token,'UTF8')),'hex') for update;
 if not found or invite.revoked_at is not null or invite.claimed_at is not null or invite.expires_at<=now() then raise exception 'Invalid or expired invite' using errcode='42501'; end if;
 select * into r from public.unit_residents x where x.id=invite.resident_id for update;
 if not found or r.user_id is not null then raise exception 'Invite is no longer available' using errcode='42501'; end if;
 local_today:=(now() at time zone 'Asia/Tehran')::date;
 if (r.starts_on is not null and r.starts_on>local_today) or (r.ends_on is not null and r.ends_on<local_today) then raise exception 'Resident association is not active' using errcode='42501'; end if;
 select u.phone into verified_phone from auth.users u where u.id=auth.uid() and u.phone_confirmed_at is not null;
 normalized:=regexp_replace(translate(r.phone,'۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩','01234567890123456789'),'[^0-9+]','','g');
 if normalized ~ '^0[0-9]{10}$' then normalized:='+98'||substr(normalized,2);
 elsif normalized ~ '^98[0-9]{10}$' then normalized:='+'||normalized;
 elsif normalized ~ '^[0-9]{8,15}$' then normalized:='+'||normalized;
 end if;
 if verified_phone is null or normalized !~ '^\+[1-9][0-9]{7,14}$' or ltrim(verified_phone,'+')<>ltrim(normalized,'+') then
  raise exception 'The verified login phone does not match this invitation' using errcode='42501';
 end if;
 role_value:=case r.kind when 'owner' then 'owner'::public.building_role else 'resident'::public.building_role end;
 insert into public.building_members(building_id,user_id,role) values(r.building_id,auth.uid(),role_value) on conflict(building_id,user_id,role) do nothing;
 update public.unit_residents set user_id=auth.uid() where id=r.id;
 update public.resident_invites set claimed_at=now() where id=invite.id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id) values(r.building_id,auth.uid(),'claim_invite','unit_resident',r.id);
 return query select r.building_id,r.unit_id,r.kind;
end $$;

revoke all on function public.issue_resident_invite(uuid),public.revoke_resident_invites(uuid),public.claim_resident_invite(text) from public,anon;
grant execute on function public.issue_resident_invite(uuid),public.revoke_resident_invites(uuid),public.claim_resident_invite(text) to authenticated;
