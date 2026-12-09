<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function monitor_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
$uid=(int)get_user_by('login','mcp-test-admin')->ID;$other=(int)get_user_by('login','mcp-test-subscriber')->ID;
wp_set_current_user($uid);
$id=bin2hex(random_bytes(16));$key='wp_mcp_job_'.$id;
$ticket=null;
$scan=new ReflectionMethod('WP_MCP_Operation_Monitor','scan');$scan->setAccessible(true);
$ack=new ReflectionMethod('WP_MCP_Operation_Monitor','acknowledge');$ack->setAccessible(true);
$fixture=array('id'=>$id,'uid'=>$uid,'kind'=>'wp_queue_article_schedule','state'=>'needs_review','created'=>time(),'items'=>array(array('id'=>1,'private'=>'PRIVATE_FIXTURE')),'results'=>array(),'next'=>0,'inflight'=>0);
add_option($key,$fixture,'',false);
try{
    $page=$scan->invoke(null,'batch',0,'attention');
    $found=array_values(array_filter($page['rows'],function($x)use($id){return $x['id']===$id;}));
    monitor_assert(count($found)===1&&$found[0]['reconcile']===true&&strpos(wp_json_encode($page),'PRIVATE_FIXTURE')===false,'Monitor shows bounded metadata only');
    $blocked=false;try{$ack->invoke(null,'batch',$id,false);}catch(Exception $e){$blocked=true;}
    monitor_assert($blocked,'Explicit inspection confirmation required');
    monitor_assert(WP_MCP_Lock::acquire($key.'_lock'),'Fixture lock acquired');
    try{$blocked=false;try{$ack->invoke(null,'batch',$id,true);}catch(Exception $e){$blocked=true;}monitor_assert($blocked,'Locked batch cannot be archived');}
    finally{WP_MCP_Lock::release($key.'_lock');}
    $r=$fixture;$r['state']='executing';WP_MCP_Lock::transition($key,$fixture,$r);
    $blocked=false;try{$ack->invoke(null,'batch',$id,true);}catch(Exception $e){$blocked=true;}
    monitor_assert($blocked,'Executing state not archiveable');
    WP_MCP_Lock::transition($key,$r,$fixture);
    wp_set_current_user($other);
    $blocked=false;try{$ack->invoke(null,'batch',$id,true);}catch(Exception $e){$blocked=true;}
    monitor_assert($blocked,'Non-admin cannot archive');
    wp_set_current_user($uid);
    $ack->invoke(null,'batch',$id,true);
    $r=WP_MCP_Lock::fresh_option($key);
    monitor_assert($r['state']==='reconciled'&&$r['reconciled_item']===0&&!isset($r['inflight'])&&$r['next']===0,'Batch reconciled without advancing cursor');
    WP_MCP_Batch::tick($id);
    monitor_assert(WP_MCP_Lock::fresh_option($key)===$r,'Reconciled job cannot be replayed by cron');
    $request=gmdate('Ymd').'-'.bin2hex(random_bytes(16));$ticket=WP_MCP_Receipt::begin('wp_create_content',array('title'=>'fixture'),$request);
    WP_MCP_Receipt::uncertain($ticket);
    $rid=substr($ticket['key'],strlen(WP_MCP_Receipt::PREFIX));
    $ack->invoke(null,'receipt',$rid,true);
    $replay=WP_MCP_Receipt::begin('wp_create_content',array('title'=>'fixture'),$request);
    monitor_assert(!$replay['new']&&$replay['record']['state']==='reconciled','Reconciled receipt still blocks duplicate effect');
}finally{wp_set_current_user($uid);delete_option($key);if($ticket)delete_option($ticket['key']);}
