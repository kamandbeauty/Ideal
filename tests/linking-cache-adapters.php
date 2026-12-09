<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
// Controlled provider API fixtures. Tests invocation, not real cache eviction.
$GLOBALS['mcp_cache_calls']=array();
if(!function_exists('wp_cache_clear_cache')){function wp_cache_clear_cache(){$GLOBALS['mcp_cache_calls'][]='wp_super_cache';}}
if(!function_exists('rocket_clean_domain')){function rocket_clean_domain(){$GLOBALS['mcp_cache_calls'][]='wp_rocket';}}
add_action('litespeed_purge_all',function(){$GLOBALS['mcp_cache_calls'][]='litespeed';});
$status=WP_MCP_Site_Settings::dispatch('wp_get_cache_status',array());
foreach(array('wp_rocket','litespeed','wp_super_cache') as $provider)if(empty($status['available'][$provider]))throw new RuntimeException('Provider discovery failed.');
$before=$GLOBALS['mcp_cache_calls'];
WP_MCP_Site_Settings::review_operation('cache_purge',array('provider'=>'wp_super_cache'),false);
if($GLOBALS['mcp_cache_calls']!==$before)throw new RuntimeException('Cache preview produced side effect.');
$r=WP_MCP_Internal_Linking::purge_known_caches();
foreach(array('wp_rocket','litespeed','wp_super_cache') as $provider)if(empty($r[$provider]['native_purge_invoked'])||!in_array($provider,$GLOBALS['mcp_cache_calls'],true))throw new RuntimeException('Native adapter fixture not invoked.');
echo "OK: known page cache provider discovery and reviewed native adapter invocation; no global Redis flush\n";
