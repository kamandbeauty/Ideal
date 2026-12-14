<?php
define('ABSPATH',__DIR__);
function add_action(...$args) {}
function is_wp_error($value) { return $value instanceof RuntimeException; }
function sanitize_text_field($text) { return trim(strip_tags($text)); }
function sanitize_textarea_field($text) { return sanitize_text_field($text); }
function ideal_fail($message,$status=400) { return new RuntimeException($message,$status); }
function wp_generate_uuid4() { static $count=0; return 'unit-'.++$count; }
require dirname(__DIR__).'/wordpress/ideal-core/community.php';

$building=['units'=>[['id'=>'existing','number'=>'01','floor'=>'f']],'floors'=>[['id'=>'f']]];
$ok=ideal_bulk_units($building,'f',[['number'=>'02','area'=>70],['number'=>'3','area'=>90]]);
if (count($ok)!==3 || $ok[1]['number']!=='2' || $ok[1]['floor']!=='f') throw new Exception('bulk insert');
foreach ([
    [['number'=>'2','area'=>70],['number'=>'001','area'=>90]],
    [['number'=>'2','area'=>70],['number'=>'02','area'=>90]],
    [['number'=>'2','area'=>0]]
] as $rows) {
    if (!ideal_bulk_units($building,'f',$rows) instanceof RuntimeException) throw new Exception('bulk validation');
}
$entry=ideal_community_entry(['id'=>'a','type'=>'rule','title'=>'قانون','body'=>'<b>متن</b>'],42);
if ($entry['body']!=='متن' || $entry['actor']!==42) throw new Exception('community record');
if (!ideal_community_entry(['type'=>'announcement','title'=>'عنوان','body'=>[]],42) instanceof RuntimeException) throw new Exception('invalid body');
echo "PASS community and bulk units\n";

$polls=ideal_poll_update([],['type'=>'poll_create','id'=>'p','title'=>'رنگ','body'=>"آبی\nسبز"],true,[]);
$polls=ideal_poll_update($polls,['type'=>'poll_vote','target'=>'p','unit'=>'u1','choice'=>0],false,['u1'=>['owner']]);
$view=ideal_poll_views($polls,['u1'=>['resident'],'u2'=>['resident']])[0];
if (isset($view['votes']) || isset($view['counts']) || $view['eligible']!==['u2']) throw new Exception('hidden ballots');
if (!ideal_poll_update($polls,['type'=>'poll_vote','target'=>'p','unit'=>'u1','choice'=>1],false,['u1'=>['resident']]) instanceof RuntimeException) throw new Exception('duplicate vote');
if (!ideal_poll_update($polls,['type'=>'poll_publish','target'=>'p'],false,[]) instanceof RuntimeException) throw new Exception('publish permission');
$closed=ideal_poll_update($polls,['type'=>'poll_publish','target'=>'p'],true,[]);
if (ideal_poll_views($closed)[0]['counts']!==[1,0]) throw new Exception('poll counts');
echo "PASS anonymous poll\n";
