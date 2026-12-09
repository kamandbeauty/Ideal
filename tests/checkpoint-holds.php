<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
function cp_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$id=wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'Protected recovery fixture','post_content'=>'Original'),true);
if(is_wp_error($id)||!$id)throw new RuntimeException('Fixture creation failed.');
$index='wp_mcp_checkpoint_index_'.$id;
try{
    $original=WP_MCP_Content_Recovery::capture($id);
    $pinned=WP_MCP_Content_Recovery::capture($id,'before_group_restore',null,true);
    cp_assert($pinned['checkpoint_id']===$original['checkpoint_id']&&!empty($pinned['protected']),'Reused checkpoint can acquire a retention hold');
    for($i=0;$i<12;$i++){
        wp_update_post(array('ID'=>$id,'post_content'=>'Changed '.$i));
        WP_MCP_Content_Recovery::capture($id);
    }
    $list=WP_MCP_Content_Recovery::dispatch('wp_list_content_checkpoints',array('id'=>$id));
    cp_assert(count($list)===10&&in_array($original['checkpoint_id'],array_column($list,'checkpoint_id'),true)&&is_array(WP_MCP_Lock::fresh_option('wp_mcp_checkpoint_'.$original['checkpoint_id'])),'Protected undo survives more than ten captures');
    for($i=0;$i<9;$i++){
        wp_update_post(array('ID'=>$id,'post_content'=>'Protected '.$i));
        WP_MCP_Content_Recovery::capture($id,'before_group_restore',null,true);
    }
    $holds=WP_MCP_Content_Recovery::host_holds($id);
    cp_assert(count($holds)===10,'Protected storage remains bounded to ten snapshots');
    wp_update_post(array('ID'=>$id,'post_content'=>'Another change'));
    $blocked=false;
    try{WP_MCP_Content_Recovery::capture($id);}catch(Exception $e){$blocked=$e->getMessage()==='Protected checkpoint capacity reached; host review required.';}
    cp_assert($blocked&&count(WP_MCP_Content_Recovery::host_holds($id))===10,'Full protected capacity fails closed without eviction');
    $hold=array_column($holds,null,'checkpoint_id')[$original['checkpoint_id']];
    $blocked=false;try{WP_MCP_Content_Recovery::host_release_hold($id,$original['checkpoint_id'],$hold['fingerprint']);}catch(Exception $e){$blocked=true;}
    cp_assert($blocked,'Host release requires hard emergency stop');
    define('WP_MCP_EMERGENCY_STOP',true);
    $blocked=false;try{WP_MCP_Content_Recovery::host_release_hold($id,$original['checkpoint_id'],str_repeat('f',64));}catch(Exception $e){$blocked=true;}
    cp_assert($blocked,'Wrong hold fingerprint denied');
    cp_assert(WP_MCP_Content_Recovery::host_release_hold($id,$original['checkpoint_id'],$hold['fingerprint']),'Exact hold released on stopped fixture');
    cp_assert(is_array(WP_MCP_Lock::fresh_option('wp_mcp_checkpoint_'.$original['checkpoint_id'])),'Releasing hold does not delete snapshot');
    WP_MCP_Content_Recovery::capture($id);
    cp_assert(count(WP_MCP_Content_Recovery::host_holds($id))===9&&!WP_MCP_Lock::fresh_option('wp_mcp_checkpoint_'.$original['checkpoint_id']),'Only released snapshot rotates on next capture');
}finally{
    $list=WP_MCP_Lock::fresh_option($index,array());
    foreach($list as $r)delete_option('wp_mcp_checkpoint_'.$r['checkpoint_id']);
    delete_option($index);wp_delete_post($id,true);
}
