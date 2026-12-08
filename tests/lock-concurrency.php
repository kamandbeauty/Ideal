<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$dir=getenv('MCP_LOCK_TEST_DIR');$key=getenv('MCP_LOCK_TEST_KEY');$worker=getenv('MCP_LOCK_TEST_WORKER');
if(!is_string($dir)||!is_dir($dir)||!preg_match('/^wp_mcp_ci_parallel_[0-9_]+$/D',$key)||!in_array($worker,array('1','2'),true))throw new RuntimeException('Invalid test fixture.');
function await_fixture($file){
    $end=microtime(true)+20;
    while(microtime(true)<$end){clearstatcache(true,$file);if(is_file($file))return;usleep(25000);}
    throw new RuntimeException('Timed out waiting for second independent worker.');
}
$other=$worker==='1'?'2':'1';
if(!touch($dir.'/'.$worker.'.ready'))throw new RuntimeException('Cannot signal ready.');
await_fixture($dir.'/'.$other.'.ready');
$won=WP_MCP_Lock::acquire($key);
try{
    if(file_put_contents($dir.'/'.$worker.'.result',($won?'won':'lost')."\n")===false)throw new RuntimeException('Cannot record result.');
    // Hold the acquired lock until the competing process has attempted acquisition.
    await_fixture($dir.'/'.$other.'.result');
}finally{if($won&&!WP_MCP_Lock::release($key))throw new RuntimeException('Owner failed to release mutex.');}
