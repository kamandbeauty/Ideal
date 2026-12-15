<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__.'/'); function add_action(...$a){}
require dirname(__DIR__).'/includes/orders.php';
function expect($ok){static $n=0;$n++;if(!$ok){fwrite(STDERR,"Failed order test $n\n");exit(1);} $GLOBALS['count']=$n;}
$now=new DateTimeImmutable('2026-12-14 16:00:00',new DateTimeZone('Asia/Tehran'));
foreach(array('day'=>'2026-12-14','week'=>'2026-12-08','month'=>'2026-12-01','year'=>'2026-01-01','other'=>'2026-12-14') as $period=>$start){list($a,$b)=srm_sales_window($period,$now);expect($a->format('Y-m-d H:i:s')===$start.' 00:00:00');expect($b->format('Y-m-d H:i:s')==='2026-12-15 00:00:00');}
$out=srm_sales_empty();$data=array('restaurant'=>10,'table'=>'5','total'=>1000,'items'=>array(array('id'=>1,'title'=>'برگر','qty'=>2,'price'=>500)));
srm_sales_add($out,$data,'served',10);expect($out['total']===1000);expect($out['orders']===1);expect($out['served']===1);expect($out['tables'][5]===1000);expect($out['foods'][1]['qty']===2);
srm_sales_add($out,$data,'cancelled',10);expect($out['total']===1000);expect($out['cancelled']===1);
srm_sales_add($out,$data,'preparing',10);expect($out['pending']===1);expect($out['orders']===3);expect($out['total']===1000);
srm_sales_add($out,$data,'served',20);expect($out['orders']===3);expect($out['total']===1000);
$data['table']='';srm_sales_add($out,$data,'served',10);expect($out['tables']['بدون شماره میز']===1000);expect($out['foods'][1]['qty']===4);expect($out['total']===2000);
$data['total']=-1;srm_sales_add($out,$data,'served',10);expect($out['orders']===4);expect($out['total']===2000);
srm_sales_add($out,null,'served',10);expect($out['orders']===4);
echo $GLOBALS['count']." order reporting assertions passed\n";
