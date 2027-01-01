-- Account transfers are a paired, atomic movement between two building accounts.
-- Checks stay off the cash ledger until they are cleared.
alter table public.financial_transactions
 drop constraint if exists financial_transactions_transaction_type_check;
alter table public.financial_transactions
 add constraint financial_transactions_transaction_type_check
 check (transaction_type in ('receipt','expense','adjustment_in','adjustment_out','transfer_in','transfer_out'));

create table public.account_transfers (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null references public.buildings(id),
 source_account_id uuid not null,
 destination_account_id uuid not null,
 amount bigint not null check(amount between 1 and 1000000000000),
 transferred_on date not null,
 note text not null default '' check(length(note)<=1000),
 request_id uuid not null,
 created_by uuid not null references auth.users(id),
 created_at timestamptz not null default now(),
 unique(building_id,id),
 unique(building_id,request_id),
 check(source_account_id<>destination_account_id),
 foreign key(building_id,source_account_id) references public.accounts(building_id,id),
 foreign key(building_id,destination_account_id) references public.accounts(building_id,id)
);
alter table public.account_transfers enable row level security;
revoke all on public.account_transfers from public,anon,authenticated;
grant select on public.account_transfers to authenticated;
create policy account_transfers_staff_read on public.account_transfers for select to authenticated
 using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));

alter table public.checks
 add column direction text not null default 'received' check(direction in ('received','issued')),
 add column bank_name text not null default '' check(length(bank_name)<=120),
 add column responsibility text not null default 'resident' check(responsibility in ('owner','resident')),
 add column counterparty text not null default '' check(length(counterparty)<=120),
 add column note text not null default '' check(length(note)<=1000),
 add column request_id uuid not null default gen_random_uuid(),
 add column settled_payment_id uuid references public.payments(id),
 add column settled_expense_id uuid references public.expenses(id),
 add column cleared_on date,
 add column created_at timestamptz not null default now();
create unique index checks_building_request_id_idx on public.checks(building_id,request_id);
create index checks_building_status_due_idx on public.checks(building_id,status,due_on);

create function public.create_account_transfer(
 b uuid,source_account uuid,destination_account uuid,amount bigint,transferred_on date,note text,request_id uuid
) returns uuid language plpgsql security definer set search_path='' as $$
declare existing public.account_transfers%rowtype; transfer_id uuid; source_name text; destination_name text;
begin
 perform public.require_finance_manager(b);
 if request_id is null or amount is null or amount not between 1 and 1000000000000 or transferred_on is null
   or transferred_on<'1900-01-01'::date or transferred_on>(now() at time zone 'Asia/Tehran')::date
   or length(coalesce(note,''))>1000 or source_account is null or destination_account is null
   or source_account=destination_account then raise exception 'Invalid account transfer'; end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,12));
 select * into existing from public.account_transfers x where x.building_id=b and x.request_id=create_account_transfer.request_id;
 if found then
  if existing.source_account_id<>source_account or existing.destination_account_id<>destination_account
    or existing.amount<>amount or existing.transferred_on<>transferred_on or existing.note<>coalesce(btrim(note),'') then
   raise exception 'Request already used for another transfer';
  end if;
  return existing.id;
 end if;
 select a.name into source_name from public.accounts a where a.building_id=b and a.id=source_account;
 if not found then raise exception 'Source account not found'; end if;
 select a.name into destination_name from public.accounts a where a.building_id=b and a.id=destination_account;
 if not found then raise exception 'Destination account not found'; end if;
 transfer_id:=gen_random_uuid();
 insert into public.account_transfers(id,building_id,source_account_id,destination_account_id,amount,transferred_on,note,request_id,created_by)
 values(transfer_id,b,source_account,destination_account,amount,transferred_on,coalesce(btrim(note),''),request_id,auth.uid());
 insert into public.financial_transactions(building_id,account_id,transaction_type,amount,occurred_at,document_no,description,created_by,reference_type,reference_id)
 values(b,source_account,'transfer_out',amount,(transferred_on::timestamp+interval '12 hours') at time zone 'Asia/Tehran',
  'TRF-O-'||replace(transfer_id::text,'-',''),'انتقال به '||source_name,auth.uid(),'account_transfer_out',transfer_id);
 insert into public.financial_transactions(building_id,account_id,transaction_type,amount,occurred_at,document_no,description,created_by,reference_type,reference_id)
 values(b,destination_account,'transfer_in',amount,(transferred_on::timestamp+interval '12 hours') at time zone 'Asia/Tehran',
  'TRF-I-'||replace(transfer_id::text,'-',''),'انتقال از '||destination_name,auth.uid(),'account_transfer_in',transfer_id);
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'transfer','account_transfer',transfer_id,jsonb_build_object('source_account_id',source_account,'destination_account_id',destination_account,'amount',amount,'note',coalesce(btrim(note),'')));
 return transfer_id;
end $$;

