<?php
if (PHP_SAPI !== 'cli') { exit; }
/** Isolated policy tests using minimal WordPress doubles; no WP integration. */
define('ABSPATH',__DIR__.'/');
function add_action(...$a){} function add_shortcode(...$a){} function register_activation_hook(...$a){}
function get_userdata($id){return $GLOBALS['users'][$id]??false;}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function wp_salt($s){return 'test';}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function set_transient($k,$v,$t){$GLOBALS['transients'][$k]=$v;}
require dirname(__DIR__).'/includes/tenant.php';
$users=array(1=>(object)array('roles'=>array('srm_manager')),2=>(object)array('roles'=>array('srm_manager')),3=>(object)array('roles'=>array('subscriber')));
$posts=array(10=>(object)array('post_type'=>'srm_restaurant','post_status'=>'publish','post_author'=>1),20=>(object)array('post_type'=>'srm_restaurant','post_status'=>'publish','post_author'=>2),30=>(object)array('post_type'=>'srm_food','post_status'=>'publish'),40=>(object)array('post_type'=>'srm_order','post_status'=>'private'),50=>(object)array('post_type'=>'srm_food','post_status'=>'trash'),60=>(object)array('post_type'=>'srm_restaurant','post_status'=>'draft','post_author'=>1),70=>(object)array('post_type'=>'srm_restaurant','post_status'=>'publish','post_author'=>3));
$meta=array(30=>array('_srm_restaurant'=>10),40=>array('_srm_restaurant'=>20,'_srm_data'=>array('restaurant'=>10)),50=>array('_srm_restaurant'=>10));
$tests=array(srm_owns_restaurant(1,10),!srm_owns_restaurant(2,10),!srm_owns_restaurant(0,10),!srm_owns_restaurant(1,60),!srm_owns_restaurant(3,70),!srm_owns_restaurant(1,999),srm_owns_item(1,10,30,'srm_food'),!srm_owns_item(2,20,30,'srm_food'),!srm_owns_item(1,10,30,'srm_order'),srm_owns_item(1,10,40,'srm_order'),!srm_owns_item(2,20,40,'srm_order'),!srm_owns_item(1,10,50,'srm_food'),!srm_owns_item(1,10,999,'srm_order'),!srm_owns_item(1,10,30,'page'),srm_rate_allow('signup',2,60),srm_rate_allow('signup',2,60),!srm_rate_allow('signup',2,60),srm_rate_allow('order',2,60),count(srm_order_states())===6,!array_key_exists('invalid',srm_order_states()));
foreach($tests as $i=>$ok){if(!$ok){fwrite(STDERR,'Failed test '.($i+1).PHP_EOL);exit(1);}}
echo count($tests)." tenant policy tests passed\n";
