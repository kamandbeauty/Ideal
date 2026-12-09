<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$ids=array();$before=WP_MCP_Internal_Linking::config();
try{
    $c=WP_MCP_Internal_Link_Engine::defaults();$c['post_types']=array('post');update_option(WP_MCP_Internal_Linking::OPTION,$c,false);
    $phrase='Unique orphan phrase '.bin2hex(random_bytes(5));
    $target=wp_insert_post(array('post_type'=>'post','post_status'=>'publish','post_title'=>$phrase,'post_content'=>'Target body'),true);$ids[]=$target;
    $source=wp_insert_post(array('post_type'=>'post','post_status'=>'publish','post_title'=>'Graph source','post_content'=>'<p>'.$phrase.'</p>'),true);$ids[]=$source;
    if(is_wp_error($target)||is_wp_error($source))throw new RuntimeException('Fixture creation failed');
    $r=WP_MCP_Internal_Linking::dispatch('wp_audit_orphan_content',array('limit'=>50));$rows=array_column($r['results'],null,'id');
    if(!isset($rows[$target])||!in_array($source,array_column($rows[$target]['suggestions'],'source_id'),true))throw new RuntimeException('Candidate/suggestion missing');
    echo "OK: possible orphan and contextual source suggestion\n";
    wp_update_post(wp_slash(array('ID'=>$source,'post_content'=>'<p><a href="'.esc_url(get_permalink($target)).'">'.$phrase.'</a></p>')));
    $r=WP_MCP_Orphan_Content::scan(0,50);
    if(in_array($target,array_column($r['results'],'id'),true))throw new RuntimeException('Linked target still orphan candidate');
    echo "OK: actual incoming editorial anchor excludes target\n";
    wp_set_current_user(get_user_by('login','mcp-test-subscriber')->ID);$blocked=false;
    try{WP_MCP_Orphan_Content::scan(0,50);}catch(Exception $e){$blocked=true;}
    if(!$blocked)throw new RuntimeException('Unauthorized graph read');
}finally{
    wp_set_current_user($admin->ID);update_option(WP_MCP_Internal_Linking::OPTION,$before,false);
    foreach($ids as $id)if(is_int($id))wp_delete_post($id,true);
}
