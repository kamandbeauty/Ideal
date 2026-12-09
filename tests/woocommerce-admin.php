<?php
if (!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function wc_mcp_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
function cat_tool($n,$a=array()){return WP_MCP_Catalog::dispatch($n,$a);}
function commerce_tool($n,$a=array()){return WP_MCP_Commerce::dispatch($n,$a);}
$names=array_column(WordPress_MCP_Bridge::registered_tools(),'name');
foreach(array('wc_create_variable_product','wc_create_variations','wc_request_manual_refund','wc_sales_report') as $n)wc_mcp_assert(in_array($n,$names,true),'Registered '.$n);
$color=cat_tool('wc_create_attribute',array('name'=>'MCP Color','slug'=>'mcp-color'));
$size=cat_tool('wc_create_attribute',array('name'=>'MCP Size','slug'=>'mcp-size'));
// Woo registers new attribute taxonomies on the next request. The fixture
// registers the same native taxonomy in this CLI process.
foreach(array($color,$size) as $a)if(!taxonomy_exists($a['taxonomy']))register_taxonomy($a['taxonomy'],'product',array('hierarchical'=>false,'public'=>false,'capabilities'=>array('manage_terms'=>'manage_product_terms','edit_terms'=>'edit_product_terms','delete_terms'=>'delete_product_terms','assign_terms'=>'assign_product_terms')));
$black=cat_tool('wc_create_attribute_term',array('attribute_id'=>$color['id'],'name'=>'Black','slug'=>'black'));
$green=cat_tool('wc_create_attribute_term',array('attribute_id'=>$color['id'],'name'=>'Dark green','slug'=>'dark-green'));
$large=cat_tool('wc_create_attribute_term',array('attribute_id'=>$size['id'],'name'=>'44','slug'=>'44'));
$category=cat_tool('wc_create_product_category',array('name'=>'MCP Catalog'));
$category=cat_tool('wc_update_product_category',array('id'=>$category['id'],'name'=>'MCP Catalog Updated'));
wc_mcp_assert($category['name']==='MCP Catalog Updated','Category create and rename');
$attrs=array(array('attribute_id'=>$color['id'],'term_ids'=>array($black['id'])),array('attribute_id'=>$size['id'],'term_ids'=>array($large['id'])));
$p=cat_tool('wc_create_variable_product',array('name'=>'MCP variable trousers','sku'=>'mcp-parent','category_ids'=>array($category['id']),'attributes'=>$attrs));
wc_mcp_assert($p['status']==='draft'&&count($p['attributes'])===2,'Variable draft with two global attributes');
$v=array('attributes'=>array(array('attribute_id'=>$color['id'],'term_id'=>$black['id']),array('attribute_id'=>$size['id'],'term_id'=>$large['id'])),'regular_price'=>'150','quantity'=>3,'sku'=>'mcp-black-44');
$r=cat_tool('wc_create_variations',array('id'=>$p['id'],'expected_sha256'=>$p['sha256'],'variations'=>array($v)));
wc_mcp_assert($r['state']==='completed'&&count($r['created'])===1&&(int)$r['created'][0]['quantity']===3,'Native variation price and independent stock');
$first=$r['created'][0]['id'];$p=cat_tool('wc_get_variable_options',array('id'=>$p['id']));
$blocked=false;try{cat_tool('wc_create_variations',array('id'=>$p['id'],'expected_sha256'=>$p['sha256'],'variations'=>array($v)));}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Existing variation not overwritten');
$p=cat_tool('wc_extend_variable_options',array('id'=>$p['id'],'expected_sha256'=>$p['sha256'],'attributes'=>array(array('attribute_id'=>$color['id'],'term_ids'=>array($green['id'])))));
$v['attributes'][0]['term_id']=$green['id'];$v['sku']='mcp-green-44';
$r=cat_tool('wc_create_variations',array('id'=>$p['id'],'expected_sha256'=>$p['sha256'],'variations'=>array($v)));
wc_mcp_assert($r['state']==='completed'&&wc_get_product($first)->get_stock_quantity()===3,'Extend color and preserve old stock');
$local_draft=cat_tool('wc_create_variable_product',array('name'=>'MCP local product','local_attributes'=>array(array('name'=>'رنگ','values'=>array('آبی','سبز')),array('name'=>'سایز','values'=>array('44','46')))));
wc_mcp_assert($local_draft['status']==='draft'&&count($local_draft['attributes'])===2&&!$local_draft['attributes'][0]['taxonomy'],'Create local Persian variable product without global attributes');
$local_result=cat_tool('wc_create_variations',array('id'=>$local_draft['id'],'expected_sha256'=>$local_draft['sha256'],'variations'=>array(array('attributes'=>array(array('local_name'=>'رنگ','local_value'=>'آبی'),array('local_name'=>'سایز','local_value'=>'44')),'regular_price'=>'120','quantity'=>3))));
wc_mcp_assert($local_result['state']==='completed'&&count($local_result['created'])===1,'New local-only product accepts exact Persian combination');
$copy=cat_tool('wc_duplicate_product',array('id'=>$p['id']));
wc_mcp_assert($copy['status']==='draft'&&$copy['variation_count']===2&&$copy['id']!==$p['id'],'Native duplication with both variations');
// Local attributes may contain Persian text or exact values with spaces.
$local=new WC_Product_Variable();$local->set_name('MCP local product');$local->set_status('draft');$local->save();
$state=cat_tool('wc_get_variable_options',array('id'=>$local->get_id()));
$state=cat_tool('wc_extend_local_variable_options',array('id'=>$local->get_id(),'expected_sha256'=>$state['sha256'],'attributes'=>array(array('name'=>'رنگ','values'=>array('سبز تیره','مشکی')),array('name'=>'Size','values'=>array('44','46')))));
$local_variation=array('attributes'=>array(array('local_name'=>'رنگ','local_value'=>'سبز تیره'),array('local_name'=>'Size','local_value'=>'44')),'regular_price'=>'120','quantity'=>5);
$result=cat_tool('wc_create_variations',array('id'=>$local->get_id(),'expected_sha256'=>$state['sha256'],'variations'=>array($local_variation)));
wc_mcp_assert($result['state']==='completed'&&count($result['created'])===1,'Local Persian variation created');
$state=cat_tool('wc_get_variable_options',array('id'=>$local->get_id()));
$state=cat_tool('wc_extend_local_variable_options',array('id'=>$local->get_id(),'expected_sha256'=>$state['sha256'],'attributes'=>array(array('name'=>'Size','values'=>array('48')))));
$local_variation['attributes'][1]['local_value']='48';
$result=cat_tool('wc_create_variations',array('id'=>$local->get_id(),'expected_sha256'=>$state['sha256'],'variations'=>array($local_variation)));
wc_mcp_assert($result['state']==='completed','Local size extension and variation creation');

$review=new ReflectionMethod('WP_MCP_Commerce','decide');$review->setAccessible(true);
$proposal=commerce_tool('wc_request_coupon_create',array('code'=>'mcp-test-coupon','discount_type'=>'percent','amount'=>'10','usage_limit'=>10));
wc_mcp_assert(!wc_get_coupon_id_by_code('mcp-test-coupon')&&$proposal['state']==='pending','Coupon not created before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&wc_get_coupon_id_by_code('mcp-test-coupon')>0,'Coupon approved and created');
$coupon=$approved['result'];$proposal=commerce_tool('wc_request_coupon_update',array('id'=>$coupon['id'],'expected_sha256'=>$coupon['sha256'],'amount'=>'15'));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&(float)$approved['result']['amount']===15.0,'Coupon update verified');
$coupon=$approved['result'];
$proposal=commerce_tool('wc_request_coupon_update',array('id'=>$coupon['id'],'expected_sha256'=>$coupon['sha256'],'minimum_amount'=>'20','maximum_amount'=>'500','usage_limit_per_user'=>1,'product_categories'=>array($category['id']),'free_shipping'=>true));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['free_shipping']&&$approved['result']['usage_limit_per_user']===1,'Advanced coupon restrictions');
$coupon=$approved['result'];
$proposal=commerce_tool('wc_request_coupon_expire',array('id'=>$coupon['id'],'expected_sha256'=>$coupon['sha256']));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&(new WC_Coupon($coupon['id']))->get_date_expires()->getTimestamp()<time(),'Coupon expired without deletion');
$proposal=commerce_tool('wc_request_shipping_zone',array('name'=>'MCP new zone','locations'=>array(array('type'=>'country','code'=>'NL'))));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['locations'][0]['code']==='NL','Native country shipping zone created');
$zone_data=$approved['result'];
$proposal=commerce_tool('wc_request_shipping_zone',array('id'=>$zone_data['id'],'expected_sha256'=>$zone_data['sha256'],'name'=>'MCP updated zone','locations'=>array(array('type'=>'country','code'=>'NL'),array('type'=>'postcode','code'=>'10*'))));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&count($approved['result']['locations'])===2,'Shipping zone location update');
$proposal=commerce_tool('wc_request_shipping_method',array('zone_id'=>$zone_data['id'],'method'=>'free_shipping','title'=>'MCP free shipping','free_shipping_minimum'=>'100','enabled'=>true));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['requires']==='min_amount'&&(float)$approved['result']['minimum']===100.0,'Free shipping minimum verified: '.wp_json_encode($approved['result']));

