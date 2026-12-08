<?php
if (!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$status=WP_MCP_Elementor_Editor::dispatch('wp_elementor_shop_status',array());
if($status['stylesheet']!==get_stylesheet()||!isset($status['registered_widgets']))throw new RuntimeException('Incorrect theme discovery.');
$names=array_column($status['registered_widgets'],'name');
foreach(array('mcp-shop-banner','mcp-shop-products','mcp-shop-categories') as $name)if(!in_array($name,$names,true))throw new RuntimeException('Widget unavailable: '.$name);
$id=wp_insert_post(array('post_type'=>'page','post_status'=>'draft','post_title'=>'MCP portability fixture','post_author'=>$admin->ID),true);
if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
$doc=\Elementor\Plugin::$instance->documents->get($id);$doc->set_is_built_with_elementor(true);
if(!$doc->save(array('elements'=>array(array('id'=>'ac123456','elType'=>'container','settings'=>array(),'elements'=>array(),'isInner'=>false)))))throw new RuntimeException('Fixture save failed.');
$res=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$id,'expected_sha256'=>hash('sha256',get_post_meta($id,'_elementor_data',true)),'position'=>'inside_end','anchor_id'=>'ac123456','widgets'=>array(array('kind'=>'shop_banner','title'=>'Portable banner','text'=>'Independent theme'))));
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);
$widget=\Elementor\Plugin::$instance->elements_manager->create_element_instance($tree[0]['elements'][0]);
ob_start();$widget->print_element();$html=ob_get_clean();
if(strpos($html,'Portable banner')===false||strpos($html,'mcp-shop-banner')===false)throw new RuntimeException('Banner render failed.');
wp_delete_post($id,true);
echo 'OK: '.get_stylesheet()." native widget registration, insertion and server rendering\n";
