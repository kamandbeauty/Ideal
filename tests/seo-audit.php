<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function seo_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$html='<html><head><title>عنوان فارسی</title><meta name="description" content="توضیح واقعی"><link rel="canonical" href="https://example.test/article"><script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Article","@id":"https://example.test/article#article","headline":"عنوان","author":{"@type":"Person","name":"Author"},"image":"https://example.test/photo.png","datePublished":"2026-01-01"},{"@type":"WebPage","@id":"https://example.test/article"}]}</script><script type="application/ld+json">{bad}</script></head><body><h1>عنوان فارسی</h1><h2>Section</h2><img src="a.png"><img src="b.png" alt=""></body></html>';
$r=WP_MCP_SEO_Audit::inspect($html);
seo_assert($r['titles']===array('عنوان فارسی')&&$r['meta']['description'][0]==='توضیح واقعی','Persian SEO metadata preserved');
seo_assert($r['schema']['entity_types']['Article']===1&&$r['schema']['entity_types']['Person']===1&&$r['schema']['invalid_script_numbers']===array(2),'Native graph nested entities and invalid JSON detected');
seo_assert($r['images']['missing_alt_attribute']===1&&$r['images']['empty_alt_review_decorative']===1,'Missing and decorative ALT distinguished');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$id=wp_insert_post(array('post_type'=>'post','post_status'=>'publish','post_title'=>'SEO fixture'),true);
$mock=function($pre,$args,$url)use($html){return array('headers'=>array('content-type'=>'text/html; charset=UTF-8'),'body'=>$html,'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);};
add_filter('pre_http_request',$mock,10,3);
$r=WP_MCP_SEO_Audit::dispatch('wp_seo_output_audit',array('id'=>$id));
seo_assert($r['inspection']==='complete_static_html'&&$r['google_index_verified']===false,'Actual tool audit with mocked public HTML and honest scope');
remove_filter('pre_http_request',$mock,10);
wp_update_post(array('ID'=>$id,'post_status'=>'draft'));$blocked=false;
try{WP_MCP_SEO_Audit::dispatch('wp_seo_output_audit',array('id'=>$id));}catch(Exception $e){$blocked=true;}
seo_assert($blocked,'Draft not represented as public SEO audit');
wp_delete_post($id,true);
$names=array_column(WordPress_MCP_Bridge::registered_tools(),'name');
seo_assert(in_array('wp_seo_output_audit',$names,true),'SEO audit registered');
$schema=WP_MCP_Skills::dispatch('wp_get_skill',array('id'=>'schema-markup'));
seo_assert($schema['version']==='3.1.0'&&$schema['ready'],'Schema proactive skill available');
