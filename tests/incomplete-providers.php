<?php
namespace RankMath {
    class Helper {}
}
namespace {
    if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||defined('RANK_MATH_VERSION')||defined('WPSEO_VERSION'))throw new \RuntimeException('Disposable core-only WordPress required.');
    define('RANK_MATH_VERSION','fixture');
    define('WPSEO_VERSION','fixture');
    class WPSEO_Meta {}
    class WPSEO_Taxonomy_Meta {}
    $admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
    if(\WP_MCP_Rank_Math::definitions()!==array())throw new \RuntimeException('Incomplete Rank Math API advertised tools.');
    $blocked=false;
    try{\WP_MCP_Rank_Math::dispatch('rank_math_status',array());}catch(\Exception $e){$blocked=true;}
    if(!$blocked)throw new \RuntimeException('Incomplete Rank Math API accepted.');
    $method=new \ReflectionMethod('WP_MCP_Yoast','schema_choices');$method->setAccessible(true);
    if($method->invoke(null,(object)array('post_type'=>'post'))!==array())throw new \RuntimeException('Missing Yoast schema API was not handled.');
    $term=new \ReflectionMethod('WP_MCP_Yoast','term_supported');$term->setAccessible(true);
    if($term->invoke(null)!==false)throw new \RuntimeException('Missing Yoast taxonomy API advertised support.');
    echo "OK: partially available SEO providers fail closed without fatal calls\n";
}
