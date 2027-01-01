-- User-scoped notification inbox and server-only delivery queue.
create table public.push_devices(
 id uuid primary key default gen_random_uuid(), user_id uuid not null references auth.users(id) on delete cascade,
 device_key uuid not null, platform text not null check(platform in ('web','android')),
 endpoint text not null, subscription jsonb, active boolean not null default true,
 updated_at timestamptz not null default now(), unique(user_id,device_key), unique(platform,endpoint)
);
create table public.notification_events(
 id uuid primary key default gen_random_uuid(), user_id uuid not null references auth.users(id) on delete cascade,
 building_id uuid not null references public.buildings(id), unit_id uuid,
 event_type text not null, dedupe_key text not null, title text not null, body text not null,
 created_at timestamptz not null default now(), read_at timestamptz, unique(user_id,dedupe_key),
 foreign key(building_id,unit_id) references public.units(building_id,id)
);
create table public.notification_deliveries(
 id uuid primary key default gen_random_uuid(), event_id uuid not null references public.notification_events(id) on delete cascade,
 device_id uuid not null references public.push_devices(id) on delete cascade,
 status text not null default 'pending' check(status in ('pending','processing','sent','failed','cancelled')),
 attempts integer not null default 0, available_at timestamptz not null default now(), locked_at timestamptz,
 finished_at timestamptz, unique(event_id,device_id)
);
create table public.notification_config(
 singleton boolean primary key default true check(singleton),
 vapid_public_key text not null default '', worker_key_hash text not null default ''
);
insert into public.notification_config(singleton) values(true);
alter table public.push_devices enable row level security;
alter table public.notification_events enable row level security;
alter table public.notification_deliveries enable row level security;
alter table public.notification_config enable row level security;
revoke all on public.push_devices,public.notification_events,public.notification_deliveries,public.notification_config from public,anon,authenticated;
grant select on public.notification_events to authenticated;
create policy notification_inbox_self on public.notification_events for select to authenticated using(user_id=auth.uid());
create index notification_inbox_user_idx on public.notification_events(user_id,created_at desc);
create index notification_delivery_queue_idx on public.notification_deliveries(status,available_at);
create index notification_devices_user_idx on public.push_devices(user_id) where active;

