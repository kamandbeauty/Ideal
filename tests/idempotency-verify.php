<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-ci');wp_set_current_user($admin->ID);
$key=getenv('MCP_IDEM_KEY');$title=getenv('MCP_IDEM_TITLE');
$posts=get_posts(array('post_type'=>'post','post_status'=>'draft','title'=>$title,'numberposts'=>10));
if(count($posts)!==1)throw new RuntimeException('Expected exactly one post');
$call=new ReflectionMethod('WordPress_MCP_Bridge','call_tool');$call->setAccessible(true);
$args=array('type'=>'post','title'=>$title,'content'=>'Fixture','idempotency_key'=>$key);
$r=$call->invoke(null,1,array('name'=>'wp_create_content','arguments'=>$args))->get_data()['result'];
if($r['isError']||empty($r['structuredContent']['result']['duplicate'])||$r['structuredContent']['result']['receipt_state']!=='returned')throw new RuntimeException('Completed duplicate did not return receipt');
$args['content']='Changed';
$r=$call->invoke(null,1,array('name'=>'wp_create_content','arguments'=>$args))->get_data()['result'];
if(!$r['isError'])throw new RuntimeException('Conflicting request key accepted');
define('WP_MCP_REQUIRE_IDEMPOTENCY',true);unset($args['idempotency_key']);
$r=$call->invoke(null,1,array('name'=>'wp_create_content','arguments'=>$args))->get_data()['result'];
if(!$r['isError'])throw new RuntimeException('Strict missing-key write accepted');
wp_delete_post($posts[0]->ID,true);
delete_option(WP_MCP_Receipt::PREFIX.hash('sha256',$admin->ID.'|'.$key));
echo "OK: exact replay, changed arguments and strict missing-key request handled without duplicate post\n";
