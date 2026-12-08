<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function link_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$id=wp_insert_post(array('post_title'=>'Link audit fixture','post_type'=>'post','post_status'=>'publish'),true);
$origin=rtrim(home_url('/'),'/');$html='<html><body><a href="/valid/">Valid</a><a href="/missing/">Missing</a><a href="/redirect/">Redirect</a><a href="/checkout/">Checkout</a><a href="/wp-admin/">Admin</a><a href="/valid/?action=delete">Action</a><a href="https://elsewhere.test/">External</a></body></html>';
$mock=function($pre,$args,$url)use($html,$origin){
    $method=$args['method'];if($method==='GET')return array('headers'=>array('content-type'=>'text/html'),'body'=>$html,'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
    $code=array($origin.'/valid/'=>200,$origin.'/missing/'=>404,$origin.'/redirect/'=>301)[$url]??null;
    if(!$code)throw new RuntimeException('Unexpected link check.');
    return array('headers'=>array(),'body'=>'','response'=>array('code'=>$code,'message'=>'Fixture'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$mock,10,3);$r=WP_MCP_Link_Audit::dispatch('wp_audit_internal_links',array('id'=>$id,'limit'=>8));remove_filter('pre_http_request',$mock,10);
link_assert(array_column($r['results'],'state')===array('head_success','head_reports_missing','redirect_review')&&$r['skipped_links']===4,'Internal HEAD checks distinguish missing and redirect; unsafe links excluded');
link_assert(WP_MCP_Link_Audit::candidate('/%2e%2e/wp-admin/',$origin,array('/wp-admin'))===null,'Encoded traversal excluded');
wp_delete_post($id,true);
