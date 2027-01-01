import {closeSync,createReadStream,openSync} from 'node:fs';
import {mkdtemp, mkdir, readFile, readdir, rm, stat, writeFile} from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import {spawn} from 'node:child_process';
import {createHash} from 'node:crypto';

const backupBucket='apartment-yar-db-backups';
const buckets=['apartment-yar-receipts','apartment-yar-payment-documents','apartment-yar-message-images'];
const required=(name)=>{const value=process.env[name];if(!value)throw new Error(`Missing required environment variable: ${name}`);return value};
const run=(command,args,options={})=>new Promise((resolve,reject)=>{const child=spawn(command,args,{stdio:['ignore','inherit','inherit'],...options});child.on('error',reject);child.on('exit',code=>code===0?resolve():reject(new Error(`${command} exited with code ${code}`)))});
function storageUrl(base,bucket,object=''){const suffix=object?'/'+object.split('/').map(encodeURIComponent).join('/') :'';return `${base.replace(/\/$/,'')}/storage/v1/object/${bucket}${suffix}`}
async function api(base,key,url,options={}){const response=await fetch(url,{...options,headers:{apikey:key,authorization:`Bearer ${key}`,...options.headers}});if(!response.ok)throw new Error(`Supabase Storage request failed (${response.status})`);return response}
function projectRef(endpoint,dbUrl){
 const apiUrl=new URL(endpoint), database=new URL(dbUrl);
 const match=/^([a-z0-9]{20})[.]supabase[.]co$/.exec(apiUrl.hostname);
 if(apiUrl.protocol!=='https:'||apiUrl.pathname!=='/'||!match)throw new Error('Expected the HTTPS Supabase project URL.');
 const ref=match[1];
 const direct=database.hostname===`db.${ref}.supabase.co`;
 const pooler=database.hostname.endsWith('.pooler.supabase.com')&&decodeURIComponent(database.username)===`postgres.${ref}`;
 if(!['postgres:','postgresql:'].includes(database.protocol)||!direct&&!pooler)throw new Error('Database connection must belong to the configured Supabase project.');
 return ref;
}
async function archiveDigest(file){
 const hash=createHash('sha256');for await(const chunk of createReadStream(file))hash.update(chunk);
 return hash.digest('hex');
}
async function putBackup(base,key,name,file){
 const {size}=await stat(file);
 await api(base,key,storageUrl(base,backupBucket,name),{
  method:'POST',duplex:'half',headers:{'content-type':'application/octet-stream','content-length':String(size),'x-upsert':'false'},
  body:createReadStream(file),
 });
 return size;
}
async function verifyEmptyRecovery(dbUrl){
 await run('docker',['run','--rm','postgres:17-alpine','psql',`--dbname=${dbUrl}`,'--no-psqlrc','--set','ON_ERROR_STOP=1','--command',
  `DO $$ BEGIN IF to_regclass('public.buildings') IS NOT NULL OR to_regclass('public.profiles') IS NOT NULL OR EXISTS (SELECT 1 FROM auth.users) OR EXISTS (SELECT 1 FROM storage.objects) THEN RAISE EXCEPTION 'Recovery database must be empty'; END IF; END $$;`]);
}
async function listObjects(base,key,bucket,prefix=''){
 const entries=[];for(let offset=0;;offset+=1000){const response=await api(base,key,`${base.replace(/\/$/,'')}/storage/v1/object/list/${bucket}`,{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({prefix,limit:1000,offset,sortBy:{column:'name',order:'asc'}})});const page=await response.json();entries.push(...page);if(page.length<1000)break}
 const files=[];
 for(const entry of entries){const name=prefix?`${prefix}/${entry.name}`:entry.name;if(entry.id===null)files.push(...await listObjects(base,key,bucket,name));else files.push(name)}
 return files;
}
async function downloadBuckets(root,base,key){
 for(const bucket of buckets){for(const object of await listObjects(base,key,bucket)){const response=await api(base,key,storageUrl(base,bucket,object));const target=path.join(root,'objects',bucket,...object.split('/'));await mkdir(path.dirname(target),{recursive:true});await writeFile(target,Buffer.from(await response.arrayBuffer()),{mode:0o600})}}
}
function imageMime(body){if(body.length>=12&&body.toString('ascii',0,4)==='RIFF'&&body.toString('ascii',8,12)==='WEBP')return 'image/webp';if(body[0]===255&&body[1]===216)return 'image/jpeg';if(body.subarray(0,8).equals(Buffer.from([137,80,78,71,13,10,26,10])))return 'image/png';throw new Error('Unsupported image in backup')}
async function uploadBuckets(root,base,key){
 const objectRoot=path.join(root,'objects');
 for(const bucket of buckets){const folder=path.join(objectRoot,bucket);let entries=[];try{entries=await readdir(folder,{withFileTypes:true,recursive:true})}catch{continue}
  for(const entry of entries){if(!entry.isFile())continue;const object=entry.parentPath?path.relative(folder,path.join(entry.parentPath,entry.name)):entry.name;const body=await readFile(path.join(folder,object));await api(base,key,storageUrl(base,bucket,object),{method:'POST',headers:{'content-type':imageMime(body),'x-upsert':'true'},body})}
 }
}
async function ensureRecoveryBuckets(base,key){
 const existing=await (await api(base,key,`${base.replace(/\/$/,'')}/storage/v1/bucket`)).json();
 for(const id of buckets){if(existing.some(bucket=>bucket.id===id))continue;await api(base,key,`${base.replace(/\/$/,'')}/storage/v1/bucket`,{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({id,name:id,public:false,file_size_limit:5242880,allowed_mime_types:['image/jpeg','image/png','image/webp']})})}
}
async function encryptedArchive(root,passphrase){
 const passFile=path.join(root,'.passphrase');await writeFile(passFile,passphrase,{mode:0o600});
 const archive=path.join(root,'backup.tar.gz'),encrypted=`${archive}.gpg`;
 await run('tar',['-czf',archive,'-C',root,'schema.sql','data.sql','auth-data.sql','objects']);
 await run('gpg',['--batch','--yes','--pinentry-mode','loopback','--passphrase-file',passFile,'--symmetric','--cipher-algo','AES256','--output',encrypted,archive]);
 await rm(passFile,{force:true});await rm(archive,{force:true});return encrypted;
}
async function unpack(encrypted,root,passphrase){
 const passFile=path.join(root,'.passphrase');await writeFile(passFile,passphrase,{mode:0o600});const archive=path.join(root,'restore.tar.gz');
 await run('gpg',['--batch','--yes','--pinentry-mode','loopback','--passphrase-file',passFile,'--decrypt','--output',archive,encrypted]);
 await run('tar',['-xzf',archive,'-C',root]);await rm(passFile,{force:true});await rm(archive,{force:true});
}
const [mode,...args]=process.argv.slice(2);
const temp=await mkdtemp(path.join(os.tmpdir(),'apartment-yar-backup-'));
try{
 if(mode==='backup'){
  const dbUrl=required('SUPABASE_DB_URL'),base=required('SUPABASE_URL'),key=required('SUPABASE_SERVICE_ROLE_KEY'),pass=required('BACKUP_PASSPHRASE');
  const sourceRef=projectRef(base,dbUrl);
  await mkdir(path.join(temp,'objects'),{recursive:true});
  await run('supabase',['db','dump',`--db-url=${dbUrl}`,'--schema','public','--file',path.join(temp,'schema.sql')]);
  await run('supabase',['db','dump',`--db-url=${dbUrl}`,'--schema','public','--data-only','--use-copy','--file',path.join(temp,'data.sql')]);
  await run('docker',['run','--rm','-v',`${temp}:/backup`,'postgres:17-alpine','pg_dump',`--dbname=${dbUrl}`,'--data-only','--no-owner','--no-acl','--column-inserts','--table=auth.users','--table=auth.identities','--file=/backup/auth-data.sql']);
  await downloadBuckets(temp,base,key);const encrypted=await encryptedArchive(temp,pass);const name=`${new Date().toISOString().replaceAll(':','-')}.v2.tar.gz.gpg`;
  const encryptedInfo=await stat(encrypted);if(encryptedInfo.size>5*1024*1024*1024)throw new Error('Encrypted archive exceeds the 5 GB total backup limit.');
  const partPrefix=path.join(temp,'backup.part.');await run('split',['--bytes=40M','--numeric-suffixes=0','--suffix-length=4',encrypted,partPrefix]);
  const parts=(await readdir(temp)).filter(file=>file.startsWith('backup.part.')).sort();
  const uploaded=[];
  try{
   for(const part of parts){
    const object=`${name}.part${part.slice('backup.part.'.length)}`;
    await putBackup(base,key,object,path.join(temp,part));uploaded.push(object);
   }
   const manifestPath=path.join(temp,'manifest.json');
   await writeFile(manifestPath,JSON.stringify({version:2,sourceRef,parts:parts.length,bytes:encryptedInfo.size,sha256:await archiveDigest(encrypted)}),{mode:0o600});
   await putBackup(base,key,`${name}.manifest`,manifestPath);
  }catch(error){
   // A response can be lost after storage accepted the manifest. Leave those
   // objects intact so a successful but interrupted backup can still restore.
   const marker=await listObjects(base,key,backupBucket).catch(()=>null);
   if(marker&&!marker.includes(`${name}.manifest`))for(const object of uploaded){
    await api(base,key,storageUrl(base,backupBucket,object),{method:'DELETE'}).catch(()=>{});
   }
   throw error;
  }
  const cutoff=Date.now()-30*24*60*60*1000;
  const oldObjects=await listObjects(base,key,backupBucket);
  for(const old of oldObjects.sort((a,b)=>Number(b.endsWith('.manifest'))-Number(a.endsWith('.manifest')))){
   const created=Date.parse(old.replace(/[.](part[0-9]+|manifest)$/,'').replace(/([.]v2)?[.]tar[.]gz[.]gpg$/,'').replace(/T(\d{2})-(\d{2})-(\d{2})/,'T$1:$2:$3'));
   if(Number.isFinite(created)&&created<cutoff)await api(base,key,storageUrl(base,backupBucket,old),{method:'DELETE'});
  }
  console.log(`Encrypted database and storage backup uploaded in ${parts.length} parts: ${name}`);
 }else if(mode==='restore'){
  const [objectPath,confirmation]=args;if(confirmation!=='RESTORE_TO_RECOVERY_PROJECT')throw new Error('Restore requires the exact confirmation RESTORE_TO_RECOVERY_PROJECT.');
  if(!objectPath||!/^\d{4}-\d{2}-\d{2}T\d{2}-\d{2}-\d{2}\.\d{3}Z(?:\.v2)?\.tar\.gz\.gpg$/.test(objectPath))throw new Error('Provide a valid backup archive name.');
  const base=required('SUPABASE_URL'),key=required('SUPABASE_SERVICE_ROLE_KEY'),dbUrl=required('SUPABASE_RESTORE_DB_URL'),pass=required('BACKUP_PASSPHRASE');
  const restoreUrl=required('SUPABASE_RESTORE_URL'),restoreKey=required('SUPABASE_RESTORE_SERVICE_ROLE_KEY');
  const sourceRef=new URL(base).hostname.split('.')[0];
  if(projectRef(restoreUrl,dbUrl)===sourceRef)throw new Error('Recovery project must differ from the source project.');
  if(process.env.SUPABASE_RESTORE_PROJECT_IS_EMPTY!=='true')throw new Error('Restore requires an explicitly configured empty recovery project.');
  const encrypted=path.join(temp,'backup.gpg');
  const names=await listObjects(base,key,backupBucket);
  const objects=names.filter(item=>item.startsWith(`${objectPath}.part`)).sort();
  if(!objects.length)throw new Error('No backup parts were found for the requested path.');
  let manifest;
  if(objectPath.endsWith('.v2.tar.gz.gpg')){
   const marker=`${objectPath}.manifest`;
   if(!names.includes(marker))throw new Error('Backup has no completion manifest.');
   manifest=await (await api(base,key,storageUrl(base,backupBucket,marker))).json();
   if(manifest.version!==2||manifest.sourceRef!==sourceRef||manifest.parts!==objects.length||
     !Number.isSafeInteger(manifest.bytes)||manifest.bytes<1||manifest.bytes>5*1024*1024*1024||
     !/^[a-f0-9]{64}$/.test(manifest.sha256))throw new Error('Backup completion manifest is invalid.');
  }
  for(let index=0;index<objects.length;index++){
   const suffix=String(index).padStart(4,'0');
   if(objects[index]!==`${objectPath}.part${suffix}`)throw new Error('Backup parts are incomplete or out of order.');
   const response=await api(base,key,storageUrl(base,backupBucket,objects[index]));
   await writeFile(`${encrypted}.part${suffix}`,Buffer.from(await response.arrayBuffer()),{mode:0o600});
  }
  const archiveFd=openSync(encrypted,'w',0o600);try{await run('cat',[...objects.map((_,index)=>`${encrypted}.part${String(index).padStart(4,'0')}`)],{stdio:['ignore',archiveFd,'inherit']})}finally{closeSync(archiveFd)}
  if(manifest&&((await stat(encrypted)).size!==manifest.bytes||await archiveDigest(encrypted)!==manifest.sha256))throw new Error('Backup archive checksum does not match.');
  await unpack(encrypted,temp,pass);
  await verifyEmptyRecovery(dbUrl);
  await writeFile(path.join(temp,'restore-privileges.sql'),'ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM anon, authenticated;\nALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM anon, authenticated;\nALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM anon, authenticated;\n',{mode:0o600});
  await run('docker',['run','--rm','-v',`${temp}:/backup`,'postgres:17-alpine','psql',`--dbname=${dbUrl}`,'--no-psqlrc','--set','ON_ERROR_STOP=1','--single-transaction','--file=/backup/restore-privileges.sql','--file=/backup/schema.sql','--file=/backup/auth-data.sql','--file=/backup/data.sql']);
  await ensureRecoveryBuckets(restoreUrl,restoreKey);
  await writeFile(path.join(temp,'storage-policies.sql'),`drop policy if exists apartment_receipt_upload on storage.objects;\ndrop policy if exists apartment_receipt_download on storage.objects;\ndrop policy if exists payment_documents_upload on storage.objects;\ndrop policy if exists payment_documents_download on storage.objects;\ncreate policy apartment_receipt_upload on storage.objects for insert to authenticated with check (bucket_id='apartment-yar-receipts' and exists(select 1 from public.payment_receipts r where r.object_path=name and r.status='uploading' and r.submitted_by=auth.uid() and public.ledger_contact_active(r.building_id,r.unit_id,r.responsibility,r.ledger_epoch)));\ncreate policy apartment_receipt_download on storage.objects for select to authenticated using (bucket_id='apartment-yar-receipts' and exists(select 1 from public.payment_receipts r where r.object_path=name and ((r.submitted_by=auth.uid() and public.ledger_contact_active(r.building_id,r.unit_id,r.responsibility,r.ledger_epoch)) or (r.status<>'uploading' and public.has_building_role(r.building_id,array['manager']::public.building_role[])))));\ncreate policy payment_documents_upload on storage.objects for insert to authenticated with check (bucket_id='apartment-yar-payment-documents' and exists(select 1 from public.payment_documents d where d.object_path=name and d.status='uploading' and public.has_building_role(d.building_id,array['manager']::public.building_role[])));\ncreate policy payment_documents_download on storage.objects for select to authenticated using (bucket_id='apartment-yar-payment-documents' and exists(select 1 from public.payment_documents d where d.object_path=name and d.status='ready' and public.has_building_role(d.building_id,array['manager']::public.building_role[])));\ndrop policy if exists message_image_storage_upload on storage.objects;\ndrop policy if exists message_image_storage_read on storage.objects;\ncreate policy message_image_storage_upload on storage.objects for insert to authenticated with check (bucket_id='apartment-yar-message-images' and exists(select 1 from public.message_image_uploads a where a.object_path=name and a.sender_id=auth.uid() and a.completed_at is null and public.can_read_conversation(a.building_id,a.conversation_id)));\ncreate policy message_image_storage_read on storage.objects for select to authenticated using (bucket_id='apartment-yar-message-images' and exists(select 1 from public.message_image_uploads a where a.object_path=name and a.completed_at is not null and public.can_read_conversation(a.building_id,a.conversation_id)));\n`,{mode:0o600});
  await run('docker',['run','--rm','-v',`${temp}:/backup`,'postgres:17-alpine','psql',`--dbname=${dbUrl}`,'--no-psqlrc','--set','ON_ERROR_STOP=1','--file=/backup/storage-policies.sql']);
  await uploadBuckets(temp,restoreUrl,restoreKey);
  console.log('Database and private receipt/document files restored to the configured recovery project.');
 }else throw new Error('Choose backup or restore.');
}finally{await rm(temp,{recursive:true,force:true})}
