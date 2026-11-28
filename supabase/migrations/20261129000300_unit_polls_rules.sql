-- One vote per unit. Preserve and close legacy polls whose votes have no unit attribution.
alter table public.building_poll_votes add column unit_id uuid;
alter table public.building_poll_votes add foreign key(building_id,unit_id) references public.units(building_id,id);
update public.building_polls p set status='closed',closed_at=now() where p.status='open' and exists(select 1 from public.building_poll_votes v where v.poll_id=p.id);
alter table public.building_poll_votes drop constraint building_poll_votes_pkey;
alter table public.building_poll_votes add column id uuid primary key default gen_random_uuid();
create unique index building_poll_votes_unit_unique on public.building_poll_votes(poll_id,unit_id) where unit_id is not null;
create unique index building_poll_votes_legacy_unique on public.building_poll_votes(poll_id,voter_id) where unit_id is null;
drop policy building_poll_votes_self_read on public.building_poll_votes;
create policy building_poll_votes_self_read on public.building_poll_votes for select to authenticated using(
 (unit_id is not null and public.is_unit_resident(building_id,unit_id)) or (unit_id is null and voter_id=auth.uid() and public.has_active_unit(building_id))
);

create function public.vote_building_poll_for_unit(poll uuid,selected_option uuid,voting_unit uuid) returns void
language plpgsql security definer set search_path='' as $$
declare p public.building_polls%rowtype;
begin
 select * into p from public.building_polls where id=poll for update;
 if not found or auth.uid() is null or not public.is_unit_resident(p.building_id,voting_unit) then raise exception 'Not authorized' using errcode='42501'; end if;
 if p.status<>'open' then raise exception 'Voting is closed'; end if;
 if not exists(select 1 from public.building_poll_options where building_id=p.building_id and poll_id=p.id and id=selected_option) then raise exception 'Invalid option'; end if;
 insert into public.building_poll_votes(building_id,poll_id,option_id,voter_id,unit_id)
 values(p.building_id,p.id,selected_option,auth.uid(),voting_unit)
 on conflict(poll_id,unit_id) where unit_id is not null do update set option_id=excluded.option_id,voter_id=excluded.voter_id,created_at=now();
end $$;
revoke all on function public.vote_building_poll_for_unit(uuid,uuid,uuid) from public,anon;
grant execute on function public.vote_building_poll_for_unit(uuid,uuid,uuid) to authenticated;
-- Legacy clients may vote without a unit only when exactly one authorized unit exists.
create or replace function public.vote_building_poll(poll uuid,selected_option uuid) returns void
language plpgsql security definer set search_path='' as $$
declare b uuid;u uuid;n integer;
begin
 select building_id into b from public.building_polls where id=poll;
 select count(*),min(x.unit_id::text)::uuid into n,u from (select distinct r.unit_id from public.unit_residents r where r.building_id=b and r.user_id=auth.uid() and public.is_unit_resident(b,r.unit_id)) x;
 if n<>1 then raise exception 'Select an authorized unit' using errcode='42501'; end if;
 perform public.vote_building_poll_for_unit(poll,selected_option,u);
end $$;

-- Per-building rules are visible only to members of that building.
create table public.building_rules(
 id uuid primary key default gen_random_uuid(), building_id uuid not null references public.buildings(id),
 title text not null check(length(btrim(title)) between 1 and 160), body text not null check(length(btrim(body)) between 1 and 5000),
 created_at timestamptz not null default now()
);
alter table public.building_rules enable row level security;
revoke all on public.building_rules from public,anon,authenticated;
grant select,insert,update,delete on public.building_rules to authenticated;
create policy building_rules_read on public.building_rules for select to authenticated using(public.has_building_role(building_id,enum_range(null::public.building_role)));
create policy building_rules_insert on public.building_rules for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy building_rules_update on public.building_rules for update to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy building_rules_delete on public.building_rules for delete to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[]));
