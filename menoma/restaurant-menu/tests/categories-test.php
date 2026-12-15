<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',__DIR__.'/');
function sanitize_text_field($s){return trim(strip_tags($s));}
function get_post_meta($id,$key,$single){return $GLOBALS['categories'][$id]??'';}
require dirname(__DIR__).'/includes/categories.php';
$categories=array(1=>'پیتزا',2=>'پیتزا',3=>'نوشیدنی',4=>'',5=>'  غذای   ایرانی ');
$foods=array_map(function($id){return (object)array('ID'=>$id);},range(1,5));
$groups=srm_group_foods($foods);
$tests=array(srm_category_name('  غذای   ایرانی ') === 'غذای ایرانی',srm_category_name(str_repeat('x',241))==='',srm_category_name('')==='',count($groups)===4,count($groups['پیتزا'])===2,$groups['سایر غذاها'][0]->ID===4,$groups['غذای ایرانی'][0]->ID===5);
foreach($tests as $i=>$ok){if(!$ok){fwrite(STDERR,'Failed test '.($i+1).PHP_EOL);exit(1);}}
echo count($tests)." category tests passed\n";
