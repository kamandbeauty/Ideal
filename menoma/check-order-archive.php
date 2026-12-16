<?php
/** Acceptance test. Run only on a disposable WordPress site with MenuMa active. */
if (PHP_SAPI !== 'cli' || $argc !== 2 || getenv('MENOMA_DISPOSABLE_WP') !== '1') {
    exit("Use MENOMA_DISPOSABLE_WP=1 php check-order-archive.php /path/to/disposable-wp\n");
}
require rtrim($argv[1],'/').'/wp-load.php';
if (wp_get_environment_type() !== 'local' || !in_array(wp_parse_url(home_url(),PHP_URL_HOST), array('127.0.0.1','localhost','::1'),true) || !function_exists('srm_dashboard')) {
    throw new RuntimeException('An active MenuMa plugin on a local-only WordPress fixture is required.');
}
function check_archive($condition,$message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function archive_fixture_manager($suffix) {
    $id=wp_insert_user(array('user_login'=>'archive_'.$suffix,'user_email'=>'archive_'.$suffix.'@example.invalid','user_pass'=>wp_generate_password(24),'role'=>'srm_manager'));
    check_archive(is_int($id),'Manager seed failed');
    return $id;
}
function archive_fixture_restaurant($uid,$name) {
    return wp_insert_post(array('post_type'=>'srm_restaurant','post_status'=>'publish','post_title'=>$name,'post_author'=>$uid),true);
}
function archive_fixture_order($rid,$label) {
    $data=array('restaurant'=>$rid,'name'=>$label,'table'=>'','items'=>array(array('title'=>'نمونه','qty'=>1,'price'=>100)),'total'=>100);
    $id=wp_insert_post(array('post_type'=>'srm_order','post_status'=>'private','post_title'=>$label,'post_date'=>'2025-01-02 12:00:00','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_data'=>$data,'_srm_order_state'=>'served')),true);
    check_archive(is_int($id)&&$id>0,'Order seed failed');
    return $id;
}
function archive_dashboard_for($rid,$page=null,$view=null,$state=null) {
    $_GET=array('restaurant'=>(string)$rid);
    if ($page!==null) { $_GET['srm_orders_page']=$page; }
    if ($view!==null) { $_GET['srm_orders_view']=$view; }
    if ($state!==null) { $_GET['srm_open_state']=$state; }
    return srm_dashboard();
}
function archive_lookup_for($rid,$number) {
    $_GET=array('restaurant'=>(string)$rid,'srm_find_order'=>$number);
    return srm_dashboard();
}
function archive_order_ids($html) {
    preg_match_all('/سفارش #(\d+)/u',$html,$matches);
    return array_map('intval',$matches[1]);
}
$key=bin2hex(random_bytes(5));
$a=archive_fixture_manager($key.'_a');
$b=archive_fixture_manager($key.'_b');
$ra=archive_fixture_restaurant($a,'Archive test A');
$rb=archive_fixture_restaurant($b,'Archive test B');
check_archive(is_int($ra)&&$ra>0&&is_int($rb)&&$rb>0,'Restaurant seed failed');
$ids=array();
for($i=0;$i<103;$i++) { $ids[]=archive_fixture_order($ra,'Sample A '.$i); }
$foreign=archive_fixture_order($rb,'Sample foreign B');
$descending=array_reverse($ids);
$older_table_order=$descending[50];
$old_data=get_post_meta($older_table_order,'_srm_data',true);
$old_data['table']='۱۲ الف';
update_post_meta($older_table_order,'_srm_data',$old_data);