$zone=new WC_Shipping_Zone();$zone->set_zone_name('MCP test zone');$zone->add_location('US','country');$zone->save();
$proposal=commerce_tool('wc_request_shipping_method',array('zone_id'=>$zone->get_id(),'method'=>'flat_rate','title'=>'MCP test delivery','cost'=>'12','enabled'=>true));
wc_mcp_assert(count($zone->get_shipping_methods())===0,'Shipping unchanged before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['enabled']&&(float)$approved['result']['cost']===12.0,'Flat rate created and enabled: '.wp_json_encode($approved['result']));
$method=$approved['result'];$proposal=commerce_tool('wc_request_shipping_method',array('zone_id'=>$zone->get_id(),'instance_id'=>$method['instance_id'],'method'=>'flat_rate','enabled'=>false,'expected_sha256'=>$method['sha256']));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&!$approved['result']['enabled'],'Shipping disable verified');
$gateways=commerce_tool('wc_list_payment_gateways');$cod=null;foreach($gateways as $g)if($g['id']==='cod')$cod=$g;
wc_mcp_assert($cod!==null,'Native COD gateway discovered');
$proposal=commerce_tool('wc_request_gateway_toggle',array('gateway_id'=>'cod','enabled'=>!$cod['enabled'],'expected_sha256'=>$cod['sha256']));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['enabled']!==$cod['enabled'],'Gateway toggle approved');
$settings=commerce_tool('wc_get_gateway_public_settings',array('gateway_id'=>'cod'));
wc_mcp_assert(array_key_exists('title',$settings['fields'])&&array_key_exists('description',$settings['fields']),'Native COD safe_text and textarea controls discovered');
$proposal=commerce_tool('wc_request_gateway_public_settings',array('gateway_id'=>'cod','expected_sha256'=>$settings['sha256'],'title'=>'MCP payment title','description'=>'Payment at delivery'));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['fields']['title']==='MCP payment title','Gateway public settings approved: '.wp_json_encode($approved['result']));
$zones=commerce_tool('wc_list_shipping_zones');$method=null;
foreach($zones as $z)if($z['id']===$zone->get_id())foreach($z['methods'] as $m)if($m['method']==='flat_rate')$method=$m;
wc_mcp_assert($method!==null,'Existing method discovered');
$proposal=commerce_tool('wc_request_existing_shipping_toggle',array('zone_id'=>$zone->get_id(),'instance_id'=>$method['instance_id'],'expected_sha256'=>$method['sha256'],'enabled'=>true));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['enabled'],'Existing carrier toggle verified');

