-- Fictional, read-only demonstration catalog. It is intentionally separate from
-- authenticated operating buildings and never uses real user IDs or phone numbers.
create table public.demo_buildings(
 id uuid primary key default gen_random_uuid(),
 code text not null unique, name text not null, address text not null,
 opening_cash bigint not null check(opening_cash>=0)
);
create table public.demo_units(
 id uuid primary key default gen_random_uuid(), building_id uuid not null references public.demo_buildings(id),
 number text not null, floor integer not null, area integer not null, occupants integer not null,
 parking integer not null, storage integer not null, owner_label text not null, tenant_label text not null,
 unique(building_id,id),unique(building_id,number)
);
create table public.demo_records(
 id uuid primary key default gen_random_uuid(), building_id uuid not null references public.demo_buildings(id),
 unit_id uuid, section text not null, title text not null, detail text not null default '',
 amount bigint, status text not null default '', happened_on date not null default current_date,
 audience text not null default 'manager' check(audience in ('manager','all','unit')),
 responsibility text check(responsibility in ('owner','resident')),
 sort_order integer not null default 0,
 foreign key(building_id,unit_id) references public.demo_units(building_id,id),
 check(audience<>'unit' or unit_id is not null)
);
alter table public.demo_buildings enable row level security;
alter table public.demo_units enable row level security;
alter table public.demo_records enable row level security;
revoke all on public.demo_buildings,public.demo_units,public.demo_records from public,anon,authenticated;
create index demo_records_lookup on public.demo_records(building_id,section,unit_id);

insert into public.demo_buildings(id,code,name,address,opening_cash) values
 ('d0000000-0000-4000-8000-000000000001','DEMO-A','مجتمع آفتاب (دمو)','نشانی ساختگی · تهران',12500000),
 ('d0000000-0000-4000-8000-000000000002','DEMO-B','مجتمع باران (دمو)','نشانی ساختگی · اصفهان',18300000);
insert into public.demo_units(building_id,number,floor,area,occupants,parking,storage,owner_label,tenant_label)
select b.id, s.n::text, ((s.n-1)/2)+1, 58+12*s.n+case when b.code='DEMO-B' then 6 else 0 end,
 1+s.n%4,case when s.n=5 then 2 else 1 end,1,'مالک نمونه '||s.n,'مستأجر نمونه '||s.n
from public.demo_buildings b cross join generate_series(1,5) s(n);

-- A matched financial scenario: each unit has a resident bill plus an owner bill;
-- two units have fully paid the resident share and the others have partially paid.
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience,responsibility,sort_order)
select u.building_id,u.id,'invoices','شارژ ماه جاری · واحد '||u.number,
 'حساب ساکن؛ هزینه نظافت، آب و برق مشترک',500000+u.area*2500,
 case when u.number in ('1','2') then 'پرداخت شده' else 'بدهکار' end,'unit','resident',u.number::integer
from public.demo_units u
union all
select u.building_id,u.id,'invoices','سهم مالک · واحد '||u.number,'بیمه و تعمیرات اساسی',
 200000+u.area*1000,'صادر شده','unit','owner',u.number::integer
from public.demo_units u;
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience,responsibility,sort_order)
select u.building_id,u.id,'payments','دریافت شارژ · واحد '||u.number,'واریز بانکی نمونه',
 case when u.number in ('1','2') then 500000+u.area*2500 else 150000 end,'ثبت شده','unit','resident',u.number::integer
from public.demo_units u;
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience,responsibility,sort_order)
select u.building_id,u.id,'balances','مانده مستأجر · واحد '||u.number,'مانده صورتحساب‌های دوره',
 case when u.number in ('1','2') then 0 else 350000+u.area*2500 end,'حساب فعال','unit','resident',u.number::integer
