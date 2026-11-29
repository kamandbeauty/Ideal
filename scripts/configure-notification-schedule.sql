-- The signing private key and limited worker credential must already exist in Vault.
-- This contains no secret values and is only executed by the database owner.
create extension if not exists pg_cron;
create extension if not exists pg_net with schema extensions;
revoke all on schema net from public,anon,authenticated;
select cron.schedule('ideal-notification-due','0 6 * * *','select public.queue_due_notifications()');
select cron.schedule('ideal-notification-dispatch','*/2 * * * *',$worker$
select net.http_post(
 url:='https://qolkflncpuyressabdtk.supabase.co/functions/v1/dispatch-notifications',
 headers:=jsonb_build_object('Content-Type','application/json','x-notification-worker-key',(select decrypted_secret from vault.decrypted_secrets where name='ideal_notification_worker_key')),
 body:='{}'::jsonb,timeout_milliseconds:=25000)
 where exists(select 1 from public.notification_deliveries where (status='pending' or (status='processing' and locked_at<now()-interval '10 minutes')) and available_at<=now() and attempts<5);
$worker$);
