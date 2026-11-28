-- Retire the unused paid-plan quote and maintenance RPCs for the free product.
revoke all on function public.quote_subscription_plans(uuid) from public,anon,authenticated;
revoke all on function public.save_subscription_plan(uuid,text,integer,bigint,boolean) from public,anon,authenticated;
revoke all on function public.list_subscription_plans_admin() from public,anon,authenticated;
revoke all on function public.app_admin_plan_history(integer) from public,anon,authenticated;
