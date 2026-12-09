<?php
if(PHP_SAPI!=='cli'||$argc!==4)exit(64);
require $argv[1].'/wp-load.php';
if(wp_get_environment_type()!=='local')exit(64);
$dir=$argv[2];$worker=$argv[3];$key=getenv('MCP_IDEM_KEY');$title=getenv('MCP_IDEM_TITLE');
if(!in_array($worker,array('1','2'),true)||!is_dir($dir))exit(64);
$admin=get_user_by('login','mcp-ci');wp_set_current_user($admin->ID);
$call=new ReflectionMethod('WordPress_MCP_Bridge','call_tool');$call->setAccessible(true);
$args=array('type'=>'post','title'=>$title,'content'=>'Fixture','idempotency_key'=>$key);
touch($dir.'/'.$worker.'.ready');$end=microtime(true)+30;
while(!is_file($dir.'/go')){if(microtime(true)>$end)throw new RuntimeException('Barrier timeout');usleep(10000);clearstatcache(true);}
$r=$call->invoke(null,1,array('name'=>'wp_create_content','arguments'=>$args))->get_data()['result'];
$data=$r['structuredContent']['result']??array();
if(!empty($data['duplicate']))$state='duplicate';
elseif(!$r['isError']&&!empty($data['id']))$state='created';
else throw new RuntimeException('Unexpected receipt response');
file_put_contents($dir.'/'.$worker.'.result',$state);
