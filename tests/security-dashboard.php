<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function dash_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
global $wpdb;$table=$wpdb->prefix.'mcp_audit_events';
$admin=(int)get_user_by('login','mcp-test-admin')->ID;
$sub=(int)get_user_by('login','mcp-test-subscriber')->ID;
wp_set_current_user($admin);
$tool='ci_dashboard_'.bin2hex(random_bytes(6));
try{
    WP_MCP_Audit_Log::append($tool,true);WP_MCP_Audit_Log::append($tool,false);WP_MCP_Audit_Log::append($tool,true);
    $last=(int)$wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM $table WHERE tool=%s",$tool));
    $wpdb->update($table,array('success'=>0),array('id'=>$last));
    $report=WP_MCP_Audit_Log::dashboard_page(0,7,$admin,'all',$tool);
    dash_assert(count($report['events'])===3&&$report['counts']['invalid']>=1,'Dashboard detects modified signed event');
    $bad=WP_MCP_Audit_Log::dashboard_page(0,7,$admin,'invalid',$tool);
    dash_assert(count($bad['events'])===1&&!$bad['events'][0]['verified'],'Invalid signature isolated from verified results');
    $ok=WP_MCP_Audit_Log::dashboard_page(0,7,$admin,'success',$tool);
    dash_assert(count($ok['events'])===1,'Verified success filter excludes tampered event');
    $older=WP_MCP_Audit_Log::dashboard_page($last,7,$admin,'all',$tool);
    dash_assert(count($older['events'])===2,'Cursor excludes newer records');
    wp_set_current_user($sub);
    $denied=false;try{WP_MCP_Audit_Log::dashboard_page(0,7,0,'all','');}catch(Exception $e){$denied=true;}
    dash_assert($denied,'Subscriber denied access to dashboard data');
}finally{wp_set_current_user($admin);$wpdb->delete($table,array('tool'=>$tool));}
