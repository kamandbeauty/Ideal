<?php
if (PHP_SAPI!=='cli') { exit; }
define('ABSPATH',__DIR__.'/');
function add_action(...$a){}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id]??'';}
function metadata_exists($type,$id,$key){return array_key_exists($id,$GLOBALS['meta']);}
function wp_date($format){return '2026-12-14';}
function current_datetime(){return new DateTimeImmutable('2026-12-14 23:59:00',new DateTimeZone('Asia/Tehran'));}
require dirname(__DIR__).'/includes/subscriptions.php';
$n=0;function expect($ok){global $n; ++$n;if(!$ok){fwrite(STDERR,"Failed subscription assertion $n\n");exit(1);}}
$meta=[];
foreach(['menu','pro'] as $plan){foreach(['active','suspended'] as $status){foreach(['','2026-12-13','2026-12-14','2026-12-15'] as $expiry){
 $v=srm_subscription_values($plan,$status,$expiry);$active=$status==='active'&&($expiry===''||$expiry>='2026-12-14');
 expect(is_array($v));expect(srm_subscription_allows($v,'2026-12-14','menu')===$active);expect(srm_subscription_allows($v,'2026-12-14','order')===($active&&$plan==='pro'));expect(!srm_subscription_allows($v,'2026-12-14','unknown'));
 expect(srm_subscription_state($v,'2026-12-14')===($status==='suspended'?'suspended':($active?'active':'expired')));
}}}
foreach(['2026-02-29','2026-13-01','2026-04-31','2026-1-01','2026-12-14\n','0000-01-01',null,[],123] as $v){expect(srm_subscription_values('pro','active',$v)===null);}
expect(srm_subscription_values('pro','active','2028-02-29')!==null);
foreach(['','admin','PRO',null,[]] as $v){expect(srm_subscription_values($v,'active','')===null);expect(srm_subscription_values('pro',$v,'')===null);}
expect(srm_subscription(1)===['plan'=>'pro','status'=>'active','expires'=>'']);expect(srm_subscription_access(1,'order'));
$meta=[2=>['plan'=>'menu','status'=>'active','expires'=>'2026-12-14'],3=>['plan'=>'pro','status'=>'active','expires'=>'2026-12-13'],4=>['plan'=>'pro','status'=>'suspended','expires'=>''],5=>['plan'=>'bad'],6=>''];
expect(srm_subscription_access(2,'menu'));expect(!srm_subscription_access(2,'order'));expect(!srm_subscription_access(3,'menu'));expect(!srm_subscription_access(3,'order'));expect(!srm_subscription_access(4,'menu'));expect(!srm_subscription_access(4,'order'));expect(!srm_subscription_access(5,'menu'));expect(!srm_subscription_access(6,'menu'));expect(srm_subscription_access(1,'order'));
expect(srm_trial_subscription()===['plan'=>'pro','status'=>'active','expires'=>'2026-12-27']);
expect(srm_subscription_allows(srm_trial_subscription(),'2026-12-27','order'));expect(!srm_subscription_allows(srm_trial_subscription(),'2026-12-28','order'));
echo "$n subscription assertions passed\n";
