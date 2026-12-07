create or replace function public.app_admin_backup_inventory()
returns table(archive_name text,part_count bigint,total_bytes bigint,last_part_at timestamptz)
language plpgsql stable security definer set search_path='' as $$
begin
 if not public.is_app_admin() then raise exception 'Not authorized' using errcode='42501'; end if;
 return query
 select regexp_replace(o.name,'\.part[0-9]{4}$',''),count(*),
  coalesce(sum(case when (o.metadata->>'size') ~ '^[0-9]+$' then (o.metadata->>'size')::bigint else 0 end),0),
  max(o.created_at)
 from storage.objects o
 where o.bucket_id='apartment-yar-db-backups' and o.name ~ '\.tar\.gz\.gpg\.part[0-9]{4}$'
   and (o.name !~ '[.]v2[.]tar[.]gz[.]gpg[.]part[0-9]{4}$' or exists (
    select 1 from storage.objects marker
    where marker.bucket_id=o.bucket_id
     and marker.name=regexp_replace(o.name,'[.]part[0-9]{4}$','.manifest')
   ))
 group by regexp_replace(o.name,'\.part[0-9]{4}$','')
 order by max(o.created_at) desc limit 20;
end $$;
