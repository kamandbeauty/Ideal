<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function sec_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');
$sub=get_user_by('login','mcp-test-subscriber');
if(!$admin||!$sub)throw new RuntimeException('Missing fixtures.');
$_SERVER['HTTPS']='on';
wp_set_current_user($admin->ID);
function sec_rpc($name,$args){
    $r=new WP_REST_Request('POST','/wp-mcp/v1/mcp');
    $r->set_header('Content-Type','application/json');$r->set_header('Accept','application/json');
    $r->set_body(wp_json_encode(array('jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>array('name'=>$name,'arguments'=>(object)$args))));
    return rest_do_request($r);
}
function sec_data($response){
    $d=$response->get_data();
    if($response->get_status()!==200||!isset($d['result'])||$d['result']['isError'])throw new RuntimeException('Unexpected tool failure.');
    return $d['result']['structuredContent']['result'];
}
$id=0;
try{
    $created=sec_data(sec_rpc('wp_create_content',array('type'=>'post','title'=>'MCP SQL XSS isolated fixture','content'=>'<p>Allowed <strong>text</strong></p><script>window.ci_xss=1;</script><img src="x" onerror="window.ci_xss=2"><a href="javascript:alert(1)">Unsafe link</a>')));
    $id=(int)$created['id'];$body=get_post($id)->post_content;
    sec_assert(stripos($body,'<script')===false&&stripos($body,'onerror=')===false&&stripos($body,'javascript:')===false&&strpos($body,'<strong>text</strong>')!==false,'Stored XSS input sanitized by native content path');
    $found=sec_data(sec_rpc('wp_list_content',array('type'=>'post','status'=>'draft','search'=>'MCP SQL XSS isolated fixture')));
    sec_assert(in_array($id,array_column($found,'id'),true),'Control query finds fixture');
    $found=sec_data(sec_rpc('wp_list_content',array('type'=>'post','status'=>'draft','search'=>"' OR 1=1 -- ")));
    sec_assert(!in_array($id,array_column($found,'id'),true),'SQL metacharacters remain search data');
    $bad=sec_rpc('wp_integration_rest_read',array('route'=>"/wp/v2/posts/1 OR 1=1"));
    sec_assert($bad->get_data()['result']['isError']===true,'SQL-like REST route denied');
    // Real native queries: verify special characters remain data and exact
    // allowlists exclude recursive MCP routes irrespective of letter case.
    global $wpdb;
    foreach(array("x' OR 'x'='x","%_","x') UNION SELECT 1 -- ","x' /* comment */","x\\' OR 1=1 -- ") as $probe){
        $found=sec_data(sec_rpc('wp_list_content',array('type'=>'post','status'=>'draft','search'=>$probe)));
        sec_assert(!in_array($id,array_column($found,'id'),true)&&$wpdb->last_error==='','SQL search input remains bounded data');
    }
    foreach(array("1 OR 1=1","1; SELECT 1","1'","0") as $probe){
        $bad=sec_rpc('wp_get_content',array('id'=>$probe));
        sec_assert($bad->get_data()['result']['isError']===true,'Nonvalid content ID rejected');
    }
    define('WP_MCP_ALLOWED_REST_READS',array('/wp/v2/posts','/WP-MCP/v1/mcp'));
    define('WP_MCP_ALLOWED_REST_WRITES',array('POST /WP-MCP/v1/mcp'));
    $allow=WP_MCP_Integrations::dispatch('wp_list_allowed_integrations',array());
    sec_assert($allow['rest_get_routes']===array('/wp/v2/posts')&&$allow['rest_write_routes']===array(),'Mixed-case MCP namespace excluded from native allowlists');
    foreach(array('{"_method":"POST"}','{"context":"edit"}','{"rest_route":"/wp-mcp/v1/mcp"}','{"search":{"unexpected":"value"}}') as $probe){
        $bad=sec_rpc('wp_integration_rest_read',array('route'=>'/wp/v2/posts','query_json'=>$probe));
        sec_assert($bad->get_data()['result']['isError']===true,'Transport override or non-scalar REST query rejected');
    }
    $key='wp_mcp_ci_sql_'.bin2hex(random_bytes(6));$state=array('state'=>'pending','value'=>"literal \' OR 1=1 -- ");
    add_option($key,$state,'',false);
    try{
        $next=array('state'=>'executing','value'=>"quote \' and percent % underscore _");
        WP_MCP_Lock::transition($key,$state,$next);
        sec_assert(WP_MCP_Lock::fresh_option($key)===$next,'CAS preserves SQL metacharacters in serialized data');
        sec_assert(WP_MCP_Lock::fresh_option($key."' OR 1=1 -- ",null)===null,'Prepared state lookup does not select other rows');
    }finally{delete_option($key);}

    wp_set_current_user($sub->ID);
    $bad=sec_rpc('wp_get_content',array('id'=>$id));
    sec_assert($bad->get_data()['result']['isError']===true,'Subscriber cannot read another account draft');
    wp_set_current_user($admin->ID);
    $settings=WP_MCP_Site_Settings::dispatch('wp_get_site_settings',array());
    $proposal=WP_MCP_Site_Settings::dispatch('wp_request_site_settings',array('expected_sha256'=>$settings['sha256'],'title'=>'MCP CSRF fixture'));
    $before=get_option('blogname');$pid=$proposal['proposal_id'];
    $post=$_POST;$request=$_REQUEST;$oldmethod=$_SERVER['REQUEST_METHOD']??null;
    $die=function(){return function(){throw new RuntimeException('CI intercepted wp_die');};};
    add_filter('wp_die_handler',$die);
    try{
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=array('id'=>$pid,'decision'=>'approve','_wpnonce'=>'invalid');
        $_REQUEST=$_POST;
        $denied=false;
        try{WP_MCP_Operation_Review::review();}catch(RuntimeException $e){$denied=true;}
        sec_assert($denied&&get_option('blogname')===$before&&get_option('wp_mcp_operation_'.$pid)['state']==='pending','Invalid CSRF nonce cannot approve sensitive operation');
    }finally{
        remove_filter('wp_die_handler',$die);$_POST=$post;$_REQUEST=$request;
        if($oldmethod===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$oldmethod;
        delete_option('wp_mcp_operation_'.$pid);
    }
    // Real local resolver and native URL validation, no remote server or exploit target.
    define('WP_MCP_ALLOWED_IMAGE_HOSTS',array('localhost'));
    $lookups=gethostbynamel('localhost');
    sec_assert(is_array($lookups)&&in_array('127.0.0.1',$lookups,true),'Controlled local DNS fixture resolves to loopback');
    $http_calls=0;$watch=function($pre,$args,$url)use(&$http_calls){$http_calls++;return $pre;};
    add_filter('pre_http_request',$watch,1,3);
    try{
        $denied=false;
        try{WP_MCP_File_Transfer::dispatch('wp_import_image_url',array('url'=>'https://localhost/mcp-fixture.png','alt'=>'Local negative fixture'));}catch(Exception $e){$denied=strpos($e->getMessage(),'destination denied')!==false||strpos($e->getMessage(),'DNS verification failed')!==false;}
        sec_assert($denied&&$http_calls===0,'Allowlisted private hostname denied before any HTTP request');
    }finally{remove_filter('pre_http_request',$watch,1);}
    sec_assert(wp_http_validate_url('https://127.0.0.1/mcp-fixture.png')===false,'Native WordPress safe HTTP rejects loopback');
    $address_check=new ReflectionMethod('WP_MCP_File_Transfer','public_address');$address_check->setAccessible(true);
    foreach(array('127.0.0.1','10.1.2.3','169.254.169.254','100.64.0.1','192.0.2.1','198.18.0.1','224.0.0.1','::1','::ffff:127.0.0.1','fc00::1','fe80::1','2001:db8::1') as $ip)sec_assert(!$address_check->invoke(null,$ip),'Nonpublic address rejected: '.$ip);
    if(function_exists('curl_init')){
        $opts=new ReflectionMethod('WP_MCP_File_Transfer','pinned_options');$opts->setAccessible(true);
        $config=$opts->invoke(null,'https://image-fixture.example/image.png','93.184.216.34');
        sec_assert($config[CURLOPT_RESOLVE]===array('image-fixture.example:443:93.184.216.34')&&$config[CURLOPT_IPRESOLVE]===CURL_IPRESOLVE_V4,'Verified address pinned to actual transport');
        sec_assert($config[CURLOPT_PROXY]===''&&$config[CURLOPT_NOPROXY]==='*'&&$config[CURLOPT_FOLLOWLOCATION]===false&&$config[CURLOPT_SSL_VERIFYPEER]===true&&$config[CURLOPT_SSL_VERIFYHOST]===2,'Pinned transport disables proxy and redirects, keeps TLS verification');
        $blocked=false;try{$opts->invoke(null,'https://image-fixture.example/image.png','127.0.0.1');}catch(Exception $e){$blocked=true;}
        sec_assert($blocked,'Rebound private address denied at transport boundary');
    }
}finally{
    wp_set_current_user($admin->ID);
    if($id)wp_delete_post($id,true);
}
