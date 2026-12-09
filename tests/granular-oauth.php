<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function granular_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');
if(!$admin)throw new RuntimeException('Missing administrator fixture.');
wp_set_current_user($admin->ID);
$_SERVER['HTTPS']='on';global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');
define('WP_MCP_OAUTH_CLIENT_ID','granular-ci');
define('WP_MCP_OAUTH_REDIRECT_URI','https://client.example.test/callback');
$store=new ReflectionMethod('WP_MCP_OAuth','store');$store->setAccessible(true);
$verifier=str_repeat('g',64);
$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
function granular_grant($scopes,$store,$admin,$challenge,$verifier){
    $code=$store->invoke(null,'code',$admin->ID,array('challenge'=>$challenge,'scopes'=>$scopes,'resource'=>WP_MCP_OAuth::resource(),'client_id'=>WP_MCP_OAUTH_CLIENT_ID,'redirect_uri'=>WP_MCP_OAUTH_REDIRECT_URI),300);
    $r=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
    $r->set_body_params(array('grant_type'=>'authorization_code','client_id'=>WP_MCP_OAUTH_CLIENT_ID,'redirect_uri'=>WP_MCP_OAUTH_REDIRECT_URI,'resource'=>WP_MCP_OAuth::resource(),'code'=>$code,'code_verifier'=>$verifier));
    return WP_MCP_OAuth::token($r);
}
function granular_call($name,$args,$token=null){
    $r=new WP_REST_Request('POST','/wp-mcp/v1/mcp');
    $r->set_header('Content-Type','application/json');$r->set_header('Accept','application/json');
    if($token)$r->set_header('Authorization','Bearer '.$token);
    $r->set_body(wp_json_encode(array('jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>array('name'=>$name,'arguments'=>(object)$args))));
    return rest_do_request($r);
}
$legacy=granular_grant(array('wp:read','wp:write'),$store,$admin,$challenge,$verifier)->get_data();
granular_assert(!empty($legacy['access_token']),'Legacy token fixture issued');
define('WP_MCP_GRANULAR_OAUTH',true);
granular_assert(!WP_MCP_OAuth::identity('Bearer '.$legacy['access_token']),'Strict mode rejects preexisting broad token');
$metadata=WP_MCP_OAuth::resource_metadata()->get_data();
granular_assert(in_array('wp:tool:wp_site_info',$metadata['scopes_supported'],true)&&!in_array('wp:write',$metadata['scopes_supported'],true),'Metadata advertises only exact scopes in strict mode');
$tools=array_column(WordPress_MCP_Bridge::registered_tools(),null,'name');
granular_assert($tools['wp_create_content']['securitySchemes'][0]['scopes']===array('wp:tool:wp_create_content'),'Tool metadata matches runtime scope');
$parse=new ReflectionMethod('WP_MCP_OAuth','scopes');$parse->setAccessible(true);
granular_assert($parse->invoke(null,'wp:write')===false&&$parse->invoke(null,'wp:tool:nonexistent')===false,'Broad and unknown scopes rejected');
$res=granular_grant(array('wp:tool:wp_site_info','wp:tool:wp_queue_article_schedule'),$store,$admin,$challenge,$verifier);
$tokens=$res->get_data();
granular_assert($res->get_status()===200&&!empty($tokens['access_token']),'Exact OAuth scopes issued via PKCE');
$token=$tokens['access_token'];
$good=granular_call('wp_site_info',array(),$token);
granular_assert($good->get_status()===200&&!$good->get_data()['result']['isError'],'Authorized exact tool succeeds');
$bad=granular_call('wp_create_content',array('type'=>'post','title'=>'Granular denied fixture','content'=>'x'),$token);
granular_assert($bad->get_status()===403&&!get_page_by_title('Granular denied fixture',OBJECT,'post'),'Different write tool denied despite administrator ambient user');
$bad=granular_call('wp_list_users',array(),$token);
granular_assert($bad->get_status()===403,'Other read tool denied');
$bad=granular_call('wp_site_info',array());
granular_assert($bad->get_status()===200&&$bad->get_data()['result']['isError'],'Ambient login cannot bypass strict OAuth');
$upload=new WP_REST_Request('POST','/wp-mcp/v1/images');$upload->set_header('Authorization','Bearer '.$token);
granular_assert(is_wp_error(WP_MCP_Image_Receiver::authorize($upload)),'Unscoped multipart upload denied');
$identity=WP_MCP_OAuth::identity('Bearer '.$token);
$authority=WP_MCP_OAuth::job_authority($identity,'wp_queue_article_schedule');
granular_assert(WP_MCP_OAuth::job_active($authority,$admin->ID,'wp_queue_article_schedule'),'Exact queued tool authority valid');
granular_assert(!WP_MCP_OAuth::job_active($authority,$admin->ID,'wc_queue_stock_batch'),'Queue authority cannot be reused for another tool');
$draft=wp_insert_post(array('post_title'=>'Granular queue fixture','post_status'=>'draft','post_type'=>'post','post_author'=>$admin->ID),true);
if(is_wp_error($draft)||!$draft)throw new RuntimeException('Draft fixture failed.');
$jid=null;
try{
    $queued=granular_call('wp_queue_article_schedule',array('items'=>array(array('id'=>$draft,'utc'=>gmdate('Y-m-d\TH:i:s\Z',time()+7200)))),$token);
    $q=$queued->get_data()['result'];
    granular_assert(!$q['isError']&&$q['structuredContent']['result']['state']==='queued','Exact tool can queue a real job');
    $jid=$q['structuredContent']['result']['job_id'];
    $refresh=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
    $refresh->set_body_params(array('grant_type'=>'refresh_token','client_id'=>WP_MCP_OAUTH_CLIENT_ID,'refresh_token'=>$tokens['refresh_token'],'scope'=>'wp:tool:wp_create_content'));
    granular_assert(WP_MCP_OAuth::token($refresh)->get_status()===400,'Refresh cannot add another tool');
    $refresh->set_body_params(array('grant_type'=>'refresh_token','client_id'=>WP_MCP_OAUTH_CLIENT_ID,'refresh_token'=>$tokens['refresh_token'],'scope'=>'wp:tool:wp_site_info'));
    $new=WP_MCP_OAuth::token($refresh);
    granular_assert($new->get_status()===200&&!WP_MCP_OAuth::job_active($authority,$admin->ID,'wp_queue_article_schedule'),'Scope reduction revokes queued tool authority');
    WP_MCP_Batch::tick($jid);
    granular_assert(get_option('wp_mcp_job_'.$jid)['state']==='revoked'&&get_post_status($draft)==='draft','Revoked exact scope prevents scheduled effects');
    // Simulate a durable in-flight marker from a process that exited before
    // recording its outcome. Revocation must not disguise that uncertainty.
    $key='wp_mcp_job_'.$jid;$saved=WP_MCP_Lock::fresh_option($key);
    $interrupted=$saved;$interrupted['state']='running';$interrupted['inflight']=0;
    WP_MCP_Lock::transition($key,$saved,$interrupted);
    WP_MCP_Batch::tick($jid);
    $uncertain=WP_MCP_Lock::fresh_option($key);
    granular_assert($uncertain['state']==='needs_review'&&$uncertain['inflight']===0&&get_post_status($draft)==='draft','In-flight uncertainty survives revocation without replay');
    WP_MCP_Batch::dispatch('wp_cancel_batch',array('job_id'=>$jid));
    granular_assert(WP_MCP_Lock::fresh_option($key)['state']==='needs_review','Cancellation cannot hide uncertain work');
}finally{
    if($jid){wp_clear_scheduled_hook('wp_mcp_batch_tick',array($jid));delete_option('wp_mcp_job_'.$jid);}
    wp_delete_post($draft,true);
}
