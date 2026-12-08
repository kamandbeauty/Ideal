<?php
defined('ABSPATH') || exit;

function filmaro_follow_table() {
    global $wpdb;
    return $wpdb->prefix . 'filmaro_follows';
}

function filmaro_install_follows() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = filmaro_follow_table();
    $collation = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        user_id bigint(20) unsigned NOT NULL,
        title_id bigint(20) unsigned NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (user_id,title_id),
        KEY title_id (title_id)
    ) $collation;");
}

function filmaro_follow_permission() {
    return is_user_logged_in() ? true : new WP_Error('filmaro_login_required','ورود لازم است.',array('status'=>401));
}

function filmaro_register_follow_routes() {
    register_rest_route('filmaro/v1','/me/follows',array(
        'methods'=>'GET','permission_callback'=>'filmaro_follow_permission','callback'=>'filmaro_list_follows',
        'args'=>array('page'=>array('type'=>'integer','minimum'=>1,'default'=>1),
            'per_page'=>array('type'=>'integer','minimum'=>1,'maximum'=>50,'default'=>20)),
    ));
    register_rest_route('filmaro/v1','/me/follows/(?P<id>[1-9][0-9]*)',array(
        array('methods'=>'PUT','permission_callback'=>'filmaro_follow_permission','callback'=>'filmaro_add_follow'),
        array('methods'=>'DELETE','permission_callback'=>'filmaro_follow_permission','callback'=>'filmaro_remove_follow'),
    ));
}

function filmaro_list_follows($request) {
    global $wpdb;
    $limit = (int)$request['per_page'];
    $offset = min(1000000, ((int)$request['page']-1)*$limit);
    $table = filmaro_follow_table();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT f.title_id FROM $table f INNER JOIN {$wpdb->posts} p ON p.ID=f.title_id WHERE f.user_id=%d AND p.post_status='publish' AND p.post_password='' AND p.post_type IN ('filmaro_movie','filmaro_series') ORDER BY f.created_at DESC,f.title_id DESC LIMIT %d OFFSET %d",get_current_user_id(),$limit,$offset));
    if ($wpdb->last_error) return new WP_Error('filmaro_database_error','خطای ذخیره‌سازی.',array('status'=>503));
    $items = array();
    foreach ($ids as $id) {
        $post = get_post((int)$id);
        if (filmaro_is_public_title($post)) $items[] = filmaro_public_metadata($post);
    }
    $response = rest_ensure_response(array('items'=>$items));
    $response->header('Cache-Control','private, no-store');
    return $response;
}

function filmaro_add_follow($request) {
    global $wpdb;
    $id = (int)$request['id'];
    $post = get_post($id);
    if (!filmaro_is_public_title($post) || !in_array($post->post_type,array('filmaro_movie','filmaro_series'),true)) {
        return new WP_Error('filmaro_not_found','محتوا یافت نشد.',array('status'=>404));
    }
    $table = filmaro_follow_table();
    $result = $wpdb->query($wpdb->prepare("INSERT INTO $table (user_id,title_id,created_at) VALUES (%d,%d,%s) ON DUPLICATE KEY UPDATE title_id=VALUES(title_id)",get_current_user_id(),$id,current_time('mysql',true)));
    if ($result === false) return new WP_Error('filmaro_database_error','خطای ذخیره‌سازی.',array('status'=>503));
    $response = rest_ensure_response(array('id'=>$id,'following'=>true));
    $response->header('Cache-Control','private, no-store');
    return $response;
}

function filmaro_remove_follow($request) {
    global $wpdb;
    $id = (int)$request['id'];
    $result = $wpdb->delete(filmaro_follow_table(),array('user_id'=>get_current_user_id(),'title_id'=>$id),array('%d','%d'));
    if ($result === false) return new WP_Error('filmaro_database_error','خطای ذخیره‌سازی.',array('status'=>503));
    $response = rest_ensure_response(array('id'=>$id,'following'=>false));
    $response->header('Cache-Control','private, no-store');
    return $response;
}
