<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WPSEO_VERSION'))throw new RuntimeException('Disposable WordPress with real Yoast required.');
function yoast_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$id=wp_insert_post(array('post_title'=>'عنوان آزمایشی سئو','post_content'=>'متن واقعی برای آزمایش ذخیره متادیتا','post_status'=>'draft','post_type'=>'post'),true);
function ytool($n,$a){return WP_MCP_Yoast::dispatch($n,$a);}
$before=ytool('yoast_get_basic_post_meta',array('id'=>$id));
yoast_assert(isset($before['sha256'],$before['supported_write_fields']['schema_article_type']),'Actual Yoast compatibility and fingerprint');
$fields=array('seo_title'=>'عنوان تخصصی فارسی','meta_description'=>'توضیحات واقعی آزمایشی فارسی','focus_keyphrase'=>'سئو فارسی','schema_article_type'=>'BlogPosting');
$r=ytool('yoast_apply_page_seo',array('id'=>$id,'expected_sha256'=>$before['sha256'],'fields'=>$fields,'audit_published'=>true));
yoast_assert($r['audit']['inspection']==='deferred_until_publication','Draft output audit deferred');
if(version_compare(WPSEO_VERSION,'29.0','>=')){
    yoast_assert($r['field_status']['seo_title']==='verified'&&$r['field_status']['meta_description']==='verified'&&$r['field_status']['focus_keyphrase']==='verified','Real Yoast REST writes Persian title, description and focus keyword: '.wp_json_encode($r));
}else{
    foreach(array('seo_title','meta_description','focus_keyphrase') as $k)yoast_assert(in_array($r['field_status'][$k],array('verified','unsupported'),true),'Legacy Yoast correctly reports '.$k.' compatibility');
}
if(version_compare(WPSEO_VERSION,'29.0','>=')){
    yoast_assert(in_array('BlogPosting',$before['supported_write_fields']['schema_article_type']['allowed_types'],true),'Real installed Yoast Schema options discovered');
    yoast_assert($r['field_status']['schema_article_type']==='verified','Real Yoast Schema type persisted: '.wp_json_encode($r));
    $bad=false;try{ytool('yoast_apply_page_seo',array('id'=>$id,'expected_sha256'=>$r['stored']['sha256'],'fields'=>array('schema_article_type'=>'FakeType')));}catch(Exception $e){$bad=true;}
    yoast_assert($bad,'Unknown Schema type rejected before writing');
}else yoast_assert(in_array($r['field_status']['schema_article_type'],array('verified','unsupported'),true),'Schema write or honest unsupported state');
yoast_assert(get_post($id)->post_title==='عنوان آزمایشی سئو'&&get_post($id)->post_status==='draft'&&get_post_meta($id,'_yoast_wpseo_meta-robots-noindex',true)==='','Content and indexability untouched');
$blocked=false;try{ytool('yoast_apply_page_seo',array('id'=>$id,'expected_sha256'=>str_repeat('0',64),'fields'=>array('seo_title'=>'stale')));}catch(Exception $e){$blocked=true;}
yoast_assert($blocked,'Stale SEO edit denied');
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);$blocked=false;
try{ytool('yoast_get_basic_post_meta',array('id'=>$id));}catch(Exception $e){$blocked=true;}
yoast_assert($blocked,'Subscriber denied editing SEO data');
wp_set_current_user($admin->ID);wp_delete_post($id,true);
foreach(array('category','product_cat') as $tax){
    $created=wp_insert_term('دسته آزمایشی سئو '.$tax,$tax);if(is_wp_error($created))throw new RuntimeException($created->get_error_message());
    $tid=(int)$created['term_id'];
    WPSEO_Taxonomy_Meta::set_values($tid,$tax,array('wpseo_canonical'=>'https://example.test/intentional-canonical','wpseo_noindex'=>'noindex'));
    $args=array('term_id'=>$tid,'taxonomy'=>$tax);$before=ytool('yoast_get_term_meta',$args);
    $res=ytool('yoast_apply_term_seo',array_merge($args,array('expected_sha256'=>$before['sha256'],'fields'=>array('seo_title'=>'عنوان دسته فارسی','meta_description'=>'توضیح دسته بندی واقعی','focus_keyphrase'=>'دسته فارسی','og_title'=>'عنوان شبکه اجتماعی'))));
    foreach(array('seo_title','meta_description','focus_keyphrase','og_title') as $k)yoast_assert($res['field_status'][$k]==='verified','Native '.$tax.' SEO '.$k.' verified');
    $raw=WPSEO_Taxonomy_Meta::get_term_meta($tid,$tax);
    yoast_assert($raw['wpseo_canonical']==='https://example.test/intentional-canonical'&&$raw['wpseo_noindex']==='noindex'&&!$res['native_error_or_uncertain'],'Existing canonical and noindex preserved');
    $blocked=false;try{ytool('yoast_apply_term_seo',array_merge($args,array('expected_sha256'=>$before['sha256'],'fields'=>array('seo_title'=>'stale'))));}catch(Exception $e){$blocked=true;}
    yoast_assert($blocked,'Stale taxonomy SEO edit rejected');
    $html='<html><head><title>عنوان دسته فارسی</title><meta name="description" content="توضیح دسته بندی واقعی"><script type="application/ld+json">{"@context":"https://schema.org","@type":"CollectionPage"}</script></head><body><h1>دسته فارسی</h1></body></html>';
    $mock=function($pre,$a,$url)use($html){return array('headers'=>array('content-type'=>'text/html; charset=UTF-8'),'body'=>$html,'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);};
    add_filter('pre_http_request',$mock,10,3);$audit=WP_MCP_SEO_Audit::dispatch('wp_seo_term_output_audit',$args);remove_filter('pre_http_request',$mock,10);
    yoast_assert($audit['inspection']==='complete_static_html'&&$audit['schema']['entity_types']['CollectionPage']===1,'Category archive audit with mocked HTML');
    $undo=ytool('yoast_apply_term_seo',array_merge($args,array('expected_sha256'=>$res['undo_expected_sha256'],'fields'=>$res['undo_fields'])));
    yoast_assert($undo['stored']['fields']===$before['fields'],'Term SEO values restored');
    wp_set_current_user($sub->ID);$blocked=false;try{ytool('yoast_get_term_meta',$args);}catch(Exception $e){$blocked=true;}
    yoast_assert($blocked,'Subscriber denied taxonomy SEO');
    wp_set_current_user($admin->ID);wp_delete_term($tid,$tax);
}

$product=new WC_Product_Simple();$product->set_name('SEO product fixture');$product->set_sku('MCP-SEO-TEST');$product->set_status('publish');$product->set_regular_price('100');$product->set_stock_status('instock');$pid=$product->save();
$html='<html><head><title>Product fixture</title><script type="application/ld+json">'.wp_json_encode(array('@context'=>'https://schema.org','@type'=>'Product','name'=>'Fixture','sku'=>'MCP-SEO-TEST','offers'=>array('@type'=>'Offer','price'=>'90','priceCurrency'=>get_woocommerce_currency(),'availability'=>'https://schema.org/OutOfStock'))).'</script></head><body><h1>Fixture</h1></body></html>';
$mock=function($pre,$a,$url)use($html){return array('headers'=>array('content-type'=>'text/html; charset=UTF-8'),'body'=>$html,'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);};
add_filter('pre_http_request',$mock,10,3);$audit=WP_MCP_SEO_Audit::dispatch('wp_seo_output_audit',array('id'=>$pid));remove_filter('pre_http_request',$mock,10);
$review=$audit['woocommerce_schema_review'];
yoast_assert($review['matched_products']===1&&$review['compared_offers']===1&&$review['state']==='review_differences'&&array_column($review['observations'],'field')===array('price','availability'),'Product Schema differences compared against real WooCommerce fixture');
yoast_assert(wc_get_product($pid)->get_price()==='100'&&wc_get_product($pid)->get_stock_status()==='instock','Schema audit never changes product pricing or stock');
wp_delete_post($pid,true);
echo "Real Yoast integration version ".WPSEO_VERSION." complete; Google indexing not tested.\n";