from public.demo_units u
union all
select u.building_id,u.id,'balances','مانده مالک · واحد '||u.number,'سهم تعمیرات و بیمه',200000+u.area*1000,'حساب فعال','unit','owner',u.number::integer
from public.demo_units u;
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience,responsibility)
select u.building_id,u.id,'receipts','اعلام واریزی · واحد '||u.number,'شماره پیگیری ساختگی؛ بدون اطلاعات بانکی واقعی',
 150000,'در انتظار بررسی','unit','resident' from public.demo_units u where u.number='3';
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience,responsibility)
select u.building_id,u.id,'checks','چک نمونه · واحد '||u.number,'چک دریافتنی ساختگی برای تمرین',950000,'در انتظار وصول','manager','resident' from public.demo_units u where u.number='4';
insert into public.demo_records(building_id,unit_id,section,title,detail,status,audience)
select u.building_id,u.id,'messages','گفتگوی خصوصی نمونه · واحد '||u.number,
 'متن ساختگی: سلام، لطفاً زمان سرویس آسانسور را اعلام کنید.','پاسخ داده شده','unit' from public.demo_units u;
insert into public.demo_records(building_id,unit_id,section,title,detail,status,audience)
select u.building_id,u.id,'repairs','درخواست بررسی شیر آب · واحد '||u.number,'درخواست تعمیر آزمایشی','در حال بررسی','unit' from public.demo_units u where u.number in ('2','4');
insert into public.demo_records(building_id,unit_id,section,title,detail,amount,status,audience)
select u.building_id,u.id,'reservations','رزرو سالن · واحد '||u.number,'شنبه، ساعت ۱۸ تا ۲۰؛ پرداخت مستقیم مدیر',250000,'تأیید شده','unit' from public.demo_units u where u.number='1';
-- All section totals and records use only the fictional catalog.
insert into public.demo_records(building_id,section,title,detail,amount,status,audience,sort_order)
select b.id,v.section,v.title,v.detail,case when b.code='DEMO-B' and v.section='funds' and v.rank=2 then v.amount+5800000 when b.code='DEMO-B' and v.section='expenses' then v.amount+120000 else v.amount end,v.status,v.audience,v.rank
from public.demo_buildings b cross join (values
 ('funds','صندوق نقدی','مانده افتتاحیه نمونه',3500000::bigint,'فعال','manager',1),
 ('funds','حساب بانکی ساختمان','حساب بانکی غیرواقعی',9000000::bigint,'فعال','manager',2),
 ('expenses','نظافت مشاعات','هزینه ماه جاری',1800000::bigint,'ثبت شده','manager',1),
 ('expenses','قبض آب مشترک','هزینه خدمات',820000::bigint,'ثبت شده','manager',2),
 ('expenses','سرویس آسانسور','هزینه تعمیرات دوره‌ای',1250000::bigint,'ثبت شده','manager',3),
 ('expenses','بیمه ساختمان','سهم مالکین',1000000::bigint,'ثبت شده','manager',4),
 ('transfers','انتقال بین صندوق‌ها','از صندوق نقدی به حساب بانکی',500000::bigint,'انجام شد','manager',1),
 ('charges','شارژ ماه جاری','تقسیم بر اساس متراژ؛ پنج واحد',null::bigint,'صادر شده','manager',1),
 ('charges','شارژ دوره بعد','در حال آماده‌سازی ریز هزینه‌ها',null::bigint,'پیش‌نویس','manager',2),
 ('announcements','اطلاعیه سرویس آسانسور','سرویس دوره‌ای روز شنبه انجام می‌شود.',null::bigint,'منتشر شده','all',1),
 ('announcements','جلسه ساختمان','جلسه ماهانه در سالن اجتماعات برگزار می‌شود.',null::bigint,'منتشر شده','all',2),
 ('polls','انتخاب ساعت نظافت','گزینه‌ها: صبح ۳ رأی، عصر ۲ رأی؛ نتیجه تجمیعی',null::bigint,'نتیجه منتشر شده','all',1),
 ('polls','نوسازی ورودی','گزینه‌ها: موافق / مخالف / نیاز به بررسی',null::bigint,'باز','all',2),
 ('rules','ساعت سکوت','از ساعت ۲۲ تا ۷ از ایجاد سر و صدا خودداری شود.',null::bigint,'فعال','all',1),
 ('rules','پاکیزگی مشاعات','از انباشت وسایل در راهروها خودداری شود.',null::bigint,'فعال','all',2),
 ('spaces','سالن اجتماعات','ظرفیت ۲۰ نفر؛ رزرو با هماهنگی مدیر',250000::bigint,'قابل رزرو','all',1),
 ('spaces','بام سبز','فضای مشترک ساکنین',0::bigint,'فعال','all',2),
 ('assets','آسانسور اصلی','گارانتی و سرویس دوره‌ای',null::bigint,'فعال','manager',1),
 ('assets','پمپ آب','سرویس فصلی',null::bigint,'فعال','manager',2),
 ('contractors','پیمانکار نمونه آسانسور','اطلاعات کاملاً ساختگی',null::bigint,'فعال','manager',1),
 ('services','سرویس آسانسور','دوره ۳۰ روزه؛ موعد هفته آینده',null::bigint,'در انتظار','manager',1),
 ('services','بازدید پمپ آب','دوره ۹۰ روزه',null::bigint,'برنامه‌ریزی شده','manager',2),
 ('staff','مدیر نمونه','حساب نمایشی، بدون شماره تماس واقعی',null::bigint,'فعال','manager',1),
 ('staff','حسابدار نمونه','حساب نمایشی، دسترسی مالی',null::bigint,'فعال','manager',2),
 ('reports','گزارش ماهانه','صورتحساب، پرداخت، مانده و گردش صندوق',null::bigint,'آماده','manager',1)
) v(section,title,detail,amount,status,audience,rank);

