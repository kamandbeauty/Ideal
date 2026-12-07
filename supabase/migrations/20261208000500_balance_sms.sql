-- Opt-in is tied to the active linked contact and cannot be changed by managers.
create table public.balance_sms_preferences(
 contact_id uuid primary key references public.unit_residents(id),
 user_id uuid not null references auth.users(id),enabled boolean not null default false,
 changed_at timestamptz not null default now()
);
create table public.balance_sms_jobs(
 id uuid primary key default gen_random_uuid(),building_id uuid not null references public.buildings(id),
 contact_id uuid not null references public.unit_residents(id),unit_id uuid not null,
 user_id uuid not null references auth.users(id),responsibility text not null check(responsibility in ('owner','resident')),
 ledger_epoch integer not null,phone text not null check(phone~'^989[0-9]{9}$'),net_debt bigint not null check(net_debt<>0),
 summary text not null,queued_on date not null default ((now() at time zone 'Asia/Tehran')::date),
 status text not null default 'queued' check(status in ('queued','sending','sent','failed','cancelled','unknown')),
 created_by uuid not null references auth.users(id),created_at timestamptz not null default now(),claimed_at timestamptz,finished_at timestamptz,
 provider_id text,unique(contact_id,queued_on),
 foreign key(building_id,unit_id) references public.units(building_id,id)
);
alter table public.balance_sms_preferences enable row level security;
alter table public.balance_sms_jobs enable row level security;
revoke all on public.balance_sms_preferences,public.balance_sms_jobs from public,anon,authenticated;
grant select(contact_id,user_id,enabled,changed_at) on public.balance_sms_preferences to authenticated;
grant select(id,building_id,contact_id,unit_id,responsibility,net_debt,queued_on,status,created_at,finished_at) on public.balance_sms_jobs to authenticated;
create policy sms_preferences_self on public.balance_sms_preferences for select to authenticated using(user_id=auth.uid());
create policy sms_jobs_manager on public.balance_sms_jobs for select to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[]));

create function public.set_balance_sms_preference(b uuid,u uuid,target_role text,allow_sms boolean) returns boolean language plpgsql security definer set search_path='' as $$
begin
 if auth.uid() is null or target_role not in ('owner','resident') or allow_sms is null or not public.has_unit_finance_role(b,u,target_role) then raise exception 'Not authorized';end if;
 insert into public.balance_sms_preferences(contact_id,user_id,enabled)
 select c.id,auth.uid(),allow_sms from public.unit_residents c
 where c.building_id=b and c.unit_id=u and c.user_id=auth.uid() and c.kind=case when target_role='owner' then 'owner' else 'tenant' end
 and c.ledger_epoch=public.current_ledger_epoch(b,u,target_role)
 and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date) and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)
 on conflict(contact_id) do update set user_id=excluded.user_id,enabled=excluded.enabled,changed_at=now();
 if not found then raise exception 'Active contact not found';end if;
 return allow_sms;
end $$;
create function public.get_balance_sms_preference(b uuid,u uuid,target_role text) returns boolean language sql stable security definer set search_path='' as $$
 select exists(select 1 from public.balance_sms_preferences p join public.unit_residents c on c.id=p.contact_id
 where p.user_id=auth.uid() and c.user_id=auth.uid() and c.building_id=b and c.unit_id=u and p.enabled
 and c.kind=case when target_role='owner' then 'owner' else 'tenant' end and target_role in ('owner','resident')
 and public.ledger_contact_active(b,u,target_role,c.ledger_epoch));
$$;

-- Private helper: direct execution is revoked. Do not rely on the client to supply phone or balance.
create function public.balance_sms_candidates_internal(b uuid)
returns table(contact_id uuid,unit_id uuid,user_id uuid,unit_number text,role_name text,epoch integer,phone text,net_debt bigint,summary text)
language sql stable security definer set search_path='' as $$
 select c.id,c.unit_id,c.user_id,u.number,r.role,c.ledger_epoch,regexp_replace(au.phone,'^\+',''),
 d.total-cr.total,
 left(regexp_replace(bl.name,'[;[:cntrl:]]',' ','g'),40)||'، واحد '||left(regexp_replace(u.number,'[;[:cntrl:]]',' ','g'),20)||'، حساب '||case r.role when 'owner' then 'مالک' else 'ساکن' end||'، '||case when d.total-cr.total>0 then 'بدهی ' else 'بستانکاری ' end||abs(d.total-cr.total)::text||' تومان'
 from public.unit_residents c join public.balance_sms_preferences pref on pref.contact_id=c.id and pref.user_id=c.user_id and pref.enabled
 join public.units u on u.id=c.unit_id and u.building_id=c.building_id
 join public.buildings bl on bl.id=c.building_id
 join auth.users au on au.id=c.user_id and au.phone_confirmed_at is not null and au.phone~'^\+?989[0-9]{9}$'
 cross join lateral (select case c.kind when 'owner' then 'owner' else 'resident' end role) r
 cross join lateral (select coalesce(sum(i.principal-i.discount+i.penalty-i.paid_amount),0)::bigint total from public.invoices i where i.building_id=b and i.unit_id=c.unit_id and i.responsibility=r.role and i.ledger_epoch=c.ledger_epoch and i.status not in ('draft','cancelled')) d
 cross join lateral (select coalesce(sum(public.payment_unallocated_credit(p.id)),0)::bigint total from public.payments p where p.building_id=b and p.unit_id=c.unit_id and p.responsibility=r.role and p.ledger_epoch=c.ledger_epoch) cr
 where c.building_id=b and c.kind in ('owner','tenant') and c.ledger_epoch=public.current_ledger_epoch(b,c.unit_id,r.role)
 and exists(select 1 from public.building_members m where m.building_id=b and m.user_id=c.user_id and m.role::text=r.role)
 and (c.starts_on is null or c.starts_on<=(now() at time zone 'Asia/Tehran')::date)
 and (c.ends_on is null or c.ends_on>=(now() at time zone 'Asia/Tehran')::date)
 and d.total<>cr.total;
