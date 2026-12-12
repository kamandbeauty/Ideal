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

function ideal_account_create($phone,$name) {
    if (get_option('ideal_account_'.$phone)) return true;
    if (!is_string($name)) return false;
    $name=sanitize_text_field($name);
    return $name!=='' && add_option('ideal_account_'.$phone,['name'=>$name],'','no');
}

function ideal_start_session($phone) {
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

function ideal_invite_valid($snapshot,$phone,$unit,$role,$token) {
    $member='app:'.$phone;
    $record=$snapshot['invites'][$member][$unit][$role]??null;
    return $record && $record['expires']>time()
        && hash_equals($record['hash'],hash('sha256',$token))
        && in_array($role,$snapshot['members'][$member][$unit]??[],true);
}

function ideal_invite_read($invite,$phone) {
    global $wpdb;
    if (!is_string($invite) || strlen($invite)>200) return false;
    $parts=explode('.',$invite);
    if (count($parts)!==4) return false;
    [$building,$unit,$role,$token]=$parts;
    if (!wp_is_uuid($building) || !in_array($role,['owner','resident'],true) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return false;
    [$table]=ideal_tables();
    $snapshot=json_decode($wpdb->get_var($wpdb->prepare("SELECT snapshot FROM $table WHERE id=%s",$building))??'',true);
    return ideal_invite_valid($snapshot,$phone,$unit,$role,$token) ? $parts : false;
}

function ideal_bale_send($phone,$code) {
    if (!defined('IDEAL_BALE_ACCESS_KEY') || !IDEAL_BALE_ACCESS_KEY || !defined('IDEAL_BALE_BOT_ID') || !(int)IDEAL_BALE_BOT_ID) return false;
    $response=wp_remote_post('https://safir.bale.ai/api/v3/send_message',[
        'timeout'=>8,'redirection'=>0,
        'headers'=>['api-access-key'=>IDEAL_BALE_ACCESS_KEY,'Content-Type'=>'application/json'],
        'body'=>wp_json_encode([
            'request_id'=>wp_generate_uuid4(),'bot_id'=>(int)IDEAL_BALE_BOT_ID,
            'phone_number'=>'98'.substr($phone,1),
            'message_data'=>['otp_message'=>['otp'=>$code],'is_secure'=>true]
        ])
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) return false;
    $body=json_decode(wp_remote_retrieve_body($response),true);
    return !empty($body['message_id']) && empty($body['error_data']);
}

function ideal_otp_lock($phone,$callback) {
    global $wpdb;
    $lock='ideal_'.substr(hash('sha256',$wpdb->options.':'.$phone),0,48);
    if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!==1) return ideal_fail('کمی بعد دوباره تلاش کنید',429);
    try { return $callback(); }
    finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock)); }
}

function ideal_otp_daily_window($phone) {
    $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran'));
    return [
        'key'=>'ideal_otp_fail_'.$now->format('Ymd').'_'.$phone,
        'ttl'=>$now->modify('tomorrow')->getTimestamp()-$now->getTimestamp()
    ];
}

function ideal_otp_daily_blocked() {
    return ideal_fail('به دلیل پنج تلاش ناموفق، ورود تا فردا مسدود است.',429);
}

function ideal_app_request_code($request) {
    $params=$request->get_json_params();
    $phone=ideal_phone($params['phone']??null);
    if (!$phone) return ideal_fail('شماره موبایل نامعتبر است');
    $invite=$params['invite']??'';
    if (!is_string($invite)) return ideal_fail('دعوت نامعتبر است');
    return ideal_otp_lock($phone,static function() use ($phone,$invite) {
        $day=ideal_otp_daily_window($phone);
        $failures=(int)get_transient($day['key']);
        if ($failures>=5) return ideal_otp_daily_blocked();
        $key='ideal_otp_'.$phone;
        $limit='ideal_send_'.$phone;
        if (get_transient($limit)) return ideal_fail('برای درخواست مجدد یک دقیقه صبر کنید',429);
        set_transient($limit,1,MINUTE_IN_SECONDS);
        if (!get_option('ideal_account_'.$phone) && !ideal_invite_read($invite,$phone)) {
            return ['ok'=>true];
        }
        $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        if (!set_transient($key,['hash'=>hash_hmac('sha256',$code,wp_salt('auth')),'invite'=>hash('sha256',$invite),'expires'=>time()+300],300)) {
            return ideal_fail('ایجاد کد ناموفق بود',503);
        }
        if (!ideal_bale_send($phone,$code)) {
            delete_transient($key);
            return ideal_fail('ارسال کد در بله در دسترس نیست',503);
        }
        return ['ok'=>true];
    });
}

function ideal_app_verify_code($request) {
    $params=$request->get_json_params();
    $phone=ideal_phone($params['phone']??null);
    $code=$params['code']??null;
    $invite=$params['invite']??'';
    if (!$phone || !is_string($invite) || !is_string($code) || !preg_match('/^[0-9]{6}$/D',$code)) return ideal_fail('کد نامعتبر است');
    return ideal_otp_lock($phone,static function() use ($phone,$code,$invite,$params) {
        global $wpdb;
        $day=ideal_otp_daily_window($phone);
        $failures=(int)get_transient($day['key']);
        if ($failures>=5) return ideal_otp_daily_blocked();
        $key='ideal_otp_'.$phone;
        $state=get_transient($key);
        if (!$state || $state['expires']<=time()) return ideal_fail('کد نامعتبر یا منقضی شده است',401);
        if (!hash_equals($state['hash'],hash_hmac('sha256',$code,wp_salt('auth'))) || !hash_equals($state['invite'],hash('sha256',$invite))) {
            $failures++;
            set_transient($day['key'],$failures,$day['ttl']);
            if ($failures>=5) {
                delete_transient($key);
                return ideal_otp_daily_blocked();
            }
            return ideal_fail('کد نامعتبر است',401);
        }
        if (!delete_transient($key)) return ideal_fail('اعتبارسنجی کد ناموفق بود',503);
        if (!get_option('ideal_account_'.$phone)) {
            $parts=ideal_invite_read($invite,$phone);
            if (!$parts) return ideal_fail('دعوت نامعتبر است',403);
            [$building,$unit,$role,$token]=$parts;
            [$table]=ideal_tables();
            if ($wpdb->query('START TRANSACTION')===false) return ideal_fail('ثبت حساب ناموفق بود',500);
            try {
                $snapshot=json_decode($wpdb->get_var($wpdb->prepare("SELECT snapshot FROM $table WHERE id=%s FOR UPDATE",$building))??'',true);
                if (!ideal_invite_valid($snapshot,$phone,$unit,$role,$token)) return ideal_fail('دعوت نامعتبر است',403);
                if (!ideal_account_create($phone,$params['name']??null) || $wpdb->query('COMMIT')===false) return ideal_fail('ثبت حساب ناموفق بود',500);
            } finally { $wpdb->query('ROLLBACK'); }
        }
        return ideal_start_session($phone);
    });
}
