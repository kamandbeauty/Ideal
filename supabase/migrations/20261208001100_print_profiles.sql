-- Building-specific printable identity and manager-controlled defaults.
create table public.building_print_profiles (
 building_id uuid primary key references public.buildings(id),
 address text not null default '' check(length(address)<=500),
 phone text not null default '' check(length(phone)<=80),
 manager_name text not null default '' check(length(manager_name)<=120),
 notes text not null default '' check(length(notes)<=2000),
 stamp text check(stamp is null or (length(stamp)<=350000 and stamp ~ '^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$')),
 signature text check(signature is null or (length(signature)<=350000 and signature ~ '^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$')),
 logo text check(logo is null or (length(logo)<=350000 and logo ~ '^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$')),
 show_stamp boolean not null default true,
 show_signature boolean not null default true,
 show_qr boolean not null default true
);
alter table public.building_print_profiles enable row level security;
revoke all on public.building_print_profiles from public,anon,authenticated;
grant select,insert,update on public.building_print_profiles to authenticated;
create policy print_profile_read on public.building_print_profiles for select to authenticated using(
 public.has_building_role(building_id,array['manager','accountant']::public.building_role[])
 or exists(select 1 from public.unit_residents c where c.building_id=building_print_profiles.building_id and c.user_id=auth.uid() and public.ledger_contact_active(c.building_id,c.unit_id,case c.kind when 'owner' then 'owner' else 'resident' end,c.ledger_epoch))
);
create policy print_profile_insert on public.building_print_profiles for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy print_profile_update on public.building_print_profiles for update to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
-- Optional per-invoice wording overrides the building-wide notes.
create table public.invoice_print_notes (
 building_id uuid not null,
 invoice_id uuid not null,
 notes text not null check(length(notes)<=2000),
 primary key(building_id,invoice_id),
 foreign key(building_id,invoice_id) references public.invoices(building_id,id)
);
alter table public.invoice_print_notes enable row level security;
revoke all on public.invoice_print_notes from public,anon,authenticated;
grant select,insert,update,delete on public.invoice_print_notes to authenticated;
create policy invoice_notes_read on public.invoice_print_notes for select to authenticated using(exists(select 1 from public.invoices i where i.id=invoice_print_notes.invoice_id and i.building_id=invoice_print_notes.building_id));
create policy invoice_notes_manager on public.invoice_print_notes for all to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
