<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
global $wpdb;
function perf_check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function perf_measure($name,$fn,$n){
    global $wpdb;
    $q=$wpdb->num_queries;$start=hrtime(true);$cpu=getrusage();$mem=memory_get_usage(true);
    for($i=0;$i<$n;$i++)$fn();
    $end=getrusage();
    $us=function($r,$prefix){return ($r[$prefix.'.tv_sec']??0)*1000000+($r[$prefix.'.tv_usec']??0);};
    $cpu_us=$us($end,'ru_utime')+$us($end,'ru_stime')-$us($cpu,'ru_utime')-$us($cpu,'ru_stime');
    echo 'MCP_PERF '.wp_json_encode(array('case'=>$name,'iterations'=>$n,'wall_ms'=>round((hrtime(true)-$start)/1000000,3),'cpu_ms'=>round($cpu_us/1000,3),'queries'=>$wpdb->num_queries-$q,'memory_delta_bytes'=>memory_get_usage(true)-$mem,'process_peak_bytes'=>memory_get_peak_usage(true)))."\n";
}
$tools=WordPress_MCP_Bridge::registered_tools();$map=array_column($tools,null,'name');
perf_check(count($tools)===count($map),'Duplicate registry name');
foreach(array('wp_list_content'=>true,'wp_create_content'=>false,'wp_upload_image'=>false,'wp_get_skill'=>true,'wp_audit_orphan_content'=>true,'wp_request_store_internal_links'=>false) as $name=>$read){
    perf_check(isset($map[$name])&&$map[$name]['annotations']['readOnlyHint']===$read,'Incorrect registry annotation: '.$name);
}
$classes=array('WP_MCP_Store_Tools','WP_MCP_Skills','WP_MCP_Editorial','WP_MCP_Yoast','WP_MCP_Builders','WP_MCP_Admin_Tools','WP_MCP_Batch','WP_MCP_Theme_Preview','WP_MCP_PageSpeed','WP_MCP_Block_Theme','WP_MCP_Elementor_Editor','WP_MCP_Catalog','WP_MCP_Commerce','WP_MCP_Integrations','WP_MCP_Operation_Review','WP_MCP_Plugin_Packages','WP_MCP_Theme_Workspace','WP_MCP_File_Transfer','WP_MCP_Site_Settings','WP_MCP_Content_Recovery','WP_MCP_Package_Recovery','WP_MCP_Security_Review','WP_MCP_Theme_Packages','WP_MCP_SEO_Audit','WP_MCP_Image_Optimization','WP_MCP_Store_Reports','WP_MCP_Rank_Math','WP_MCP_Link_Audit','WP_MCP_Internal_Linking','WP_MCP_Stored_Links','WP_MCP_Elementor_Kit','WP_MCP_Widget_Layout','WP_MCP_PHP_Log_Summary');
foreach($classes as $class)foreach($class::definitions() as $def){
    perf_check(isset($map[$def[0]])&&$map[$def[0]]['annotations']['readOnlyHint']===$def[3],'Module annotation drift: '.$def[0]);
}
perf_measure('registry_50',function(){WordPress_MCP_Bridge::registered_tools();},50);
$call=new ReflectionMethod('WordPress_MCP_Bridge','call_tool');$call->setAccessible(true);
perf_measure('site_info_20',function()use($call){
    $r=$call->invoke(null,1,array('name'=>'wp_site_info','arguments'=>array()))->get_data();
    perf_check(empty($r['result']['isError']),'Site info regression');
},20);
define('WP_MCP_REQUIRE_IDEMPOTENCY',true);
$map=array_column(WordPress_MCP_Bridge::registered_tools(),null,'name');
perf_check(in_array('idempotency_key',$map['wp_create_content']['inputSchema']['required'],true),'Fresh strict-mode schema not reflected');
perf_check(!isset($map['wp_list_content']['inputSchema']['properties']['idempotency_key']),'Read-only schema changed');
echo "OK: all module annotations preserved; fresh strict-mode schema and unique tool names\n";
