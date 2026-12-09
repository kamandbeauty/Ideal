<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function kit_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$km=\Elementor\Plugin::$instance->kits_manager;
if(!$km->get_active_id())$km->create_default();
$b=WP_MCP_Elementor_Kit::dispatch('wp_elementor_get_global_styles',array());
$colors=array_column($b['groups']['system_colors'],null,'row_id');
$fonts=array_column($b['groups']['system_typography'],null,'row_id');
kit_assert(isset($colors['primary'],$fonts['primary']),'Native active Elementor kit tokens discovered');
$registry=WP_MCP_Elementor_Kit::dispatch('wp_elementor_list_registered_fonts',array('query'=>'Tahoma'));
kit_assert(in_array('Tahoma',array_column($registry['fonts'],'name'),true),'Native font registry available');
$changes=array(array('group'=>'system_colors','row_id'=>'primary','color'=>'#167d9a'));
if(!empty($fonts['primary']['font_weight']))$changes[]=array('group'=>'system_typography','row_id'=>'primary','font_weight'=>'700');
$p=WP_MCP_Elementor_Kit::dispatch('wp_elementor_request_global_styles',array('expected_sha256'=>$b['sha256'],'changes'=>$changes));
kit_assert($p['state']==='pending'&&WP_MCP_Elementor_Kit::dispatch('wp_elementor_get_global_styles',array())['sha256']===$b['sha256'],'Global styles untouched before browser approval');
$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);
$r=$review->invoke(null,$p['proposal_id'],'approve');
kit_assert($r['state']==='applied','Native kit save approved: '.wp_json_encode($r));
$after=$r['result']['stored'];$colors=array_column($after['groups']['system_colors'],null,'row_id');
kit_assert($colors['primary']['color']==='#167d9a'&&$r['result']['prior_settings_saved'],'Native global color verified');
if(count($changes)>1){$fonts=array_column($after['groups']['system_typography'],null,'row_id');kit_assert($fonts['primary']['font_weight']==='700','Native global typography weight verified');}
$p=WP_MCP_Elementor_Kit::dispatch('wp_elementor_request_global_styles',array('expected_sha256'=>$r['result']['undo_expected_sha256'],'changes'=>$r['result']['undo_changes']));
$r=$review->invoke(null,$p['proposal_id'],'approve');
kit_assert($r['state']==='applied'&&$r['result']['stored']['groups']===$b['groups'],'Global tokens restored with separate approval');

$baseline=WP_MCP_Elementor_Kit::dispatch('wp_elementor_get_global_styles',array());
$key='wp_mcp_elementor_kit_lock';
kit_assert(WP_MCP_Lock::acquire($key),'Owner-bound global kit lock acquired');
try{
    $blocked=false;
    try{WP_MCP_Elementor_Kit::review_operation('elementor_global_styles',array('expected_sha256'=>$baseline['sha256'],'changes'=>$changes),true);}
    catch(Exception $e){$blocked=$e->getMessage()==='Global styles operation busy.';}
    kit_assert($blocked&&WP_MCP_Elementor_Kit::dispatch('wp_elementor_get_global_styles',array())['sha256']===$baseline['sha256'],'Contending kit save refused without changing styles');
}finally{WP_MCP_Lock::release($key);}
kit_assert(WP_MCP_Lock::acquire($key),'Global kit lock available after owner release');
WP_MCP_Lock::release($key);
