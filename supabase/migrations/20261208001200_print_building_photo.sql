-- Optional real building photograph for the formal A4 header.
alter table public.building_print_profiles add column building_photo text check(building_photo is null or (length(building_photo)<=350000 and building_photo ~ '^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$'));
