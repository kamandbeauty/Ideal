-- NULL unit_id represents a shared building meter. Existing meters remain private.
alter table public.utility_meters alter column unit_id drop not null;
alter table public.utility_meters add column scope text not null default 'unit';
alter table public.utility_meters add constraint utility_meter_scope_check check (
 (scope='unit' and unit_id is not null) or (scope='shared' and unit_id is null)
);
-- One active meter per utility per unit; multiple distinct shared meters may serve
-- different common facilities. Duplicate active serials are disallowed per building.
create unique index utility_shared_active_serial on public.utility_meters(building_id,utility,serial_number) where active and scope='shared';
grant insert(scope) on public.utility_meters to authenticated;
