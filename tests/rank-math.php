<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('RANK_MATH_VERSION')||defined('WPSEO_VERSION'))throw new RuntimeException('Disposable Rank Math-only site required.');
function rm_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$status=WP_MCP_Rank_Math::dispatch('rank_math_status',array());if(!$status['native_write_route']){
    $diagnostic=array();
    foreach(rest_get_server()->get_routes() as $path=>$handlers)if(strpos(strtolower($path),'/rankmath/')===0&&stripos($path,'meta')!==false){
        foreach($handlers as $h)if(is_array($h)&&isset($h['callback'])){$cb=$h['callback'];$diagnostic[]=array('path'=>$path,'callback'=>is_array($cb)?array(is_object($cb[0])?get_class($cb[0]):$cb[0],$cb[1]):gettype($cb),'methods'=>$h['methods']??null);}
    }
    echo "Rank Math route diagnostic: ".wp_json_encode(array('meta_routes'=>$diagnostic,'namespaces'=>rest_get_server()->get_namespaces(),'rest_request'=>defined('REST_REQUEST')&&REST_REQUEST,'rest_init_count'=>did_action('rest_api_init'),'native_post_controller'=>class_exists('\RankMath\Rest\Post'),'native_shared_controller'=>class_exists('\RankMath\Rest\Shared'),'native_init_hook'=>function_exists('rank_math')?has_action('rest_api_init',array(rank_math(),'init_rest_api')):false))."\n";
}
rm_assert($status['native_write_route'],'Actual Rank Math native route available: '.wp_json_encode($status));
$id=wp_insert_post(array('post_title'=>'Rank Math fixture','post_status'=>'draft','post_type'=>'post'),true);
update_post_meta($id,'rank_math_focus_keyword','old,secondary');update_post_meta($id,'rank_math_robots',array('noindex'));
$a=array('id'=>$id,'object_type'=>'post');$b=WP_MCP_Rank_Math::dispatch('rank_math_get_seo',$a);
$r=WP_MCP_Rank_Math::dispatch('rank_math_apply_seo',array_merge($a,array('expected_sha256'=>$b['sha256'],'fields'=>array('title'=>'عنوان فارسی','description'=>'توضیح فارسی','primary_focus_keyword'=>'سئو'))));
rm_assert($r['stored']['fields']['title']==='عنوان فارسی'&&$r['stored']['fields']['description']==='توضیح فارسی'&&$r['stored']['fields']['focus_keyword']==='سئو,secondary','Native Rank Math Persian metadata and secondary keyword preserved: '.wp_json_encode($r));
rm_assert(!$r['native_error_or_uncertain']&&get_post_meta($id,'rank_math_robots',true)===array('noindex'),'Rank Math indexability unchanged');
$blocked=false;try{WP_MCP_Rank_Math::dispatch('rank_math_apply_seo',array_merge($a,array('expected_sha256'=>$b['sha256'],'fields'=>array('title'=>'stale'))));}catch(Exception $e){$blocked=true;}
rm_assert($blocked,'Stale Rank Math update refused');
$t=wp_insert_term('Rank Math category fixture','category');$a=array('id'=>$t['term_id'],'object_type'=>'term');$b=WP_MCP_Rank_Math::dispatch('rank_math_get_seo',$a);
$r=WP_MCP_Rank_Math::dispatch('rank_math_apply_seo',array_merge($a,array('expected_sha256'=>$b['sha256'],'fields'=>array('title'=>'عنوان دسته','description'=>'توضیح دسته'))));
rm_assert($r['stored']['fields']['title']==='عنوان دسته'&&$r['stored']['fields']['description']==='توضیح دسته','Native Rank Math term metadata saved');
wp_delete_term($t['term_id'],'category');wp_delete_post($id,true);
