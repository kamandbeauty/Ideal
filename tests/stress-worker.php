<?php
// Only executed by the disposable CI stress harness.
if(PHP_SAPI!=='cli'||$argc!==6)exit(64);
$root=$argv[1];$dir=$argv[2];$key=$argv[3];$index=$argv[4];$count=(int)$argv[5];
if(!is_dir($dir)||!preg_match('/^wp_mcp_ci_stress_[a-f0-9]+$/D',$key)||!ctype_digit($index)||$count<2||$count>100)exit(64);
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||!class_exists('WP_MCP_Lock'))exit(64);
function wait_for($predicate){
    $until=microtime(true)+120;
    while(microtime(true)<$until){clearstatcache(true);if($predicate())return;usleep(25000);}
    throw new RuntimeException('Stress barrier timeout.');
}
function publish($path,$value){
    $tmp=$path.'.tmp';
    if(file_put_contents($tmp,$value)!==strlen($value)||!rename($tmp,$path))throw new RuntimeException('Cannot publish barrier.');
}
$base=array('state'=>'pending','winner'=>null);
$cached=get_option($key.'_state');
if($cached!==$base)throw new RuntimeException('Invalid initial state.');
publish($dir.'/'.$index.'.ready','ready');
wait_for(function()use($dir){return is_file($dir.'/go');});
$t=microtime(true);
$won=WP_MCP_Lock::acquire($key);
$lock_ms=(microtime(true)-$t)*1000;
try{
    // Winner must retain lock until every competitor has attempted acquisition.
    publish($dir.'/'.$index.'.lock',$won?'won':'lost');
    if($won)wait_for(function()use($dir,$count){return count(glob($dir.'/*.lock'))===$count;});
}finally{if($won&&!WP_MCP_Lock::release($key))throw new RuntimeException('Owner failed to release mutex.');}
wait_for(function()use($dir){return is_file($dir.'/cas-go');});
$cas=false;
try{WP_MCP_Lock::transition($key.'_state',$cached,array('state'=>'executing','winner'=>(int)$index));$cas=true;}
catch(Exception $e){if($e->getMessage()!=='Operation state changed; inspect before retrying.')throw $e;}
publish($dir.'/'.$index.'.cas',$cas?'won':'lost');
wait_for(function()use($dir){return is_file($dir.'/verify-go');});
$fresh=WP_MCP_Lock::fresh_option($key.'_state');
if(!is_array($fresh)||$fresh['state']!=='executing'||!is_int($fresh['winner']))throw new RuntimeException('Fresh state not visible.');
// Force a stale local/persistent cache value, then verify authoritative read.
wp_cache_set($key.'_state',maybe_serialize($base),'options');
if(WP_MCP_Lock::fresh_option($key.'_state')!==$fresh)throw new RuntimeException('Stale cache reached state reader.');
wp_cache_delete($key.'_state','options');
echo json_encode(array('worker'=>(int)$index,'lock_won'=>$won,'cas_won'=>$cas,'winner'=>$fresh['winner'],'lock_ms'=>round($lock_ms,3),'peak_bytes'=>memory_get_peak_usage(true),'external_cache'=>(bool)wp_using_ext_object_cache()))."\n";
