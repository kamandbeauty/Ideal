<?php
define('ABSPATH',__DIR__);
function add_action(...$args) {}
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
