-- Non-unit income is a real cash receipt, not a resident payment.
create function public.record_other_income(b uuid,a uuid,title text,amount bigint,request_id uuid,payer text,note text,income_on date)
returns uuid language plpgsql security definer set search_path='' as $$
declare old public.financial_transactions%rowtype; entry uuid; payload jsonb; stamp timestamptz;
begin
 perform public.require_finance_manager(b);
 if request_id is null or amount is null or amount not between 1 and 1000000000000 or length(btrim(coalesce(title,''))) not between 1 and 200 or length(btrim(coalesce(payer,''))) not between 1 and 120 or length(coalesce(note,''))>1000 or income_on is null or income_on<'1900-01-01' or income_on>(now() at time zone 'Asia/Tehran')::date then raise exception 'Invalid income';end if;
 if not exists(select 1 from public.accounts where building_id=b and id=a) then raise exception 'Invalid account';end if;
 payload:=jsonb_build_object('kind','other_income','payer_name',btrim(payer),'note',coalesce(note,''),'date',income_on);
 perform pg_advisory_xact_lock(hashtextextended(b::text||request_id::text,2));
 select * into old from public.financial_transactions where building_id=b and reference_type='other_income' and reference_id=request_id;
 if found then
  if old.account_id<>a or old.amount<>amount or old.description<>btrim(title) or old.entry_details is distinct from payload then raise exception 'Request already used';end if;
  return old.id;
 end if;
 entry:=gen_random_uuid();stamp:=case when income_on=(now() at time zone 'Asia/Tehran')::date then now() else (income_on::timestamp+interval '12 hours') at time zone 'Asia/Tehran' end;
 insert into public.financial_transactions(id,building_id,account_id,transaction_type,amount,document_no,description,created_by,reference_type,reference_id,occurred_at,entry_details)
 values(entry,b,a,'receipt',amount,'INC-'||replace(entry::text,'-',''),btrim(title),auth.uid(),'other_income',request_id,stamp,payload);
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'record','other_income',entry,jsonb_build_object('amount',amount));
 return entry;
end $$;
create function public.reverse_other_income(b uuid,transaction_id uuid,reason text) returns uuid language plpgsql security definer set search_path='' as $$
declare old public.financial_transactions%rowtype; correction uuid;
begin
 perform public.require_finance_manager(b);
 if length(btrim(coalesce(reason,''))) not between 1 and 500 then raise exception 'Reason required';end if;
 select * into old from public.financial_transactions where building_id=b and id=transaction_id and reference_type='other_income' for update;
 if not found then raise exception 'Income not found';end if;
 select id into correction from public.financial_transactions where reverses_id=old.id;
 if found then return correction;end if;
 correction:=gen_random_uuid();
 insert into public.financial_transactions(id,building_id,account_id,transaction_type,amount,document_no,description,created_by,reference_type,reference_id,reverses_id)
 values(correction,b,old.account_id,'adjustment_out',old.amount,'ADJ-'||replace(correction::text,'-',''),btrim(reason),auth.uid(),'other_income_reversal',old.id,old.id);
 insert into public.audit_logs(building_id,actor_id,action,entity_type,entity_id,details) values(b,auth.uid(),'reverse','other_income',old.id,jsonb_build_object('correction_id',correction,'reason',reason));
 return correction;
end $$;
revoke all on function public.record_other_income(uuid,uuid,text,bigint,uuid,text,text,date),public.reverse_other_income(uuid,uuid,text) from public,anon;
grant execute on function public.record_other_income(uuid,uuid,text,bigint,uuid,text,text,date),public.reverse_other_income(uuid,uuid,text) to authenticated;
