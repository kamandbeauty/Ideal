<?php
/** Acceptance test. Run only on a disposable WordPress site with MenuMa active. */
if (PHP_SAPI !== 'cli' || $argc !== 2 || getenv('MENOMA_DISPOSABLE_WP') !== '1') {
    exit("Use MENOMA_DISPOSABLE_WP=1 php check-food-pagination.php /path/to/disposable-wp\n");
}
require rtrim($argv[1],'/').'/wp-load.php';
if (wp_get_environment_type() !== 'local' || !in_array(wp_parse_url(home_url(),PHP_URL_HOST), array('127.0.0.1','localhost','::1'),true) || !function_exists('srm_dashboard')) {
    throw new RuntimeException('An active MenuMa plugin on a local-only WordPress fixture is required.');
}
function check_food_page($condition,$message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function sample_restaurant($login) {
    $uid=wp_insert_user(array('user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(24),'role'=>'srm_manager'));
    check_food_page(is_int($uid),'Manager seed failed');
    $rid=wp_insert_post(array('post_type'=>'srm_restaurant','post_status'=>'publish','post_title'=>$login,'post_author'=>$uid),true);
    check_food_page(is_int($rid)&&$rid>0,'Restaurant seed failed');
    return array($uid,$rid);
}
function sample_food($rid,$label) {
    $id=wp_insert_post(array('post_type'=>'srm_food','post_status'=>'publish','post_title'=>$label,'post_date'=>'2025-01-02 12:00:00','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_price'=>1000,'_srm_available'=>'1')),true);
    check_food_page(is_int($id)&&$id>0,'Food seed failed');
    return $id;
}
function food_admin_page($rid,$page=null) {
    $_GET=array('restaurant'=>(string)$rid);
    if ($page!==null) { $_GET['srm_food_page']=$page; }
    return srm_dashboard();
}
function food_titles($html) {
    preg_match_all('/<details><summary>(QA item [\d]{3}|Foreign sample)<\/summary>/',$html,$matches);
    return $matches[1];
}
$key='food_'.bin2hex(random_bytes(5));
list($a,$ra)=sample_restaurant($key.'_a');
list($b,$rb)=sample_restaurant($key.'_b');
$ids=array();
for($i=1;$i<=103;$i++) { $ids[]=sample_food($ra,sprintf('QA item %03d',$i)); }
sample_food($rb,'Foreign sample');
wp_set_current_user($a);
$first=food_admin_page($ra);
check_food_page(count(food_titles($first))===30,'First page should render 30 foods');
check_food_page(food_titles($first)[0]==='QA item 103'&&strpos($first,'srm_food_page=2')!==false,'Missing stable sort or navigation');
$last=food_admin_page($ra,'4');
check_food_page(food_titles($last)===array_map(function($i){return sprintf('QA item %03d',$i);},range(13,1)),'Oldest 13 foods must remain reachable');
check_food_page(strpos($last,'data-srm-live')!==false,'Live order panel should remain available');
check_food_page(strpos($last,'name="srm_food_page" value="4"')!==false,'Edit form must retain current page');
check_food_page(count(food_titles(food_admin_page($ra,array('bad'))))===30,'Malformed page must default safely');
check_food_page(food_titles(food_admin_page($rb,'4'))===array(),'No food editor for the other restaurant');
class MenuMaFoodRedirect extends RuntimeException {}
add_filter('wp_redirect',function($url){throw new MenuMaFoodRedirect($url);});
$_SERVER['REQUEST_METHOD']='POST';
$_POST=array('srm_nonce'=>wp_create_nonce('srm_manage'),'restaurant'=>(string)$ra,'food'=>(string)$ids[0],'food_name'=>'QA item 001','price'=>'2300','available'=>'1','srm_food_page'=>'4');
try {
    srm_save_tenant_food();
    throw new RuntimeException('Save must redirect');
} catch (MenuMaFoodRedirect $redirect) {
    parse_str((string)wp_parse_url($redirect->getMessage(),PHP_URL_QUERY),$args);
    check_food_page(($args['srm_food_page']??'')==='4'&&($args['srm_notice']??'')==='saved','Save must return to the same page');
}
check_food_page((int)get_post_meta($ids[0],'_srm_price',true)===2300,'Archived food price edit did not persist');
wp_set_current_user($b);
check_food_page(food_titles(food_admin_page($rb))===array('Foreign sample'),'Second restaurant must see only its own menu');
echo "MenuMa food paging passed: 104 foods, two restaurants, and the oldest food remains editable.\n";
