-- The application is permanently free. Keep the legacy RPC signature so older
-- clients can upgrade without treating an expired trial as a blocked account.
create or replace function public.building_subscription_status(b uuid)
returns table(state text,trial_ends_at timestamptz,paid_until timestamptz,access_until timestamptz)
language plpgsql stable security definer set search_path='' as $$
begin
 if auth.uid() is null or not public.has_building_role(b,array['manager','accountant','owner','resident','maintenance']::public.building_role[]) then
  raise exception 'Not authorized' using errcode='42501';
 end if;
 if not exists(select 1 from public.buildings x where x.id=b) then raise exception 'Building not found'; end if;
 return query select 'active'::text,null::timestamptz,null::timestamptz,'9999-12-31 23:59:59+00'::timestamptz;
end $$;
revoke all on function public.building_subscription_status(uuid) from public,anon;
grant execute on function public.building_subscription_status(uuid) to authenticated;
