<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||(int)EMPTY_TRASH_DAYS!==0)throw new RuntimeException('Disposable WordPress with trash disabled required.');
$admin=get_user_by('login','mcp-test-admin');
if(!$admin)throw new RuntimeException('Test administrator missing.');
wp_set_current_user($admin->ID);
$id=wp_insert_post(array('post_title'=>'MCP disabled trash fixture','post_type'=>'post','post_status'=>'draft','post_author'=>$admin->ID),true);
if(is_wp_error($id)||!$id)throw new RuntimeException('Cannot create fixture.');
try{
    $dispatch=new ReflectionMethod('WordPress_MCP_Bridge','dispatch');$dispatch->setAccessible(true);
    $denied=false;
    try{$dispatch->invoke(null,'wp_delete_content',array('id'=>$id));}catch(Exception $e){$denied=strpos($e->getMessage(),'Trash is disabled')!==false;}
    if(!$denied||get_post_status($id)!=='draft')throw new RuntimeException('MCP must refuse permanent deletion when trash is disabled.');
    echo "OK: Trash-disabled configuration preserves original content and ID.\n";
}finally{if(get_post($id))wp_delete_post($id,true);}
