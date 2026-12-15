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
function archive_dashboard_for($rid,$page=null) {
    $_GET=array('restaurant'=>(string)$rid);
    if ($page!==null) { $_GET['srm_orders_page']=$page; }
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
wp_set_current_user($a);
$live=archive_dashboard_for($ra);
check_archive(archive_order_ids($live)===array_slice($descending,0,50),'Live feed must remain at 50, newest first');
check_archive(strpos($live,'srm_orders_page=1')!==false,'Missing history link');
$first=archive_dashboard_for($ra,'1');
check_archive(archive_order_ids($first)===array_slice($descending,50,50),'Archive first page must show the next 50');
check_archive(strpos($first,'data-srm-live')===false&&strpos($first,'srm_orders_page=2')!==false,'Archive must navigate without polling');
check_archive(strpos($first,'Sample A 52')!==false,'Order details absent');
$second=archive_dashboard_for($ra,'2');
check_archive(archive_order_ids($second)===array_slice($descending,100),'Archive final page must show the last three');
check_archive(strpos($second,'srm_orders_page=3')===false&&strpos($second,'srm_orders_page=1')!==false,'Incorrect last page links');
check_archive(archive_order_ids(archive_dashboard_for($ra,array('bad')))===array_slice($descending,50,50),'Malformed page must default safely');
check_archive(archive_order_ids(archive_dashboard_for($ra,'99'))===array(),'Empty page must not display unrelated orders');
check_archive(archive_order_ids(archive_dashboard_for($rb,'1'))===array(),'Manager must not see the other restaurant history');
check_archive(strpos($second,'name="srm_orders_page" value="2"')!==false,'Archive needs a status form that keeps its page');
class MenuMaOrderRedirect extends RuntimeException {}
add_filter('wp_redirect',function($url){throw new MenuMaOrderRedirect($url);});
$_SERVER['REQUEST_METHOD']='POST';
$_POST=array('srm_nonce'=>wp_create_nonce('srm_manage'),'restaurant'=>(string)$ra,'order'=>(string)$ids[0],'state'=>'ready','srm_orders_page'=>'2');
try {
    srm_update_tenant_order();
    throw new RuntimeException('Order status update must redirect');
} catch (MenuMaOrderRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_archive(($args['srm_orders_page']??'')==='2'&&($args['srm_notice']??'')==='saved','Order update must return to the same page');
}
check_archive(get_post_meta($ids[0],'_srm_order_state',true)==='ready','Updated status must persist');
check_archive(strpos(archive_dashboard_for($ra,'2'),'آماده')!==false,'Archive must display the updated status');
check_archive(get_post_meta($foreign,'_srm_order_state',true)==='served','Unrelated restaurant order must be unchanged');
check_archive(archive_order_ids(archive_dashboard_for($ra))===array_slice($descending,0,50),'Status-only update must not reshuffle the live feed');
wp_set_current_user($b);
check_archive(archive_order_ids(archive_dashboard_for($rb))===array($foreign),'Second restaurant must see only its own order');
check_archive(strpos(archive_dashboard_for($rb),'srm_orders_page=1')===false,'Do not show archive link with only one order');
echo "MenuMa archive acceptance passed: 103+1 sample orders, two managers, live feed and two history pages.\n";