create function public.create_managed_check(
 b uuid,direction text,check_number text,bank_name text,amount bigint,due_on date,account_id uuid,
 unit_id uuid,responsibility text,counterparty text,note text,request_id uuid
) returns uuid language plpgsql security definer set search_path='' as $$
declare existing public.checks%rowtype; check_id uuid;
begin
 perform public.require_finance_manager(b);
 if direction is null or direction not in ('received','issued') or request_id is null
   or length(btrim(coalesce(check_number,''))) not between 1 and 60
   or length(btrim(coalesce(bank_name,''))) not between 1 and 120
   or amount is null or amount not between 1 and 1000000000000 or due_on is null or due_on<'1900-01-01'::date
   or length(coalesce(note,''))>1000 then raise exception 'Invalid check'; end if;
 if not exists(select 1 from public.accounts a where a.building_id=b and a.id=account_id) then raise exception 'Invalid account'; end if;
 if direction='received' then
  if unit_id is null or responsibility is null or responsibility not in ('owner','resident')
    or not exists(select 1 from public.units u where u.building_id=b and u.id=unit_id) then raise exception 'Received check requires a valid unit and account role'; end if;
 else
  if unit_id is not null or length(btrim(coalesce(counterparty,''))) not between 1 and 120 then raise exception 'Issued check requires a payee'; end if;
 end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||':'||lower(btrim(bank_name))||':'||btrim(check_number),14));
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,13));
 select * into existing from public.checks x where x.building_id=b and x.request_id=create_managed_check.request_id;
 if found then
  if existing.direction<>direction or existing.number<>btrim(check_number) or existing.bank_name<>btrim(bank_name)
    or existing.amount<>amount or existing.due_on<>due_on or existing.account_id<>account_id
    or existing.unit_id is distinct from unit_id or existing.responsibility<>responsibility
    or existing.counterparty<>coalesce(btrim(counterparty),'') or existing.note<>coalesce(btrim(note),'') then
   raise exception 'Request already used for another check';
  end if;
  return existing.id;
 end if;
 if exists(select 1 from public.checks x where x.building_id=b and lower(x.bank_name)=lower(btrim(create_managed_check.bank_name)) and x.number=btrim(create_managed_check.check_number)) then
  raise exception 'A check with this bank and number already exists';
 end if;
 insert into public.checks(building_id,unit_id,account_id,number,amount,due_on,status,created_by,direction,bank_name,responsibility,counterparty,note,request_id)
 values(b,unit_id,account_id,btrim(check_number),amount,due_on,'pending',auth.uid(),direction,btrim(bank_name),
  case when direction='received' then responsibility else 'resident' end,coalesce(btrim(counterparty),''),coalesce(btrim(note),''),request_id)
 returning id into check_id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'record','check',check_id,jsonb_build_object('direction',direction,'amount',amount,'number',btrim(check_number),'due_on',due_on));
 return check_id;
end $$;

create function public.settle_managed_check(b uuid,check_id uuid,new_status text,cleared_on date default null)
returns uuid language plpgsql security definer set search_path='' as $$
declare item public.checks%rowtype; payment_id uuid; expense_id uuid; note_text text;
begin
 perform public.require_finance_manager(b);
 if new_status is null or new_status not in ('cleared','returned','cancelled') then raise exception 'Invalid check status'; end if;
 select * into item from public.checks c where c.building_id=b and c.id=check_id for update;
 if not found then raise exception 'Check not found'; end if;
 if item.status=new_status then return coalesce(item.settled_payment_id,item.settled_expense_id,item.id); end if;
 if item.status<>'pending' then raise exception 'Only pending checks can be settled'; end if;
 if new_status='cleared' then
  if cleared_on is null or cleared_on<'1900-01-01'::date or cleared_on>(now() at time zone 'Asia/Tehran')::date then raise exception 'Invalid clearing date'; end if;
  if item.direction='received' then
   note_text:=left('چک '||item.number||' · '||item.bank_name||case when item.note='' then '' else ' · '||item.note end,1000);
   payment_id:=public.record_payment_details(b,item.unit_id,item.account_id,item.amount,'bank_transfer',item.id,
    case when item.responsibility='owner' then 'owner' else 'resident' end,item.counterparty,note_text,cleared_on);
   update public.checks set status='cleared',cleared_on=settle_managed_check.cleared_on,settled_payment_id=payment_id where id=item.id;
  else
   note_text:=left('چک '||item.number||' · '||item.bank_name||' · گیرنده: '||item.counterparty||case when item.note='' then '' else ' · '||item.note end,1000);
   expense_id:=public.record_expense_details(b,item.account_id,'پرداخت چک به '||item.counterparty,item.amount,item.id,'other',note_text,cleared_on);
   update public.checks set status='cleared',cleared_on=settle_managed_check.cleared_on,settled_expense_id=expense_id where id=item.id;
  end if;
 else
  update public.checks set status=new_status where id=item.id;
 end if;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details)
 values(b,auth.uid(),'settle','check',item.id,jsonb_build_object('status',new_status,'cleared_on',cleared_on));
 return item.id;
end $$;

revoke all on function public.create_account_transfer(uuid,uuid,uuid,bigint,date,text,uuid) from public,anon;
revoke all on function public.create_managed_check(uuid,text,text,text,bigint,date,uuid,uuid,text,text,text,uuid) from public,anon;
revoke all on function public.settle_managed_check(uuid,uuid,text,date) from public,anon;
grant execute on function public.create_account_transfer(uuid,uuid,uuid,bigint,date,text,uuid) to authenticated;
grant execute on function public.create_managed_check(uuid,text,text,text,bigint,date,uuid,uuid,text,text,text,uuid) to authenticated;
grant execute on function public.settle_managed_check(uuid,uuid,text,date) to authenticated;
