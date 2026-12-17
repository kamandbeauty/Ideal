<?php
/**
 * Plugin Name: Menuma | منوما
 * Description: منوما؛ منوی دیجیتال و سفارش مهمان برای رستوران‌ها و کافی‌شاپ‌ها.
 * Version: 0.13.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Studio Javid
 */
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/includes/catalog.php';
require_once __DIR__ . '/includes/image-bank.php';
require_once __DIR__ . '/includes/food-video.php';
require_once __DIR__ . '/includes/tenant.php';
require_once __DIR__ . '/includes/qr.php';
require_once __DIR__ . '/includes/categories.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/orders.php';
require_once __DIR__ . '/includes/order-attempts.php';
require_once __DIR__ . '/includes/promotions.php';
require_once __DIR__ . '/includes/design.php';
require_once __DIR__ . '/includes/subscriptions.php';
function srm_register_types() {
    foreach (array('srm_restaurant'=>'رستوران‌ها','srm_food'=>'غذاها','srm_order'=>'سفارش‌ها') as $type=>$label) {
        register_post_type($type, array('label'=>$label,'public'=>false,'show_ui'=>true,'supports'=>$type==='srm_restaurant'?array('title','author'):array('title'),'capability_type'=>'post','map_meta_cap'=>false,'capabilities'=>array('edit_post'=>'manage_options','read_post'=>'manage_options','delete_post'=>'manage_options','edit_posts'=>'manage_options','edit_others_posts'=>'manage_options','publish_posts'=>'manage_options','read_private_posts'=>'manage_options','delete_posts'=>'manage_options','delete_private_posts'=>'manage_options','delete_published_posts'=>'manage_options','delete_others_posts'=>'manage_options','edit_private_posts'=>'manage_options','edit_published_posts'=>'manage_options','create_posts'=>$type==='srm_order'?'do_not_allow':'manage_options'),'show_in_rest'=>false));
    }
}
add_action('init','srm_register_types');
function srm_meta_boxes() {
    add_meta_box('srm-food','مشخصات غذا','srm_food_box','srm_food');
    add_meta_box('srm-order','جزئیات سفارش','srm_order_box','srm_order');
    add_meta_box('srm-link','لینک منو','srm_restaurant_box','srm_restaurant');
}
add_action('add_meta_boxes','srm_meta_boxes');
function srm_restaurant_box($post) {
    echo '<p><a href="'.esc_url(srm_public_url($post->ID)).'">نمایش منوی عمومی</a></p>';
    echo '<p><a href="'.esc_url(srm_qr_url($post->ID)).'">ساخت و چاپ QR</a></p>';
    echo '<p>شورت‌کد را در یک برگه وردپرس وارد کنید:</p><code>' . esc_html('[srm_menu restaurant="'.$post->ID.'"]') . '</code>';
}
function srm_food_box($post) {
    wp_nonce_field('srm_food_save','srm_nonce');
    $rid=(int)get_post_meta($post->ID,'_srm_restaurant',true);
    echo '<p><label>رستوران <select name="srm_restaurant"><option value="0">انتخاب</option>';
    foreach(get_posts(array('post_type'=>'srm_restaurant','post_status'=>'publish','numberposts'=>-1)) as $r) {
        echo '<option value="'.esc_attr($r->ID).'" '.selected($rid,$r->ID,false).'>'.esc_html($r->post_title).'</option>';
    }
    echo '</select></label></p>';
    echo '<p><label>قیمت به تومان <input type="number" min="0" max="1000000000" name="srm_price" value="'.esc_attr(get_post_meta($post->ID,'_srm_price',true)).'"></label></p>';
    echo '<p><label>شناسه تصویر اختصاصی از رسانه وردپرس <input type="number" min="0" name="srm_image" value="'.esc_attr(get_post_meta($post->ID,'_srm_image',true)).'"></label></p>';
    echo '<p><label><input type="checkbox" name="srm_available" value="1" '.checked(get_post_meta($post->ID,'_srm_available',true),'1',false).'> موجود</label></p>';
    echo '<p><label>دسته‌بندی <input name="srm_category" maxlength="60" value="'.esc_attr(get_post_meta($post->ID,'_srm_category',true)).'"></label></p>';
    echo '<p>کلید تصویر خودکار: '.esc_html(srm_match_food($post->post_title) ?: 'بدون تطابق').'</p>';
    $preview=srm_image_info($post);
    if ($preview['url']) { echo '<p><img width="100" height="100" style="object-fit:contain;background:#fff" src="'.esc_url($preview['url']).'" alt="'.esc_attr($post->post_title).'"> <span>'.esc_html($preview['source']==='custom'?'عکس اختصاصی':'تصویر پیش‌فرض').'</span></p>'; }
}
add_action('save_post_srm_food',function($id){
    if (!current_user_can('manage_options') || wp_is_post_revision($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !isset($_POST['srm_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['srm_nonce'])),'srm_food_save')) {return;}
    $rid=absint($_POST['srm_restaurant']??0);
    update_post_meta($id,'_srm_restaurant',get_post_type($rid)==='srm_restaurant'?$rid:0);
    update_post_meta($id,'_srm_price',min(1000000000,absint($_POST['srm_price']??0)));
    $img=absint($_POST['srm_image']??0);
    update_post_meta($id,'_srm_image',wp_attachment_is_image($img)?$img:0);
    update_post_meta($id,'_srm_available',isset($_POST['srm_available'])?'1':'0');
    update_post_meta($id,'_srm_category',srm_category_name(srm_text('srm_category')));
});
add_action('admin_menu',function(){add_options_page('بانک تصاویر منوما','بانک تصاویر منوما','manage_options','srm-bank','srm_bank_page');});
add_action('admin_init',function(){register_setting('srm_bank','srm_image_bank',array('type'=>'array','sanitize_callback'=>function($value){$out=array();foreach(srm_catalog() as $key=>$aliases){$id=absint($value[$key]??0);if($id && wp_attachment_is_image($id)){$out[$key]=$id;}}return $out;}));});
function srm_bank_page(){
    if(!current_user_can('manage_options')){return;}
    $bank=get_option('srm_image_bank',array());
    echo '<div class="wrap" dir="rtl"><h1>بانک تصاویر غذا</h1><p>تصاویر آماده منوما به‌صورت خودکار نمایش داده می‌شوند. برای جایگزینی سراسری، شناسه رسانه وردپرس را وارد کنید. عکس اختصاصی هر غذا اولویت دارد.</p><form method="post" action="options.php">';
    settings_fields('srm_bank');
    echo '<table class="form-table">';
    foreach(srm_catalog() as $key=>$aliases){echo '<tr><th>'.esc_html($aliases[0]).'</th><td><input type="number" min="0" name="srm_image_bank['.esc_attr($key).']" value="'.esc_attr($bank[$key]??'').'">';$default=srm_bank_image($key); if($default['url']){echo '<img width="64" height="64" style="object-fit:contain;vertical-align:middle;margin:8px" src="'.esc_url($default['url']).'" alt=""> '.esc_html($default['source']==='bundled'?'تصویر آماده منوما':'رسانه انتخابی');}else{echo ' <span>تصویر آماده ندارد</span>';}echo '</td></tr>';}
    echo '</table>';submit_button();echo '</form></div>';
}
function srm_foods($rid){return get_posts(array('post_type'=>'srm_food','post_status'=>'publish','numberposts'=>-1,'meta_query'=>array(array('key'=>'_srm_restaurant','value'=>$rid),array('key'=>'_srm_available','value'=>'1'))));}
function srm_order_box($post){
    $data=get_post_meta($post->ID,'_srm_data',true);
    if(!is_array($data)){return;}
    echo '<p>نام: '.esc_html($data['name']).' | میز: '.esc_html($data['table']?:'ثبت نشده').'</p><ul>';
    foreach($data['items'] as $item){echo '<li>'.esc_html($item['title'].' × '.$item['qty'].' — '.srm_display_toman($item['price']*$item['qty'])).'</li>';}
    if (!empty($data['discount'])) { echo '<li>تخفیف ('.esc_html($data['coupon']??'').'): '.esc_html(srm_display_toman($data['discount'])).' تومان</li>'; }
    echo '</ul><strong>جمع: '.esc_html(srm_display_toman($data['total'])).' تومان</strong><p>رستوران: '.esc_html(get_the_title($data['restaurant'])).'</p>';
}
function srm_menu_render($attrs, &$ordering=null){
    $ordering=false;
    $rid=absint(shortcode_atts(array('restaurant'=>0),$attrs)['restaurant']);
    if(get_post_type($rid)!=='srm_restaurant'||get_post_status($rid)!=='publish'){return 'منو یافت نشد.';}
    if (!srm_subscription_access($rid,'menu')) { return '<p>منوی رستوران فعلاً در دسترس نیست.</p>'; }
    $foods=srm_foods($rid); $groups=srm_group_foods($foods);
    $can_order=$foods&&srm_subscription_access($rid,'order');
    $ordering=$can_order;
    $prefix=wp_unique_id('srm-menu-'.$rid.'-');
    $anchors=array();
    foreach($groups as $category=>$unused){$anchors[$category]=$prefix.'-category-'.(count($anchors)+1);}
    $table=isset($_GET['srm_table'])&&is_string($_GET['srm_table'])?sanitize_text_field(wp_unslash($_GET['srm_table'])):'';
    if(strlen($table)>80){$table='';}
    $receipt_id=srm_order_receipt_id($rid,$_GET['srm_confirmation']??'',$table,time());
    srm_cart_assets();
    $design=srm_design($rid); $logo=srm_design_logo($rid,$design);
    ob_start(); ?>
    <section dir="rtl" class="srm-menu srm-theme-<?php echo esc_attr($design['theme']); ?>" style="--srm-accent:<?php echo esc_attr($design['accent']); ?>;--srm-accent-ink:<?php echo esc_attr(srm_design_ink($design['accent'])); ?>">
      <header class="srm-menu-heading"><?php if($logo): ?><img class="srm-menu-logo" src="<?php echo esc_url($logo); ?>" width="72" height="72" alt=""><?php endif; ?><span>منوما | منوی دیجیتال</span><h2><?php echo esc_html(get_the_title($rid)); ?></h2></header>
      <?php if($table!==''): ?><p class="srm-menu-table" data-srm-menu-table>شمارهٔ میز این منو: <bdi><?php echo esc_html($table); ?></bdi></p><?php endif; ?>
      <?php if($receipt_id): $menu_url=srm_public_url($rid); if($table!==''){ $menu_url=add_query_arg('srm_table',rawurlencode($table),$menu_url); } ?>
        <div class="srm-success"><p role="status">سفارش شما ثبت شد و برای رستوران ارسال شد. شمارهٔ سفارش: <bdi><?php echo esc_html($receipt_id); ?></bdi></p>
          <a data-srm-receipt-menu="1" href="<?php echo esc_url($menu_url); ?>">بازگشت به منو</a>
        </div>
      <?php endif; ?>
      <?php if(count($groups)>1): ?><nav class="srm-category-links" aria-label="دسته‌بندی منو">
        <?php foreach($anchors as $category=>$id): ?><a href="#<?php echo esc_attr($id); ?>"><?php echo esc_html($category); ?></a><?php endforeach; ?>
      </nav><?php endif; ?>
      <?php if($can_order): ?><a class="srm-order-shortcut" href="#<?php echo esc_attr($prefix.'-checkout'); ?>">رفتن به فرم سفارش</a><?php endif; ?>
      <?php if($can_order): ?><form class="srm-cart-form" data-coupon-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="srm_order"><input type="hidden" name="restaurant" value="<?php echo esc_attr($rid); ?>">
        <?php wp_nonce_field('srm_order_'.$rid,'srm_nonce'); ?>
        <input type="hidden" name="srm_attempt" value="<?php echo esc_attr(srm_order_attempt($rid)); ?>">
        <input type="hidden" name="quoted_total" value="" disabled data-srm-quote>
        <?php else: ?><div class="srm-read-only-menu"><?php if($foods): ?><p>این منو فقط برای مشاهده است.</p><?php endif; ?><?php endif; ?>
        <?php if(!$foods): ?><p>فعلاً غذایی در منو موجود نیست. لطفاً بعداً دوباره منو را ببینید.</p><?php endif; ?>
        <?php foreach($groups as $category=>$group): ?><h3 class="srm-category" id="<?php echo esc_attr($anchors[$category]); ?>" tabindex="-1"><?php echo esc_html($category); ?></h3><div class="srm-food-group">
        <?php foreach($group as $food): $photo=srm_image_info($food); $image=$photo['url']; $price=(int)get_post_meta($food->ID,'_srm_price',true); ?>
        <article class="srm-food-card" data-srm-item data-price="<?php echo esc_attr($price); ?>" data-title="<?php echo esc_attr($food->post_title); ?>">
        <?php if($image): ?><img loading="lazy" src="<?php echo esc_url($image); ?>" alt="" width="88" height="88"><?php endif; ?>
        <div class="srm-food-info"><strong><?php echo esc_html($food->post_title); ?></strong><?php if($photo['source']==='bundled'): ?><small class="srm-image-note">تصویر نمونه</small><?php endif; ?><p><?php echo esc_html(srm_display_toman($price)); ?> تومان</p></div>
        <?php if($can_order): ?><div class="srm-quantity"><button hidden type="button" data-srm-minus aria-label="<?php echo esc_attr('کاهش تعداد '.$food->post_title); ?>">−</button><input aria-label="<?php echo esc_attr('تعداد '.$food->post_title); ?>" type="number" name="qty[<?php echo esc_attr($food->ID); ?>]" min="0" max="20" step="1" value="0" inputmode="numeric" data-srm-qty><button hidden type="button" data-srm-plus aria-label="<?php echo esc_attr('افزایش تعداد '.$food->post_title); ?>">+</button></div>
        <?php endif; ?>
        <?php $video=srm_food_video_url($food); if($video): ?><details class="srm-food-video"><summary>ویدئوی کوتاه</summary><video controls preload="none" playsinline aria-label="<?php echo esc_attr('ویدئوی '.$food->post_title); ?>"><source src="<?php echo esc_url($video); ?>" type="video/mp4"></video></details><?php endif; ?>
        </article><?php endforeach; ?></div><?php endforeach; ?>
        <?php if($can_order): ?><div class="srm-checkout" data-srm-checkout>
          <h3 id="<?php echo esc_attr($prefix.'-checkout'); ?>" tabindex="-1" data-srm-summary-heading>سبد سفارش</h3>
          <div hidden data-srm-summary><p data-srm-empty>سبد سفارش شما خالی است.</p><ul data-srm-lines></ul><div class="srm-total" aria-live="polite" data-srm-summary-totals><span><b data-srm-count>۰</b> عدد غذا</span><strong><span data-srm-total>۰</span> تومان</strong></div><button hidden type="button" class="srm-clear" data-srm-clear>خالی کردن سبد</button><p class="srm-cart-error" role="alert" data-srm-error></p></div>
          <div class="srm-fields"><label>نام شما <input name="customer" required maxlength="80" autocomplete="name"></label><label>شماره میز (اختیاری) <input name="table" maxlength="20" value="<?php echo esc_attr($table); ?>"></label></div>
          <div class="srm-promotion"><label>کد تخفیف (اختیاری) <input name="coupon" maxlength="32" dir="ltr" autocomplete="off"></label> <button type="button" data-srm-apply hidden>اعمال کد</button><input type="hidden" name="quoted_discount" value="" disabled data-srm-discount-quote><p data-srm-coupon-status role="status"></p><p hidden data-srm-net>تخفیف: <b data-srm-discount>۰</b> تومان | مبلغ نهایی: <b data-srm-payable>۰</b> تومان</p><noscript>تخفیف هنگام ثبت سفارش در سرور محاسبه می‌شود.</noscript></div>
          <button class="srm-submit" type="submit" data-srm-submit>ثبت سفارش</button>
          <p class="srm-note">بدون نیاز به ثبت‌نام یا شماره موبایل</p>
          <details class="srm-promotion srm-club">
            <summary>باشگاه مشتریان (اختیاری)</summary>
            <p>اگر عضو شوید، همین رستوران شماره و سابقهٔ خرید شما را برای باشگاه مشتریان نگه می‌دارد.</p>
            <label><input type="checkbox" name="club_consent" value="1"> با ذخیرهٔ این اطلاعات برای عضویت موافقم</label>
            <label>شماره موبایل برای عضویت <input name="club_phone" type="tel" maxlength="24" autocomplete="tel" dir="ltr"></label>
            <small>عضویت برای سفارش لازم نیست. شماره با پیامک تأیید نمی‌شود.</small>
          </details>
        </div>
        <div hidden class="srm-cart-bar" data-srm-bar><span data-srm-bar-summary><b data-srm-bar-count>۰</b> عدد · <b data-srm-bar-total>۰</b> تومان</span><span hidden data-srm-bar-warning>تعدادها را بررسی کنید</span><button type="button" data-srm-review>مشاهده سبد</button></div>
      </form><?php else: ?></div><?php endif; ?>
    </section><?php return ob_get_clean();
}
add_shortcode('srm_menu','srm_menu_render_shortcode');
function srm_menu_render_shortcode($attrs){return srm_menu_render($attrs);}
function srm_reopen_order_menu($rid,$table,$message,$status) {
    $url=srm_public_url($rid);
    if ($table!=='') { $url=add_query_arg('srm_table',rawurlencode($table),$url); }
    $link='<a class="srm-refresh-menu" href="'.esc_url($url).'">باز کردن منوی به‌روز</a>';
    wp_die(esc_html($message).'<p>'.$link.'</p>','بررسی دوبارهٔ سفارش',array('response'=>$status));
}
function srm_submit_order(){
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){wp_die('روش نامعتبر.', '', array('response'=>405));}
    $rid=absint(srm_text('restaurant'));
    if(get_post_type($rid)!=='srm_restaurant'||get_post_status($rid)!=='publish'||!wp_verify_nonce(srm_text('srm_nonce'),'srm_order_'.$rid)){wp_die('درخواست نامعتبر.', '', array('response'=>403));}
    if (!srm_subscription_access($rid,'order')) { wp_die('سفارش‌گیری این رستوران فعال نیست.', '', array('response'=>403)); }
    $name=srm_text('customer');$table=srm_text('table');
    if(!$name||strlen($name)>320||strlen($table)>80){wp_die('نام یا شماره میز نامعتبر است.', '', array('response'=>400));}
    if (!srm_rate_allow('order_'.$rid, 15, 60)) {wp_die('تعداد درخواست‌ها بیش از حد مجاز است.', '', array('response'=>429));}
    $cart=srm_build_cart($_POST['qty']??array(),$rid,'srm_cart_food');
    if (!$cart) { srm_reopen_order_menu($rid,$table,'سفارش ثبت نشد. سبد نامعتبر است یا یکی از غذاها دیگر قابل سفارش نیست. منوی به‌روز را باز کنید و دوباره انتخاب کنید.',400); }
    $items=$cart['items']; $total=$cart['total'];
    if (isset($_POST['quoted_total']) && (!is_string($_POST['quoted_total']) || !preg_match('/^[0-9]{1,12}$/D',$_POST['quoted_total']) || (string)$total!==$_POST['quoted_total'])) { srm_reopen_order_menu($rid,$table,'قیمت غذا تغییر کرده است. مبلغ تازه را پیش از ثبت دوباره بررسی کنید.',409); }
    $raw_coupon=srm_text('coupon'); $discount=srm_discount_for($rid,$raw_coupon,$total);
    if ($discount===null) { srm_reopen_order_menu($rid,$table,'سفارش ثبت نشد. کد تخفیف معتبر نیست یا شرایطش برقرار نیست. منو را دوباره باز کنید و با کد دیگری یا بدون تخفیف سفارش بدهید.',400); }
    if ($raw_coupon!=='' && isset($_POST['quoted_total']) && (!isset($_POST['quoted_discount']) || !is_string($_POST['quoted_discount']) || (string)$discount!==$_POST['quoted_discount'])) { srm_reopen_order_menu($rid,$table,'تخفیف تغییر کرده است. در منوی به‌روز کد را دوباره اعمال کنید.',409); }
    $consent=srm_text('club_consent')==='1'; $phone=$consent?srm_club_phone(srm_text('club_phone')):'';
    if ($consent && !$phone) { wp_die('شماره موبایل باشگاه مشتریان نامعتبر است.', '', array('response'=>400,'back_link'=>true)); }
    $subtotal=$total; $total-=$discount;
    $now=time(); $attempt=srm_order_attempt_key($rid,srm_text('srm_attempt'),$now);
    if (!$attempt) { wp_die('این فرم سفارش معتبر نیست یا منقضی شده. منو را دوباره باز کنید.', '', array('response'=>400,'back_link'=>true)); }
    $claim=srm_claim_order_attempt($attempt,$now);
    if ($claim==='duplicate') { wp_die('این فرم قبلاً ارسال شده و سفارش دوباره ثبت نشد. اگر نتیجه را ندیدید، از رستوران بپرسید.', '', array('response'=>409,'back_link'=>true)); }
    if ($claim!=='claimed') { wp_die('سفارش ثبت نشد؛ دوباره تلاش کنید.', '', array('response'=>503,'back_link'=>true)); }
    $order=wp_insert_post(array('post_type'=>'srm_order','post_title'=>'سفارش '.wp_generate_uuid4(),'post_status'=>'private','meta_input'=>array('_srm_restaurant'=>$rid,'_srm_order_state'=>'new','_srm_data'=>array('restaurant'=>$rid,'name'=>$name,'table'=>$table,'items'=>$items,'subtotal'=>$subtotal,'discount'=>$discount,'coupon'=>srm_coupon_code($raw_coupon),'club_consent'=>$consent,'club_phone'=>$phone,'total'=>$total)) ),true);
    if(is_wp_error($order)||!$order){srm_release_order_attempt($attempt);wp_die('سفارش ذخیره نشد.', '', array('response'=>500));}
    $return=srm_public_url($rid);
    $args=array('srm_sent'=>'1','srm_confirmation'=>srm_order_receipt_token($rid,$order,$table,time())); if ($table!=='') { $args['srm_table']=$table; }
    wp_safe_redirect(add_query_arg($args,$return),303);exit;
}
add_action('admin_post_nopriv_srm_order','srm_submit_order');add_action('admin_post_srm_order','srm_submit_order');

// Public brand aliases; preserve existing shortcodes and database keys.
add_shortcode('menuma_menu', function($attrs){
    $rid=absint(shortcode_atts(array('restaurant'=>0),$attrs)['restaurant']);
    return do_shortcode('[srm_menu restaurant="'.$rid.'"]');
});
add_shortcode('menuma_dashboard','srm_dashboard');