-- Registration accepts only a browser's approved push service or a Firebase token.
create function public.register_push_device(p_device_key uuid,p_platform text,p_endpoint text,p_subscription jsonb default null) returns uuid
language plpgsql security definer set search_path='' as $$
declare result uuid;
begin
 if auth.uid() is null or p_device_key is null then raise exception 'Authentication required'; end if;
 if p_platform='web' then
  if p_endpoint is null or length(p_endpoint)>2048 or p_endpoint !~ '^https://([a-z0-9-]+\.)*push\.apple\.com/[^[:space:]]+$|^https://fcm\.googleapis\.com/[^[:space:]]+$|^https://([a-z0-9-]+\.)*push\.services\.mozilla\.com/[^[:space:]]+$|^https://([a-z0-9-]+\.)*notify\.windows\.com/[^[:space:]]+$' then raise exception 'Unsupported push endpoint'; end if;
  if p_subscription is null or p_subscription->>'endpoint' is distinct from p_endpoint or coalesce(p_subscription#>>'{keys,p256dh}','') !~ '^[A-Za-z0-9_-]{87}={0,2}$' or coalesce(p_subscription#>>'{keys,auth}','') !~ '^[A-Za-z0-9_-]{22}={0,2}$' then raise exception 'Invalid web push subscription'; end if;
 elsif p_platform='android' then
  if coalesce(p_endpoint,'') !~ '^[A-Za-z0-9_:\-]{30,4096}$' or p_subscription is not null then raise exception 'Invalid Firebase token'; end if;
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
create function public.unregister_push_device(p_device_key uuid) returns void
language sql security definer set search_path='' as $$
 delete from public.push_devices where user_id=auth.uid() and device_key=p_device_key;
$$;
create function public.get_push_public_key() returns text
language sql stable security definer set search_path='' as $$
 select vapid_public_key from public.notification_config where auth.uid() is not null and singleton;
$$;
create function public.mark_notification_read(p_id uuid default null) returns void
language sql security definer set search_path='' as $$
 update public.notification_events set read_at=now() where user_id=auth.uid() and read_at is null and (p_id is null or id=p_id);
$$;
revoke all on function public.register_push_device(uuid,text,text,jsonb),public.unregister_push_device(uuid),public.get_push_public_key(),public.mark_notification_read(uuid) from public,anon;
grant execute on function public.register_push_device(uuid,text,text,jsonb),public.unregister_push_device(uuid),public.get_push_public_key(),public.mark_notification_read(uuid) to authenticated;

-- All text is intentionally generic: no names, amount, address, message body,
-- phone number or account data will be displayed on a device lock screen.
create function public.enqueue_building_notification(b uuid,u uuid,kind text,dedupe text,audience text,financial_role text default null,exclude_user uuid default null)
returns void language plpgsql security definer set search_path='' as $$
declare title_text text;body_text text;
begin
 title_text:='آپارتمان‌یار';
 body_text:=case kind when 'invoice' then 'صورتحساب جدیدی برای شما ثبت شد.'
 when 'payment_due' then 'سررسید صورتحساب ساختمان را بررسی کنید.'
 when 'announcement' then 'اطلاعیه جدید ساختمان منتشر شد.'
 when 'message' then 'پیام جدیدی در آپارتمان‌یار دارید.'
 when 'poll' then 'نظرخواهی جدید ساختمان را بررسی کنید.'
 when 'maintenance' then 'درخواست تعمیرات به‌روزرسانی شد.'
 when 'service_due' then 'زمان سرویس دوره‌ای ساختمان نزدیک است.'
 when 'reservation' then 'وضعیت رزرو مشاعات را بررسی کنید.'
 when 'receipt' then 'اعلام واریزی به‌روزرسانی شد.'
 else 'اطلاعات جدیدی در برنامه ثبت شده است.' end;
 with recipients as (
  select distinct m.user_id from public.building_members m where m.building_id=b and m.role='manager' and audience in ('staff','all','staff_unit')
  and (exclude_user is null or m.user_id<>exclude_user)
  union
  select distinct c.user_id from public.unit_residents c join public.building_members m on m.building_id=c.building_id and m.user_id=c.user_id
    and ((c.kind='owner' and m.role='owner') or (c.kind='tenant' and m.role='resident'))
  where c.building_id=b and c.user_id is not null and (u is null or c.unit_id=u) and audience in ('all','unit','staff_unit')
    and (financial_role is null or (financial_role='owner' and c.kind='owner') or (financial_role='resident' and c.kind='tenant'))
    and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date)
    and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)
    and (exclude_user is null or c.user_id<>exclude_user)
 ), new_events as (
  insert into public.notification_events(user_id,building_id,unit_id,event_type,dedupe_key,title,body)
  select user_id,b,u,kind,dedupe,title_text,body_text from recipients
  on conflict(user_id,dedupe_key) do nothing returning id,user_id
 )
 insert into public.notification_deliveries(event_id,device_id)
 select e.id,d.id from new_events e join public.push_devices d on d.user_id=e.user_id and d.active
 on conflict(event_id,device_id) do nothing;
end $$;
revoke all on function public.enqueue_building_notification(uuid,uuid,text,text,text,text,uuid) from public,anon,authenticated;

create function public.queue_invoice_notification() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if new.status not in ('draft','cancelled') then perform public.enqueue_building_notification(new.building_id,new.unit_id,'invoice','invoice:'||new.id,'unit',new.responsibility); end if;
 return new;
end $$;
create trigger notify_invoice after insert on public.invoices for each row execute function public.queue_invoice_notification();

