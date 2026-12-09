<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
$classes=array('WP_MCP_PageSpeed','WP_MCP_Link_Audit','WP_MCP_Image_Optimization','WP_MCP_SEO_Audit','WP_MCP_Store_Reports','WP_MCP_Rank_Math','WP_MCP_Yoast','WP_MCP_Theme_Packages','WP_MCP_Plugin_Packages','WP_MCP_Catalog','WP_MCP_Stored_Links','WP_MCP_Elementor_Kit','WP_MCP_Widget_Layout','WP_MCP_PHP_Log_Summary');
foreach($classes as $class)if(class_exists($class,false))throw new RuntimeException('Optional module eagerly loaded: '.$class);
foreach(array('WP_MCP_Editorial','WP_MCP_Elementor_Shop','WP_MCP_Internal_Linking','WP_MCP_Backup_Dashboard','WP_MCP_Security_Policy') as $class)if(!class_exists($class,false))throw new RuntimeException('Required feature registrar missing: '.$class);
if(!has_filter('the_content',array('WP_MCP_Internal_Linking','editor'))||!has_action('elementor/widgets/register',array('WP_MCP_Elementor_Shop','register'))||!has_action('wp_enqueue_scripts',array('WP_MCP_Editorial','styles')))throw new RuntimeException('Frontend feature hook missing');
echo "OK: fourteen declaration-only modules deferred; editorial, linking and widget hooks preserved\n";
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$tools=WordPress_MCP_Bridge::registered_tools();$names=array_column($tools,'name');
foreach($classes as $class){
    if(!class_exists($class,false))throw new RuntimeException('Tool discovery failed to load module: '.$class);
    foreach($class::definitions() as $def)if(!in_array($def[0],$names,true))throw new RuntimeException('Tool disappeared: '.$def[0]);
}
echo "OK: deferred modules and all their available tool definitions load on discovery\n";
