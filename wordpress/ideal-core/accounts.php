<?php
defined('ABSPATH') || exit;

function ideal_phone($value) {
    return is_string($value) && preg_match('/^09[0-9]{9}$/D', $value) ? $value : '';
}

function ideal_app_session() {
    $token=$_COOKIE['ideal_session']??'';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $phone=get_transient('ideal_s_'.hash('sha256',$token));
    if (!$phone) return null;
    $account=get_option('ideal_account_'.$phone);
    return is_array($account) ? ['phone'=>$phone,'name'=>$account['name']] : null;
}

function ideal_account_create($phone,$name,$password) {
    if (get_option('ideal_account_'.$phone)) return true;
    if (!is_string($name) || !is_string($password) || strlen($password)<12 || strlen($password)>72) return false;
    $name=sanitize_text_field($name);
    return $name!=='' && add_option('ideal_account_'.$phone,[
        'name'=>$name,'hash'=>wp_hash_password($password)
    ],'','no');
}

function ideal_app_signin($request) {
    $p=$request->get_json_params();
    $phone=ideal_phone($p['phone']??null);
    $password=$p['password']??null;
    if (!$phone || !is_string($password) || strlen($password)>72) return ideal_fail('شماره یا رمز نامعتبر است',401);
    $key='ideal_attempt_'.hash('sha256',$phone);
    $attempts=(int)get_transient($key);
    if ($attempts>=8) return ideal_fail('چند دقیقه دیگر دوباره تلاش کنید',429);
    set_transient($key,$attempts+1,15*MINUTE_IN_SECONDS);
    $account=get_option('ideal_account_'.$phone);
    if (!$account || !wp_check_password($password,$account['hash'])) return ideal_fail('شماره یا رمز نامعتبر است',401);
    delete_transient($key);
    ideal_app_signout();
    $token=bin2hex(random_bytes(32));
    if (!set_transient('ideal_s_'.hash('sha256',$token),$phone,DAY_IN_SECONDS)) return ideal_fail('ایجاد نشست ناموفق بود',500);
    setcookie('ideal_session',$token,['expires'=>time()+DAY_IN_SECONDS,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    return ['ok'=>true];
}

function ideal_app_signout() {
    $token=$_COOKIE['ideal_session']??'';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D',$token)) delete_transient('ideal_s_'.hash('sha256',$token));
    setcookie('ideal_session','',['expires'=>1,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    return ['ok'=>true];
}

function ideal_app_request($request) {
    // A cross-origin call can never mutate app state, even with a permissive CORS configuration.
    $origin=$request->get_header('origin');
    $url=wp_parse_url(home_url());
    $site_origin=$url['scheme'].'://'.$url['host'].(isset($url['port'])?':'.$url['port']:'');
    return $request->get_header('x-ideal-app')==='1' && $origin===$site_origin;
}

function ideal_app_accept_invite($request) {
    global $wpdb;
    $params=$request->get_json_params();
    $phone=ideal_phone($params['phone']??null);
    $invite=$params['invite']??null;
    $name=$params['name']??null;
    $password=$params['password']??null;
    $invalid='دعوت‌نامه نامعتبر، منقضی یا استفاده شده است';
    if (!$phone || !is_string($invite) || strlen($invite)>200) return ideal_fail($invalid,400);
    $parts=explode('.',$invite);
    if (count($parts)!==4) return ideal_fail($invalid,400);
    [$building,$unit,$role,$token]=$parts;
    if (!wp_is_uuid($building) || !in_array($role,['owner','resident'],true) || !preg_match('/^[a-f0-9]{64}$/D',$token)) {
        return ideal_fail($invalid,400);
    }
    [$table]=ideal_tables();
    if ($wpdb->query('START TRANSACTION')===false) return ideal_fail('خطای ثبت حساب',500);
    try {
        $snapshot=json_decode($wpdb->get_var($wpdb->prepare("SELECT snapshot FROM $table WHERE id=%s FOR UPDATE",$building))??'',true);
        $member='app:'.$phone;
        $record=$snapshot['invites'][$member][$unit][$role]??null;
        if (!$record || $record['expires']<=time() || !hash_equals($record['hash'],hash('sha256',$token))
            || !in_array($role,$snapshot['members'][$member][$unit]??[],true) || get_option('ideal_account_'.$phone)) {
            return ideal_fail($invalid,400);
        }
        if (!is_string($name) || !is_string($password) || strlen($password)<12 || strlen($password)>72) {
            return ideal_fail('نام و رمز ۱۲ تا ۷۲ بایتی لازم است');
        }
        $name=sanitize_text_field($name);
        if ($name==='') return ideal_fail('نام را وارد کنید');
        if (!add_option('ideal_account_'.$phone,['name'=>$name,'hash'=>wp_hash_password($password)],'','no')) {
            return ideal_fail($invalid,409);
        }
        if ($wpdb->query('COMMIT')===false) return ideal_fail('ثبت حساب ناموفق بود',500);
        return ['ok'=>true];
    } finally { $wpdb->query('ROLLBACK'); }
}