$$;
create function public.preview_balance_sms(b uuid)
returns table(contact_id uuid,unit_number text,responsibility text,masked_phone text,net_debt bigint,message text,queued_today boolean)
language plpgsql stable security definer set search_path='' as $$
begin
 perform public.require_finance_manager(b);
 return query select c.contact_id,c.unit_number,c.role_name,left(c.phone,4)||'****'||right(c.phone,3),c.net_debt,c.summary,
 exists(select 1 from public.balance_sms_jobs j where j.contact_id=c.contact_id and j.queued_on=(now() at time zone 'Asia/Tehran')::date)
 from public.balance_sms_candidates_internal(b) c order by c.unit_number,c.role_name,c.contact_id;
end $$;
create function public.queue_balance_sms(b uuid,contacts uuid[]) returns integer language plpgsql security definer set search_path='' as $$
declare n integer;
begin
 perform public.require_finance_manager(b);
 if contacts is null or cardinality(contacts) not between 1 and 200 or array_position(contacts,null) is not null then raise exception 'Invalid selection';end if;
 insert into public.balance_sms_jobs(building_id,contact_id,unit_id,user_id,responsibility,ledger_epoch,phone,net_debt,summary,created_by)
 select b,c.contact_id,c.unit_id,c.user_id,c.role_name,c.epoch,c.phone,c.net_debt,c.summary,auth.uid()
 from public.balance_sms_candidates_internal(b) c where c.contact_id=any(contacts)
 on conflict(contact_id,queued_on) do nothing;
 get diagnostics n=row_count;return n;
end $$;
create function public.claim_balance_sms(p_limit integer default 10)
returns table(job_id uuid,phone text,summary text) language plpgsql security definer set search_path='' as $$
begin
 -- A lost response from the provider must not cause another SMS. Mark ambiguous claims unknown.
 update public.balance_sms_jobs j set status='unknown',finished_at=now() where j.status='sending' and j.claimed_at<now()-interval '10 minutes';
 update public.balance_sms_jobs j set status='cancelled',finished_at=now() where j.status='queued' and (j.created_at<now()-interval '1 day' or not exists(
 select 1 from public.balance_sms_candidates_internal(j.building_id) c where c.contact_id=j.contact_id and c.user_id=j.user_id and c.epoch=j.ledger_epoch and c.phone=j.phone and c.net_debt=j.net_debt));
 return query with batch as (select j.id from public.balance_sms_jobs j where j.status='queued' order by j.created_at,j.id limit greatest(1,least(p_limit,20)) for update skip locked),
 claimed as (update public.balance_sms_jobs j set status='sending',claimed_at=now() from batch where j.id=batch.id returning j.id,j.phone,j.summary)
 select c.id,c.phone,c.summary from claimed c;
end $$;
create function public.finish_balance_sms(p_id uuid,p_status text,p_provider text default null) returns void language plpgsql security definer set search_path='' as $$
begin
 if p_status not in ('sent','failed','unknown') then raise exception 'Invalid result';end if;
 update public.balance_sms_jobs set status=p_status,provider_id=left(p_provider,80),finished_at=now() where id=p_id and status='sending';
end $$;
revoke all on function public.balance_sms_candidates_internal(uuid),public.claim_balance_sms(integer),public.finish_balance_sms(uuid,text,text) from public,anon,authenticated;
revoke all on function public.set_balance_sms_preference(uuid,uuid,text,boolean),public.get_balance_sms_preference(uuid,uuid,text),public.preview_balance_sms(uuid),public.queue_balance_sms(uuid,uuid[]) from public,anon;
grant execute on function public.set_balance_sms_preference(uuid,uuid,text,boolean),public.get_balance_sms_preference(uuid,uuid,text),public.preview_balance_sms(uuid),public.queue_balance_sms(uuid,uuid[]) to authenticated;
do $$ begin if exists(select 1 from pg_roles where rolname='service_role') then
 execute 'grant execute on function public.claim_balance_sms(integer),public.finish_balance_sms(uuid,text,text) to service_role';
end if;end $$;
