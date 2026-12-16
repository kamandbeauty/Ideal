<?php
/** Tenant-owned coupons and opt-in customer directory. */
if (!defined('ABSPATH')) { exit; }
function srm_coupon_code($value) {
    if (!is_string($value)) { return ''; }
    $value=strtoupper(trim($value));
    return preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D',$value)?$value:'';
}
function srm_coupon_rules($kind,$value,$minimum,$expires,$active) {
    if (!in_array($kind,array('percent','fixed'),true) || !preg_match('/^[0-9]{1,10}$/D',(string)$value) || !preg_match('/^[0-9]{1,10}$/D',(string)$minimum)) { return null; }
    $value=(int)$value; $minimum=(int)$minimum;
    if ($value<1 || $value>1000000000 || $minimum>1000000000 || ($kind==='percent' && $value>100)) { return null; }
    if ($expires!=='') {
        if (!is_string($expires) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$expires,$parts) || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) { return null; }
    }
    return array('kind'=>$kind,'value'=>$value,'minimum'=>$minimum,'expires'=>$expires,'active'=>(bool)$active);
}
function srm_coupon_discount($rule,$subtotal,$today) {
    if (!is_array($rule) || empty($rule['active']) || $subtotal<0 || $subtotal<$rule['minimum'] || ($rule['expires']!=='' && $rule['expires']<$today)) { return null; }
    return min($subtotal,$rule['kind']==='percent'?intdiv($subtotal*$rule['value'],100):$rule['value']);
}
function srm_coupons($rid) {
    $data=get_post_meta($rid,'_srm_coupons',true); return is_array($data)?$data:array();
}
function srm_discount_for($rid,$raw,$subtotal) {
    if ($raw==='') { return 0; }
    $code=srm_coupon_code($raw); $rules=srm_coupons($rid);
    if ($code==='' || !isset($rules[$code])) { return null; }
    return srm_coupon_discount($rules[$code],$subtotal,wp_date('Y-m-d'));
}
function srm_save_coupon() {
    $rid=srm_require_tenant(); $code=srm_coupon_code(srm_text('coupon')); $rules=srm_coupons($rid);
    if (!$code) { srm_go('invalid',$rid); }
    if (srm_text('remove')==='1') { unset($rules[$code]); }
    else {
        $rule=srm_coupon_rules(srm_text('kind'),srm_text('value'),srm_text('minimum'),srm_text('expires'),srm_text('active')==='1');
        if (!$rule || (!isset($rules[$code]) && count($rules)>=100)) { srm_go('invalid',$rid); }
        $rules[$code]=$rule;
    }
    $ok=update_post_meta($rid,'_srm_coupons',$rules);
    if (!$ok && srm_coupons($rid)!==$rules) { srm_go('save_failed',$rid); }
    srm_go('saved',$rid);
}
add_action('admin_post_srm_save_coupon','srm_save_coupon');
function srm_coupon_preview() {
    nocache_headers(); $rid=absint(srm_text('restaurant')); $subtotal=srm_text('subtotal');
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || get_post_type($rid)!=='srm_restaurant' || get_post_status($rid)!=='publish' || !wp_verify_nonce(srm_text('srm_nonce'),'srm_order_'.$rid)) { wp_send_json_error(array('message'=>'درخواست نامعتبر.'),403); }
    if (!srm_subscription_access($rid,'order')) { wp_send_json_error(array('message'=>'سفارش‌گیری فعال نیست.'),403); }
    if (!srm_rate_allow('coupon_'.$rid,30,60)) { wp_send_json_error(array('message'=>'تعداد درخواست‌ها بیش از حد مجاز است.'),429); }
    if (!preg_match('/^[0-9]{1,12}$/D',$subtotal) || (float)$subtotal>100000000000) { wp_send_json_error(array('message'=>'مبلغ نامعتبر.'),400); }
    $discount=srm_discount_for($rid,srm_text('coupon'),(int)$subtotal);
    if ($discount===null) { wp_send_json_error(array('message'=>'کد تخفیف نامعتبر است یا شرایط آن برقرار نیست.'),400); }
    wp_send_json_success(array('discount'=>$discount,'total'=>(int)$subtotal-$discount));
}
add_action('wp_ajax_srm_coupon_preview','srm_coupon_preview'); add_action('wp_ajax_nopriv_srm_coupon_preview','srm_coupon_preview');
function srm_club_phone($raw) {
    if (!is_string($raw)) { return ''; }
    $raw=strtr(trim($raw),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
    $raw=preg_replace('/[\s\-()]+/u','',$raw);
    if (strpos($raw,'+98')===0) { $raw='0'.substr($raw,3); }
    elseif (strpos($raw,'0098')===0) { $raw='0'.substr($raw,4); }
    return preg_match('/^09[0-9]{9}$/D',$raw)?$raw:'';
}
/**
 * Prepare one club contact removal without altering the order itself.
 * The caller must authorize the manager, verify order ownership, and persist the result.
 * Return null for no match; never treat an invalid number as an empty match.
 */
function srm_club_scrub_order($data,$order_restaurant,$rid,$requested_phone) {
    $restaurant=(int)$rid;
    if ($restaurant<=0 || (int)$order_restaurant!==$restaurant || !is_array($data)
        || (int)($data['restaurant']??0)!==$restaurant) { return null; }
    $phone=srm_club_phone($requested_phone);
    if ($phone==='' || $phone!==srm_club_phone($data['club_phone']??'')) { return null; }
    $data['club_phone']='';
    $data['club_consent']=false;
    return $data;
}
/**
 * Remove only the club fields on one private order owned by the signed-in manager.
 * Internal operation: any future HTTP caller must additionally verify its POST nonce.
 *
 * @return string 'removed', 'unchanged', 'denied', or 'retry' after a conflicting write.
 */
function srm_club_remove_order_contact($rid,$order_id,$phone) {
    $rid=(int)$rid; $order_id=(int)$order_id;
    if ($rid<1 || $order_id<1 || !srm_owns_item(get_current_user_id(),$rid,$order_id,'srm_order')
        || get_post_status($order_id)!=='private' || (int)get_post_meta($order_id,'_srm_restaurant',true)!==$rid) {
        return 'denied';
    }
    $previous=get_post_meta($order_id,'_srm_data',true);
    $updated=srm_club_scrub_order($previous,$rid,$rid,$phone);
    if ($updated===null) { return 'unchanged'; }
    return update_post_meta($order_id,'_srm_data',wp_slash($updated),$previous)?'removed':'retry';
}
/**
 * Collect matching IDs for the signed-in manager, without writes.
 * Internal only: do not use this object in an HTTP response or URL.
 *
 * @return array|null Match summary and internal IDs, or null if denied/invalid.
 */
function srm_club_removal_snapshot($rid,$raw_phone) {
    $rid=(int)$rid; $phone=srm_club_phone($raw_phone); $uid=get_current_user_id();
    if (!$rid || $phone==='' || !srm_owns_restaurant($uid,$rid)) { return null; }
    $matches=array(); $seen=array(); $overlap=false; $complete=false;
    for ($page=1;$page<=25;$page++) {
        $orders=srm_order_query($rid,200,$page);
        foreach ($orders as $order) {
            $id=(int)$order->ID;
            if (isset($seen[$id])) { $overlap=true; continue; }
            $seen[$id]=true;
            $data=get_post_meta($id,'_srm_data',true);
            $owner=(int)get_post_meta($id,'_srm_restaurant',true);
            if (srm_club_scrub_order($data,$owner,$rid,$phone)!==null) { $matches[]=$id; }
        }
        if (count($orders)<200) { $complete=!$overlap; break; }
    }
    sort($matches,SORT_NUMERIC);
    $fingerprint=$complete?hash_hmac('sha256',implode(':',array('srm-club-preview-v1',$uid,$rid,$phone,implode(',',$matches))),wp_salt('nonce')):null;
    return array('matches'=>count($matches),'complete'=>$complete,'fingerprint'=>$fingerprint,'ids'=>$complete?$matches:array());
}
/** Return only the count and proof inputs, never the order IDs. */
function srm_club_removal_preview($rid,$raw_phone) {
    $snapshot=srm_club_removal_snapshot($rid,$raw_phone);
    if ($snapshot===null) { return null; }
    unset($snapshot['ids']);
    return $snapshot;
}
/**
 * Resolve exactly the orders covered by a still-valid preview.
 * Internal, read-only. A later write also needs POST nonce, explicit
 * confirmation, and per-order authorization and concurrent-write checks.
 *
 * @return array|null Complete verified ID set, or null when it cannot be trusted.
 */
function srm_club_verified_removal_ids($rid,$raw_phone,$proof,$now) {
    $snapshot=srm_club_removal_snapshot($rid,$raw_phone);
    if (!srm_club_preview_proof_matches($proof,$snapshot,$now)) { return null; }
    return $snapshot['ids'];
}
/**
 * Create a short-lived internal proof for a complete preview with matches.
 * The proof does not expose the matched IDs or phone. It is not a CSRF nonce
 * or authorisation, and a future caller must still check both before a write.
 */
function srm_club_preview_proof($preview,$issued) {
    if (!is_array($preview) || ($preview['complete']??false)!==true
        || !is_int($preview['matches']??null) || $preview['matches']<1
        || $preview['matches']>5000 || !is_string($preview['fingerprint']??null)
        || !preg_match('/^[a-f0-9]{64}$/D',$preview['fingerprint']) || !is_int($issued) || $issued<1) {
        return null;
    }
    $message=implode(':',array('srm-club-bulk-proof-v1',$issued,$preview['matches'],$preview['fingerprint']));
    return $issued.'.'.hash_hmac('sha256',$message,wp_salt('nonce'));
}
function srm_club_preview_proof_matches($proof,$current,$now) {
    if (!is_string($proof) || !is_int($now) || !preg_match('/^([1-9][0-9]{0,10})[.]([a-f0-9]{64})$/D',$proof,$parts)) { return false; }
    $issued=(int)$parts[1];
    if ($issued>$now || $now-$issued>=600) { return false; }
    $expected=srm_club_preview_proof($current,$issued);
    return $expected!==null && hash_equals($expected,$proof);
}
/** Keep the same explicit bulk limit in preview and confirmation. */
function srm_club_bulk_limit() { return 30; }

/**
 * Bounded bulk operation shared by the private manager form and local tests.
 * Re-check the manager and each order; stop at the first mismatch or conflict.
 * A partial result is not a rollback. A new preview is needed before retrying.
 *
 * @return array Status and order counts only.
 */
function srm_club_remove_verified_contacts($rid,$raw_phone,$proof,$nonce,$confirmed) {
    $rid=(int)$rid; $phone=srm_club_phone($raw_phone);
    $result=array('status'=>'denied','matched'=>0,'removed'=>0);
    if ($rid<1 || $phone==='' || $confirmed!==true || !is_string($nonce)
        || !srm_owns_restaurant(get_current_user_id(),$rid)
        || !wp_verify_nonce($nonce,'srm_club_bulk_remove_'.$rid)) {
        return $result;
    }
    $ids=srm_club_verified_removal_ids($rid,$phone,$proof,time());
    if ($ids===null) {
        $result['status']='stale';
        return $result;
    }
    $result['matched']=count($ids);
    if ($result['matched']>srm_club_bulk_limit()) {
        $result['status']='limit';
        return $result;
    }
    foreach ($ids as $id) {
        if (srm_club_remove_order_contact($rid,$id,$phone)!=='removed') {
            $result['status']=$result['removed']>0?'partial':'conflict';
            return $result;
        }
        $result['removed']++;
    }
    $result['status']='removed';
    return $result;
}

// Keep the manager's result read-only; never render phone, order IDs or proof.
function srm_render_club_preview_summary($preview) {
    $count=(int)$preview['matches'];
    $limit=srm_club_bulk_limit();
    echo '<p>سفارش‌های منطبق: <strong data-srm-club-matches="'.esc_attr($count).'">'.esc_html(number_format_i18n($count)).'</strong></p>';
    if (!$preview['complete']) {
        echo '<p>بررسی کامل نبود؛ تعداد فقط برای سفارش‌های بررسی‌شده است. از این نتیجه برای پاک‌کردن گروهی استفاده نکنید.</p>';
    } elseif ($count===0) {
        echo '<p>هیچ سفارشی با این شماره پیدا نشد.</p>';
    } elseif ($count>$limit) {
        printf(
            '<p>تعداد سفارش‌ها از سقف %s سفارش برای هر نوبت بیشتر است. فعلاً برای پاک‌کردن شماره، از فرم تک‌سفارش در پنل باشگاه استفاده کنید.</p>',
            esc_html(number_format_i18n($limit))
        );
    }
}
function srm_club_preview_contact_post() {
    nocache_headers();
    header('Cache-Control: no-store, private',true);
    $rid=absint(srm_text('restaurant'));
    srm_require_post('srm_club_preview_'.$rid);
    if (!srm_owns_restaurant(get_current_user_id(),$rid)) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    $preview=srm_club_removal_preview($rid,srm_text('club_phone'));
    if ($preview===null) { srm_go('invalid',$rid); }
    $back=add_query_arg('restaurant',$rid,srm_dashboard_url()).'#srm-club';
    header('Content-Type: text/html; charset=UTF-8',true);
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>پیش‌نمایش اطلاعات باشگاه | منوما</title><body><main>';
    echo '<h1>پیش‌نمایش اطلاعات باشگاه</h1>';
    srm_render_club_preview_summary($preview);
    echo '<p>هیچ اطلاعاتی پاک یا تغییر داده نشد.</p>';
    srm_render_club_bulk_confirmation($rid,$preview);
    echo '<p><a href="'.esc_url($back).'">بازگشت به باشگاه مشتریان</a></p></main></body></html>';
    exit;
}
add_action('admin_post_srm_club_preview_contact','srm_club_preview_contact_post');
function srm_render_club_bulk_confirmation($rid,$preview) {
    if ($preview['matches']>srm_club_bulk_limit()) { return; }
    $proof=srm_club_preview_proof($preview,time());
    if ($proof===null) { return; }
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    echo '<input type="hidden" name="action" value="srm_club_bulk_remove"><input type="hidden" name="restaurant" value="'.esc_attr($rid).'"><input type="hidden" name="club_proof" value="'.esc_attr($proof).'">';
    wp_nonce_field('srm_club_bulk_remove_'.$rid,'srm_nonce',false);
    echo '<h2>تأیید پاک‌کردن شماره از سفارش‌های منطبق</h2><p>فقط موبایل و رضایت عضویت در باشگاه پاک می‌شود. نام، اقلام و مبلغ سفارش‌ها باقی می‌ماند. این پیش‌نمایش ده دقیقه اعتبار دارد.</p>';
    echo '<p><label>دوباره همان شماره را وارد کنید <input name="club_phone" type="tel" dir="ltr" maxlength="24" autocomplete="off" required></label></p>';
    echo '<p><label><input type="checkbox" name="confirm_remove" value="1" required> پاک‌کردن اطلاعات باشگاه برای سفارش‌های بالا را تأیید می‌کنم</label></p><button type="submit">پاک‌کردن شماره از سفارش‌های منطبق</button></form>';
}
function srm_club_bulk_remove_post() {
    nocache_headers();
    header('Cache-Control: no-store, private',true);
    $rid=absint(srm_text('restaurant'));
    srm_require_post('srm_club_bulk_remove_'.$rid);
    if (!srm_owns_restaurant(get_current_user_id(),$rid)) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    $result=srm_club_remove_verified_contacts($rid,srm_text('club_phone'),srm_text('club_proof'),srm_text('srm_nonce'),srm_text('confirm_remove')==='1');
    $messages=array(
        'removed'=>'فقط موبایل و رضایت باشگاه از سفارش‌های منطبق پاک شد.',
        'partial'=>'بعضی سفارش‌ها تغییر کردند و عملیات متوقف شد. برای ادامه، دوباره شمارش را انجام دهید.',
        'conflict'=>'هیچ سفارشی تغییر نکرد. دوباره شمارش را انجام دهید.',
        'stale'=>'پیش‌نمایش معتبر نیست یا شماره و سفارش‌ها با آن منطبق نیستند. دوباره شمارش را انجام دهید.',
        'limit'=>'تعداد سفارش‌ها از سقف مجاز بیشتر است. هیچ سفارشی تغییر نکرد.',
        'denied'=>'شماره و تأیید صریح لازم است. هیچ سفارشی تغییر نکرد.',
    );
    header('Content-Type: text/html; charset=UTF-8',true);
    $back=add_query_arg('restaurant',$rid,srm_dashboard_url()).'#srm-club';
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>نتیجهٔ پاک‌کردن اطلاعات باشگاه | منوما</title><body><main>';
    echo '<h1>نتیجهٔ پاک‌کردن اطلاعات باشگاه</h1><p>'.esc_html($messages[$result['status']]).'</p>';
    echo '<p>تعداد سفارش‌های تغییرکرده: <strong data-srm-club-removed="'.esc_attr($result['removed']).'">'.esc_html(number_format_i18n($result['removed'])).'</strong></p>';
    echo '<p><a href="'.esc_url($back).'">بازگشت به باشگاه مشتریان</a></p></main></body></html>';
    exit;
}
add_action('admin_post_srm_club_bulk_remove','srm_club_bulk_remove_post');
function srm_club_remove_contact_post() {
    $rid=absint(srm_text('restaurant'));
    srm_require_post('srm_club_remove_'.$rid);
    if (!srm_owns_restaurant(get_current_user_id(),$rid)) { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    $order=srm_text('order');
    $phone=srm_club_phone(srm_text('club_phone'));
    if (srm_text('confirm_remove')!=='1' || !preg_match('/^[1-9][0-9]{0,17}$/D',$order) || $phone==='') { srm_go('invalid',$rid); }
    $status=srm_club_remove_order_contact($rid,(int)$order,$phone);
    if ($status==='denied') { wp_die('دسترسی غیرمجاز.', '', array('response'=>403)); }
    srm_go($status==='removed'?'club_removed':($status==='unchanged'?'club_unchanged':'save_failed'),$rid);
}
add_action('admin_post_srm_club_remove_contact','srm_club_remove_contact_post');
function srm_club_add(&$members,$data,$state,$rid) {
    if ($state!=='served' || !is_array($data) || (int)($data['restaurant']??0)!==(int)$rid || empty($data['club_consent'])) { return; }
    $phone=srm_club_phone($data['club_phone']??'');
    if (!$phone || !isset($data['total']) || !is_numeric($data['total']) || $data['total']<0) { return; }
    if (!isset($members[$phone])) { $members[$phone]=array('name'=>(string)($data['name']??''),'orders'=>0,'total'=>0); }
    $members[$phone]['orders']++; $members[$phone]['total']+=(int)$data['total'];
}
function srm_promotions_panel($uid,$rid) {
    if (!srm_owns_restaurant($uid,$rid)) { return; }
    echo '<section><h3>کوپن تخفیف</h3><p>کدهای فعال فقط برای همین رستوران معتبرند. تاریخ پایان اختیاری و میلادی است.</p>';
    $rules=srm_coupons($rid);
    srm_tenant_form_start('srm_save_coupon',$rid);
    echo '<p><label>کد جدید / کد قبلی برای ویرایش <input name="coupon" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,31}" required dir="ltr"></label></p><p><label>نوع <select name="kind"><option value="percent">درصدی</option><option value="fixed">مبلغ ثابت (تومان)</option></select></label> <label>مقدار <input name="value" type="number" min="1" max="1000000000" required></label></p><p><label>حداقل سبد (تومان) <input name="minimum" type="number" min="0" max="1000000000" value="0" required></label> <label>تاریخ پایان <input name="expires" type="date"></label></p><p><label><input name="active" type="checkbox" value="1" checked> فعال</label> <button>ذخیره کوپن</button></p></form>';
    foreach($rules as $code=>$rule) {
        echo '<p><bdi>'.esc_html($code).'</bdi> — '.esc_html($rule['value'].($rule['kind']==='percent'?'٪':' تومان')).' | حداقل '.esc_html($rule['minimum']).' | '.esc_html($rule['expires']?:'بدون انقضا').' | '.esc_html($rule['active']?'فعال':'غیرفعال').'</p>';
        srm_tenant_form_start('srm_save_coupon',$rid); echo '<input type="hidden" name="coupon" value="'.esc_attr($code).'"><input type="hidden" name="remove" value="1"><button>حذف کوپن</button></form>';
    }
    echo '</section><section id="srm-club"><h3>باشگاه مشتریان</h3><p>فقط مشتریان رضایت‌داده با سفارش تحویل‌شده. شماره‌ها هنوز با پیامک تأیید نشده‌اند.</p>';
    $members=array(); $complete=true;
    for($page=1;$page<=25;$page++) {
        $orders=srm_order_query($rid,200,$page);
        foreach($orders as $order) { srm_club_add($members,get_post_meta($order->ID,'_srm_data',true),get_post_meta($order->ID,'_srm_order_state',true),$rid); }
        if (count($orders)<200) { break; } if ($page===25) { $complete=false; }
    }
    if (!$complete) { echo '<p role="alert">فهرست محدود به ۵۰۰۰ سفارش اخیر است.</p>'; }
    echo '<p>تعداد مشتریان: '.esc_html(count($members)).'</p><table><thead><tr><th>نام</th><th>شماره</th><th>سفارش تحویل‌شده</th><th>مجموع خرید (تومان)</th></tr></thead><tbody>';
    foreach($members as $phone=>$member) { echo '<tr><td>'.esc_html($member['name']).'</td><td dir="ltr">'.esc_html($phone).'</td><td>'.esc_html($member['orders']).'</td><td>'.esc_html(number_format_i18n($member['total'])).'</td></tr>'; }
    echo '</tbody></table><details><summary>بررسی تعداد سفارش‌های یک شماره</summary><p>این بررسی فقط تعداد را نشان می‌دهد و هیچ داده‌ای را تغییر نمی‌دهد.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="srm_club_preview_contact"><input type="hidden" name="restaurant" value="'.esc_attr($rid).'">';
    wp_nonce_field('srm_club_preview_'.$rid,'srm_nonce',false);
    echo '<label>موبایل باشگاه برای بررسی <input type="tel" name="club_phone" maxlength="24" autocomplete="off" dir="ltr" required></label> <button type="submit">بررسی تعداد سفارش‌ها</button></form></details>';
    echo '<details><summary>پاک‌کردن شمارهٔ باشگاه از یک سفارش</summary>';
    echo '<p>شمارهٔ سفارش و موبایل را وارد کنید. فقط شماره و رضایت باشگاه از همین سفارش پاک می‌شوند؛ نام، مبلغ و اقلام سفارش می‌مانند.</p>';
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="srm_club_remove_contact"><input type="hidden" name="restaurant" value="'.esc_attr($rid).'">';
    wp_nonce_field('srm_club_remove_'.$rid,'srm_nonce',false);
    echo '<p><label>شماره سفارش <input name="order" inputmode="numeric" pattern="[1-9][0-9]{0,17}" maxlength="18" dir="ltr" required></label></p><p><label>موبایل باشگاه <input type="tel" name="club_phone" maxlength="24" autocomplete="off" dir="ltr" required></label></p>';
    echo '<p><label><input type="checkbox" name="confirm_remove" value="1" required> پاک‌کردن اطلاعات باشگاه برای همین سفارش را تأیید می‌کنم</label></p><button type="submit">پاک‌کردن شماره از سفارش</button></form></details></section>';
}
