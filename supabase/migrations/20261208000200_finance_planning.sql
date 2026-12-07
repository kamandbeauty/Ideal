-- Building-scoped budget and recurring templates. A recurring expense never
-- changes cash until an authorized manager confirms that it was actually paid.
create table public.building_budgets (
 building_id uuid not null references public.buildings(id),
 persian_year integer not null check(persian_year between 1278 and 1579),
 category text not null check(category in ('monthly','water','electricity','gas','cleaning','insurance','maintenance','other')),
 amount bigint not null check(amount between 0 and 1000000000000),
 updated_at timestamptz not null default now(),
 primary key(building_id,persian_year,category)
);
create table public.finance_templates (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null references public.buildings(id),
 kind text not null check(kind in ('charge','expense')),
 title text not null check(length(btrim(title)) between 1 and 105),
 category text not null check(category in ('monthly','water','electricity','gas','cleaning','insurance','maintenance','other')),
 amount bigint not null check(amount between 1 and 1000000000000),
 responsibility text not null default 'resident' check(responsibility in ('resident','owner')),
 method text not null default 'equal' check(method in ('equal','area','people','parking','storage')),
 account_id uuid,
 next_on date not null,
 due_days integer not null default 10 check(due_days between 0 and 28),
 active boolean not null default true,
 created_by uuid not null default auth.uid() references auth.users(id),
 created_at timestamptz not null default now(),
 unique(building_id,id),
 foreign key(building_id,account_id) references public.accounts(building_id,id),
 check((kind='expense' and account_id is not null) or (kind='charge' and account_id is null))
);
create table public.finance_template_runs (
 building_id uuid not null,
 template_id uuid not null,
 scheduled_on date not null,
 result_id uuid not null,
 created_by uuid not null default auth.uid() references auth.users(id),
 created_at timestamptz not null default now(),
 primary key(template_id,scheduled_on),
 foreign key(building_id,template_id) references public.finance_templates(building_id,id)
);
alter table public.building_budgets enable row level security;
alter table public.finance_templates enable row level security;
alter table public.finance_template_runs enable row level security;
revoke all on public.building_budgets,public.finance_templates,public.finance_template_runs from public,anon,authenticated;
grant select on public.building_budgets,public.finance_templates,public.finance_template_runs to authenticated;
grant insert(building_id,persian_year,category,amount),update(amount) on public.building_budgets to authenticated;
grant insert(building_id,kind,title,category,amount,responsibility,method,account_id,next_on,due_days),update(active) on public.finance_templates to authenticated;
create policy budgets_read on public.building_budgets for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));
create policy budgets_insert on public.building_budgets for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy budgets_update on public.building_budgets for update to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy templates_read on public.finance_templates for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));
create policy templates_insert on public.finance_templates for insert to authenticated with check(public.has_building_role(building_id,array['manager']::public.building_role[]) and created_by=auth.uid() and active);
create policy templates_update on public.finance_templates for update to authenticated using(public.has_building_role(building_id,array['manager']::public.building_role[])) with check(public.has_building_role(building_id,array['manager']::public.building_role[]));
create policy template_runs_read on public.finance_template_runs for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));

-- Run under the authenticated manager's identity and use the existing audited
-- accounting RPCs. The wrapper must lock and advance the protected schedule
-- atomically; clients cannot write the run log or next date directly.
create function public.run_finance_template(b uuid, template uuid, scheduled date, following date, paid_confirmed boolean default false)
returns uuid language plpgsql security definer set search_path='' as $$
declare t public.finance_templates%rowtype; result uuid; req uuid;
begin
 if auth.uid() is null or not public.has_building_role(b,array['manager']::public.building_role[]) then raise exception 'Manager required'; end if;
 select * into t from public.finance_templates where building_id=b and id=template for update;
 if not found then raise exception 'Template not found'; end if;
 select result_id into result from public.finance_template_runs where building_id=b and template_id=template and scheduled_on=scheduled;
 if found then return result; end if;
 if scheduled is null or not t.active or scheduled is distinct from t.next_on or scheduled>(now() at time zone 'Asia/Tehran')::date or following is null or following-scheduled not between 29 and 31 then raise exception 'Invalid or future schedule';end if;
 req:=gen_random_uuid();
 if t.kind='charge' then
  result:=public.create_detailed_charge_period(b,t.title||' - '||scheduled::text,scheduled,scheduled+t.due_days,jsonb_build_array(jsonb_build_object('title',t.title,'category',t.category,'note','شارژ ماهانه تکرارشونده','responsibility',t.responsibility,'method',t.method,'amount',t.amount,'units',null)),req);
 else
  if paid_confirmed is distinct from true then raise exception 'Confirm actual payment first'; end if;
  result:=public.record_expense_details(b,t.account_id,t.title,t.amount,req,t.category,'هزینه تکرارشونده',scheduled);
 end if;
 insert into public.finance_template_runs(building_id,template_id,scheduled_on,result_id) values(b,template,scheduled,result);
 update public.finance_templates set next_on=following where building_id=b and id=template;
 return result;
end $$;
revoke all on function public.run_finance_template(uuid,uuid,date,date,boolean) from public,anon,authenticated;
grant execute on function public.run_finance_template(uuid,uuid,date,date,boolean) to authenticated;
