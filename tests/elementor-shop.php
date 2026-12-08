<?php
if (!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function shop_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
shop_assert(function_exists('wc_get_product')&&WP_MCP_Elementor_Editor::available(),'Real WooCommerce and Elementor loaded');
$term=wp_insert_term('MCP test category','product_cat');if(is_wp_error($term))throw new RuntimeException($term->get_error_message());
$cat=(int)$term['term_id'];
$p=new WC_Product_Simple();$p->set_name('MCP live catalog item');$p->set_status('publish');$p->set_regular_price('123');$p->set_category_ids(array($cat));$p->set_stock_status('instock');$pid=$p->save();
$private=new WC_Product_Simple();$private->set_name('MCP private item');$private->set_status('draft');$private->set_regular_price('900');$hidden=$private->save();
shop_assert(WP_MCP_Elementor_Shop::product_ids(array($pid,$hidden))===array($pid),'Draft products excluded');
$id=wp_insert_post(array('post_type'=>'page','post_status'=>'draft','post_title'=>'MCP shop test','post_author'=>$admin->ID),true);
if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
$doc=\Elementor\Plugin::$instance->documents->get($id);$doc->set_is_built_with_elementor(true);
$seed=array(array('id'=>'ac123456','elType'=>'container','settings'=>array('content_width'=>'full'),'elements'=>array(),'isInner'=>false));
if(!$doc->save(array('elements'=>$seed)))throw new RuntimeException('Cannot create fixture.');
$opts=WP_MCP_Elementor_Editor::dispatch('wp_elementor_widget_options',array());
foreach(array('shop_banner','shop_products','shop_categories') as $kind)shop_assert(in_array($kind,array_column($opts['widgets'],'kind'),true),'Native shop widget registered: '.$kind);
$args=array('id'=>$id,'expected_sha256'=>hash('sha256',get_post_meta($id,'_elementor_data',true)),'position'=>'inside_end','anchor_id'=>'ac123456','widgets'=>array(
    array('kind'=>'shop_banner','title'=>'MCP shop banner','text'=>'Real catalog','target_id'=>$pid,'button_text'=>'View product','style'=>array('background'=>'#eef9fc')),
    array('kind'=>'shop_products','product_ids'=>array($pid),'columns'=>3,'layout'=>'carousel'),
    array('kind'=>'shop_categories','category_ids'=>array($cat),'columns'=>3)
));
$r=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',$args);
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);
shop_assert(count($r['widget_ids'])===3&&count($tree[0]['elements'])===3,'Three native shop widgets inserted');
shop_assert($tree[0]['elements'][1]['settings']['product_ids']===(string)$pid,'Product selector persisted');
shop_assert($tree[0]['elements'][2]['settings']['category_ids']===(string)$cat,'Category selector persisted');
foreach($tree[0]['elements'] as $node){
    $widget=\Elementor\Plugin::$instance->elements_manager->create_element_instance($node);
    if(!$widget)throw new RuntimeException('Widget instance creation failed.');
    ob_start();$widget->print_element();$html=ob_get_clean();
    $needle=$node['widgetType']==='mcp-shop-banner'?'MCP shop banner':($node['widgetType']==='mcp-shop-products'?'MCP live catalog item':'MCP test category');
    shop_assert(stripos($html,$needle)!==false,'Live render: '.$node['widgetType']);
    shop_assert(stripos($html,'MCP private item')===false,'Private product not rendered');
}
$args['expected_sha256']=hash('sha256',get_post_meta($id,'_elementor_data',true));$args['widgets']=array(array('kind'=>'shop_products','product_ids'=>array($hidden)));
$blocked=false;try{WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',$args);}catch(Exception $e){$blocked=true;}
shop_assert($blocked,'Invalid private product selection rejected');
$status=WP_MCP_Elementor_Editor::dispatch('wp_elementor_shop_status',array());
shop_assert(isset($status['woodmart_detected'],$status['woodmart_widgets']),'Theme capability discovery');
wp_delete_post($id,true);wp_delete_post($pid,true);wp_delete_post($hidden,true);wp_delete_term($cat,'product_cat');
echo "WooCommerce and Elementor integration complete.\n";
