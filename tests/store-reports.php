<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function report_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$products=array();
foreach(array('MCP ranking sold','MCP ranking unsold') as $name){
    $p=new WC_Product_Simple();$p->set_name($name);$p->set_regular_price('10');$p->set_status('publish');$p->set_manage_stock(true);$p->set_stock_quantity(1);$p->set_low_stock_amount(2);$products[]=$p->save();
}
$o=wc_create_order();$o->add_product(wc_get_product($products[0]),3);$o->calculate_totals();$o->set_status('processing');$o->save();
$day=wp_date('Y-m-d');
$r=WP_MCP_Store_Reports::dispatch('wc_product_sales_ranking',array('from'=>$day,'to'=>$day,'limit'=>50));
$best=array_column($r['best_selling'],null,'product_id');$slow=array_column($r['lowest_selling_including_zero'],null,'product_id');
report_assert(isset($best[$products[0]])&&$best[$products[0]]['units']===3.0,'Gross sold units ranked by actual Woo order: '.wp_json_encode($best[$products[0]]??null));
report_assert(isset($slow[$products[1]])&&$slow[$products[1]]['units']===0,'Unsold catalog product included with zero units');
$r=WP_MCP_Store_Reports::dispatch('wc_low_stock_report',array('page'=>1,'limit'=>100));
$by=array_column($r['low_stock'],null,'id');
report_assert(isset($by[$products[1]])&&(int)$by[$products[1]]['quantity']===1&&(int)$by[$products[1]]['threshold']===2,'Native product low-stock threshold respected');
$o->delete(true);foreach($products as $id)wp_delete_post($id,true);
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);$blocked=false;
try{WP_MCP_Store_Reports::dispatch('wc_low_stock_report',array());}catch(Exception $e){$blocked=true;}
report_assert($blocked,'Subscriber denied store report');
