<?php
if (!defined('ABSPATH')) { exit; }
/** Display only: keep stored amounts, quote fields and totals numeric. */
function srm_display_toman($amount) {
    return strtr(number_format($amount,0,'.','٬'),array(
        '0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹',
    ));
}
/** Confirm a successful guest submission without requesting or revealing a private order record. */
function srm_order_receipt_token($rid,$order,$table,$now) {
    $payload=(string)(int)$order.'.'.(string)(int)$now;
    $data=wp_json_encode(array('menoma-order-receipt-v1',(int)$rid,(string)$table,$payload));
    return $payload.'.'.hash_hmac('sha256',$data,wp_salt('auth'));
}
function srm_order_receipt_id($rid,$token,$table,$now) {
    if (!is_string($token)||strlen($token)>112||!preg_match('/^([1-9][0-9]{0,18})\.([1-9][0-9]{0,9})\.[a-f0-9]{64}$/D',$token,$m)) { return 0; }
    $id=(int)$m[1]; $issued=(int)$m[2];
    if ((string)$id!==$m[1]||$issued>$now||$now-$issued>15*MINUTE_IN_SECONDS) { return 0; }
    return hash_equals(srm_order_receipt_token($rid,$id,$table,$issued),$token)?$id:0;
}
/** Validate quantities and recalculate from the current authoritative food records. */
function srm_build_cart($raw, $rid, $lookup) {
    // Without JavaScript the form sends one field per dish, including zero quantities.
    // Leave room for large menus without relaxing the limit on selected portions.
    if (!is_array($raw) || count($raw)>512) { return null; }
    $items=array(); $total=0; $units=0;
    foreach ($raw as $id=>$count) {
        if ((!is_int($count) && !is_string($count)) || !preg_match('/^[0-9]{1,2}$/D',(string)$count)) { return null; }
        $count=(int)$count;
        if ($count===0) { continue; }
        if ($count>20 || !preg_match('/^[1-9][0-9]*$/D',(string)$id) || (string)(int)$id!==(string)$id) { return null; }
        $id=(int)$id;
        $food=$lookup($id);
        if (!$food || (int)$food['restaurant']!==(int)$rid || $food['type']!=='srm_food' || $food['status']!=='publish' || $food['available']!=='1') { return null; }
        $price=$food['price'];
        if ((!is_int($price) && !is_string($price)) || !preg_match('/^[0-9]{1,10}$/D',(string)$price) || (float)$price>1000000000) { return null; }
        $price=(int)$price; $units+=$count;
        if ($units>100) { return null; }
        $total+=$price*$count;
        $items[]=array('id'=>$id,'title'=>$food['title'],'qty'=>$count,'price'=>$price);
    }
    return $items ? array('items'=>$items,'total'=>$total,'units'=>$units) : null;
}
function srm_cart_food($id) {
    $food=get_post($id);
    if (!$food) { return null; }
    return array('title'=>$food->post_title,'type'=>$food->post_type,'status'=>$food->post_status,'restaurant'=>get_post_meta($id,'_srm_restaurant',true),'available'=>get_post_meta($id,'_srm_available',true),'price'=>get_post_meta($id,'_srm_price',true));
}
function srm_cart_assets() {
    wp_enqueue_style('srm-cart',plugins_url('assets/cart.css',dirname(__DIR__).'/restaurant-menu.php'),array(),'0.13.5');
    wp_enqueue_script('srm-cart',plugins_url('assets/cart.js',dirname(__DIR__).'/restaurant-menu.php'),array(),'0.13.15',true);
}
// Register early for shortcode pages; the independent menu route emits its own assets.
add_action('wp_enqueue_scripts',function(){
    $post=get_queried_object();
    if ($post instanceof WP_Post && (has_shortcode($post->post_content,'srm_menu') || has_shortcode($post->post_content,'menuma_menu'))) { srm_cart_assets(); }
});
