<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function connection_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$_SERVER['HTTPS']='on';global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');
update_option('wp_mcp_chatgpt_cimd','yes',false);delete_transient('wp_mcp_chatgpt_metadata_ok');
$client=WP_MCP_OAuth::CHATGPT_CLIENT;$redirect=WP_MCP_OAuth::CHATGPT_REDIRECT;
$doc=array('client_id'=>$client,'redirect_uris'=>array($redirect),'token_endpoint_auth_method'=>'private_key_jwt','token_endpoint_auth_methods_supported'=>array('none','private_key_jwt'));
connection_assert(WP_MCP_OAuth::enabled()&&WP_MCP_OAuth::valid_chatgpt_metadata($doc),'Restricted CIMD enabled without wp-config constants');
$bad=$doc;$bad['redirect_uris']=array('https://untrusted.example.test/callback');connection_assert(!WP_MCP_OAuth::valid_chatgpt_metadata($bad),'Unexpected redirect metadata rejected');
$bad=$doc;$bad['token_endpoint_auth_methods_supported']=array('private_key_jwt');connection_assert(!WP_MCP_OAuth::valid_chatgpt_metadata($bad),'Unsupported client auth rejected');
$fetches=0;
add_filter('pre_http_request',function($pre,$args,$url)use($client,$doc,&$fetches){
    if($url!==$client)throw new RuntimeException('Unexpected outbound URL: '.$url);
    $fetches++;
    return array('headers'=>array(),'body'=>wp_json_encode($doc),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
},10,3);
$req=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
$req->set_body_params(array('grant_type'=>'authorization_code','client_id'=>'https://untrusted.example.test/client.json'));
connection_assert(WP_MCP_OAuth::token($req)->get_status()===401&&$fetches===0,'Unknown client rejected without outbound fetch');
$verifier=str_repeat('x',64);$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
$store=new ReflectionMethod('WP_MCP_OAuth','store');$store->setAccessible(true);
$code=$store->invoke(null,'code',$admin->ID,array('challenge'=>$challenge,'scopes'=>array('wp:read','wp:write'),'resource'=>WP_MCP_OAuth::resource(),'client_id'=>$client,'redirect_uri'=>$redirect),300);
$req->set_body_params(array('grant_type'=>'authorization_code','client_id'=>$client,'redirect_uri'=>$redirect,'resource'=>WP_MCP_OAuth::resource(),'code'=>$code,'code_verifier'=>$verifier));
$res=WP_MCP_OAuth::token($req);$tokens=$res->get_data();
connection_assert($res->get_status()===200&&!empty($tokens['access_token'])&&$fetches===1,'Fixed metadata checked and PKCE tokens issued');
$identity=WP_MCP_OAuth::identity('Bearer '.$tokens['access_token']);$authority=WP_MCP_OAuth::job_authority($identity);
connection_assert(WP_MCP_OAuth::job_active($authority,$admin->ID),'Write family can authorize queued operations');
$req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>$client,'refresh_token'=>$tokens['refresh_token'],'scope'=>'wp:read'));
$res=WP_MCP_OAuth::token($req);$reduced=$res->get_data();
connection_assert($res->get_status()===200&&$reduced['scope']==='wp:read','Refresh narrows scope');
connection_assert(!WP_MCP_OAuth::identity('Bearer '.$tokens['access_token'])&&!WP_MCP_OAuth::job_active($authority,$admin->ID),'Scope reduction revokes old write token and queued write authority');
connection_assert(WP_MCP_OAuth::identity('Bearer '.$reduced['access_token'])['scopes']===array('wp:read'),'Reduced read token works');
update_option('wp_mcp_chatgpt_cimd','no',false);delete_transient('wp_mcp_chatgpt_metadata_ok');
connection_assert(!WP_MCP_OAuth::identity('Bearer '.$reduced['access_token']),'Disabling CIMD invalidates the grant');
define('WP_MCP_ALLOWED_REST_READS',array('/mcp-ci/v1/read','/mcp-ci/v1/denied','/wp-mcp/v1/mcp'));
define('WP_MCP_ALLOWED_READ_ABILITIES',array('mcp-ci/echo-read','mcp-ci/permission-denied','mcp-ci/write-test','mcp-ci/internal-test'));
function integration_tool($n,$a=array()){return WP_MCP_Integrations::dispatch($n,$a);}
function must_deny($n,$a,$msg){$blocked=false;try{integration_tool($n,$a);}catch(Exception $e){$blocked=true;}connection_assert($blocked,$msg);}
$r=integration_tool('wp_integration_rest_read',array('route'=>'/mcp-ci/v1/read','query_json'=>'{"value":7}'));
connection_assert((int)$r['value']===7&&$r['context']==='view','Allowlisted native REST read');
must_deny('wp_integration_rest_read',array('route'=>'/wp/v2/users'),'Unlisted REST route denied');
must_deny('wp_integration_rest_read',array('route'=>'/wp-mcp/v1/mcp'),'Recursive MCP route denied');
must_deny('wp_integration_rest_read',array('route'=>'/mcp-ci/v1/denied'),'Native REST permission respected');
must_deny('wp_integration_rest_read',array('route'=>'/mcp-ci/v1/read','query_json'=>'{"_method":"POST"}'),'Method override denied');
$r=integration_tool('wp_integration_run_read_ability',array('name'=>'mcp-ci/echo-read','input_json'=>'{"value":7}'));
connection_assert($r['value']===7,'Native allowlisted ability executed');
must_deny('wp_integration_run_read_ability',array('name'=>'mcp-ci/echo-read','input_json'=>'{"value":"wrong"}'),'Native ability schema validation');
must_deny('wp_integration_run_read_ability',array('name'=>'mcp-ci/permission-denied','input_json'=>'{"value":7}'),'Native ability permission respected');
must_deny('wp_integration_run_read_ability',array('name'=>'mcp-ci/write-test','input_json'=>'{"value":7}'),'Write ability not exposed as read');
must_deny('wp_integration_run_read_ability',array('name'=>'mcp-ci/internal-test','input_json'=>'{"value":7}'),'Internal-only ability denied');
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);must_deny('wp_list_allowed_integrations',array(),'Subscriber cannot discover owner allowlists');
echo "Connection and integration tests complete; metadata network mocked, no real ChatGPT login.\n";