$o=wc_create_order();$o->set_currency(get_woocommerce_currency());$o->set_total('100');$o->set_date_paid(time());$o->set_status('processing');$o->save();
$state=commerce_tool('wc_refund_status',array('id'=>$o->get_id()));
$proposal=commerce_tool('wc_request_manual_refund',array('id'=>$o->get_id(),'amount'=>'20','expected_sha256'=>$state['sha256'],'reason'=>'Disposable test record','external_refund_confirmed'=>true));
wc_mcp_assert((float)wc_get_order($o->get_id())->get_total_refunded()===0.0,'Refund not recorded before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['money_transferred']===false&&(float)wc_get_order($o->get_id())->get_total_refunded()===20.0,'Manual refund record; no gateway transfer');
$blocked=false;try{$review->invoke(null,$proposal['proposal_id'],'approve');}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Refund proposal replay rejected');
// Real payment provider APIs are never contacted by this test.
$state=commerce_tool('wc_refund_status',array('id'=>$o->get_id()));$blocked=false;
try{commerce_tool('wc_request_gateway_refund',array('id'=>$o->get_id(),'amount'=>'1','expected_sha256'=>$state['sha256'],'reason'=>'Test','confirm_not_refunded_externally'=>true));}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Gateway refund disabled by default');
$today=wp_date('Y-m-d');$report=commerce_tool('wc_sales_report',array('from'=>$today,'to'=>$today));
$g=$report['currencies'][get_woocommerce_currency()];
wc_mcp_assert((float)$g['order_total']>=100&&(float)$g['refund_total']>=20,'Sales and recorded refunds report');
$expense=array('date'=>$today,'currency'=>get_woocommerce_currency(),'amount'=>'12.50','category'=>'packaging','label'=>'Test packaging','reference'=>'MCP-EXP-001');
$proposal=commerce_tool('wc_request_expense_record',$expense);
$ledger=commerce_tool('wc_list_expenses',array('from'=>$today,'to'=>$today));
wc_mcp_assert(count($ledger['entries'])===0,'Expense not recorded before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['state']==='recorded','Expense record approved');
$entry=$approved['result'];
$ledger=commerce_tool('wc_list_expenses',array('from'=>$today,'to'=>$today));
wc_mcp_assert((float)$ledger['active_totals'][get_woocommerce_currency()]===12.5,'Expense total readback');
$report=commerce_tool('wc_financial_overview',array('from'=>$today,'to'=>$today,'expenses_complete'=>true));
wc_mcp_assert($report['currencies'][get_woocommerce_currency()]['cohort_operating_result_estimate']===null,'Incomplete costs or refund prevents misleading profit');
$proposal=commerce_tool('wc_request_expense_void',array('date'=>$today,'expense_id'=>$entry['id'],'expected_sha256'=>$entry['sha256'],'reason'=>'Test correction'));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
$ledger=commerce_tool('wc_list_expenses',array('from'=>$today,'to'=>$today));
wc_mcp_assert($approved['state']==='applied'&&count($ledger['entries'])===1&&$ledger['entries'][0]['state']==='voided'&&empty($ledger['active_totals']),'Expense correction preserves original record');
// Refund fixture: manually reduced stock and a historical order price, no gateway calls.
$product=new WC_Product_Simple();$product->set_name('MCP refund fixture');$product->set_status('publish');$product->set_regular_price('99');$product->set_manage_stock(true);$product->set_stock_quantity(8);$product->save();
$return_order=wc_create_order();
$line_id=$return_order->add_product($product,2,array('subtotal'=>60,'total'=>60));
$return_order->calculate_totals();$return_order->set_date_paid(time());$return_order->set_status('processing');$return_order->save();
// Normalize fixture to exactly 8 in stock and record the actual reduction of 2.
$product=wc_get_product($product->get_id());$product->set_stock_quantity(8);$product->save();
$item=wc_get_order($return_order->get_id())->get_item($line_id);$item->update_meta_data('_reduced_stock',2);$item->save();
$selection=array(array('item_id'=>$line_id,'quantity'=>1));
$quote=commerce_tool('wc_quote_item_refund',array('id'=>$return_order->get_id(),'items'=>$selection,'restock'=>true));
wc_mcp_assert((float)$quote['amount']===30.0,'Item refund uses original order price, not current product price');
$args=array('id'=>$return_order->get_id(),'items'=>$selection,'restock'=>true,'items_physically_returned'=>true,'mode'=>'manual','confirmed'=>true,'amount'=>$quote['amount'],'expected_sha256'=>$quote['sha256'],'reason'=>'Disposable return fixture');
$proposal=commerce_tool('wc_request_item_refund',$args);
wc_mcp_assert((float)wc_get_order($return_order->get_id())->get_total_refunded()===0.0&&(int)wc_get_product($product->get_id())->get_stock_quantity()===8,'Return does not refund or restock before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&$approved['result']['restock_verified']===true&&(int)wc_get_product($product->get_id())->get_stock_quantity()===9,'Item refund and physical restock verified: '.wp_json_encode($approved['result']));
$quote2=commerce_tool('wc_quote_item_refund',array('id'=>$return_order->get_id(),'items'=>$selection,'restock'=>true));
wc_mcp_assert((float)$quote2['amount']===30.0,'Remaining partial quantity quoted correctly');
$blocked=false;try{commerce_tool('wc_request_item_refund',$args);}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Stale item refund quote rejected');

// Turn on the native cost feature only in this disposable install.
update_option('woocommerce_feature_cost_of_goods_sold_enabled','yes');
$controller='\Automattic\WooCommerce\Internal\CostOfGoodsSold\CostOfGoodsSoldController';
if(class_exists($controller)&&wc_get_container()->get($controller)->feature_is_enabled()){
    $cost=commerce_tool('wc_get_product_cost',array('id'=>$first));
    $proposal=commerce_tool('wc_request_product_cost',array('id'=>$first,'expected_sha256'=>$cost['sha256'],'cost'=>'75'));
    $approved=$review->invoke(null,$proposal['proposal_id'],'approve');
    wc_mcp_assert($approved['state']==='applied'&&(float)$approved['result']['unit_cost']===75.0,'Native product cost approved and verified');
}else{
    echo "SKIP: native COGS feature not enabled in this process; cost path requires separate fixture.\n";
}

$subscriber=get_user_by('login','mcp-test-subscriber');wp_set_current_user($subscriber->ID);$blocked=false;
try{commerce_tool('wc_list_payment_gateways');}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Unauthorized commerce access blocked');
echo "WooCommerce catalog and administration integration complete.\n";

wp_set_current_user($admin->ID);
$mutex_parent=new WC_Product_Variable();$mutex_parent->set_name('MCP mutex parent fixture');$mutex_parent->set_status('draft');$mutex_id=$mutex_parent->save();
$mutex_child=new WC_Product_Variation();$mutex_child->set_parent_id($mutex_id);$mutex_child->set_regular_price('10');$mutex_child_id=$mutex_child->save();
try{
    $key='wp_mcp_catalog_lock_'.$mutex_id;
    if(!WP_MCP_Lock::acquire($key))throw new RuntimeException('Cannot acquire family lock fixture');
    try{
        $blocked=false;try{WP_MCP_Lock::product($mutex_child_id,function(){throw new RuntimeException('Callback unexpectedly executed');});}catch(Exception $e){$blocked=$e->getMessage()==='Another MCP catalog edit is active.';}
        if(!$blocked)throw new RuntimeException('Variation did not share parent mutex');
        $blocked=false;try{WP_MCP_Store_Tools::dispatch('wc_update_product_details',array('id'=>$mutex_id,'name'=>'must not change'));}catch(Exception $e){$blocked=$e->getMessage()==='Another MCP catalog edit is active.';}
        if(!$blocked)throw new RuntimeException('Direct product write bypassed family mutex');
    }finally{WP_MCP_Lock::release($key);}
    if(WP_MCP_Lock::product($mutex_child_id,function(){return true;})!==true)throw new RuntimeException('Variation mutex did not release');
    echo "OK: parent, variation and direct product tools share one mutex\n";
}finally{wp_delete_post($mutex_child_id,true);wp_delete_post($mutex_id,true);}

$guard_order=wc_create_order();
$guard_order->set_status('pending');$guard_order->save();
$guard_key='wp_mcp_refund_order_'.$guard_order->get_id();
try{
    wc_mcp_assert(WP_MCP_Lock::acquire($guard_key),'Order guard fixture acquired');
    try{
        $blocked=false;
        try{WP_MCP_Store_Tools::dispatch('wc_update_order_status',array('id'=>$guard_order->get_id(),'expected_status'=>'pending','status'=>'processing'));}
        catch(Exception $e){$blocked=$e->getMessage()==='Another refund is executing or needs reconciliation.';}
        wc_mcp_assert($blocked&&wc_get_order($guard_order->get_id())->get_status()==='pending','Order status write cannot overlap a guarded refund');
    }finally{WP_MCP_Lock::release($guard_key);}
}finally{$guard_order->delete(true);}

$stock_fixture=new WC_Product_Simple();$stock_fixture->set_name('MCP checkout overlap fixture');$stock_fixture->set_manage_stock(true);$stock_fixture->set_stock_quantity(10);$stock_fixture->set_regular_price('10');$stock_fixture->set_status('publish');$stock_id=$stock_fixture->save();
try{
    $bridge=new ReflectionMethod('WordPress_MCP_Bridge','woocommerce');$bridge->setAccessible(true);
    $blocked=false;try{$bridge->invoke(null,'wc_update_product_stock',array('id'=>$stock_id,'quantity'=>15));}catch(Exception $e){$blocked=true;}
    wc_mcp_assert($blocked&&(int)wc_get_product($stock_id)->get_stock_quantity()===10,'Blind absolute stock denied');
    $blocked=false;try{$bridge->invoke(null,'wc_update_product_stock',array('id'=>$stock_id,'quantity'=>5,'expected_quantity'=>10,'mode'=>'relative_increase'));}catch(Exception $e){$blocked=true;}
    wc_mcp_assert($blocked,'Live decrement denied without maintenance');
    // Simulate native checkout subtraction inside the precise read/write gap.
    $checkout=function($p)use($stock_id,&$checkout){
        if($p->get_id()!==$stock_id)return;
        remove_action('woocommerce_product_before_set_stock',$checkout,10);
        wc_update_product_stock($stock_id,1,'decrease');
    };
    add_action('woocommerce_product_before_set_stock',$checkout,10,1);
    try{$r=$bridge->invoke(null,'wc_update_product_stock',array('id'=>$stock_id,'expected_quantity'=>10,'quantity'=>15,'mode'=>'relative_increase'));}
    finally{remove_action('woocommerce_product_before_set_stock',$checkout,10);}
    wc_mcp_assert((int)wc_get_product($stock_id)->get_stock_quantity()===14&&$r['stock_quantity']===14&&$r['needs_review']===true,'Native checkout decrement preserved during relative increase; drift reported');
    $r=$bridge->invoke(null,'wc_update_product_stock',array('id'=>$stock_id,'expected_quantity'=>14,'quantity'=>16,'mode'=>'relative_increase'));
    wc_mcp_assert($r['stock_quantity']===16&&$r['needs_review']===false,'Relative increase verified without overlap');
}finally{wp_delete_post($stock_id,true);}

$preflight_product=new WC_Product_Simple();$preflight_product->set_name('MCP stock preflight fixture');$preflight_product->set_manage_stock(true);$preflight_product->set_stock_quantity(10);$preflight_product->set_regular_price('10');$preflight_id=$preflight_product->save();
try{
    $caught=false;try{WP_MCP_Stock::adjust(wc_get_product($preflight_id),array('expected_quantity'=>9,'quantity'=>12,'mode'=>'relative_increase'));}
    catch(WP_MCP_Stock_Preflight_Error $e){$caught=true;}
    wc_mcp_assert($caught&&(int)wc_get_product($preflight_id)->get_stock_quantity()===10,'Stale quantity classified before native mutation');
    $fault=function($p)use($preflight_id){if($p->get_id()===$preflight_id)throw new RuntimeException('provider fixture private text');};
    add_action('woocommerce_product_before_set_stock',$fault,10,1);
    $uncertain=false;
    try{WP_MCP_Stock::adjust(wc_get_product($preflight_id),array('expected_quantity'=>10,'quantity'=>12,'mode'=>'relative_increase'));}
    catch(Exception $e){$uncertain=!($e instanceof WP_MCP_Stock_Preflight_Error)&&$e->getMessage()==='Stock adjustment outcome uncertain; inspect before retrying.';}
    finally{remove_action('woocommerce_product_before_set_stock',$fault,10);}
    wc_mcp_assert($uncertain,'Native hook failure is uncertain and provider details redacted');
}finally{wp_delete_post($preflight_id,true);}
