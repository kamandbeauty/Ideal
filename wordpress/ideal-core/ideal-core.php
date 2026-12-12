<?php
/**
 * Plugin Name: Ideal | مدیریت ساختمان
 * Version: 0.3.0
 * Requires PHP: 8.0
 */
defined('ABSPATH') || exit;

function ideal_tables() {
    global $wpdb;
    return [$wpdb->prefix.'ideal_buildings', $wpdb->prefix.'ideal_events'];
}

register_activation_hook(__FILE__, function () {
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    [$buildings,$events] = ideal_tables();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $buildings (
        id char(36) NOT NULL,
        manager bigint unsigned NOT NULL,
        snapshot longtext NOT NULL,
        PRIMARY KEY  (id),
        KEY manager (manager)
    ) ENGINE=InnoDB $charset;");
    dbDelta("CREATE TABLE $events (
        seq bigint unsigned NOT NULL AUTO_INCREMENT,
        building char(36) NOT NULL,
        request_id char(36) NOT NULL,
        payload longtext NOT NULL,
        PRIMARY KEY  (seq),
        UNIQUE KEY once_only (building,request_id)
    ) ENGINE=InnoDB $charset;");
});

add_action('admin_menu',function(){
    add_menu_page('Ideal','مدیریت ساختمان','manage_options','ideal-core',function(){
        echo '<div class="wrap"><div id="ideal-app" dir="rtl"></div></div>';
    },'dashicons-building');
});
add_action('admin_enqueue_scripts',function($hook){
    if ($hook !== 'toplevel_page_ideal-core') return;
    wp_enqueue_style('ideal-core',plugins_url('ideal.css',__FILE__),[],'0.3.0');
    wp_enqueue_script('ideal-core',plugins_url('ideal.js',__FILE__),[],'0.3.0',true);
    wp_localize_script('ideal-core','idealConfig',['url'=>rest_url('ideal/v1/workspace'),'nonce'=>wp_create_nonce('wp_rest'),'manager'=>true]);
});

function ideal_fail($message,$status=400){
    return new WP_Error('ideal_error',$message,['status'=>$status]);
}

function ideal_member_workspace($user) {
    global $wpdb;
    [$buildings,$events]=ideal_tables();
    $items=[];
    foreach ($wpdb->get_results("SELECT id,snapshot FROM $buildings") as $row) {
        $snapshot=json_decode($row->snapshot,true);
        $roles=$snapshot['members'][(string)$user]??[];
        if (!$roles) continue;
        $units=array_values(array_filter($snapshot['units'],static function($unit) use ($roles){
            return isset($roles[$unit['id']]);
        }));
        $units=array_map(static function($unit){
            return ['id'=>$unit['id'],'number'=>$unit['number']??'','area'=>$unit['area']??0,'people'=>[]];
        },$units);
        $history=array_map(static function($payload){return json_decode($payload,true);},
            $wpdb->get_col($wpdb->prepare("SELECT payload FROM $events WHERE building=%s ORDER BY seq",$row->id)));
        if ($wpdb->last_error) return ideal_fail('خواندن صورتحساب ناموفق بود',500);
        $invoices=[];
        foreach ($history as $entry) {
            if (($entry['type']??'')==='invoice' && in_array($entry['role'],$roles[$entry['unit']]??[],true)) {
                $invoices[$entry['id']]=true;
            }
        }
        $items[]=['id'=>$row->id,'name'=>$snapshot['name'],'units'=>$units,'events'=>array_values(array_filter(
            $history,static function($entry) use ($invoices){
                return isset($invoices[$entry['id']]) || (($entry['type']??'')==='payment' && isset($invoices[$entry['target']]));
            }
        ))];
    }
    return rest_ensure_response($items);
}

