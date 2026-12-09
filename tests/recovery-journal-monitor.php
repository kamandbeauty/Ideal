<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function journal_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$id=wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'Journal fixture'),true);
if(is_wp_error($id)||!$id)throw new RuntimeException('Fixture creation failed.');
$cp=WP_MCP_Content_Recovery::capture($id,'before_group_restore',null,true);
$j=bin2hex(random_bytes(16));$key='wp_mcp_group_restore_'.$j;
$stored_id=bin2hex(random_bytes(16));$stored_key='wp_mcp_stored_links_'.$stored_id;
$scan=new ReflectionMethod('WP_MCP_Operation_Monitor','scan');$scan->setAccessible(true);
$detail=new ReflectionMethod('WP_MCP_Operation_Monitor','journal_details');$detail->setAccessible(true);
$ack=new ReflectionMethod('WP_MCP_Operation_Monitor','acknowledge');$ack->setAccessible(true);
$other=0;
try{
    add_option($key,array('proposal'=>$j,'uid'=>$admin->ID,'created'=>time(),'state'=>'running','items'=>array($id=>array('id'=>$id,'target'=>$cp['checkpoint_id'],'undo'=>$cp['checkpoint_id'],'state'=>'executing'))),'',false);
    add_option($stored_key,array('uid'=>$admin->ID,'id'=>$id,'created'=>time(),'state'=>'applied','undo_checkpoint'=>$cp['checkpoint_id'],'private'=>'RAW_FIXTURE_NOT_FOR_DISPLAY'),'',false);
    $p=$scan->invoke(null,'group_restore',0,'attention');
    journal_assert(in_array($j,array_column($p['rows'],'id'),true),'Interrupted group journal appears in attention list independently of proposal');
    $r=$detail->invoke(null,'group_restore',$j);
    journal_assert($r['proposal_exists']===false&&$r['items'][0]['undo_index']==='protected'&&$r['items'][0]['undo_payload_exists']===true,'Standalone journal reports protected recovery point even without proposal');
    $r=$detail->invoke(null,'stored_links',$stored_id);
    journal_assert(strpos(wp_json_encode($r),'RAW_FIXTURE_NOT_FOR_DISPLAY')===false&&$r['read_only']===true,'Stored link journal returns metadata only');
    $blocked=false;try{$ack->invoke(null,'group_restore',$j,true);}catch(Exception $e){$blocked=true;}
    journal_assert($blocked,'Journal cannot be archived or replayed by generic monitor action');
    $other=wp_insert_user(array('user_login'=>'journal-ci-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'administrator'));
    if(is_wp_error($other))throw new RuntimeException('Admin fixture creation failed.');
    wp_set_current_user($other);
    $blocked=false;try{$detail->invoke(null,'group_restore',$j);}catch(Exception $e){$blocked=true;}
    journal_assert($blocked,'Another administrator cannot read owner journal details');
}finally{
    wp_set_current_user($admin->ID);
    if(is_int($other)&&$other){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($other);}
    delete_option($key);delete_option($stored_key);delete_option('wp_mcp_checkpoint_'.$cp['checkpoint_id']);delete_option('wp_mcp_checkpoint_index_'.$id);wp_delete_post($id,true);
}