create function public.queue_announcement_notification() returns trigger language plpgsql security definer set search_path='' as $$
begin perform public.enqueue_building_notification(new.building_id,new.unit_id,'announcement','announcement:'||new.id,'unit',null,new.created_by);return new;end $$;
create trigger notify_announcement after insert on public.announcements for each row execute function public.queue_announcement_notification();

create function public.queue_poll_notification() returns trigger language plpgsql security definer set search_path='' as $$
begin perform public.enqueue_building_notification(new.building_id,null,'poll','poll:'||new.id,'unit',null,new.created_by);return new;end $$;
create trigger notify_poll after insert on public.building_polls for each row execute function public.queue_poll_notification();

create function public.queue_message_notification() returns trigger language plpgsql security definer set search_path='' as $$
declare c public.conversations%rowtype;recipient uuid;e uuid;
begin
 select * into c from public.conversations where building_id=new.building_id and id=new.conversation_id;
 if not found then return new; end if;
 if new.sender_id=c.resident_id then
  perform public.enqueue_building_notification(new.building_id,c.unit_id,'message','message:'||new.id,'staff',null,new.sender_id);
 elsif exists(select 1 from public.unit_residents r where r.user_id=c.resident_id and r.building_id=c.building_id and r.unit_id=c.unit_id and (r.starts_on is null or r.starts_on<=(now() at time zone 'Asia/Tehran')::date) and (r.ends_on is null or r.ends_on>=(now() at time zone 'Asia/Tehran')::date)) then
  insert into public.notification_events(user_id,building_id,unit_id,event_type,dedupe_key,title,body)
  values(c.resident_id,c.building_id,c.unit_id,'message','message:'||new.id,'آپارتمان‌یار','پیام جدیدی در آپارتمان‌یار دارید.')
  on conflict(user_id,dedupe_key) do nothing returning id into e;
  if e is not null then insert into public.notification_deliveries(event_id,device_id) select e,id from public.push_devices where user_id=c.resident_id and active on conflict do nothing; end if;
 end if;
 return new;
end $$;
create trigger notify_message after insert on public.messages for each row execute function public.queue_message_notification();

create function public.queue_workflow_notification() returns trigger language plpgsql security definer set search_path='' as $$
declare kind text;aud text;
begin
 if tg_op='UPDATE' and new.status is not distinct from old.status then return new; end if;
 kind:=case tg_table_name when 'maintenance_requests' then 'maintenance' when 'space_reservations' then 'reservation' when 'payment_receipts' then 'receipt' end;
 if tg_table_name='payment_receipts' and new.status='uploading' then return new;end if;
 aud:=case when tg_op='INSERT' or (tg_table_name='payment_receipts' and new.status='submitted') then 'staff' else 'unit' end;
 perform public.enqueue_building_notification(new.building_id,new.unit_id,kind,kind||':'||new.id||':'||new.status,aud);
 return new;
end $$;
create trigger notify_maintenance after insert or update of status on public.maintenance_requests for each row execute function public.queue_workflow_notification();
create trigger notify_booking after insert or update of status on public.space_reservations for each row execute function public.queue_workflow_notification();
create trigger notify_receipt after insert or update of status on public.payment_receipts for each row execute function public.queue_workflow_notification();

create function public.queue_due_notifications() returns void language plpgsql security definer set search_path='' as $$
declare today date:=(now() at time zone 'Asia/Tehran')::date;r record;
begin
 for r in select id,building_id,unit_id,responsibility from public.invoices where status not in ('draft','cancelled','paid') and due_on in (today+3,today,today-3) loop
  perform public.enqueue_building_notification(r.building_id,r.unit_id,'payment_due','payment_due:'||r.id||':'||today,'unit',r.responsibility);
 end loop;
 for r in select id,building_id from public.service_schedules where active and next_due_on in (today+7,today) loop
  perform public.enqueue_building_notification(r.building_id,null,'service_due','service_due:'||r.id||':'||today,'staff');
 end loop;
end $$;

