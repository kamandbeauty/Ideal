<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI||!function_exists('wc_get_product'))throw new RuntimeException('Disposable WooCommerce required.');
$dir=getenv('MCP_CHECKOUT_FIXTURE_DIR');$mode=getenv('MCP_CHECKOUT_MODE');
if(!$dir||!is_dir($dir)||!in_array($mode,array('seed','adjust','checkout','verify'),true))throw new RuntimeException('Invalid fixture mode.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
function co_wait($path){
    $end=microtime(true)+45;
    while(!is_file($path)){if(microtime(true)>$end)throw new RuntimeException('Checkout barrier timeout.');usleep(25000);clearstatcache(true,$path);}
}
function co_publish($path,$value){
    $tmp=$path.'.tmp';
    if(file_put_contents($tmp,wp_json_encode($value))===false||!rename($tmp,$path))throw new RuntimeException('Cannot publish barrier.');
}
function co_quantity($id){
    global $wpdb;
    return (int)$wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_stock'",$id));
}
if($mode==='seed'){
    update_option('woocommerce_manage_stock','yes');
    $p=new WC_Product_Simple();$p->set_name('MCP simultaneous order fixture');$p->set_status('publish');$p->set_manage_stock(true);$p->set_stock_quantity(10);$p->set_regular_price('10');
    $id=$p->save();$o=wc_create_order();
    if(is_wp_error($o)||!$id)throw new RuntimeException('Fixture creation failed.');
    $item=$o->add_product($p,2);$o->calculate_totals();$o->save();
    if(!$item)throw new RuntimeException('Order item fixture unavailable.');
    co_publish($dir.'/fixture',array('product'=>$id,'order'=>$o->get_id(),'item'=>$item));
    return;
}
$f=json_decode(file_get_contents($dir.'/fixture'),true);
$id=(int)$f['product'];$order=(int)$f['order'];$item=(int)$f['item'];
if($mode==='adjust'){
    $barrier=function($p)use($id,$dir){
        if($p->get_id()!==$id)return;
        co_publish($dir.'/adjust-ready',array('before'=>co_quantity($id)));
        co_wait($dir.'/checkout-done');
    };
    add_action('woocommerce_product_before_set_stock',$barrier,10,1);
    try{
        $bridge=new ReflectionMethod('WordPress_MCP_Bridge','woocommerce');$bridge->setAccessible(true);
        $r=$bridge->invoke(null,'wc_update_product_stock',array('id'=>$id,'expected_quantity'=>10,'quantity'=>15,'mode'=>'relative_increase'));
    }finally{remove_action('woocommerce_product_before_set_stock',$barrier,10);}
    co_publish($dir.'/adjust-result',$r);
    return;
}
if($mode==='checkout'){
    co_wait($dir.'/adjust-ready');
    // This is the native order stock reduction function used in checkout
    // and payment/status flows; it operates on a real WooCommerce order.
    wc_maybe_reduce_stock_levels($order);
    $o=wc_get_order($order);$line=$o->get_item($item);
    if(co_quantity($id)!==8||!$line||(float)$line->get_meta('_reduced_stock',true)!==2.0)throw new RuntimeException('Native order did not reduce two stock units.');
    co_publish($dir.'/checkout-done',array('quantity'=>8));
    return;
}
$r=json_decode(file_get_contents($dir.'/adjust-result'),true);
try{
    if(($r['stock_quantity']??null)!==13||empty($r['needs_review'])||($r['outcome']??null)!=='observed_drift'||co_quantity($id)!==13)throw new RuntimeException('Concurrent stock delta lost or drift not reported.');
    wc_maybe_reduce_stock_levels($order);
    if(co_quantity($id)!==13)throw new RuntimeException('Native order stock reduction replayed.');
    echo "OK: two independent WordPress processes preserved +5 MCP increase and -2 native order reduction; drift reported, order reduction not repeated\n";
}finally{
    $o=wc_get_order($order);if($o)$o->delete(true);
    $p=wc_get_product($id);if($p)$p->delete(true);
}
