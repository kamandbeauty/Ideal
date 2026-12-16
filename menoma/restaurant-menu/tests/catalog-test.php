<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH',1);
require dirname(__DIR__).'/includes/catalog.php';
$tests=array('سيب‌زميني سرخ كرده'=>'fries','سیب زمینی پنیری'=>'cheese-fries','چيزبرگر'=>'cheeseburger','پیتزا پپرونی'=>'pepperoni','غذای نامشخص'=>'','كباب كوبيده'=>'kebab-koobideh','کافه لاته'=>'latte');
$tests += array(
 'نوشابه قوطی ۳۳۰ میلی‌لیتر'=>'cola-can',
 'نوشابه شیشه‌ای (۲۵۰ میلی لیتر)'=>'cola-glass',
 'نوشابه بطری خانواده ۱٫۵ لیتر'=>'cola-family',
 'نوشابه کوکا بطری کوچک 300mL'=>'cola-small',
 'فانتا قوطی 330cc'=>'orange-soda-can',
 'اسپرایت شیشه‌ای ۲۵۰ سی‌سی'=>'lemon-soda-glass',
 'فانتا خانواده (1.5 L)'=>'orange-soda-family',
 'نوشابه پرتقالی ۳۳۰ میلی‌لیتر'=>'',
 'نوشابه میوه‌ای قوطی ۳۳۰ میلی‌لیتر'=>'',
 'فانتا شیشه‌ای ۲۵۰ تومان'=>'',
 'نوشابه قوطی ۳۳۰ میلی‌لیتر بدون قند'=>'',
);
foreach(srm_catalog() as $key=>$aliases){foreach($aliases as $alias){$tests[$alias]=$key;}}
foreach($tests as $name=>$expected){if(srm_match_food($name)!==$expected){fwrite(STDERR,"FAIL $name\n");exit(1);}}
echo count($tests)." matching tests passed\n";