create function public.list_demo_buildings() returns jsonb
language sql stable security definer set search_path='' as $$
 select coalesce(jsonb_agg(jsonb_build_object('id',b.id,'code',b.code,'name',b.name,'units',
   (select coalesce(jsonb_agg(jsonb_build_object('id',u.id,'number',u.number) order by u.number),'[]'::jsonb) from public.demo_units u where u.building_id=b.id)) order by b.code),'[]'::jsonb)
 from public.demo_buildings b;
$$;
create function public.read_demo_building(b uuid, demo_role text, u uuid default null) returns jsonb
language plpgsql stable security definer set search_path='' as $$
declare result jsonb;
begin
 if demo_role not in ('manager','owner','resident') or demo_role is null then raise exception 'Invalid demo role'; end if;
 if demo_role<>'manager' and (u is null or not exists(select 1 from public.demo_units d where d.building_id=b and d.id=u)) then raise exception 'Select a demo unit'; end if;
 select jsonb_build_object('demo',true,'role',demo_role,
 'building',jsonb_build_object('id',d.id,'code',d.code,'name',d.name,'address',d.address,'opening_cash',case when demo_role='manager' then d.opening_cash else null end),
 'units',(select coalesce(jsonb_agg(to_jsonb(x) order by x.number),'[]'::jsonb) from public.demo_units x where x.building_id=b and (demo_role='manager' or x.id=u)),
 'records',(select coalesce(jsonb_agg(to_jsonb(r) order by r.section,r.sort_order,r.id),'[]'::jsonb) from public.demo_records r where r.building_id=b
 and (demo_role='manager' or r.audience='all' or (r.audience='unit' and r.unit_id=u and (r.responsibility is null or r.responsibility=demo_role)))))
 into result from public.demo_buildings d where d.id=b;
 if result is null then raise exception 'Demo not found'; end if;
 return result;
end $$;
revoke all on function public.list_demo_buildings(),public.read_demo_building(uuid,text,uuid) from public;
grant execute on function public.list_demo_buildings(),public.read_demo_building(uuid,text,uuid) to anon,authenticated;
