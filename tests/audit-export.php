<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
global $wpdb;
$day=gmdate('Y-m-d',time()-2*DAY_IN_SECONDS);$at=strtotime($day.' UTC')+1;
$event=array('event_id'=>bin2hex(random_bytes(16)),'occurred_at'=>$at,'user_id'=>0,'tool'=>'ci_export_fixture','success'=>1);
$sign=new ReflectionMethod('WP_MCP_Audit_Log','signature');$sign->setAccessible(true);
$event['signature']=$sign->invoke(null,$event);$table=$wpdb->prefix.'mcp_audit_events';
if($wpdb->insert($table,$event)!==1)throw new RuntimeException('Audit fixture failed.');
try{
    $export=new ReflectionMethod('WP_MCP_Audit_Log','export_day');$export->setAccessible(true);
    $page=$export->invoke(null,$day,0,500);
    if(!in_array($event['event_id'],array_column($page['events'],'event_id'),true))throw new RuntimeException('Signed fixture not exported.');
    echo "OK: host export verifies signed day records\n";
    $wpdb->update($table,array('tool'=>'changed_fixture'),array('event_id'=>$event['event_id']));
    $blocked=false;try{$export->invoke(null,$day,0,500);}catch(Exception $e){$blocked=$e->getMessage()==='Audit signature mismatch; archive stopped for investigation.';}
    if(!$blocked)throw new RuntimeException('Tampered event export allowed.');
    echo "OK: tampered event stops archive\n";
}finally{$wpdb->delete($table,array('event_id'=>$event['event_id']));}
