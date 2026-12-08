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
echo "Real Yoast integration version ".WPSEO_VERSION." complete; Google indexing not tested.\n";