-- Delivery workers can read only bounded batches. Recheck recipient membership
-- before delivery, so historical or moved-out members do not receive updates.
create function public.claim_notification_deliveries(p_limit integer default 20)
returns table(delivery_id uuid,platform text,endpoint text,subscription jsonb,title text,body text)
language plpgsql security definer set search_path='' as $$
begin
 update public.notification_deliveries d set status='cancelled',finished_at=now()
 where d.status in ('pending','processing') and not exists (
  select 1 from public.push_devices p join public.notification_events e on e.id=d.event_id
  where p.id=d.device_id and p.active and p.user_id=e.user_id
  and exists (
   select 1 from public.building_members m
   where m.building_id=e.building_id and m.user_id=e.user_id
   and (m.role='manager' or exists (
    select 1 from public.unit_residents c
    where c.building_id=e.building_id and c.user_id=e.user_id and (e.unit_id is null or c.unit_id=e.unit_id)
    and ((c.kind='owner' and m.role='owner') or (c.kind='tenant' and m.role='resident'))
    and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date)
    and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)
   ))
  )
 );
 update public.notification_deliveries set status='failed',finished_at=now() where status='processing' and locked_at<now()-interval '10 minutes' and attempts>=5;
 return query with batch as (
 select d.id from public.notification_deliveries d where (d.status='pending' or (d.status='processing' and d.locked_at<now()-interval '10 minutes')) and d.available_at<=now() and d.attempts<5
 order by d.available_at,d.id limit least(greatest(coalesce(p_limit,20),1),50) for update skip locked
 ), updated as (
 update public.notification_deliveries d set status='processing',locked_at=now(),attempts=d.attempts+1 from batch where d.id=batch.id returning d.*
 )
 select d.id,p.platform,p.endpoint,p.subscription,e.title,e.body from updated d join public.push_devices p on p.id=d.device_id join public.notification_events e on e.id=d.event_id;
end $$;

create function public.finish_notification_delivery(p_id uuid,p_success boolean,p_retry boolean,p_invalid boolean default false) returns void
language plpgsql security definer set search_path='' as $$
begin
 update public.notification_deliveries d set status=case when p_success then 'sent' when p_retry and d.attempts<5 then 'pending' else 'failed' end,
 available_at=case when p_retry then now()+interval '15 minutes' else d.available_at end,finished_at=case when p_success or not p_retry or d.attempts>=5 then now() else null end
 where d.id=p_id and d.status='processing';
 if p_invalid then update public.push_devices set active=false where id=(select d.device_id from public.notification_deliveries d where d.id=p_id);end if;
end $$;

create function public.notification_worker_config(p_worker_key text) returns jsonb
language plpgsql security definer set search_path='' as $$
declare cfg public.notification_config%rowtype;private_key text;
begin
 select * into cfg from public.notification_config where singleton;
 if coalesce(p_worker_key,'')='' or cfg.worker_key_hash='' or cfg.worker_key_hash<>encode(sha256(convert_to(p_worker_key,'UTF8')),'hex') then raise exception 'Not authorized';end if;
 execute 'select decrypted_secret from vault.decrypted_secrets where name=$1' into private_key using 'ideal_web_push_private';
 return jsonb_build_object('vapid_public_key',cfg.vapid_public_key,'vapid_private_key',private_key);
end $$;
revoke all on function public.queue_invoice_notification(),public.queue_announcement_notification(),public.queue_poll_notification(),public.queue_message_notification(),public.queue_workflow_notification(),public.queue_due_notifications(),public.claim_notification_deliveries(integer),public.finish_notification_delivery(uuid,boolean,boolean,boolean),public.notification_worker_config(text) from public,anon,authenticated;
do $$ begin
 if exists(select 1 from pg_roles where rolname='service_role') then
 execute 'grant execute on function public.claim_notification_deliveries(integer),public.finish_notification_delivery(uuid,boolean,boolean,boolean),public.notification_worker_config(text) to service_role';
 end if;
end $$;
