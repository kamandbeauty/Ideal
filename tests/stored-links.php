<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function sl_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$before=WP_MCP_Internal_Linking::config();$id=0;$proposal=null;
$dir=sys_get_temp_dir().'/mcp-stored-'.bin2hex(random_bytes(6));mkdir($dir,0700);
$archive='wordpress-20260101T000000Z-.mcp-backup.fixture.tar.age';
$digest=hash('sha256','fixture archive metadata');
file_put_contents($dir.'/'.$archive,'fixture archive metadata');
file_put_contents($dir.'/.mcp-backup-status.json',wp_json_encode(array('schema'=>1,'state'=>'created','started_at'=>time(),'interval_hours'=>24,'last_success'=>array('archive'=>$archive,'bytes'=>filesize($dir.'/'.$archive),'sha256'=>$digest,'finished_at'=>time()))));
define('WP_MCP_BACKUP_STATUS_DIR',$dir);
define('WP_MCP_VERIFIED_BACKUP_SHA256',$digest);
define('WP_MCP_ALLOW_STORED_LINKS',true);
try{
    $id=wp_insert_post(array('post_title'=>'Stored link fixture','post_content'=>'<p>book and <a href="https://example.test/manual/">manual link</a></p>','post_type'=>'post','post_status'=>'publish'),true);
    if(is_wp_error($id))throw new RuntimeException('Fixture unavailable.');
    $config=WP_MCP_Internal_Link_Engine::defaults();$config['enabled']=true;
    $config['groups']=array(array('url'=>home_url('/destination/'),'keywords'=>array('book')));
    $config=WP_MCP_Internal_Link_Engine::validate($config);update_option(WP_MCP_Internal_Linking::OPTION,$config,false);
    $p=WP_MCP_Stored_Links::dispatch('wp_preview_stored_internal_links',array('id'=>$id));
    sl_assert($p['inserted']===1&&strpos($p['preview_html'],'https://example.test/manual/')!==false,'Preview preserves manual unrelated link');
    $a=array_intersect_key($p,array_flip(array('id','expected_sha256','config_sha256','preview_sha256')));$a['backup_sha256']=str_repeat('f',64);
    $blocked=false;try{WP_MCP_Stored_Links::dispatch('wp_request_store_internal_links',$a);}catch(Exception $e){$blocked=true;}
    sl_assert($blocked,'Wrong host backup digest denied');
    $a['backup_sha256']=$digest;
    $proposal=WP_MCP_Stored_Links::dispatch('wp_request_store_internal_links',$a);
    sl_assert(strpos(get_post($id)->post_content,'/destination/')===false,'Stored write waits for review');
    $decide=new ReflectionMethod('WP_MCP_Operation_Review','decide');$decide->setAccessible(true);
    $r=$decide->invoke(null,$proposal['proposal_id'],'approve');
    sl_assert($r['state']==='applied'&&strpos(get_post($id)->post_content,'/destination/')!==false&&$r['stored_links_journal']['state']==='applied','Approved stored links persisted with journal');
    $list=array_column(WP_MCP_Content_Recovery::dispatch('wp_list_content_checkpoints',array('id'=>$id)),null,'checkpoint_id');
    sl_assert(!empty($list[$r['result']['undo_checkpoint']]['protected']),'Stored-link undo checkpoint protected against rotation');
    $now=WP_MCP_Content_Recovery::dispatch('wp_get_content_checkpoint_state',array('id'=>$id));
    $undo=WP_MCP_Content_Recovery::dispatch('wp_request_content_checkpoint_restore',array('id'=>$id,'checkpoint_id'=>$r['result']['undo_checkpoint'],'expected_sha256'=>$now['sha256']));
    $r=$decide->invoke(null,$undo['proposal_id'],'approve');
    sl_assert($r['state']==='applied'&&strpos(get_post($id)->post_content,'/destination/')===false,'Approved checkpoint undo removes stored links');
    wp_update_post(array('ID'=>$id,'post_content'=>'<!-- wp:paragraph --><p>book</p><!-- /wp:paragraph -->'));
    $blocked=false;try{WP_MCP_Stored_Links::dispatch('wp_preview_stored_internal_links',array('id'=>$id));}catch(Exception $e){$blocked=true;}
    sl_assert($blocked,'Serialized block content refused for stored mode');
}finally{
    update_option(WP_MCP_Internal_Linking::OPTION,$before,false);
    if(is_int($id)&&$id)wp_delete_post($id,true);
    if($proposal){delete_option('wp_mcp_operation_'.$proposal['proposal_id']);delete_option('wp_mcp_stored_links_'.$proposal['proposal_id']);}
    unlink($dir.'/'.$archive);unlink($dir.'/.mcp-backup-status.json');rmdir($dir);
}
