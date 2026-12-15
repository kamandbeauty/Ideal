<?php
/** Manual subscription administration. No payment or renewal charges. */
if (!defined('ABSPATH')) { exit; }
function srm_plan_labels() { return array('menu'=>'منوی دیجیتال','pro'=>'حرفه‌ای (سفارش‌گیری)'); }
function srm_subscription_values($plan,$status,$expires) {
    if (!is_string($plan) || !isset(srm_plan_labels()[$plan]) || !in_array($status,array('active','suspended'),true) || !is_string($expires)) { return null; }
    if ($expires!=='' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$expires,$parts) || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))) { return null; }
    return array('plan'=>$plan,'status'=>$status,'expires'=>$expires);
}
function srm_subscription($rid) {
    $raw=get_post_meta($rid,'_srm_subscription',true);
    // Existing restaurants keep their previous permissions; no surprise expiry.
    if ($raw==='' && !metadata_exists('post',$rid,'_srm_subscription')) { return srm_subscription_values('pro','active',''); }
    return is_array($raw)?srm_subscription_values($raw['plan']??null,$raw['status']??null,$raw['expires']??null):null;
}
function srm_subscription_state($sub,$today) {
    if (!is_array($sub) || $sub['status']!=='active') { return 'suspended'; }
    return $sub['expires']!=='' && $sub['expires']<$today?'expired':'active';
}
function srm_subscription_allows($sub,$today,$feature) {
    if (srm_subscription_state($sub,$today)!=='active') { return false; }
    return $feature==='menu' || ($feature==='order' && $sub['plan']==='pro');
}
function srm_subscription_access($rid,$feature) { return srm_subscription_allows(srm_subscription($rid),wp_date('Y-m-d'),$feature); }
function srm_trial_subscription() {
    // Fourteen calendar dates, including the registration date, in site timezone.
    return srm_subscription_values('pro','active',current_datetime()->modify('+13 days')->format('Y-m-d'));
}
function srm_subscription_label($sub) {
    $labels=array('active'=>'فعال','expired'=>'منقضی','suspended'=>'تعلیق‌شده');
    return $labels[srm_subscription_state($sub,wp_date('Y-m-d'))];
}
function srm_subscription_manager_notice($rid) {
    $sub=srm_subscription($rid);
    echo '<section><h3>اشتراک منوما</h3><p>وضعیت: '.esc_html(srm_subscription_label($sub)).' | پلن: '.esc_html($sub?srm_plan_labels()[$sub['plan']]:'نامعتبر').' | پایان اعتبار (میلادی): '.esc_html($sub?($sub['expires']?:'بدون انقضا'):'—').'</p>';
    if (!srm_subscription_access($rid,'menu')) { echo '<p role="alert">منوی عمومی و سفارش جدید غیرفعال است؛ برای تمدید با مدیر منوما تماس بگیرید. اطلاعات قبلی محفوظ است.</p>'; }
    elseif (!srm_subscription_access($rid,'order')) { echo '<p>این پلن فقط نمایش منو دارد و سفارش جدید نمی‌پذیرد.</p>'; }
    echo '</section>';
}
function srm_subscription_admin_url() { return admin_url('admin.php?page=srm-central'); }
add_action('admin_menu',function(){add_menu_page('مدیریت منوما','منوما','manage_options','srm-central','srm_subscription_admin_page','dashicons-store',26);});
function srm_subscription_admin_page() {
    if (!current_user_can('manage_options')) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    $page=isset($_GET['paged'])&&is_string($_GET['paged'])?max(1,absint($_GET['paged'])):1;
    $search=isset($_GET['s'])&&is_string($_GET['s'])?sanitize_text_field(wp_unslash($_GET['s'])):'';
    $query=new WP_Query(array('post_type'=>'srm_restaurant','post_status'=>array('publish','draft','pending','private'),'posts_per_page'=>20,'paged'=>$page,'s'=>$search,'orderby'=>'ID','order'=>'DESC'));
    echo '<div class="wrap" dir="rtl"><h1>مدیریت کل منوما</h1><p>مدیریت دستی اشتراک‌ها؛ بدون پرداخت آنلاین. رستوران تازه ۱۴ روز دسترسی حرفه‌ای آزمایشی دارد. اطلاعات رستوران‌های منقضی یا تعلیق‌شده حذف نمی‌شود.</p>';
    if (isset($_GET['srm_result']) && $_GET['srm_result']==='saved') { echo '<div class="notice notice-success"><p>اشتراک ذخیره شد.</p></div>'; }
    echo '<p><a href="'.esc_url(admin_url('edit.php?post_type=srm_restaurant')).'">رستوران‌ها</a> | <a href="'.esc_url(admin_url('edit.php?post_type=srm_food')).'">غذاها</a> | <a href="'.esc_url(admin_url('edit.php?post_type=srm_order')).'">سفارش‌ها</a> | <a href="'.esc_url(admin_url('options-general.php?page=srm-bank')).'">بانک تصاویر</a></p>';
    echo '<form method="get"><input type="hidden" name="page" value="srm-central"><label>جستجوی رستوران <input name="s" value="'.esc_attr($search).'"></label> <button class="button">جستجو</button></form><p>تعداد نتایج: '.esc_html($query->found_posts).'</p>';
    foreach($query->posts as $r) {
        $sub=srm_subscription($r->ID); $values=$sub?:srm_subscription_values('menu','suspended','');
        echo '<div class="card" style="max-width:100%"><h2>'.esc_html($r->post_title).' (#'.esc_html($r->ID).')</h2><p>وضعیت اشتراک: '.esc_html(srm_subscription_label($sub)).' | وضعیت انتشار: '.esc_html($r->post_status).' | <a href="'.esc_url(srm_public_url($r->ID)).'">منوی عمومی</a> | <a href="'.esc_url(get_edit_post_link($r->ID,'raw')).'">ویرایش رستوران</a></p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="srm_save_subscription"><input type="hidden" name="restaurant" value="'.esc_attr($r->ID).'">'; wp_nonce_field('srm_subscription_'.$r->ID,'srm_nonce');
        echo '<label>پلن <select name="plan">'; foreach(srm_plan_labels() as $key=>$label){echo '<option value="'.esc_attr($key).'" '.selected($values['plan'],$key,false).'>'.esc_html($label).'</option>';}
        echo '</select></label> <label>وضعیت <select name="status"><option value="active" '.selected($values['status'],'active',false).'>فعال</option><option value="suspended" '.selected($values['status'],'suspended',false).'>تعلیق</option></select></label> <label>انقضا (میلادی) <input type="date" name="expires" value="'.esc_attr($values['expires']).'"></label> <button class="button button-primary">ذخیره اشتراک</button><p>تاریخ خالی یعنی بدون انقضا. روز پایان نیز معتبر است.</p></form></div>';
    }
    if ($page>1) {echo '<a class="button" href="'.esc_url(add_query_arg(array('paged'=>$page-1,'s'=>$search),srm_subscription_admin_url())).'">قبلی</a> ';}
    if ($page<$query->max_num_pages) {echo '<a class="button" href="'.esc_url(add_query_arg(array('paged'=>$page+1,'s'=>$search),srm_subscription_admin_url())).'">بعدی</a>';}
    echo '</div>';
}
function srm_save_subscription() {
    $rid=absint(srm_text('restaurant'));
    if (!current_user_can('manage_options') || get_post_type($rid)!=='srm_restaurant' || get_post_status($rid)==='trash') { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    srm_require_post('srm_subscription_'.$rid);
    // Reject malformed or missing fields instead of accidentally granting unlimited validity.
    if (!isset($_POST['expires']) || !is_string($_POST['expires'])) { wp_die('تاریخ نامعتبر.', '', array('response'=>400)); }
    $sub=srm_subscription_values(srm_text('plan'),srm_text('status'),wp_unslash($_POST['expires']));
    if (!$sub) { wp_die('اطلاعات اشتراک نامعتبر.', '', array('response'=>400)); }
    $saved=update_post_meta($rid,'_srm_subscription',$sub);
    if (!$saved && srm_subscription($rid)!==$sub) { wp_die('اشتراک ذخیره نشد.', '', array('response'=>500)); }
    wp_safe_redirect(add_query_arg('srm_result','saved',srm_subscription_admin_url())); exit;
}
add_action('admin_post_srm_save_subscription','srm_save_subscription');
