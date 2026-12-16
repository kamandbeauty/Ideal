<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__.'/'); function add_action(...$a){} function wp_date($f){return '2026-12-14';} function get_post_meta($id,$key,$single){return $GLOBALS['rules'][$id]??'';}
require dirname(__DIR__).'/includes/promotions.php';
function expect($ok){static $n=0;$n++;if(!$ok){fwrite(STDERR,"Failed promotions test $n\n");exit(1);} $GLOBALS['count']=$n;}
foreach(array(' save10 '=>'SAVE10','a_b'=>'A_B','A-1'=>'A-1','aa'=>'','آفر'=>'','a b'=>'','<script>'=>'',str_repeat('A',33)=>'') as $raw=>$expected){expect(srm_coupon_code($raw)===$expected);}
expect(srm_coupon_code(array())==='');
$p=srm_coupon_rules('percent','15','1000','2026-12-14',true); expect(is_array($p)); expect(srm_coupon_discount($p,1000,'2026-12-14')===150);expect(srm_coupon_discount($p,999,'2026-12-14')===null);expect(srm_coupon_discount($p,1000,'2026-12-15')===null);expect(srm_coupon_discount($p,1001,'2026-12-14')===150);
$f=srm_coupon_rules('fixed','5000','0','',true);expect(srm_coupon_discount($f,1000,'2026-12-14')===1000);expect(srm_coupon_discount($f,8000,'2026-12-14')===5000);
expect(srm_coupon_rules('percent','101','0','',true)===null);expect(srm_coupon_rules('fixed','0','0','',true)===null);expect(srm_coupon_rules('other','10','0','',true)===null);expect(srm_coupon_rules('fixed','10','-1','',true)===null);expect(srm_coupon_rules('fixed','10','0','2026-02-30',true)===null);expect(srm_coupon_rules('fixed','10','0','2026-2-2',true)===null);expect(srm_coupon_rules('fixed','1000000001','0','',true)===null);expect(srm_coupon_discount(srm_coupon_rules('percent','100','0','',false),500,'2026-12-14')===null);expect(srm_coupon_discount(srm_coupon_rules('percent','100','0','',true),100000000000,'2026-12-14')===100000000000);
$rules=array(10=>array('SAVE10'=>$p));expect(srm_discount_for(10,'save10',2000)===300);expect(srm_discount_for(20,'save10',2000)===null);expect(srm_discount_for(20,'',2000)===0);expect(srm_discount_for(10,'bad!',2000)===null);
foreach(array('09123456789','۰۹۱۲۳۴۵۶۷۸۹','٠٩١٢٣٤٥٦٧٨٩','+98 912-345-6789','00989123456789') as $phone){expect(srm_club_phone($phone)==='09123456789');}
foreach(array('','123','02123456789','091234567890','x09123456789',array()) as $phone){expect(srm_club_phone($phone)==='');}
$m=array();$d=array('restaurant'=>10,'name'=>'Test','total'=>1000,'club_consent'=>true,'club_phone'=>'۰۹۱۲۳۴۵۶۷۸۹');srm_club_add($m,$d,'served',10);expect(count($m)===1);expect($m['09123456789']['orders']===1);srm_club_add($m,$d,'cancelled',10);srm_club_add($m,$d,'served',20);expect($m['09123456789']['orders']===1);$d['club_phone']='+989123456789';srm_club_add($m,$d,'served',10);expect($m['09123456789']['orders']===2);expect($m['09123456789']['total']===2000);$d['club_consent']=false;srm_club_add($m,$d,'served',10);expect($m['09123456789']['total']===2000);
$order=array('restaurant'=>10,'name'=>'QA name','table'=>'۱۲','total'=>24500,'coupon'=>'QA1','items'=>array(array('id'=>30,'qty'=>1)),'club_consent'=>true,'club_phone'=>'۰۹۰۰۰۰۰۰۰۰۱');
$expected=$order;
$expected['club_consent']=false;
$expected['club_phone']='';
expect(srm_club_scrub_order($order,10,10,'+98 900 000 0001')===$expected);
expect(srm_club_scrub_order($order,10,20,'09000000001')===null);
expect(srm_club_scrub_order($order,20,10,'09000000001')===null);
expect(srm_club_scrub_order(array_replace($order,array('restaurant'=>20)),10,10,'09000000001')===null);
expect(srm_club_scrub_order($order,10,10,'09000000002')===null);
expect(srm_club_scrub_order($order,10,10,'')===null);
expect(srm_club_scrub_order($expected,10,10,'09000000001')===null);
expect(srm_club_scrub_order(array_replace($order,array('club_consent'=>false)),10,10,'09000000001')===$expected);
$removed_members=array();
srm_club_add($removed_members,$expected,'served',10);
expect($removed_members===array());
echo $GLOBALS['count']." promotions assertions passed\n";
