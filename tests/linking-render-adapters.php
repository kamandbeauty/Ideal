<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
// Actual native block and Elementor rendering, with a controlled main-loop
// and final-response adapter fixture rather than an HTTP cache-hit test.
ob_start();
function lir_assert($v,$msg){if(!$v)throw new RuntimeException($msg);}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$before=WP_MCP_Internal_Linking::config();$ids=array();
$old_query=$GLOBALS['wp_query'];$old_main=$GLOBALS['wp_the_query'];$old_post=$GLOBALS['post']??null;
$head=$GLOBALS['wp_actions']['wp_head']??0;
function lir_reset($id,$config){
    $query=new WP_Query(array('page_id'=>$id,'post_status'=>'publish'));
    $GLOBALS['wp_query']=$query;$GLOBALS['wp_the_query']=$query;
    if(!$query->have_posts())throw new RuntimeException('Main page query unavailable.');
    $query->the_post();
    $GLOBALS['wp_actions']['wp_head']=1;
    $fields=array('request'=>array('config'=>$config,'id'=>$id,'url'=>get_permalink($id),'kind'=>'singular','home'=>false,'nonce'=>bin2hex(random_bytes(12))),'mark'=>0,'aborted'=>false,'areas'=>array());
    foreach($fields as $name=>$value){
        $p=new ReflectionProperty('WP_MCP_Internal_Linking',$name);$p->setAccessible(true);$p->setValue(null,$value);
    }
}
function lir_finish($content){
    return WP_MCP_Internal_Linking::finish('<html><head><title>Fixture</title></head><body><header>Anchor phrase</header><main>'.$content.'</main><footer>Anchor phrase</footer></body></html>',PHP_OUTPUT_HANDLER_FINAL);
}
try{
    $c=WP_MCP_Internal_Link_Engine::defaults();$c['enabled']=true;
    $c['groups']=array(array('url'=>home_url('/link-destination/'),'keywords'=>array('Anchor phrase'),'max_per_page'=>1));
    $c=WP_MCP_Internal_Link_Engine::validate($c);update_option(WP_MCP_Internal_Linking::OPTION,$c,false);
    $raw='<!-- wp:paragraph --><p>Anchor phrase and Anchor phrase</p><!-- /wp:paragraph -->';
    $block=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Block fixture','post_content'=>$raw),true);$ids[]=$block;
    lir_reset($block,$c);
    WP_MCP_Internal_Linking::cache_policy();
    lir_assert(defined('DONOTCACHEPAGE')&&DONOTCACHEPAGE===true,'Default cache bypass not applied');
    $html=lir_finish(apply_filters('the_content',get_post($block)->post_content));
    lir_assert(substr_count($html,'href="'.home_url('/link-destination/').'"')===1&&strpos($html,'<header>Anchor phrase</header>')!==false&&strpos($html,'<footer>Anchor phrase</footer>')!==false&&get_post($block)->post_content===$raw,'Native blocks did not preserve content or shared link cap');
    $page=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Elementor linking fixture'),true);$ids[]=$page;
    $doc=\Elementor\Plugin::$instance->documents->get($page);$doc->set_is_built_with_elementor(true);
    $layout=array(array('id'=>'aa123456','elType'=>'section','settings'=>array(),'isInner'=>false,'elements'=>array(array('id'=>'aa123457','elType'=>'column','settings'=>array('_column_size'=>100),'isInner'=>false,'elements'=>array(array('id'=>'aa123458','elType'=>'widget','widgetType'=>'heading','settings'=>array('title'=>'Anchor phrase','header_size'=>'h2'),'elements'=>array(),'isInner'=>false))))));
    if(!$doc->save(array('elements'=>$layout)))throw new RuntimeException('Elementor document unavailable.');
    $original=get_post_meta($page,'_elementor_data',true);
    lir_reset($page,$c);
    // WP-CLI is not a public template request, so render the actual
    // persisted native widget using Elementor's own element renderer.
    $tree=json_decode($original,true);
    $widget=\Elementor\Plugin::$instance->elements_manager->create_element_instance($tree[0]['elements'][0]['elements'][0]);
    lir_assert(is_object($widget),'Native Elementor widget unavailable');
    ob_start();$widget->print_element();$rendered=ob_get_clean();
    lir_assert(is_string($rendered)&&strpos($rendered,'Anchor phrase')!==false,'Native Elementor widget render unavailable');
    // Same registered main-content adapter used by host integrations, with
    // real provider HTML. Repeated nested filters must not duplicate links.
    $marked=apply_filters('wp_mcp_internal_linking_main_content',$rendered);
    $marked=WP_MCP_Internal_Linking::elementor_content($marked);
    $html=lir_finish($marked);
    lir_assert(substr_count($html,'href="'.home_url('/link-destination/').'"')===1&&get_post_meta($page,'_elementor_data',true)===$original&&strpos($html,'mcpil-')===false,'Elementor linking adapter did not preserve native document or marker integrity');
    lir_reset($page,$c);
    $outside=WP_MCP_Internal_Linking::editor('<p>Anchor phrase</p>');
    $html=WP_MCP_Internal_Linking::finish('<html><body><header>'.$outside.'</header></body></html>',PHP_OUTPUT_HANDLER_FINAL);
    lir_assert(strpos($html,'/link-destination/')===false&&strpos($html,'mcpil-')===false,'Excluded header must not receive links');
}finally{
    $p=new ReflectionProperty('WP_MCP_Internal_Linking','request');$p->setAccessible(true);$p->setValue(null,null);
    $GLOBALS['wp_query']=$old_query;$GLOBALS['wp_the_query']=$old_main;$GLOBALS['post']=$old_post;$GLOBALS['wp_actions']['wp_head']=$head;
    update_option(WP_MCP_Internal_Linking::OPTION,$before,false);
    foreach($ids as $id)if(is_int($id))wp_delete_post($id,true);
    ob_end_clean();
}
echo "OK: native block and Elementor widget HTML, shared cap, unchanged stored data, nested marker cleanup and excluded header\n";
echo "OK: cooperative cache bypass policy applied to eligible request\n";
