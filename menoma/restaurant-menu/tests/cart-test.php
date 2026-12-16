<?php
if (PHP_SAPI!=='cli') { exit; }
define('ABSPATH',__DIR__.'/');
function add_action(...$a){}
define('MINUTE_IN_SECONDS',60);
function wp_json_encode($value){return json_encode($value);}
function wp_salt($scheme){return 'local-unit-test-only-'.$scheme;}
require dirname(__DIR__).'/includes/cart.php';
$lookup=function($id){
    if ($id===99) {return null;}
    return array('title'=>'Food '.$id,'restaurant'=>$id===3?20:10,'type'=>$id===4?'page':'srm_food','status'=>$id===5?'draft':'publish','available'=>$id===6?'0':'1','price'=>$id===7?'-1':($id===8?'1000000001':($id===9?'0':'150000')));
};
$ok=srm_build_cart(array(1=>'2',2=>'3',99=>'0'),10,$lookup);
$tests=array($ok['units']===5,$ok['total']===750000,count($ok['items'])===2,$ok['items'][0]['qty']===2,$ok['items'][0]['price']===150000,srm_build_cart(array(9=>'1'),10,$lookup)['total']===0);
foreach(array(null,'1',array(),array(1=>'0'),array(1=>'21'),array(1=>'-1'),array(1=>'2.5'),array(1=>array('2')),array(1=>true),array('01'=>'1'),array(-1=>'1'),array('1a'=>'1'),array(3=>'1'),array(4=>'1'),array(5=>'1'),array(6=>'1'),array(7=>'1'),array(8=>'1'),array(99=>'1'),array_fill(1,513,'0'),array(10=>20,11=>20,12=>20,13=>20,14=>20,15=>1)) as $bad){$tests[]=srm_build_cart($bad,10,$lookup)===null;}
$tests[]=srm_build_cart(array(10=>20,11=>20,12=>20,13=>20,14=>20),10,$lookup)['units']===100;
$long_menu=array_fill(1,512,'0');
$long_menu[512]='2';
$visited=array();
$large_order=srm_build_cart($long_menu,10,function($id) use (&$visited,$lookup) {
    $visited[]=$id;
    return $lookup($id);
});
$tests[]=$large_order!==null && $large_order['units']===2 && $large_order['total']===300000
    && array_column($large_order['items'],'id')===array(512) && $visited===array(512);
$tests[]=srm_display_toman(0)==='۰';
$tests[]=srm_display_toman(45000)==='۴۵٬۰۰۰';
$tests[]=srm_display_toman(1000000000)==='۱٬۰۰۰٬۰۰۰٬۰۰۰';

$clock=1797500000;
$receipt=srm_order_receipt_token(10,812,'۱۲',$clock);
$tests[]=srm_order_receipt_id(10,$receipt,'۱۲',$clock)===812;
$tests[]=srm_order_receipt_id(10,$receipt,'۱۲',$clock+900)===812;
$tests[]=srm_order_receipt_id(10,$receipt,'۱۲',$clock+901)===0;
$tests[]=srm_order_receipt_id(10,$receipt,'۱۲',$clock-1)===0;
$tests[]=srm_order_receipt_id(10,$receipt,'',$clock)===0;
$tests[]=srm_order_receipt_id(20,$receipt,'۱۲',$clock)===0;
$tests[]=srm_order_receipt_id(10,array($receipt),'۱۲',$clock)===0;
foreach($tests as $i=>$ok){if(!$ok){fwrite(STDERR,'Failed test '.($i+1).PHP_EOL);exit(1);}}
echo count($tests)." cart validation tests passed\n";
