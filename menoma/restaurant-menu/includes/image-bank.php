<?php
/** Menuma shared image bank, no remote requests or attachment duplication. */
if (!defined('ABSPATH')) { exit; }
function srm_bundled_food_keys() {
    return array('burger','cheeseburger','double-burger','chicken-burger','pepperoni','margherita','mixed-pizza','vegetable-pizza','fries','cheese-fries','fried-chicken','chicken-strips','falafel','hotdog','caesar','season-salad','kebab-koobideh','joojeh','ghormeh','gheimeh','tahchin','rice','kebab-barg','kebab-bakhtiari','zereshk-polo','baghali-polo-mahicheh','adas-polo','loobia-polo','kashk-bademjan','mirza-ghasemi','ash-reshteh','abgoosht','espresso','latte','cappuccino','tea','americano','mocha','hot-chocolate','masala-tea','mojito','cola','water','orange-juice','lemonade','iced-latte','chocolate-shake','strawberry-shake','cola-can','cola-glass','cola-small','cola-family','orange-soda-can','orange-soda-glass','orange-soda-small','orange-soda-family','lemon-soda-can','lemon-soda-glass','lemon-soda-small','lemon-soda-family','doogh-can','doogh-bottle','malt-lemon-can','malt-tropical-can');
}
function srm_attachment_url($id) {
    return $id && wp_attachment_is_image($id) ? (wp_get_attachment_image_url($id,'medium') ?: '') : '';
}
function srm_bank_image($key) {
    $empty=array('url'=>'','source'=>'none');
    if (!is_string($key) || !array_key_exists($key,srm_catalog())) { return $empty; }
    $bank=get_option('srm_image_bank',array());
    $url=srm_attachment_url(is_array($bank)?absint($bank[$key]??0):0);
    if ($url) { return array('url'=>$url,'source'=>'shared'); }
    if (in_array($key,srm_bundled_food_keys(),true) && is_readable(dirname(__DIR__).'/assets/food/'.$key.'.webp')) {
        return array('url'=>plugins_url('assets/food/'.$key.'.webp',dirname(__DIR__).'/restaurant-menu.php').'?ver=0.13.0','source'=>'bundled');
    }
    return $empty;
}
function srm_image_info($post) {
    $custom=srm_attachment_url((int)get_post_meta($post->ID,'_srm_image',true));
    if ($custom) { return array('url'=>$custom,'source'=>'custom'); }
    return srm_bank_image(srm_match_food($post->post_title));
}
function srm_image($post) { return srm_image_info($post)['url']; }
