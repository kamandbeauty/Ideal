<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',1);
require dirname(__DIR__).'/includes/catalog.php';
$tests=array('سيب‌زميني سرخ كرده'=>'fries','سیب زمینی پنیری'=>'cheese-fries','چيزبرگر'=>'cheeseburger','پیتزا پپرونی'=>'pepperoni','غذای نامشخص'=>'','كباب كوبيده'=>'kebab-koobideh','کافه لاته'=>'latte');
foreach(srm_catalog() as $key=>$aliases){foreach($aliases as $alias){$tests[$alias]=$key;}}
foreach($tests as $name=>$expected){if(srm_match_food($name)!==$expected){fwrite(STDERR,"FAIL $name\n");exit(1);}}
echo count($tests)." matching tests passed\n";
