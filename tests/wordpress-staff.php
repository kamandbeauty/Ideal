<?php
// Run: php tests/wordpress-staff.php
define('ABSPATH',__DIR__);
class StaffTestError {public $message;public $status;function __construct($m,$s){$this->message=$m;$this->status=$s;}}
function ideal_fail($m,$s=400){return new StaffTestError($m,$s);}
function is_wp_error($v){return $v instanceof StaffTestError;}
function ideal_phone($v){return is_string($v)&&preg_match('/^09[0-9]{9}$/D',$v)?$v:'';}
function ideal_entry($p,$building,$history,$actor){
 foreach ($history as $e) if (($e['type']??'')==='done'&&$e['target']===$p['target']) return ideal_fail('completed',409);
 foreach ($history as $e) if ($e['id']===$p['target']&&$e['type']==='repair') return $p+['actor'=>$actor,'at'=>gmdate('c')];
 return ideal_fail('invalid target',404);
}
require __DIR__.'/../wordpress/ideal-core/cash.php';
require __DIR__.'/../wordpress/ideal-core/spaces.php';
require __DIR__.'/../wordpress/ideal-core/staff.php';
function verify($condition,$label){if(!$condition)throw new RuntimeException($label);}
$t='app:09120000001';$g='app:09120000002';$a='app:09120000003';$x='app:09120000004';$pending='app:09120000005';
$b=['id'=>'building','units'=>[['id'=>'u','number'=>'1']], 'members'=>[
 $t=>['building'=>['technician']],$g=>['building'=>['guard']],$a=>['building'=>['accountant']],
 $x=>['u'=>['resident']],$pending=>['building'=>['technician']]],
 'invites'=>[$pending=>['building'=>['technician'=>['hash'=>'pending']]]]];
$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran')))->format('Y-m-d');
$history=[
 ['id'=>'r','type'=>'repair','unit'=>'u','title'=>'تعمیر','body'=>'شرح کار','actor'=>$x,'has_image'=>true,'at'=>gmdate('c')],
 ['id'=>'s','type'=>'space_save','space_id'=>'s','title'=>'سالن','active'=>true],
 ['id'=>'booking','type'=>'space_book','space'=>'s','title'=>'سالن','unit'=>'u','role'=>'resident','actor'=>$x,'on'=>$today,'start'=>'10:00','end'=>'12:00','guests'=>2,'fee'=>0],
 ['id'=>'approved','type'=>'space_approve','target'=>'booking'],
 ['id'=>'i','type'=>'invoice','unit'=>'u','role'=>'resident','amount'=>1000,'actor'=>$x,'reference'=>'private','at'=>gmdate('c')],
 ['id'=>'msg','type'=>'message_send','body'=>'private','actor'=>$x]
];
verify(ideal_staff_roles($b,$t)===['technician'],'technician active');
verify(ideal_staff_roles($b,$pending)===[],'pending excluded');
verify(ideal_staff_roles($b,$x)===[],'resident not staff');
verify(count(ideal_staff_directory($b))===4,'directory includes pending');
verify(ideal_staff_view($b,$history,$t)['repairs']===[],'unassigned repair hidden');
$assign=['id'=>'as','type'=>'repair_assign','target'=>'r','member'=>'09120000001'];
verify(is_wp_error(ideal_staff_entry($assign,$b,$history,$t,false)),'staff cannot assign');
$assignment=ideal_staff_entry($assign,$b,$history,1,true);
verify(!is_wp_error($assignment),'manager assigns');
$history[]=$assignment;
verify(ideal_staff_can_repair($b,$history,$t,'r'),'assigned access');
verify(!ideal_staff_can_repair($b,$history,$g,'r'),'guard no repair access');
$tv=ideal_staff_view($b,$history,$t);
verify(count($tv['repairs'])===1&&$tv['finance']===[]&&$tv['bookings']===[],'technician scoped view');
verify(!isset($tv['repairs'][0]['actor']),'repair submitter hidden');
$done=['id'=>'d','type'=>'staff_done','target'=>'r'];
verify(is_wp_error(ideal_staff_entry($done,$b,$history,$a,false)),'accountant cannot complete');
$completion=ideal_staff_entry($done,$b,$history,$t,false);
verify($completion['type']==='done','real repair completion');
$history[]=$completion;
verify(is_wp_error(ideal_staff_entry($done,$b,$history,$t,false)),'double completion denied');
$gv=ideal_staff_view($b,$history,$g);
verify(count($gv['bookings'])===1&&!isset($gv['bookings'][0]['actor'],$gv['bookings'][0]['fee']),'guard privacy');
$arrival=['id'=>'ar','type'=>'guard_arrival','target'=>'booking'];
verify(is_wp_error(ideal_staff_entry($arrival,$b,$history,$t,false)),'technician cannot register arrival');
$history[]=ideal_staff_entry($arrival,$b,$history,$g,false);
verify(ideal_staff_view($b,$history,$g)['bookings'][0]['arrived'],'arrival recorded');
verify(is_wp_error(ideal_staff_entry($arrival,$b,$history,$g,false)),'double arrival denied');
$av=ideal_staff_view($b,$history,$a);
verify(count($av['finance']['events'])===1&&!isset($av['finance']['events'][0]['reference'],$av['finance']['events'][0]['actor']),'financial projection excludes private data');
unset($b['members'][$t]);
verify(!ideal_staff_can_repair($b,$history,$t,'r'),'revocation immediate');
echo "Staff role contract tests passed.\n";
