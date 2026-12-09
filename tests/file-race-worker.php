<?php
if(PHP_SAPI!=='cli'||$argc!==4)exit(64);
require $argv[1].'/wp-load.php';
if(wp_get_environment_type()!=='local')exit(64);
$dir=$argv[2];$mode=$argv[3];$file=$dir.'/shared';
if(!is_dir($dir)||!preg_match('/^(writer|reader[1-4])$/D',$mode))exit(64);
$a=str_repeat('A',262144);$b=str_repeat('B',262144);
touch($dir.'/'.$mode.'.ready');
$end=microtime(true)+30;
while(!is_file($dir.'/go')){if(microtime(true)>$end)throw new RuntimeException('File test barrier timeout');usleep(10000);clearstatcache(true);}
if($mode==='writer'){
    for($i=0;$i<500;$i++){
        $tmp=$dir.'/writer.tmp';$data=$i%2?$a:$b;
        if(file_put_contents($tmp,$data)!==strlen($data)||!rename($tmp,$file))throw new RuntimeException('Atomic writer failed');
        usleep(1000);
    }
    echo "OK: atomic writer completed\n";
}else{
    $valid=0;$rejected=0;
    for($i=0;$i<150;$i++){
        try{$data=WP_MCP_Stable_File::snapshot($file,262144);}
        catch(Exception $e){if(!in_array($e->getMessage(),array('File changed during read; retry.','File unavailable or too large.'),true))throw $e;$rejected++;usleep(1000);continue;}
        if($data!==$a&&$data!==$b)throw new RuntimeException('Torn file accepted');
        $valid++;usleep(1000);
    }
    if(!$valid)throw new RuntimeException('No stable snapshot observed');
    echo "OK: $mode stable=$valid rejected=$rejected no torn bytes\n";
}
