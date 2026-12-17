<?php
/** Tenant dashboard: no WordPress editor privileges for restaurant managers. */
if (!defined('ABSPATH')) { exit; }
function srm_text($key) {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
}
function srm_public_url($rid) { return add_query_arg('srm_menu', (int)$rid, home_url('/')); }
function srm_rate_allow($scope, $max, $seconds) {
    // Best-effort throttling; use a WAF for public deployment.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $key = 'srm_rl_'.hash_hmac('sha256', $scope.'|'.$ip, wp_salt('nonce'));
    $count = (int)get_transient($key);
    if ($count >= $max) { return false; }
    set_transient($key, $count+1, $seconds);
    return true;
}
function srm_setup_role() { add_role('srm_manager', 'مدیر رستوران', array('read'=>true)); }
add_action('init', 'srm_setup_role', 5);
function srm_is_manager($uid) {
    $user = get_userdata($uid);
    return $user && in_array('srm_manager', (array)$user->roles, true);
}
function srm_owns_restaurant($uid, $rid) {
    $r = get_post($rid);
    return $uid > 0 && $r && $r->post_type === 'srm_restaurant' && $r->post_status === 'publish' && (int)$r->post_author === (int)$uid && srm_is_manager($uid);
}
function srm_restaurants_for($uid) {
    return get_posts(array('post_type'=>'srm_restaurant','post_status'=>'publish','author'=>$uid,'numberposts'=>-1));
}
function srm_owns_item($uid, $rid, $id, $type) {
    if (!srm_owns_restaurant($uid,$rid) || !in_array($type,array('srm_food','srm_order'),true)) { return false; }
    $p = get_post($id);
    if (!$p || $p->post_type !== $type || $p->post_status === 'trash') { return false; }
    if ($type === 'srm_order') {
        $data = get_post_meta($id,'_srm_data',true);
        return is_array($data) && (int)($data['restaurant']??0)===(int)$rid;
    }
    return (int)get_post_meta($id,'_srm_restaurant',true)===(int)$rid;
}
function srm_require_post($action) {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !wp_verify_nonce(srm_text('srm_nonce'),$action)) { wp_die('درخواست نامعتبر.', '', array('response'=>403)); }
}
function srm_dashboard_url() {
    $page = (int)get_option('srm_dashboard_page',0);
    return $page && get_post_status($page)==='publish' ? get_permalink($page) : home_url('/');
}
function srm_food_page_number($value) {
    return is_string($value)&&preg_match('/^[1-9][0-9]{0,3}$/D',$value)?(int)$value:1;
}
function srm_go($message, $rid=0, $food_page=1) {
    $args=array('srm_notice'=>$message);
    if ($rid) { $args['restaurant']=$rid; }
    if ($food_page>1) { $args['srm_food_page']=$food_page; }
    $url=add_query_arg($args,srm_dashboard_url());
    wp_safe_redirect($url.($food_page>1?'#srm-food-list':'')); exit;
}
function srm_activate_dashboard() {
    srm_setup_role();
    $page=(int)get_option('srm_dashboard_page',0);
    if (!$page || !get_post($page)) {
        $page=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'پنل رستوران','post_content'=>'[srm_dashboard]'),true);
        if (!is_wp_error($page) && $page) { update_option('srm_dashboard_page',$page); }
    }
}
register_activation_hook(dirname(__DIR__).'/restaurant-menu.php','srm_activate_dashboard');
function srm_register_manager() {
    srm_require_post('srm_register');
    if (is_user_logged_in()) { wp_die('ابتدا از حساب فعلی خارج شوید.', '', array('response'=>403)); }
    if (!srm_rate_allow('signup',5,600)) { wp_die('تعداد درخواست‌ها بیش از حد مجاز است.', '', array('response'=>429)); }
    $email=sanitize_email(srm_text('email')); $name=srm_text('restaurant_name');
    $password=isset($_POST['password']) && is_string($_POST['password']) ? wp_unslash($_POST['password']) : '';
    if (!is_email($email) || !$name || strlen($name)>320 || strlen($password)<12 || strlen($password)>128) { srm_go('invalid'); }
    if (email_exists($email)) { srm_go('signup_failed'); }
    $uid=wp_insert_user(array('user_login'=>'srm_'.str_replace('-','',wp_generate_uuid4()),'user_email'=>$email,'user_pass'=>$password,'role'=>'srm_manager','display_name'=>$name));
    if (is_wp_error($uid)) { srm_go('signup_failed'); }
    $trial=srm_trial_subscription();
    $rid=wp_insert_post(array('post_type'=>'srm_restaurant','post_title'=>$name,'post_author'=>$uid,'post_status'=>'publish','meta_input'=>array('_srm_subscription'=>$trial)),true);
    if (is_wp_error($rid) || !$rid) {
        require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($uid); srm_go('signup_failed');
    }
    if (!metadata_exists('post',$rid,'_srm_subscription') || srm_subscription($rid)!==$trial) {
        wp_delete_post($rid,true); require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($uid); srm_go('signup_failed');
    }
    wp_set_current_user($uid); wp_set_auth_cookie($uid,false,is_ssl()); srm_go('registered',$rid);
}
add_action('admin_post_nopriv_srm_register','srm_register_manager');
function srm_require_tenant() {
    srm_require_post('srm_manage');
    $rid=absint(srm_text('restaurant'));
    if (!srm_owns_restaurant(get_current_user_id(),$rid)) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    return $rid;
}
function srm_food_image_upload_state($field) {
    if (!in_array($field,array('food_image','menu_logo'),true)) { return new WP_Error('invalid_image'); }
    if (!isset($_FILES[$field])) { return 0; }
    $f=$_FILES[$field];
    if (!is_array($f)) { return new WP_Error('invalid_image'); }
    if (($f['error']??null)===UPLOAD_ERR_NO_FILE) { return 0; }
    if (!isset($f['error'],$f['size'],$f['tmp_name'],$f['name']) || !is_string($f['tmp_name']) || !is_string($f['name']) || $f['name']==='' || $f['error']!==UPLOAD_ERR_OK || $f['size']>5*1024*1024 || !is_uploaded_file($f['tmp_name'])) { return new WP_Error('invalid_image'); }
    $info=@getimagesize($f['tmp_name']);
    if (!$info || $info[0]>5000 || $info[1]>5000 || !in_array($info['mime'],array('image/jpeg','image/png','image/webp'),true)) { return new WP_Error('invalid_image'); }
    return 1;
}
function srm_upload_food_image($food,$field='food_image') {
    $state=srm_food_image_upload_state($field);
    if ($state!==1) { return $state; }
    require_once ABSPATH.'wp-admin/includes/file.php'; require_once ABSPATH.'wp-admin/includes/media.php'; require_once ABSPATH.'wp-admin/includes/image.php';
    return media_handle_upload($field,$food,array('post_author'=>get_current_user_id()),array('test_form'=>false,'mimes'=>array('jpg|jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp')));
}
function srm_save_tenant_food() {
    $rid=srm_require_tenant(); $food_page=srm_food_page_number(srm_text('srm_food_page')); $uid=get_current_user_id(); $id=absint(srm_text('food')); $name=srm_text('food_name'); $price=srm_text('price');
    if ($id && !srm_owns_item($uid,$rid,$id,'srm_food')) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    if (!$name || strlen($name)>320 || !preg_match('/^[0-9]{1,10}$/D',$price) || (float)$price>1000000000) { srm_go('invalid',$rid,$food_page); }
    if (!srm_validate_food_video_upload()) { srm_go('invalid_video',$rid,$food_page); }
    if (is_wp_error(srm_food_image_upload_state('food_image'))) { srm_go('invalid_image',$rid,$food_page); }
    $args=array('post_type'=>'srm_food','post_title'=>$name,'post_status'=>'publish');
    if ($id) { $args['ID']=$id; $result=wp_update_post($args,true); }
    else { $args['post_author']=$uid; $result=wp_insert_post($args,true); }
    if (is_wp_error($result)||!$result) { srm_go('save_failed',$rid,$food_page); }
    update_post_meta($result,'_srm_category',srm_category_name(srm_text('category')));
    update_post_meta($result,'_srm_restaurant',$rid); update_post_meta($result,'_srm_price',(int)$price); update_post_meta($result,'_srm_available',srm_text('available')==='1'?'1':'0');
    $image=srm_upload_food_image($result);
    if (is_wp_error($image)) { srm_go('image_failed',$rid,$food_page); }
    if ($image) { update_post_meta($result,'_srm_image',$image); }
    elseif (srm_text('reset_image')==='1') { update_post_meta($result,'_srm_image',0); }
    $video=srm_upload_food_video($result,$uid);
    if (is_wp_error($video)) { srm_go('video_failed',$rid,$food_page); }
    if ($video) { update_post_meta($result,'_srm_video',$video); }
    elseif (srm_text('remove_video')==='1') { delete_post_meta($result,'_srm_video'); }
    srm_go('saved',$rid,$food_page);
}
add_action('admin_post_srm_save_food','srm_save_tenant_food');
function srm_delete_tenant_food() {
    $rid=srm_require_tenant(); $food_page=srm_food_page_number(srm_text('srm_food_page')); $id=absint(srm_text('food'));
    if (!srm_owns_item(get_current_user_id(),$rid,$id,'srm_food')) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    if (srm_text('confirm_delete')!=='1') { srm_go('invalid',$rid,$food_page); }
    if (!wp_trash_post($id)) { srm_go('save_failed',$rid,$food_page); }
    srm_go('saved',$rid,$food_page);
}
add_action('admin_post_srm_delete_food','srm_delete_tenant_food');
function srm_order_states() { return array('new'=>'جدید','accepted'=>'تأیید شده','preparing'=>'در حال آماده‌سازی','ready'=>'آماده','served'=>'تحویل شد','cancelled'=>'لغو شد'); }
function srm_update_tenant_order() {
    $rid=srm_require_tenant(); $id=absint(srm_text('order')); $state=srm_text('state');
    if (!srm_owns_item(get_current_user_id(),$rid,$id,'srm_order')) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    $raw_page=srm_text('srm_orders_page');
    $archive_page=$raw_page!==''?srm_order_archive_page($raw_page):0;
    $status='invalid';
    if (array_key_exists($state,srm_order_states())) {
        $stored=(string)get_post_meta($id,'_srm_order_state',true);
        $current=$stored?:'new';
        if (srm_text('srm_seen_order_state')!==$current) {
            $status='order_state_changed';
        } elseif ($state===$current) {
            $status='saved';
        } elseif (update_post_meta($id,'_srm_order_state',$state,$stored)) {
            $status='saved';
        } else {
            // The conditional update can fail if a second panel has already saved.
            wp_cache_delete($id,'post_meta');
            $status=(get_post_meta($id,'_srm_order_state',true)?:'new')!==$current?'order_state_changed':'save_failed';
        }
    }
    if (srm_text('srm_order_lookup_return')==='1') {
        wp_safe_redirect(add_query_arg(array('restaurant'=>$rid,'srm_find_order'=>$id,'srm_notice'=>$status),srm_dashboard_url())); exit;
    }
    if ($archive_page) {
        wp_safe_redirect(add_query_arg('srm_notice',$status,srm_order_archive_url($rid,$archive_page,srm_text('srm_orders_view')==='open',srm_text('srm_open_state')))); exit;
    }
    srm_go($status,$rid);
}
add_action('admin_post_srm_update_order','srm_update_tenant_order');
function srm_tenant_form_start($action,$rid=0,$upload=false) {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.($upload?' enctype="multipart/form-data"':'').'><input type="hidden" name="action" value="'.esc_attr($action).'">';
    if ($rid) { echo '<input type="hidden" name="restaurant" value="'.esc_attr($rid).'">'; }
    wp_nonce_field($rid?'srm_manage':'srm_register','srm_nonce');
}
function srm_food_editor($rid,$food=null,$page=1) {
    $id=$food?(int)$food->ID:0; $price=$id?get_post_meta($id,'_srm_price',true):''; $available=!$id||get_post_meta($id,'_srm_available',true)==='1';
    srm_tenant_form_start('srm_save_food',$rid,true);
    if ($id && $page>1) { echo '<input type="hidden" name="srm_food_page" value="'.esc_attr($page).'">'; }
    echo '<input type="hidden" name="food" value="'.esc_attr($id).'"><p><label>نام غذا <input name="food_name" required maxlength="80" value="'.esc_attr($food?$food->post_title:'').'"></label></p><p><label>قیمت (تومان) <input name="price" type="number" min="0" max="1000000000" required value="'.esc_attr($price).'"></label></p><p><label><input type="checkbox" name="available" value="1" '.checked($available,true,false).'> موجود</label></p>';
    echo '<p><label>دسته‌بندی <input name="category" maxlength="60" placeholder="مثلاً پیش‌غذا" value="'.esc_attr($id?get_post_meta($id,'_srm_category',true):'').'"></label></p>';
    if ($food && srm_image($food)) { echo '<img width="80" height="80" alt="" src="'.esc_url(srm_image($food)).'">'; }
    echo '<p><label>عکس اختصاصی <input type="file" name="food_image" accept="image/jpeg,image/png,image/webp"></label></p>';
    echo '<p><label>ویدئوی کوتاه (اختیاری) <input type="file" name="food_video" accept="video/mp4"></label> <small>MP4؛ حداکثر ۲۰ ثانیه و ۵ مگابایت.</small></p>';
    if ($food && srm_food_video_url($food)) { echo '<p><label><input type="checkbox" name="remove_video" value="1"> حذف ویدئو از منو</label></p>'; }
    if ($id) { echo '<p><label><input type="checkbox" name="reset_image" value="1"> بازگشت به تصویر پیش‌فرض</label></p>'; }
    echo '<button type="submit">'.($id?'ذخیره تغییرات':'افزودن غذا').'</button></form>';
}
function srm_food_page_url($rid,$page) {
    return add_query_arg(array('restaurant'=>$rid,'srm_food_page'=>$page),srm_dashboard_url()).'#srm-food-list';
}
function srm_food_admin_list($uid,$rid,$page) {
    if (!srm_owns_restaurant($uid,$rid)) { return; }
    $query=new WP_Query(array('post_type'=>'srm_food','post_status'=>'publish','posts_per_page'=>30,'paged'=>$page,'meta_key'=>'_srm_restaurant','meta_value'=>(int)$rid,'orderby'=>array('date'=>'DESC','ID'=>'DESC'),'ignore_sticky_posts'=>true));
    echo '<section id="srm-food-list"><h3>غذاها</h3>';
    if (!$query->posts) {
        echo '<p>در این صفحه غذایی برای نمایش وجود ندارد.</p>';
        if ($page>1) { echo '<p><a href="'.esc_url(srm_food_page_url($rid,1)).'">صفحهٔ اول غذاها</a></p>'; }
        echo '</section>'; return;
    }
    $last=min(9999,(int)$query->max_num_pages);
    echo '<p>صفحهٔ '.esc_html(number_format_i18n($page)).' از '.esc_html(number_format_i18n($last)).'</p>';
    foreach($query->posts as $food) {
        echo '<details><summary>'.esc_html($food->post_title).'</summary>';
        srm_food_editor($rid,$food,$page);
        srm_tenant_form_start('srm_delete_food',$rid);
        if ($page>1) { echo '<input type="hidden" name="srm_food_page" value="'.esc_attr($page).'">'; }
        echo '<input type="hidden" name="food" value="'.esc_attr($food->ID).'"><label><input type="checkbox" name="confirm_delete" value="1" required> تأیید حذف غذا</label> <button type="submit">حذف غذا</button></form></details>';
    }
    if ($last>1) {
        echo '<nav aria-label="صفحه‌های فهرست غذا">';
        if ($page>1) { echo '<a href="'.esc_url(srm_food_page_url($rid,$page-1)).'">صفحهٔ قبل</a> '; }
        if ($page<$last) { echo '<a href="'.esc_url(srm_food_page_url($rid,$page+1)).'">صفحهٔ بعد</a>'; }
        echo '</nav>';
    }
    echo '</section>';
}
function srm_dashboard() {
    $messages=array('order_state_changed'=>'وضعیت سفارش قبلاً عوض شده یا فرم قدیمی است. وضعیت فعلی را ببینید و دوباره انتخاب کنید.','club_removed'=>'شماره و رضایت باشگاه از همین سفارش پاک شدند.','club_unchanged'=>'شمارهٔ منطبق برای این سفارش پیدا نشد؛ تغییری انجام نشد.','registered'=>'رستوران شما ساخته شد.','saved'=>'تغییرات ذخیره شد.','invalid'=>'اطلاعات نامعتبر است.','signup_failed'=>'ثبت‌نام انجام نشد. اگر حساب دارید وارد شوید.','save_failed'=>'ذخیره انجام نشد.','invalid_image'=>'عکس باید JPG، PNG یا WebP معتبر و حداکثر ۵ مگابایت باشد؛ غذا تغییر نکرد.','image_failed'=>'مشخصات غذا ذخیره شد، اما تصویر بارگذاری نشد.','design_image_failed'=>'لوگو نامعتبر بود؛ تنظیمات ظاهر تغییر نکرد.','invalid_video'=>'ویدئو باید MP4 معتبر، حداکثر ۲۰ ثانیه و ۵ مگابایت باشد؛ غذا تغییر نکرد.','video_failed'=>'مشخصات غذا ذخیره شد، اما ویدئو بارگذاری نشد.');
    $notice=isset($_GET['srm_notice'])&&is_string($_GET['srm_notice'])?sanitize_key($_GET['srm_notice']):'';
    ob_start(); echo '<section dir="rtl" class="srm-dashboard"><h2>منوما | پنل مدیریت رستوران</h2>';
    if (isset($messages[$notice])) { echo '<p role="status">'.esc_html($messages[$notice]).'</p>'; }
    if (!is_user_logged_in()) {
        echo '<h3>ورود مدیر</h3>'; wp_login_form(array('redirect'=>srm_dashboard_url())); echo '<h3>ثبت رستوران جدید</h3>';
        srm_tenant_form_start('srm_register'); echo '<p><label>نام رستوران <input name="restaurant_name" required maxlength="80"></label></p><p><label>ایمیل <input type="email" name="email" required></label></p><p><label>رمز عبور <input type="password" name="password" minlength="12" maxlength="128" autocomplete="new-password" required></label></p><button>ثبت‌نام</button></form></section>'; return ob_get_clean();
    }
    $uid=get_current_user_id();
    if (!srm_is_manager($uid)) { echo '<p>این پنل مخصوص حساب مدیر رستوران است.</p></section>'; return ob_get_clean(); }
    $restaurants=srm_restaurants_for($uid); $rid=isset($_GET['restaurant'])&&is_scalar($_GET['restaurant'])?absint($_GET['restaurant']):($restaurants?(int)$restaurants[0]->ID:0);
    echo '<p><a href="'.esc_url(wp_logout_url(srm_dashboard_url())).'">خروج</a></p>';
    if (!srm_owns_restaurant($uid,$rid)) { echo '<p>رستوران در دسترس نیست.</p></section>'; return ob_get_clean(); }
    foreach($restaurants as $r) { echo '<a style="margin:8px" href="'.esc_url(add_query_arg('restaurant',$r->ID,srm_dashboard_url())).'">'.esc_html($r->post_title).'</a>'; }
    if (isset($_GET['srm_find_order'])) {
        srm_order_lookup_panel($uid,$rid,$_GET['srm_find_order']);
        echo '</section>'; return ob_get_clean();
    }
    if (isset($_GET['srm_orders_page'])) {
        srm_order_archive_panel($uid,$rid,srm_order_archive_page($_GET['srm_orders_page']),($_GET['srm_orders_view']??'')==='open',$_GET['srm_open_state']??'');
        echo '</section>'; return ob_get_clean();
    }
    echo '<h3>'.esc_html(get_the_title($rid)).'</h3><p><a href="'.esc_url(srm_public_url($rid)).'">مشاهده منوی عمومی</a> | <a href="'.esc_url(srm_qr_url($rid)).'">ساخت و چاپ QR</a></p>'; srm_subscription_manager_notice($rid); srm_design_panel($rid); echo '<h3>افزودن غذا</h3>'; srm_food_editor($rid);
    srm_food_admin_list($uid,$rid,srm_food_page_number($_GET['srm_food_page']??''));
    srm_live_panel($uid,$rid);
    srm_sales_panel($uid,$rid);
    srm_promotions_panel($uid,$rid);
    echo '</section>'; return ob_get_clean();
}
add_shortcode('srm_dashboard','srm_dashboard');
add_action('template_redirect',function(){
    if (is_page((int)get_option('srm_dashboard_page',0)) && get_option('srm_dashboard_page',0)) { nocache_headers(); }
    if (!isset($_GET['srm_menu']) || !is_string($_GET['srm_menu'])) { return; }
    $rid=absint($_GET['srm_menu']); nocache_headers();
    if (get_post_type($rid)!=='srm_restaurant'||get_post_status($rid)!=='publish') { status_header(404); wp_die('منو یافت نشد.', '', array('response'=>404)); }
    if (!srm_subscription_access($rid,'menu')) { wp_die('منوی رستوران فعلاً در دسترس نیست.', '', array('response'=>403)); }
    status_header(200); header('Content-Type: text/html; charset=UTF-8');
    $ordering=false;
    $menu=srm_menu_render(array('restaurant'=>$rid),$ordering);
    $script=$ordering?'<script src="'.esc_url(plugins_url('assets/cart.js',dirname(__DIR__).'/restaurant-menu.php')).'?ver=0.13.15" defer></script>':'';

    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.esc_html(get_the_title($rid)).'</title><style>body{margin:0;padding:clamp(6px,3vw,20px);background:#faf9f6;color:#242424;font:16px system-ui,sans-serif}input,button,select{font:inherit;padding:8px;border-radius:8px;border:1px solid #ccc}button{background:#176849;color:#fff;cursor:pointer}img{flex-shrink:0}</style><link rel="stylesheet" href="'.esc_url(plugins_url('assets/cart.css',dirname(__DIR__).'/restaurant-menu.php')).'?ver=0.13.5"></head><body>'.$menu.$script.'</body></html>'; exit;
},0);
// Index existing prototype orders in small batches without changing their data.
add_action('admin_init',function(){
    if (!current_user_can('manage_options')) { return; }
    if (!get_option('srm_dashboard_page',0)) { srm_activate_dashboard(); }
    $orders=get_posts(array('post_type'=>'srm_order','post_status'=>'private','numberposts'=>100,'meta_query'=>array(array('key'=>'_srm_restaurant','compare'=>'NOT EXISTS'))));
    foreach($orders as $order) { $data=get_post_meta($order->ID,'_srm_data',true); update_post_meta($order->ID,'_srm_restaurant',is_array($data)?absint($data['restaurant']??0):0); }
});
