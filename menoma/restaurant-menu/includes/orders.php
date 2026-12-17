<?php
/** Live orders and sales reporting, scoped to a single restaurant. */
if (!defined('ABSPATH')) { exit; }
function srm_order_query($rid, $limit=50, $page=1, $date=null) {
    $args=array('post_type'=>'srm_order','post_status'=>'private','posts_per_page'=>$limit,'paged'=>$page,'meta_key'=>'_srm_restaurant','meta_value'=>(int)$rid,'orderby'=>array('date'=>'DESC','ID'=>'DESC'),'no_found_rows'=>true,'ignore_sticky_posts'=>true);
    if ($date) { $args['date_query']=array($date); }
    return (new WP_Query($args))->posts;
}
function srm_order_status_form($rid,$id,$archive_page=0,$open_only=false,$open_state='',$from_lookup=false) {
    $state=get_post_meta($id,'_srm_order_state',true)?:'new';
    srm_tenant_form_start('srm_update_order',$rid);
    echo '<input type="hidden" name="order" value="'.esc_attr($id).'">';
    echo '<input type="hidden" name="srm_seen_order_state" value="'.esc_attr($state).'">';
    if ($from_lookup) { echo '<input type="hidden" name="srm_order_lookup_return" value="1">'; }
    if ($archive_page) { echo '<input type="hidden" name="srm_orders_page" value="'.esc_attr($archive_page).'">'; }
    if ($archive_page && $open_only) { echo '<input type="hidden" name="srm_orders_view" value="open">'; }
    if ($archive_page && $open_only && srm_order_open_state($open_state)!=='') { echo '<input type="hidden" name="srm_open_state" value="'.esc_attr($open_state).'">'; }
    echo '<label>وضعیت <select name="state">';
    foreach(srm_order_states() as $key=>$label) { echo '<option value="'.esc_attr($key).'" '.selected($state,$key,false).'>'.esc_html($label).'</option>'; }
    echo '</select></label> <button type="submit">ثبت وضعیت</button></form>';
}
function srm_order_list($uid,$rid) {
    $ids=array(); ob_start();
    foreach(srm_order_query($rid) as $order) {
        if (!srm_owns_item($uid,$rid,$order->ID,'srm_order')) { continue; }
        $ids[]=(int)$order->ID;
        $state=get_post_meta($order->ID,'_srm_order_state',true)?:'new';
        echo '<article data-srm-order-id="'.esc_attr($order->ID).'" data-srm-order-state="'.esc_attr($state).'" style="border-bottom:1px solid #ddd;padding:12px 0"><strong>سفارش #'.esc_html($order->ID).'</strong><p>'.esc_html(get_the_date('Y/m/d H:i',$order)).'</p>'; srm_order_box($order);
        srm_order_status_form($rid,$order->ID); echo '</article>';
    }
    if (!$ids) { echo '<p>هنوز سفارشی ثبت نشده است.</p>'; }
    return array('html'=>ob_get_clean(),'ids'=>$ids);
}
function srm_live_orders_ajax() {
    nocache_headers();
    $rid=absint(srm_text('restaurant')); $uid=get_current_user_id();
    if (!check_ajax_referer('srm_live_'.$rid,'nonce',false) || !srm_owns_restaurant($uid,$rid)) { wp_send_json_error(array('message'=>'دسترسی نامعتبر است.'),403); }
    wp_send_json_success(srm_order_list($uid,$rid));
}
add_action('wp_ajax_srm_live_orders','srm_live_orders_ajax');
function srm_order_lookup_id($raw) {
    if (!is_string($raw)||strlen($raw)>64) { return 0; }
    $digits=strtr(trim($raw),array_combine(preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
    if (!preg_match('/^[0-9]+$/D',$digits)) { return 0; }
    return (int)filter_var(ltrim($digits,'0'),FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
}
function srm_order_lookup_form($rid,$id=0) {
    $url=srm_dashboard_url();
    $route=array();
    parse_str((string)wp_parse_url($url,PHP_URL_QUERY),$route);
    echo '<form method="get" action="'.esc_url($url).'">';
    if (isset($route['page_id'])&&is_string($route['page_id'])&&ctype_digit($route['page_id'])) {
        echo '<input type="hidden" name="page_id" value="'.esc_attr($route['page_id']).'">';
    }
    echo '<input type="hidden" name="restaurant" value="'.esc_attr($rid).'"><label>شماره سفارش <input name="srm_find_order" inputmode="numeric" dir="ltr" maxlength="24" required value="'.esc_attr($id?:'').'"></label> <button type="submit">پیدا کردن سفارش</button></form>';
}
function srm_order_lookup_panel($uid,$rid,$raw) {
    if (!srm_owns_restaurant($uid,$rid)) { return; }
    $id=srm_order_lookup_id($raw);
    echo '<section aria-label="جستجوی سفارش"><h3>جستجوی شماره سفارش</h3>';
    srm_order_lookup_form($rid,$id);
    echo '<p><a href="'.esc_url(add_query_arg('restaurant',$rid,srm_dashboard_url())).'">بازگشت به سفارش‌های زنده</a></p>';
    $order=$id&&srm_owns_item($uid,$rid,$id,'srm_order')?get_post($id):null;
    if (!$order||$order->post_status!=='private'||(int)get_post_meta($id,'_srm_restaurant',true)!==(int)$rid) {
        echo '<p role="status">سفارشی با این شماره در این رستوران پیدا نشد.</p></section>';
        return;
    }
    $state=get_post_meta($id,'_srm_order_state',true)?:'new';
    echo '<h4>سفارش #'.esc_html($id).'</h4><p>'.esc_html(get_the_date('Y/m/d H:i',$order)).' · '.esc_html(srm_order_states()[$state]??'نامشخص').'</p>';
    srm_order_box($order);
    srm_order_status_form($rid,$id,0,false,'',true);
    echo '</section>';
}
function srm_live_panel($uid,$rid) {
    $list=srm_order_list($uid,$rid);
    srm_order_lookup_form($rid);
    wp_enqueue_script('srm-live',plugins_url('assets/live-orders.js',dirname(__DIR__).'/restaurant-menu.php'),array(),'0.11.10',true);
    echo '<p><a href="'.esc_url(srm_order_archive_url($rid,1,true)).'">همهٔ سفارش‌های باز</a></p>';
    if (count($list['ids']) === 50 && count(srm_order_archive_query($rid,1,1)) > 0) {
        echo '<p><a href="'.esc_url(srm_order_archive_url($rid,1)).'">آرشیو سفارش‌های قدیمی</a></p>';
    }
    $filter='<label hidden data-srm-order-filter-label>فیلتر وضعیت <select data-srm-order-filter><option value="">همهٔ سفارش‌ها</option>';
    foreach(srm_order_states() as $key=>$label) { $filter.='<option value="'.esc_attr($key).'">'.esc_html($label).'</option>'; }
    $filter.='</select></label><p hidden role="status" data-srm-filter-empty>در سفارش‌های اخیر چیزی با این وضعیت پیدا نشد.</p>';
    echo '<div data-srm-live data-url="'.esc_url(admin_url('admin-ajax.php')).'" data-restaurant="'.esc_attr($rid).'" data-nonce="'.esc_attr(wp_create_nonce('srm_live_'.$rid)).'" data-ids="'.esc_attr(wp_json_encode($list['ids'])).'"><h3>سفارش‌های زنده (۵۰ مورد اخیر)</h3>'.$filter.'<button type="button" data-srm-sound>فعال کردن هشدار صوتی</button> <button type="button" data-srm-refresh>به‌روزرسانی</button><p role="status" data-srm-live-status>در انتظار به‌روزرسانی خودکار</p><div data-srm-orders>'.$list['html'].'</div><noscript><p>برای دریافت زنده JavaScript را فعال کنید.</p></noscript></div>';
}
/** Keep the live feed on its existing latest 50; older pages never poll for updates. */
function srm_order_archive_page($value) {
    if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,3}$/D',$value)) { return 1; }
    return (int)$value;
}
function srm_order_open_states() {
    return array_intersect_key(srm_order_states(),array_flip(array('new','accepted','preparing','ready')));
}
function srm_order_open_state($value) {
    return is_string($value)&&isset(srm_order_open_states()[$value])?$value:'';
}
function srm_order_archive_url($rid,$page,$open_only=false,$open_state='') {
    $args=array('restaurant'=>$rid,'srm_orders_page'=>$page);
    if ($open_only) {
        $args['srm_orders_view']='open';
        if (srm_order_open_state($open_state)!=='') { $args['srm_open_state']=$open_state; }
    }
    return add_query_arg($args,srm_dashboard_url());
}
function srm_order_archive_query($rid,$page,$limit=51,$open_only=false,$open_state='') {
    $args=array('post_type'=>'srm_order','post_status'=>'private','posts_per_page'=>$limit,'offset'=>50*($open_only?$page-1:$page),'meta_key'=>'_srm_restaurant','meta_value'=>(int)$rid,'orderby'=>array('date'=>'DESC','ID'=>'DESC'),'no_found_rows'=>true,'ignore_sticky_posts'=>true);
    if ($open_only) {
        // Filter before paging; the restaurant meta constraint remains separate.
        $open_state=srm_order_open_state($open_state);
        if ($open_state!==''&&$open_state!=='new') {
            $args['meta_query']=array(array('key'=>'_srm_order_state','value'=>$open_state));
        } else {
            $states=$open_state==='new'?array('new',''):array_merge(array_keys(srm_order_open_states()),array(''));
            $args['meta_query']=array(array('relation'=>'OR',
                array('key'=>'_srm_order_state','value'=>$states,'compare'=>'IN'),
                array('key'=>'_srm_order_state','compare'=>'NOT EXISTS')
            ));
        }
    }
    return (new WP_Query($args))->posts;
}
function srm_order_archive_panel($uid,$rid,$page,$open_only=false,$open_state='') {
    if (!srm_owns_restaurant($uid,$rid)) { return; }
    $open_state=$open_only?srm_order_open_state($open_state):'';
    $orders=srm_order_archive_query($rid,$page,51,$open_only,$open_state);
    $labels=srm_order_states();
    $title=$open_only?'همهٔ سفارش‌های باز':'آرشیو سفارش‌های قدیمی';
    echo '<section data-srm-archive><h3>'.esc_html($title).'</h3><p><a href="'.esc_url(add_query_arg('restaurant',$rid,srm_dashboard_url())).'">بازگشت به سفارش‌های زنده</a></p>';
    echo '<p>صفحهٔ '.esc_html(number_format_i18n($page)).'؛ '.esc_html($open_only?'سفارش‌های باز این رستوران، حتی خارج از ۵۰ مورد اخیر.':'سفارش‌های خارج از ۵۰ مورد اخیر.').'</p>';
    srm_order_lookup_form($rid);
    if ($open_only) {
        echo '<nav aria-label="فیلتر وضعیت سفارش‌های باز"><ul>';
        foreach (array(''=>'همهٔ وضعیت‌های باز')+srm_order_open_states() as $key=>$label) {
            echo '<li><a href="'.esc_url(srm_order_archive_url($rid,1,true,$key)).'"'.($open_state===$key?' aria-current="true"':'').'>'.esc_html($label).'</a></li>';
        }
        echo '</ul></nav>';
    }
    $visible=0;
    foreach (array_slice($orders,0,50) as $order) {
        if (!srm_owns_item($uid,$rid,$order->ID,'srm_order')) { continue; }
        $visible++;
        $state=get_post_meta($order->ID,'_srm_order_state',true)?:'new';
        $data=get_post_meta($order->ID,'_srm_data',true);
        $table=is_array($data)&&is_scalar($data['table']??null)?trim((string)$data['table']):'';
        $table_label=$table!==''?'میز <bdi>'.esc_html($table).'</bdi>':'بدون شمارهٔ میز';
        echo '<details><summary>سفارش #'.esc_html($order->ID).' · '.esc_html(get_the_date('Y/m/d H:i',$order)).' · '.esc_html($labels[$state]??'نامشخص').' · '.$table_label.'</summary>';
        srm_order_box($order);
        srm_order_status_form($rid,$order->ID,$page,$open_only,$open_state);
        echo '</details>';
    }
    if (!$visible) {
        echo '<p>'.esc_html($open_only?($page===1?'سفارش بازی با این فیلتر وجود ندارد.':'در این صفحه سفارش بازی وجود ندارد.'):'در این صفحه سفارش قدیمی وجود ندارد.').'</p>';
    }
    if ($page>1 || (count($orders)>50 && $page<9999)) {
        echo '<nav aria-label="صفحه‌های فهرست سفارش">';
        if ($page>1) { echo '<a href="'.esc_url(srm_order_archive_url($rid,$visible?$page-1:1,$open_only,$open_state)).'">سفارش‌های جدیدتر</a> '; }
        if (count($orders)>50 && $page<9999) { echo '<a href="'.esc_url(srm_order_archive_url($rid,$page+1,$open_only,$open_state)).'">سفارش‌های قدیمی‌تر</a>'; }
        echo '</nav>';
    }
    echo '</section>';
}
/** Local calendar boundaries in the WordPress site timezone, inclusive start/exclusive end. */
function srm_sales_window($period, DateTimeImmutable $now) {
    $end=$now->setTime(0,0)->modify('+1 day');
    switch($period) {
        case 'week': $start=$end->modify('-7 days'); break;
        case 'month': $start=$now->modify('first day of this month')->setTime(0,0); break;
        case 'year': $start=$now->setDate((int)$now->format('Y'),1,1)->setTime(0,0); break;
        default: $start=$now->setTime(0,0);
    }
    return array($start,$end);
}
function srm_sales_empty() { return array('orders'=>0,'served'=>0,'cancelled'=>0,'pending'=>0,'total'=>0,'tables'=>array(),'foods'=>array()); }
function srm_sales_add(&$out,$data,$state,$rid) {
    if (!is_array($data) || (int)($data['restaurant']??0)!==(int)$rid || !isset($data['total'],$data['items']) || !is_array($data['items']) || !is_numeric($data['total']) || $data['total']<0) { return; }
    $out['orders']++;
    if ($state==='cancelled') { $out['cancelled']++; return; }
    if ($state!=='served') { $out['pending']++; return; }
    $out['served']++; $out['total']+=(int)$data['total'];
    $table=trim((string)($data['table']??'')); if ($table==='') { $table='بدون شماره میز'; }
    $out['tables'][$table]=($out['tables'][$table]??0)+(int)$data['total'];
    foreach($data['items'] as $item) {
        if (!is_array($item) || empty($item['id']) || empty($item['title']) || empty($item['qty']) || (int)$item['qty']<1) { continue; }
        $id=(int)$item['id']; if (!isset($out['foods'][$id])) { $out['foods'][$id]=array('title'=>(string)$item['title'],'qty'=>0); }
        $out['foods'][$id]['qty']+=(int)$item['qty'];
    }
}
function srm_sales_panel($uid,$rid) {
    if (!srm_owns_restaurant($uid,$rid)) { return; }
    $period=isset($_GET['srm_period'])&&is_string($_GET['srm_period'])?sanitize_key(wp_unslash($_GET['srm_period'])):'day';
    $labels=array('day'=>'امروز','week'=>'۷ روز اخیر','month'=>'ماه میلادی جاری','year'=>'سال میلادی جاری'); if (!isset($labels[$period])) { $period='day'; }
    list($start,$end)=srm_sales_window($period,new DateTimeImmutable('now',wp_timezone()));
    $date=array('after'=>$start->format('Y-m-d H:i:s'),'before'=>$end->modify('-1 second')->format('Y-m-d H:i:s'),'inclusive'=>true,'column'=>'post_date');
    $out=srm_sales_empty(); $limit=200; $complete=true;
    for($page=1;$page<=25;$page++) {
        $orders=srm_order_query($rid,$limit,$page,$date);
        foreach($orders as $order) { srm_sales_add($out,get_post_meta($order->ID,'_srm_data',true),get_post_meta($order->ID,'_srm_order_state',true)?:'new',$rid); }
        if (count($orders)<$limit) { break; }
        if ($page===25) { $complete=false; }
    }
    echo '<section><h3>گزارش فروش</h3><nav aria-label="بازه گزارش">';
    foreach($labels as $key=>$label) { echo '<a style="margin:8px" '.($period===$key?'aria-current="page" ':'').'href="'.esc_url(add_query_arg(array('restaurant'=>$rid,'srm_period'=>$key),srm_dashboard_url())).'">'.esc_html($label).'</a>'; }
    echo '</nav><p>بازه انتخابی: '.esc_html($labels[$period]).'؛ بر اساس تاریخ ثبت سفارش؛ مبلغ فروش فقط سفارش‌های تحویل‌شده است، نه پرداخت تأییدشده.</p>';
    if (!$complete) { echo '<p role="alert">گزارش ناقص است؛ سقف ۵۰۰۰ سفارش. بازه کوتاه‌تر را انتخاب کنید.</p>'; }
    echo '<p>فروش: <strong>'.esc_html(number_format_i18n($out['total'])).' تومان</strong> | تعداد کل: '.esc_html($out['orders']).' | تحویل‌شده: '.esc_html($out['served']).' | باز: '.esc_html($out['pending']).' | لغو: '.esc_html($out['cancelled']).'</p><h4>فروش هر میز</h4><ul>';
    arsort($out['tables']); foreach($out['tables'] as $table=>$amount) { echo '<li>'.esc_html($table).' — '.esc_html(number_format_i18n($amount)).' تومان</li>'; } echo '</ul><h4>پرفروش‌ترین غذاها (تعداد)</h4><ul>'; uasort($out['foods'],function($a,$b){return $b['qty']<=>$a['qty'];}); foreach(array_slice($out['foods'],0,20,true) as $food) { echo '<li>'.esc_html($food['title']).' — '.esc_html(number_format_i18n($food['qty'])).'</li>'; } echo '</ul></section>';
}
