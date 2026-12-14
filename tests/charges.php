<?php
// Run: php tests/charges.php
define('ABSPATH', __DIR__);
function ideal_fail($message,$status=400){return ['error'=>$message,'status'=>$status];}
require __DIR__.'/../wordpress/ideal-core/charges.php';
function check($condition,$label){if (!$condition) throw new RuntimeException($label);}
$building=['units'=>[
    ['id'=>'a','area'=>80,'occupants'=>2],
    ['id'=>'b','area'=>100,'occupants'=>0],
    ['id'=>'c','area'=>120,'occupants'=>3]
]];
$cases=[
    'fixed'=>[['fixed'=>100],[100,100,100]],
    'area'=>[['area'=>10],[800,1000,1200]],
    'people'=>[['people'=>50],[100,0,150]],
    'people_area'=>[['people'=>50,'area'=>10],[900,1000,1350]],
    'fixed_people'=>[['fixed'=>100,'people'=>50],[200,100,250]],
    'fixed_area'=>[['fixed'=>100,'area'=>10],[900,1100,1300]],
    'fixed_people_area'=>[['fixed'=>100,'people'=>50,'area'=>10],[1000,1100,1450]],
    'people_times_area'=>[['product'=>10],[1600,0,3600]]
];
foreach ($cases as $method=>[$rates,$expected]) {
    $input=['charge_method'=>$method,'rates'=>$rates,'vacancy'=>'include'];
    $quote=ideal_charge_calculate($building,$input);
    check(array_column($quote['rows'],'amount')===$expected,$method);
    $input['vacancy']='exclude';
    $quote=ideal_charge_calculate($building,$input);
    $expected[1]=0;
    check(array_column($quote['rows'],'amount')===$expected,$method.' vacancy');
}
$quote=ideal_charge_calculate($building,['charge_method'=>'fixed','rates'=>['fixed'=>100],'vacancy'=>'include']);
$edited=$quote['rows'];
$edited[0]['amount']=150;
$edited[1]['amount']=0;
check(array_column(ideal_charge_confirm($quote,$edited),'amount')===[150,100],'editable preview');
$bad=$edited;$bad[0]['unit']='outside';
check(isset(ideal_charge_confirm($quote,$bad)['error']),'foreign unit');
$bad=$edited;$bad[0]['calculated']=99;
check(ideal_charge_confirm($quote,$bad)['status']===409,'stale preview');
$bad=$edited;$bad[1]['unit']='a';
check(isset(ideal_charge_confirm($quote,$bad)['error']),'duplicate unit');
$bad=$edited;$bad[0]['amount']=-1;
check(isset(ideal_charge_confirm($quote,$bad)['error']),'negative amount');
$bad=$edited;$bad[0]['amount']=1000000000001;
check(isset(ideal_charge_confirm($quote,$bad)['error']),'amount limit');
$missing=$building;unset($missing['units'][0]['occupants']);
check(isset(ideal_charge_calculate($missing,['charge_method'=>'people','rates'=>['people'=>50]])['error']),'missing occupancy');
check(isset(ideal_charge_calculate($building,['charge_method'=>'fixed','rates'=>['fixed'=>-1]])['error']),'invalid rate');
check(isset(ideal_charge_calculate(['units'=>[]],['charge_method'=>'fixed','rates'=>['fixed'=>100]])['error']),'empty building');
echo "Charge formula and confirmation tests passed.\n";