function ideal_workspace($request){
    global $wpdb;
    [$buildings,$events]=ideal_tables();
    $user=get_current_user_id();
    if ($request->get_method()==='GET') {
        if (!current_user_can('manage_options')) return ideal_member_workspace($user);
        $items=[];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM $buildings WHERE manager=%d",$user)) as $row){
            $building=json_decode($row->snapshot,true);
            unset($building['members']);
            $building['events']=array_map('json_decode',$wpdb->get_col($wpdb->prepare("SELECT payload FROM $events WHERE building=%s ORDER BY seq",$row->id)));
            if ($wpdb->last_error) return ideal_fail('خواندن گردش ناموفق بود',500);
            $items[]=$building;
        }
        if ($wpdb->last_error) return ideal_fail('خواندن ساختمان‌ها ناموفق بود',500);
        return rest_ensure_response($items);
    }
    if (!current_user_can('manage_options')) return ideal_fail('دسترسی ندارید',403);
    $p=$request->get_json_params();
    if (!is_array($p)) return ideal_fail('درخواست نامعتبر');
    foreach(['title','type','reference','id','unit','building','target','method','role'] as $key){
        if(array_key_exists($key,$p)&&(!is_string($p[$key])||strlen($p[$key])>800)) return ideal_fail('مقدار نامعتبر');
    }
    if ($wpdb->query('START TRANSACTION')===false) return ideal_fail('خطای شروع تراکنش',500);
    try {
        if (($p['type']??'')==='import'){
            if (!file_exists(__DIR__.'/fixture.php')) return ideal_fail('بسته انتقال موجود نیست');
            $rows=require __DIR__.'/fixture.php';
            if (!is_array($rows)||count($rows)!==2) return ideal_fail('بسته ناقص است');
            foreach ($rows as $b){
                if (!wp_is_uuid($b['id'])||count($b['units'])!==5) return ideal_fail('ساختمان نامعتبر');
                if (!$wpdb->insert($buildings,['id'=>$b['id'],'manager'=>$user,'snapshot'=>wp_json_encode($b)]))
                    return ideal_fail('قبلاً انتقال انجام شده یا خطای ثبت رخ داده است',409);
            }
        } else {
            if (!wp_is_uuid($p['building']??'')||!wp_is_uuid($p['id']??'')) return ideal_fail('شناسه نامعتبر');
            $id=$p['building'];
            $snapshot=$wpdb->get_var($wpdb->prepare("SELECT snapshot FROM $buildings WHERE id=%s AND manager=%d FOR UPDATE",$id,$user));
            if (!$snapshot) return ideal_fail('دسترسی ندارید',403);
            if (($p['type']??'')==='membership') {
                $building=json_decode($snapshot,true);
                $member=filter_var($p['member']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                $unit=$p['unit']??'';
                $role=$p['role']??'';
                if (!$member || !get_userdata($member) || !in_array($unit,array_column($building['units'],'id'),true)
                    || !in_array($role,['owner','resident'],true) || !is_bool($p['grant']??null)) {
                    return ideal_fail('کاربر، واحد یا نقش نامعتبر است');
                }
                $roles=$building['members'][$member][$unit]??[];
                $roles=array_values(array_diff($roles,[$role]));
                if ($p['grant']) $roles[]=$role;
                if ($roles) $building['members'][$member][$unit]=$roles;
                else unset($building['members'][$member][$unit]);
                if (empty($building['members'][$member])) unset($building['members'][$member]);
                if ($wpdb->update($buildings,['snapshot'=>wp_json_encode($building)],['id'=>$id])===false
                    || $wpdb->query('COMMIT')===false) return ideal_fail('ذخیره دسترسی ناموفق بود',500);
                return ['saved'=>true];
            }
            $history=$wpdb->get_col($wpdb->prepare("SELECT payload FROM $events WHERE building=%s ORDER BY seq",$id));
            if ($wpdb->last_error) return ideal_fail('خطای خواندن',500);
            $entry=ideal_entry($p,json_decode($snapshot,true),array_map(function($v){return json_decode($v,true);},$history));
            if (is_wp_error($entry)) return $entry;
            if (!$wpdb->insert($events,['building'=>$id,'request_id'=>$p['id'],'payload'=>wp_json_encode($entry)]))
                return ideal_fail('ثبت تکراری یا ناموفق',409);
        }
        if ($wpdb->query('COMMIT')===false) return ideal_fail('تراکنش ناموفق بود',500);
        return ['saved'=>true];
    } finally { $wpdb->query('ROLLBACK'); }
}

