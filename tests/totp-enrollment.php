<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function totp_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
$uid=(int)get_user_by('login','mcp-test-admin')->ID;
wp_set_current_user($uid);
define('WP_MCP_REQUIRE_TOTP',true);
define('WP_MCP_MANAGED_TOTP_USERS',array($uid));
define('WP_MCP_TOTP_ENCRYPTION_KEY',base64_encode(random_bytes(32)));
$option='wp_mcp_totp_managed_'.$uid;
$begin=new ReflectionMethod('WP_MCP_TOTP_Enrollment','begin');$begin->setAccessible(true);
$confirm=new ReflectionMethod('WP_MCP_TOTP_Enrollment','confirm');$confirm->setAccessible(true);
$open=new ReflectionMethod('WP_MCP_TOTP_Enrollment','open');$open->setAccessible(true);
$code=new ReflectionMethod('WP_MCP_Step_Up','code');$code->setAccessible(true);
$verify=new ReflectionMethod('WP_MCP_Step_Up','verify');$verify->setAccessible(true);
$now=time();$session=hash('sha256','fixture session');
try{
    $seed=$begin->invoke(null,$uid,$session,$now);
    $r=WP_MCP_Lock::fresh_option($option);
    totp_assert(preg_match('/^[A-Z2-7]{32}$/D',$seed)&&strpos(serialize($r),$seed)===false,'Seed encrypted at rest');
    $secret=$open->invoke(null,$uid,$r['box']);
    totp_assert(strlen($secret)===20&&$open->invoke(null,$uid+1,$r['box'])===false,'Ciphertext bound to account');
    $otp=$code->invoke(null,$secret,intdiv($now,30));
    $blocked=false;try{$confirm->invoke(null,$uid,'wrong-session',$otp,$now);}catch(Exception $e){$blocked=true;}
    totp_assert($blocked,'Different session cannot finish enrollment');
    $blocked=false;try{$confirm->invoke(null,$uid,$session,$otp,$now+601);}catch(Exception $e){$blocked=true;}
    totp_assert($blocked,'Expired enrollment denied');
    $codes=$confirm->invoke(null,$uid,$session,$otp,$now);
    $r=WP_MCP_Lock::fresh_option($option);
    totp_assert(count($codes)===10&&count(array_unique($codes))===10&&strpos(serialize($r),$codes[0])===false,'Recovery codes generated and stored as hashes only');
    totp_assert(!$verify->invoke(null,$uid,$otp,$now),'Enrollment code cannot be replayed');
    $new=$code->invoke(null,$secret,intdiv($now,30)+1);
    totp_assert($verify->invoke(null,$uid,$new,$now+30)&&!$verify->invoke(null,$uid,$new,$now+30),'Fresh TOTP accepted exactly once');
    totp_assert($verify->invoke(null,$uid,$codes[0],$now+30)&&!$verify->invoke(null,$uid,$codes[0],$now+30),'Recovery code accepted exactly once');
    totp_assert(count(WP_MCP_Lock::fresh_option($option)['recovery'])===9,'Consumed recovery hash removed');
    $blocked=false;try{$begin->invoke(null,$uid,$session,$now);}catch(Exception $e){$blocked=true;}
    totp_assert($blocked,'Active enrollment cannot be reset via password-only flow');
    totp_assert(!WP_MCP_TOTP_Enrollment::verify($uid+1,$codes[1],$now),'Other user cannot use recovery code');
}finally{delete_option($option);}
