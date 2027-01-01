-- Image access is constrained to the conversation and verified sender.
insert into storage.buckets(id,name,public,file_size_limit,allowed_mime_types)
values('apartment-yar-message-images','apartment-yar-message-images',false,5242880,array['image/webp'])
on conflict(id) do nothing;
alter table public.messages add column attachment_path text;
create table public.message_image_uploads(
 id uuid primary key default gen_random_uuid(), building_id uuid not null, conversation_id uuid not null,
 message_id uuid not null unique references public.messages(id), sender_id uuid not null references auth.users(id),
 object_path text not null unique, completed_at timestamptz,
 foreign key(building_id,conversation_id) references public.conversations(building_id,id)
);
alter table public.message_image_uploads enable row level security;
revoke all on public.message_image_uploads from public,anon,authenticated;
grant select on public.message_image_uploads to authenticated;
create policy message_images_read on public.message_image_uploads for select to authenticated using(
 public.can_read_conversation(building_id,conversation_id) and (completed_at is not null or sender_id=auth.uid())
);
create policy message_image_storage_upload on storage.objects for insert to authenticated with check(
 bucket_id='apartment-yar-message-images' and exists(select 1 from public.message_image_uploads a where a.object_path=name and a.sender_id=auth.uid() and a.completed_at is null and public.can_read_conversation(a.building_id,a.conversation_id))
);
create policy message_image_storage_read on storage.objects for select to authenticated using(
 bucket_id='apartment-yar-message-images' and exists(select 1 from public.message_image_uploads a where a.object_path=name and a.completed_at is not null and public.can_read_conversation(a.building_id,a.conversation_id))
);
create function public.create_message_image_upload(b uuid,m uuid) returns text
language plpgsql security definer set search_path='' as $$
declare msg public.messages%rowtype; path text;
begin
 select * into msg from public.messages where id=m and building_id=b for update;
 if not found or msg.sender_id is distinct from auth.uid() or not public.can_read_conversation(b,msg.conversation_id) then raise exception 'Not authorized' using errcode='42501'; end if;
 if msg.attachment_path is not null then raise exception 'Message already has an image'; end if;
 select a.object_path into path from public.message_image_uploads a where a.message_id=m;
 if found then return path; end if;
 path:=b::text||'/'||msg.conversation_id::text||'/'||m::text||'.webp';
 insert into public.message_image_uploads(building_id,conversation_id,message_id,sender_id,object_path) values(b,msg.conversation_id,m,auth.uid(),path);
 return path;
end $$;
create function public.finish_message_image_upload(b uuid,m uuid) returns void
language plpgsql security definer set search_path='' as $$
declare a public.message_image_uploads%rowtype;
begin
 select * into a from public.message_image_uploads where message_id=m and building_id=b for update;
 if not found or a.sender_id is distinct from auth.uid() or not public.can_read_conversation(b,a.conversation_id) then raise exception 'Not authorized' using errcode='42501'; end if;
 if not exists(select 1 from storage.objects o where o.bucket_id='apartment-yar-message-images' and o.name=a.object_path) then raise exception 'Image not uploaded'; end if;
 update public.message_image_uploads set completed_at=now() where id=a.id;
 update public.messages set attachment_path=a.object_path where id=m and building_id=b;
end $$;
revoke all on function public.create_message_image_upload(uuid,uuid),public.finish_message_image_upload(uuid,uuid) from public,anon;
grant execute on function public.create_message_image_upload(uuid,uuid),public.finish_message_image_upload(uuid,uuid) to authenticated;
