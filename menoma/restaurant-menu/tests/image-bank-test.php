<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',1);
function absint($n){return abs((int)$n);}
function get_option($k,$d){return $GLOBALS['bank']??$d;}
function wp_attachment_is_image($id){return in_array($id,array(1,2,3),true);}
function wp_get_attachment_image_url($id,$size){return $id===3?false:'https://test.invalid/media/'.$id.'.webp';}
function plugins_url($path,$file){return 'https://test.invalid/plugin/'.$path;}
function get_post_meta($id,$k,$single){return $GLOBALS['custom']??0;}
require dirname(__DIR__).'/includes/catalog.php';
require dirname(__DIR__).'/includes/image-bank.php';
$n=0;
function expect($ok){global $n; ++$n; if (!$ok){fwrite(STDERR,"Failed image-bank case $n\n");exit(1);}}
foreach(srm_bundled_food_keys() as $key){
 expect(array_key_exists($key,srm_catalog()));
 $img=srm_bank_image($key);expect($img['source']==='bundled' && strpos($img['url'],$key.'.webp')!==false);
 $file=dirname(__DIR__).'/assets/food/'.$key.'.webp'; $size=getimagesize($file);expect($size[0]===512 && $size[1]===512 && $size['mime']==='image/webp');
}
$p=(object)array('ID'=>12,'post_title'=>'سيب‌زميني سرخ كرده');
expect(srm_image_info($p)['source']==='bundled');
$bank=array('fries'=>2);expect(srm_image_info($p)['source']==='shared');
$custom=1;expect(srm_image_info($p)['source']==='custom');
$custom=3;expect(srm_image_info($p)['source']==='shared');
$custom=0;$bank=array('fries'=>999);expect(srm_image_info($p)['source']==='bundled');
expect(srm_bank_image('icecream')['source']==='none');
expect(srm_bank_image('../evil')['source']==='none');
expect(srm_bank_image(array())['source']==='none');
expect(srm_image_info((object)array('ID'=>12,'post_title'=>'unknown'))['source']==='none');
$bank=array(); $custom=0;
foreach (srm_bundled_food_keys() as $key) {
    foreach (srm_catalog()[$key] as $alias) {
        $photo=srm_image_info((object)array('ID'=>12,'post_title'=>$alias));
        expect($photo['source']==='bundled' && strpos($photo['url'],'/'.$key.'.webp?ver=0.13.0')!==false);
    }
}
expect(count(glob(dirname(__DIR__).'/assets/food/*.webp'))===count(srm_bundled_food_keys()));
echo "$n image-bank assertions passed\n";
