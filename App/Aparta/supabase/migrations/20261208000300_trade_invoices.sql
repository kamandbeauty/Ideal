-- Commercial documents are distinct from cash settlement and unit charge invoices.
create table public.trade_invoices (
 id uuid primary key default gen_random_uuid(),
 building_id uuid not null references public.buildings(id),
 request_id uuid not null,
 kind text not null check(kind in ('purchase','sale')),
 document_no text not null check(length(btrim(document_no)) between 1 and 80),
 counterparty text not null check(length(btrim(counterparty)) between 1 and 200),
 issued_on date not null,
 lines jsonb not null,
 discount bigint not null default 0 check(discount>=0),
 total bigint not null check(total between 1 and 1000000000000),
 notes text not null default '' check(length(notes)<=1000),
 created_by uuid not null references auth.users(id),
 created_at timestamptz not null default now(),
 unique(building_id,request_id),unique(building_id,kind,document_no),unique(building_id,id)
);
alter table public.trade_invoices enable row level security;
revoke all on public.trade_invoices from public,anon,authenticated;
grant select on public.trade_invoices to authenticated;
create policy trade_invoice_read on public.trade_invoices for select to authenticated using(public.has_building_role(building_id,array['manager','accountant']::public.building_role[]));

create function public.create_trade_invoice(b uuid,request uuid,doc_kind text,doc_no text,party text,day date,items jsonb,rebate bigint,memo text)
returns uuid language plpgsql security definer set search_path='' as $$
declare line jsonb; qty bigint; price bigint; subtotal numeric:=0; row_id uuid; old public.trade_invoices%rowtype;
begin
 perform public.require_finance_manager(b);
 if request is null or doc_kind not in ('purchase','sale') or day is null or day>(now() at time zone 'Asia/Tehran')::date or day<'1900-01-01' or jsonb_typeof(items) is distinct from 'array' or rebate is null or rebate<0 then raise exception 'Invalid invoice';end if;
 if jsonb_array_length(items) not between 1 and 100 then raise exception 'Invalid invoice items';end if;
 for line in select value from jsonb_array_elements(items) loop
  if jsonb_typeof(line) is distinct from 'object' or length(btrim(coalesce(line->>'title',''))) not between 1 and 200 or coalesce(line->>'quantity','') !~ '^[0-9]{1,6}$' or coalesce(line->>'unit_price','') !~ '^[0-9]{1,13}$' then raise exception 'Invalid line';end if;
  qty:=(line->>'quantity')::bigint;price:=(line->>'unit_price')::bigint;
  if qty<1 or price<0 or price>1000000000000 then raise exception 'Invalid quantity or price';end if;
  subtotal:=subtotal+qty::numeric*price;
 end loop;
 if subtotal>1000000000000 or subtotal-rebate not between 1 and 1000000000000 then raise exception 'Invalid total';end if;
 perform pg_advisory_xact_lock(hashtextextended(b::text||request::text,22));
 select * into old from public.trade_invoices where building_id=b and request_id=request;
 if found then
  if (old.kind,old.document_no,old.counterparty,old.issued_on,old.lines,old.discount,old.notes) is distinct from (doc_kind,btrim(doc_no),btrim(party),day,items,rebate,coalesce(memo,'')) then raise exception 'Request already used';end if;
  return old.id;
 end if;
 insert into public.trade_invoices(building_id,request_id,kind,document_no,counterparty,issued_on,lines,discount,total,notes,created_by)
 values(b,request,doc_kind,btrim(doc_no),btrim(party),day,items,rebate,(subtotal-rebate)::bigint,coalesce(memo,''),auth.uid()) returning id into row_id;
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'create','trade_invoice',row_id,jsonb_build_object('kind',doc_kind,'total',subtotal-rebate));
 return row_id;
end $$;
revoke all on function public.create_trade_invoice(uuid,uuid,text,text,text,date,jsonb,bigint,text) from public,anon;
grant execute on function public.create_trade_invoice(uuid,uuid,text,text,text,date,jsonb,bigint,text) to authenticated;