wp_set_current_user($a);
$live=archive_dashboard_for($ra);
check_archive(archive_order_ids($live)===array_slice($descending,0,50),'Live feed must remain at 50, newest first');
check_archive(strpos($live,'srm_orders_page=1')!==false,'Missing history link');
$first=archive_dashboard_for($ra,'1');
check_archive(archive_order_ids($first)===array_slice($descending,50,50),'Archive first page must show the next 50');
check_archive(strpos($first,'data-srm-live')===false&&strpos($first,'srm_orders_page=2')!==false,'Archive must navigate without polling');
check_archive(strpos($first,'Sample A 52')!==false,'Order details absent');
check_archive(preg_match('/<summary>سفارش #'.$older_table_order.'[^<]*میز <bdi>۱۲ الف<\/bdi><\/summary>/u',$first)===1,'Archive must show the exact table in its collapsed card');
check_archive(preg_match('/<summary>سفارش #'.$descending[51].'[^<]*بدون شمارهٔ میز<\/summary>/u',$first)===1,'Missing optional table must be clearly labelled');
check_archive(preg_match('/<summary>[^<]*Sample A/u',$first)===0,'Customer name must stay inside the order details');
$second=archive_dashboard_for($ra,'2');
check_archive(archive_order_ids($second)===array_slice($descending,100),'Archive final page must show the last three');
check_archive(strpos($second,'srm_orders_page=3')===false&&strpos($second,'srm_orders_page=1')!==false,'Incorrect last page links');
check_archive(archive_order_ids(archive_dashboard_for($ra,array('bad')))===array_slice($descending,50,50),'Malformed page must default safely');
check_archive(archive_order_ids(archive_dashboard_for($ra,'99'))===array(),'Empty page must not display unrelated orders');
check_archive(archive_order_ids(archive_dashboard_for($rb,'1'))===array(),'Manager must not see the other restaurant history');
check_archive(strpos($second,'name="srm_orders_page" value="2"')!==false,'Archive needs a status form that keeps its page');
check_archive(strpos($live,'srm_orders_view=open')!==false,'Missing shortcut to all open orders');
$older_open=$descending[50];
delete_post_meta($older_open,'_srm_order_state');
update_post_meta($descending[0],'_srm_order_state','cancelled');
update_post_meta($foreign,'_srm_order_state','new');
$open=archive_dashboard_for($ra,'1','open');
check_archive(archive_order_ids($open)===array($older_open),'Only matching open order #51 must be found on the first page; cancelled or foreign records excluded');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open','new'))===array($older_open),'New filter includes legacy records with no saved status');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open','ready'))===array(),'Ready filter does not include legacy new orders');
update_post_meta($older_open,'_srm_order_state','ready');
update_post_meta($foreign,'_srm_order_state','ready');
$ready=archive_dashboard_for($ra,'1','open','ready');
check_archive(archive_order_ids($ready)===array($older_open),'Ready filter includes the older order, never another restaurant');
check_archive(strpos($ready,'میز <bdi>۱۲ الف</bdi></summary>')!==false,'Ready queue shows the table without expanding the order');
check_archive(strpos($ready,'name="srm_open_state" value="ready"')!==false&&strpos($ready,'aria-current="true">آماده')!==false,'Show the selected state and preserve it in the update form');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open','cancelled'))===array($older_open),'Closed state cannot turn the open view into a closed-order query');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open',array('ready')))===array($older_open),'Malformed state falls back safely to open orders');
check_archive(strpos($open,'data-srm-live')===false&&strpos($open,'name="srm_orders_view" value="open"')!==false,'Open list is independent of polling and keeps the view field');
check_archive(archive_order_ids(archive_dashboard_for($rb,'1','open'))===array(),'Open list must remain tenant-scoped');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1',array('open')))===array_slice($descending,50,50),'Malformed open filter must use normal history');
foreach (array_slice($descending,1,50) as $i=>$active_id) {
    update_post_meta($active_id,'_srm_order_state',array('accepted','preparing','ready')[$i%3]);
}
update_post_meta($older_open,'_srm_order_state','');
update_post_meta($descending[51],'_srm_order_state','new');
$open_first=archive_dashboard_for($ra,'1','open');
check_archive(archive_order_ids($open_first)===array_slice($descending,1,50),'Open order paging must count only matching records');
$open_second=archive_dashboard_for($ra,'2','open');
check_archive(archive_order_ids($open_second)===array($descending[51]),'Open next page must not skip the next matching record');
check_archive(strpos($open_first,'srm_orders_page=2')!==false&&strpos($open_first,'srm_orders_view=open')!==false,'Open list requires filter-preserving pagination');
foreach (array_slice($descending,0,52) as $id) { update_post_meta($id,'_srm_order_state','served'); }
update_post_meta($older_open,'_srm_order_state','accepted');
update_post_meta($foreign,'_srm_order_state','served');

