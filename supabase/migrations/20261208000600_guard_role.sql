-- Commit the enum addition before any function uses the new value.
alter type public.building_role add value if not exists 'guard';
