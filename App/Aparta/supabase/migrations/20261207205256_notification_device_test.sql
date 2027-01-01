-- PostgreSQL limits explicit regex repetition counts to 255.
create or replace function public.register_push_device(p_device_key uuid,p_platform text,p_endpoint text,p_subscription jsonb default null) returns uuid
language plpgsql security definer set search_path='' as $$
declare result uuid;
begin
 if auth.uid() is null or p_device_key is null then raise exception 'Authentication required'; end if;
 if p_platform='web' then
  if p_endpoint is null or length(p_endpoint)>2048 or p_endpoint !~ '^https://([a-z0-9-]+\.)*push\.apple\.com/[^[:space:]]+$|^https://fcm\.googleapis\.com/[^[:space:]]+$|^https://([a-z0-9-]+\.)*push\.services\.mozilla\.com/[^[:space:]]+$|^https://([a-z0-9-]+\.)*notify\.windows\.com/[^[:space:]]+$' then raise exception 'Unsupported push endpoint'; end if;
  if p_subscription is null or p_subscription->>'endpoint' is distinct from p_endpoint or coalesce(p_subscription#>>'{keys,p256dh}','') !~ '^[A-Za-z0-9_-]{87}={0,2}$' or coalesce(p_subscription#>>'{keys,auth}','') !~ '^[A-Za-z0-9_-]{22}={0,2}$' then raise exception 'Invalid web push subscription'; end if;
 elsif p_platform='android' then
  if length(coalesce(p_endpoint,'')) not between 30 and 4096 or p_endpoint !~ '^[-A-Za-z0-9_:]+$' or p_subscription is not null then raise exception 'Invalid Firebase token'; end if;
 else raise exception 'Invalid platform'; end if;
 -- An endpoint belongs to one account. A device should unsubscribe on sign-out.
 if exists(select 1 from public.push_devices where platform=p_platform and endpoint=p_endpoint and user_id<>auth.uid() and active) then raise exception 'This device is already registered to another account'; end if;
 delete from public.push_devices where platform=p_platform and endpoint=p_endpoint and user_id=auth.uid() and device_key<>p_device_key;
 insert into public.push_devices(user_id,device_key,platform,endpoint,subscription,active)
 values(auth.uid(),p_device_key,p_platform,p_endpoint,p_subscription,true)
 on conflict(user_id,device_key) do update set platform=excluded.platform,endpoint=excluded.endpoint,subscription=excluded.subscription,active=true,updated_at=now()
 returning id into result;
 return result;
end $$;

-- An authenticated member can send a generic test to one of their own devices.
create function public.request_notification_test(b uuid, p_device_key uuid) returns text
language plpgsql security definer set search_path='' as $$
declare
 actor uuid := auth.uid();
 device uuid;
 event uuid;
 today date := (now() at time zone 'Asia/Tehran')::date;
begin
 if actor is null or not exists (
  select 1 from public.building_members m
  join public.buildings buildings on buildings.id=m.building_id
  where m.building_id=b and m.user_id=actor and buildings.archived_at is null
  and (m.role='manager' or exists (
   select 1 from public.unit_residents c
   where c.building_id=b and c.user_id=actor
   and ((c.kind='owner' and m.role='owner') or (c.kind='tenant' and m.role='resident'))
   and (c.starts_on is null or c.starts_on<=today) and (c.ends_on is null or c.ends_on>=today)
  ))
 ) then raise exception 'Not authorized' using errcode='42501'; end if;

 select id into device from public.push_devices
 where user_id=actor and device_key=p_device_key and active for update;
 if device is null then return 'device_missing'; end if;

 if exists (
  select 1 from public.notification_deliveries d join public.notification_events e on e.id=d.event_id
  where d.device_id=device and e.event_type='device_test' and e.created_at>now()-interval '2 minutes'
 ) then return 'recent'; end if;

 insert into public.notification_events(user_id,building_id,event_type,dedupe_key,title,body)
 values(actor,b,'device_test','device_test:'||gen_random_uuid(),'آپارتمان‌یار','این اعلان آزمایشی آپارتمان‌یار است.')
 returning id into event;
 insert into public.notification_deliveries(event_id,device_id) values(event,device);
 return 'queued';
end $$;

revoke all on function public.request_notification_test(uuid,uuid) from public,anon;
grant execute on function public.request_notification_test(uuid,uuid) to authenticated;
