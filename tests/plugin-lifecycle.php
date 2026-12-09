<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
function life_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$mode=getenv('MCP_LIFECYCLE_MODE');
$key='wp_mcp_ci_lifecycle_fixture';
if($mode==='seed'){
    $post=wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'Lifecycle fixture','post_content'=>'Preserve me'),true);
    if(is_wp_error($post)||!$post)throw new RuntimeException('Fixture creation failed.');
    $cp=WP_MCP_Content_Recovery::capture($post,'before_group_restore',null,true);
    $id=bin2hex(random_bytes(16));$uncertain=bin2hex(random_bytes(16));$generation=WP_MCP_Batch::generation();
    $j=array('id'=>$id,'uid'=>$admin->ID,'generation'=>$generation,'kind'=>'wp_queue_article_schedule','state'=>'queued','created'=>time(),'items'=>array(array('id'=>$post,'utc'=>gmdate('Y-m-d\TH:i:s\Z',time()+7200))),'next'=>0,'results'=>array());
    $u=$j;$u['id']=$uncertain;$u['state']='running';$u['inflight']=0;
    add_option('wp_mcp_job_'.$id,$j,'',false);add_option('wp_mcp_job_'.$uncertain,$u,'',false);
    life_assert(wp_schedule_single_event(time()+600,'wp_mcp_batch_tick',array($id),true)===true,'Queue fixture scheduled');
    add_option($key,array('post'=>$post,'checkpoint'=>$cp['checkpoint_id'],'job'=>$id,'uncertain'=>$uncertain,'generation'=>$generation,'config_hash'=>hash('sha256',maybe_serialize(WP_MCP_Internal_Linking::config()))),'',false);
    return;
}
$f=WP_MCP_Lock::fresh_option($key);
life_assert(is_array($f)&&get_post($f['post'])->post_content==='Preserve me','Native content survives replacement/reinstallation');
life_assert(is_array(WP_MCP_Lock::fresh_option('wp_mcp_checkpoint_'.$f['checkpoint'])),'Recovery payload survives');
life_assert(hash('sha256',maybe_serialize(WP_MCP_Internal_Linking::config()))===$f['config_hash'],'Linking configuration preserved');
life_assert(wp_next_scheduled('wp_mcp_maintenance')!==false&&wp_next_scheduled('wp_mcp_oauth_cleanup')!==false,'Maintenance schedules restored');
if($mode==='replace')return;
life_assert(WP_MCP_Batch::generation()!==$f['generation'],'Normal deactivation invalidates old batch generation');
life_assert(wp_next_scheduled('wp_mcp_batch_tick',array($f['job']))===false,'Old batch cron removed');
$summary=WP_MCP_Batch::dispatch('wp_get_batch',array('job_id'=>$f['job']));
life_assert($summary['state']==='security_stopped'&&$summary['failure_stage']==='plugin_lifecycle','Old queued operation shown stopped without replay');
$summary=WP_MCP_Batch::dispatch('wp_get_batch',array('job_id'=>$f['uncertain']));
life_assert($summary['state']==='needs_review'&&$summary['uncertain_item']===0,'In-flight uncertainty remains visible');
WP_MCP_Batch::tick($f['job']);WP_MCP_Batch::tick($f['uncertain']);
life_assert(WP_MCP_Lock::fresh_option('wp_mcp_job_'.$f['job'])['state']==='security_stopped'&&WP_MCP_Lock::fresh_option('wp_mcp_job_'.$f['uncertain'])['state']==='needs_review'&&get_post($f['post'])->post_status==='draft','Manual tick cannot replay old queue or hide uncertainty');
if($mode==='reinstall'){
    $idx='wp_mcp_checkpoint_index_'.$f['post'];foreach(WP_MCP_Lock::fresh_option($idx,array()) as $cp)delete_option('wp_mcp_checkpoint_'.$cp['checkpoint_id']);
    delete_option($idx);delete_option('wp_mcp_job_'.$f['job']);delete_option('wp_mcp_job_'.$f['uncertain']);delete_option($key);wp_delete_post($f['post'],true);
}