function ideal_entry($p,$building,$history){
    $type=$p['type']??'';
    $value=$p['amount']??null;
    $label=sanitize_text_field($p['title']??'');
    if (!in_array($type,['invoice','payment','expense','repair','done'],true)) return ideal_fail('نوع سند نامعتبر');
    if (!in_array($type,['repair','done'],true)&&(!is_int($value)||$value<1||$value>1000000000000)) return ideal_fail('مبلغ نامعتبر');
    $entry=['id'=>$p['id'],'type'=>$type,'number'=>count($history)+1,'at'=>gmdate('c'),'actor'=>get_current_user_id(),'title'=>$label];
    if (in_array($type,['invoice','expense','repair'],true)&&$label==='') return ideal_fail('عنوان لازم است');
    if (in_array($type,['invoice','repair'],true)){
        if (!in_array($p['unit']??'',array_column($building['units'],'id'),true)) return ideal_fail('واحد نامعتبر');
        $entry['unit']=$p['unit'];
    }
    if ($type==='invoice'){
        if (!in_array($p['role']??'',['owner','resident'],true)) return ideal_fail('حساب نامعتبر');
        $entry['role']=$p['role'];
    }
    if ($type==='payment'||$type==='done'){
        $target=$p['target']??'';
        $source=null;
        $paid=0;
        $reference=strtr(sanitize_text_field($p['reference']??''),array_combine(
            preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')
        ));
        foreach($history as $row){
            if($row['id']===$target) $source=$row;
            if(($row['target']??null)===$target){
                if ($row['type']==='done') return ideal_fail('قبلاً انجام شده',409);
                $paid+=$row['amount']??0;
            }
            if($reference!==''&&($row['reference']??'')===$reference) return ideal_fail('رهگیری تکراری',409);
        }
        if(!$source||$source['type']!==($type==='done'?'repair':'invoice')) return ideal_fail('سند مرتبط نامعتبر');
        $entry['target']=$target;
        if ($type==='payment'){
            if($value>$source['amount']-$paid) return ideal_fail('بیشتر از مانده فاکتور',409);
            $method=$p['method']??'';
            if(!in_array($method,['cash','bank'],true)||($method==='bank'&&$reference==='')) return ideal_fail('روش یا رهگیری نامعتبر');
            $entry['method']=$method;
            $entry['reference']=$method==='bank'?$reference:'';
        }
    }
    if(in_array($type,['invoice','payment','expense'],true)) $entry['amount']=$value;
    return $entry;
}

add_action('rest_api_init',function(){
    register_rest_route('ideal/v1','/workspace',[
        'methods'=>['GET','POST'],'callback'=>'ideal_workspace',
        'permission_callback'=>function(){return is_user_logged_in();}
    ]);
});

// Serve the app on the WordPress origin. Never cache personalized HTML or nonces.
add_action('init',static function(){
    if (isset($_GET['ideal_app']) && !defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
});
add_action('template_redirect',static function(){
    if (!isset($_GET['ideal_app']) || $_GET['ideal_app'] !== '1') return;
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: SAMEORIGIN');
    $url=home_url('/?ideal_app=1');
    $config=['login'=>wp_login_url($url),'manager'=>current_user_can('manage_options')];
    if(is_user_logged_in()){
        $config['url']=rest_url('ideal/v1/workspace');
        $config['nonce']=wp_create_nonce('wp_rest');
        $config['name']=wp_get_current_user()->display_name;
        $config['logout']=wp_logout_url($url);
    }
    $config['signedIn']=is_user_logged_in();
    status_header(200);
    ?><!doctype html><html lang="fa" dir="rtl"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#076649"><title>آپارتمان‌یار</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('ideal.css',__FILE__).'?ver=0.3.0'); ?>">
    </head><body class="ideal-shell"><main id="ideal-app"></main>
    <script>window.idealConfig=<?php echo wp_json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script>
    <script src="<?php echo esc_url(plugins_url('ideal.js',__FILE__).'?ver=0.3.0'); ?>"></script>
    </body></html><?php
    exit;
},0);
