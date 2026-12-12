<?php
define('ABSPATH',__DIR__);
function add_action(...$args) {}
function sanitize_text_field($text) { return trim($text); }
require dirname(__DIR__).'/wordpress/ideal-core/plans.php';

$plans=ideal_default_plans();
foreach ([0=>0,1=>0,4=>0,5=>1,9=>1,10=>2,29=>2,30=>3,100=>3,101=>4] as $units=>$index) {
    $q=ideal_quote($plans,$units);
    if ($q['min']!==$plans['tiers'][$index]['min']) throw new Exception('boundary '.$units);
}
if (ideal_quote($plans,101)['total']!==707000 || ideal_quote($plans,5)['total']!==null) throw new Exception('total');
$plans['otp']='۱۲۰';
$plans['reminder']='۹۰';
$plans=ideal_validate_plans($plans);
if (ideal_sms_cost($plans,'otp',2)!==240 || ideal_sms_cost($plans,'reminder',3)!==270) throw new Exception('sms');
$plans['tiers'][2]['min']=5;
try { ideal_validate_plans($plans); throw new Exception('overlap'); }
catch (InvalidArgumentException $expected) {}
echo "PASS plans and SMS\n";