class MenuMaOrderRedirect extends RuntimeException {}
add_filter('wp_redirect',function($url){throw new MenuMaOrderRedirect($url);});
$_SERVER['REQUEST_METHOD']='POST';
$_POST=array('srm_nonce'=>wp_create_nonce('srm_manage'),'restaurant'=>(string)$ra,'order'=>(string)$ids[0],'state'=>'ready','srm_seen_order_state'=>'served','srm_orders_page'=>'2');
try {
    srm_update_tenant_order();
    throw new RuntimeException('Order status update must redirect');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_orders_page']??'')==='2'&&($args['srm_notice']??'')==='saved','Order update must return to the same page');
}
check_archive(get_post_meta($ids[0],'_srm_order_state',true)==='ready','Updated status must persist');
check_archive(strpos(archive_dashboard_for($ra,'2'),'name="srm_seen_order_state" value="ready"')!==false,'Status form stores the state it showed when rendered');
$_POST['state']='cancelled'; // Another tab still shows the original served state.
try {
    srm_update_tenant_order();
    throw new RuntimeException('Stale status update must redirect');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_orders_page']??'')==='2'&&($args['srm_notice']??'')==='order_state_changed','Stale form returns with a conflict notice to the same page');
}
check_archive(get_post_meta($ids[0],'_srm_order_state',true)==='ready','Stale form must not overwrite the latest status');
check_archive(strpos(archive_dashboard_for($ra,'2'),'آماده')!==false,'Archive must display the updated status');
check_archive(get_post_meta($foreign,'_srm_order_state',true)==='served','Unrelated restaurant order must be unchanged');
check_archive(archive_order_ids(archive_dashboard_for($ra))===array_slice($descending,0,50),'Status-only update must not reshuffle the live feed');
$_POST=array('srm_nonce'=>wp_create_nonce('srm_manage'),'restaurant'=>(string)$ra,'order'=>(string)$older_open,'state'=>'served','srm_seen_order_state'=>'accepted','srm_orders_page'=>'1','srm_orders_view'=>'open','srm_open_state'=>'accepted');
try {
    srm_update_tenant_order();
    throw new RuntimeException('Closing an open order must redirect');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_orders_view']??'')==='open'&&($args['srm_open_state']??'')==='accepted'&&($args['srm_orders_page']??'')==='1'&&($args['srm_notice']??'')==='saved','Status save must return to the same open-order view');
}
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open','accepted'))===array(),'Closed order must disappear from the selected state list');
check_archive(get_post_meta($older_open,'_srm_order_state',true)==='served','Closed order must keep selected status');
check_archive(archive_order_ids(archive_dashboard_for($ra,'1','open'))===array($ids[0]),'Closed order must leave open view without changing other open orders');
wp_set_current_user($b);
check_archive(archive_order_ids(archive_dashboard_for($rb))===array($foreign),'Second restaurant must see only its own order');
check_archive(strpos(archive_dashboard_for($rb),'آرشیو سفارش‌های قدیمی')===false,'Do not show archive link with only one order');
wp_set_current_user($a);
check_archive(strpos(archive_dashboard_for($ra),'name="srm_find_order"')!==false,'Lookup is available from the live panel');
check_archive(strpos(archive_dashboard_for($ra,'1','open'),'name="srm_find_order"')!==false,'Lookup is available from the open list');
$fa=strtr((string)$older_table_order,array_combine(str_split('0123456789'),preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY)));
$found=archive_lookup_for($ra,$fa);
check_archive(archive_order_ids($found)===array($older_table_order)&&strpos($found,'میز: ۱۲ الف')!==false,'Find an older order by its Persian number, with its own record details');
check_archive(strpos($found,'name="page_id"')!==false||strpos(srm_dashboard_url(),'page_id=')===false,'Preserve plain permalink in the GET form');
check_archive(strpos($found,'name="action" value="srm_update_order"')!==false&&strpos($found,'name="srm_order_lookup_return" value="1"')!==false,'The found order offers the protected status form');
check_archive(get_post_meta($older_table_order,'_srm_order_state',true)==='served','Looking up an order must not change its status');
$_POST=array('srm_nonce'=>wp_create_nonce('srm_manage'),'restaurant'=>(string)$ra,'order'=>(string)$older_table_order,'state'=>'ready','srm_seen_order_state'=>'served','srm_order_lookup_return'=>'1');
try {
    srm_update_tenant_order();
    throw new RuntimeException('Status from lookup must return to the exact order');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_find_order']??'')===(string)$older_table_order&&($args['srm_notice']??'')==='saved','Status save returns to the same lookup result');
}
check_archive(get_post_meta($older_table_order,'_srm_order_state',true)==='ready','Lookup form saves the selected order status');
$_POST['state']='cancelled';
try {
    srm_update_tenant_order();
    throw new RuntimeException('Stale lookup form must redirect with a conflict');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_find_order']??'')===(string)$older_table_order&&($args['srm_notice']??'')==='order_state_changed','Stale lookup stays on the same order with conflict notice');
}
check_archive(get_post_meta($older_table_order,'_srm_order_state',true)==='ready','Stale lookup cannot overwrite updated status');
$missing='سفارشی با این شماره در این رستوران پیدا نشد.';
foreach (array((string)$foreign,array('42'),'12abc',str_repeat('9',40)) as $invalid) {
    $not_found=archive_lookup_for($ra,$invalid);
    check_archive(archive_order_ids($not_found)===array()&&strpos($not_found,$missing)!==false,'Missing, malformed and different-restaurant lookups give the same response');
}
wp_set_current_user($b);
check_archive(archive_order_ids(archive_lookup_for($rb,(string)$foreign))===array($foreign),'Second manager can look up own order');
check_archive(archive_order_ids(archive_lookup_for($ra,(string)$older_table_order))===array(),'No lookup across manager accounts');
echo "MenuMa archive acceptance passed: 103+1 sample orders, two managers, live feed, two history pages, and paged all-open lookup, status views, save, and exact-order lookup.\n";
