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
$copy=cat_tool('wc_duplicate_product',array('id'=>$p['id']));
wc_mcp_assert($copy['status']==='draft'&&$copy['variation_count']===2&&$copy['id']!==$p['id'],'Native duplication with both variations');
$review=new ReflectionMethod('WP_MCP_Commerce','decide');$review->setAccessible(true);
$proposal=commerce_tool('wc_request_coupon_create',array('code'=>'mcp-test-coupon','discount_type'=>'percent','amount'=>'10','usage_limit'=>10));
wc_mcp_assert(!wc_get_coupon_id_by_code('mcp-test-coupon')&&$proposal['state']==='pending','Coupon not created before approval');
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&wc_get_coupon_id_by_code('mcp-test-coupon')>0,'Coupon approved and created');
$coupon=$approved['result'];$proposal=commerce_tool('wc_request_coupon_update',array('id'=>$coupon['id'],'expected_sha256'=>$coupon['sha256'],'amount'=>'15'));
$approved=$review->invoke(null,$proposal['proposal_id'],'approve');
wc_mcp_assert($approved['state']==='applied'&&(float)$approved['result']['amount']===15.0,'Coupon update verified');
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
$subscriber=get_user_by('login','mcp-test-subscriber');wp_set_current_user($subscriber->ID);$blocked=false;
try{commerce_tool('wc_list_payment_gateways');}catch(Exception $e){$blocked=true;}
wc_mcp_assert($blocked,'Unauthorized commerce access blocked');
echo "WooCommerce catalog and administration integration complete.\n";
