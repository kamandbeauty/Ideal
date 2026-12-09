<?php
if(!defined('ABSPATH'))exit;
function policy_assert($ok,$msg){if(!$ok)throw new Exception($msg);echo "OK: ".$msg."\n";}
$admin=get_user_by('login','mcp-test-admin');
$sub=wp_insert_user(array('user_login'=>'policy-ci-'.bin2hex(random_bytes(4)),'user_pass'=>wp_generate_password(),'role'=>'subscriber'));
if(is_wp_error($sub))throw new Exception('Could not create fixture');
wp_set_current_user($admin->ID);
$apply=new ReflectionMethod('WP_MCP_Tool_Policy','apply');$apply->setAccessible(true);
$state=new ReflectionMethod('WP_MCP_Tool_Policy','state');$state->setAccessible(true);
function policy_rev($state){return $state->invoke(null)['revision'];}
try{
    delete_option(WP_MCP_Tool_Policy::KEY);
    policy_assert(WP_MCP_Security_Policy::allows($admin->ID,'wp_site_info'),'Compatibility default allows existing authority');
    $apply->invoke(null,'initial','save',$admin->ID,array('wp_site_info'),false);
    $apply->invoke(null,policy_rev($state),'enable',0,array(),false);
    policy_assert(WP_MCP_Security_Policy::allows($admin->ID,'wp_site_info')&&!WP_MCP_Security_Policy::allows($admin->ID,'wp_create_content'),'Exact panel allowlist');
    policy_assert(!WP_MCP_Security_Policy::allows($sub,'wp_site_info'),'Unlisted account blocked');
    $rev=policy_rev($state);
    $denied=false;try{$apply->invoke(null,'initial','disable',0,array(),true);}catch(Throwable $e){$denied=true;}
    policy_assert($denied,'Stale form rejected');
    $denied=false;try{$apply->invoke(null,$rev,'disable',0,array(),false);}catch(Throwable $e){$denied=true;}
    policy_assert($denied,'Disable requires explicit confirmation');
    $denied=false;try{$apply->invoke(null,$rev,'save',$sub,array('unregistered_ci_tool'),false);}catch(Throwable $e){$denied=true;}
    policy_assert($denied,'Unregistered tool rejected');
    wp_set_current_user($sub);
    $denied=false;try{$apply->invoke(null,$rev,'disable',0,array(),true);}catch(Throwable $e){$denied=true;}
    policy_assert($denied,'Subscriber cannot change policy');
    wp_set_current_user($admin->ID);
    define('WP_MCP_ALLOWED_TOOLS_BY_USER',array($admin->ID=>array('wp_site_info','wp_get_content')));
    policy_assert(!WP_MCP_Security_Policy::allows($admin->ID,'wp_get_content'),'Panel restricts host grants');
    $apply->invoke(null,policy_rev($state),'save',$admin->ID,array('wp_site_info','wp_create_content'),false);
    policy_assert(!WP_MCP_Security_Policy::allows($admin->ID,'wp_create_content'),'Panel cannot expand host grants');
    update_option(WP_MCP_Tool_Policy::KEY,array('broken'=>true),false);
    policy_assert(!WP_MCP_Security_Policy::allows($admin->ID,'wp_site_info'),'Malformed policy fails closed');
}finally{delete_option(WP_MCP_Tool_Policy::KEY);require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($sub);}
