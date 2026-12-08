<?php
if (!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function check_mcp_elementor($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
check_mcp_elementor(WP_MCP_Elementor_Editor::available(),'Real Elementor loaded: '.ELEMENTOR_VERSION);
function test_el_page($layout,$status='draft'){
    $id=wp_insert_post(array('post_type'=>'page','post_status'=>$status,'post_title'=>'MCP Elementor integration','post_author'=>get_current_user_id()),true);
    if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
    $doc=\Elementor\Plugin::$instance->documents->get($id);$doc->set_is_built_with_elementor(true);
    if(!$doc->save(array('elements'=>$layout)))throw new RuntimeException('Fixture creation failed.');
    return $id;
}
function test_el_widget($id,$title){return array('id'=>$id,'elType'=>'widget','widgetType'=>'heading','settings'=>array('title'=>$title,'header_size'=>'h2'),'elements'=>array(),'isInner'=>false);}
$classic=array(array('id'=>'abc12345','elType'=>'section','settings'=>array('layout'=>'boxed'),'isInner'=>false,'elements'=>array(array('id'=>'abc12346','elType'=>'column','settings'=>array('_column_size'=>100),'isInner'=>false,'elements'=>array(test_el_widget('abc12347','Existing heading'))))));
$id=test_el_page($classic);
$before=json_decode(get_post_meta($id,'_elementor_data',true),true);
$outline=WP_MCP_Elementor_Editor::dispatch('wp_elementor_outline',array('id'=>$id));
check_mcp_elementor($outline['total']===3,'Classic section/column/widget outline');
$args=array('id'=>$id,'expected_sha256'=>$outline['layout_sha256'],'position'=>'after','anchor_id'=>'abc12347','widgets'=>array(array('kind'=>'heading','text'=>'New heading','style'=>array('color'=>'#167d9a','font_size'=>32,'font_size_mobile'=>22)),array('kind'=>'paragraph','text'=>'New editable content')));
$res=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',$args);
$after=json_decode(get_post_meta($id,'_elementor_data',true),true);
check_mcp_elementor($res['state']==='draft_updated'&&count($after[0]['elements'][0]['elements'])===3,'Insert two widgets at exact sibling position');
check_mcp_elementor($after[0]['elements'][0]['elements'][0]===$before[0]['elements'][0]['elements'][0],'Original widget retained');
$new=$after[0]['elements'][0]['elements'][1];
check_mcp_elementor($new['settings']['title_color']==='#167d9a'&&(int)$new['settings']['typography_font_size_mobile']['size']===22,'Native responsive typography and color persisted');
$blocked=false;try{WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',$args);}catch(Exception $e){$blocked=true;}
check_mcp_elementor($blocked,'Stale layout rejected');
function mcp_edit_fixture($id,$widget,$operation,$extra=array()){
    $args=array_merge(array('id'=>$id,'expected_sha256'=>hash('sha256',get_post_meta($id,'_elementor_data',true)),'widget_id'=>$widget,'operation'=>$operation),$extra);
    return WP_MCP_Elementor_Editor::dispatch('wp_elementor_edit_widget',$args);
}
$old_id=$new['id'];
$read=WP_MCP_Elementor_Editor::dispatch('wp_elementor_get_widget',array('id'=>$id,'widget_id'=>$old_id));
check_mcp_elementor($read['widget']['id']===$old_id,'Read individual widget');
mcp_edit_fixture($id,$old_id,'update',array('patch'=>array('text'=>'Edited native heading','style'=>array('color'=>'#245678'))));
$read=WP_MCP_Elementor_Editor::dispatch('wp_elementor_get_widget',array('id'=>$id,'widget_id'=>$old_id));
check_mcp_elementor($read['widget']['settings']['title']==='Edited native heading'&&$read['widget']['settings']['title_color']==='#245678','Update existing widget without replacing ID');
mcp_edit_fixture($id,$old_id,'update',array('patch'=>array('style'=>array('font_weight'=>'700','padding_mobile'=>12,'align_mobile'=>'center','animation'=>'fadeInUp','animation_delay'=>200))));
$read=WP_MCP_Elementor_Editor::dispatch('wp_elementor_get_widget',array('id'=>$id,'widget_id'=>$old_id));$style=$read['widget']['settings'];
check_mcp_elementor($style['typography_font_weight']==='700'&&(int)$style['_padding_mobile']['top']===12&&$style['align_mobile']==='center'&&$style['_animation']==='fadeInUp','Responsive spacing, alignment, weight and entrance animation saved');

$dup=mcp_edit_fixture($id,$old_id,'duplicate',array('position'=>'after','anchor_id'=>$old_id));$copy=$dup['widget_ids'][0];
check_mcp_elementor($copy!==$old_id,'Duplicate assigns unique ID');
mcp_edit_fixture($id,$copy,'move',array('position'=>'inside_start','anchor_id'=>'abc12346'));
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);
check_mcp_elementor($tree[0]['elements'][0]['elements'][0]['id']===$copy,'Move widget to exact destination');
mcp_edit_fixture($id,$copy,'delete');
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);
check_mcp_elementor(!in_array($copy,array_column($tree[0]['elements'][0]['elements'],'id'),true)&&$tree[0]['elements'][0]['elements'][0]['id']==='abc12347','Delete selected widget; preserve original');
$layout=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_columns',array('id'=>$id,'expected_sha256'=>hash('sha256',get_post_meta($id,'_elementor_data',true)),'position'=>'root_end','columns'=>array(array('width'=>40,'widgets'=>array(array('kind'=>'heading','text'=>'Column one'))),array('width'=>60,'widgets'=>array(array('kind'=>'paragraph','text'=>'Column two')))),'gap'=>20));
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);$row=end($tree);
check_mcp_elementor($row['elType']==='container'&&count($row['elements'])===2,'Two native flex columns created');
check_mcp_elementor($row['settings']['flex_direction_mobile']==='column'&&(int)$row['elements'][0]['settings']['width_mobile']['size']===100,'Mobile stack settings persisted');

$options=WP_MCP_Elementor_Editor::dispatch('wp_elementor_widget_options',array());
check_mcp_elementor(in_array('icon_box',array_column($options['widgets'],'kind'),true),'Native widget discovery');
$outline=WP_MCP_Elementor_Editor::dispatch('wp_elementor_outline',array('id'=>$id));
$res=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$id,'expected_sha256'=>$outline['layout_sha256'],'position'=>'inside_end','anchor_id'=>'abc12346','widgets'=>array(array('kind'=>'icon_box','title'=>'Verified feature','text'=>'Native icon box','icon'=>'check'),array('kind'=>'progress','title'=>'Actual progress','percent'=>45,'text'=>'45 percent'))));
$tree=json_decode(get_post_meta($id,'_elementor_data',true),true);
check_mcp_elementor(in_array('icon-box',array_column($tree[0]['elements'][0]['elements'],'widgetType'),true)&&in_array('progress',array_column($tree[0]['elements'][0]['elements'],'widgetType'),true),'Native icon box and progress inserted');

$container=array(array('id'=>'def12345','elType'=>'container','settings'=>array('content_width'=>'boxed','flex_direction'=>'column'),'isInner'=>false,'elements'=>array(array('id'=>'def12346','elType'=>'container','settings'=>array('flex_direction'=>'column'),'isInner'=>false,'elements'=>array(test_el_widget('def12347','Nested heading'))))));
$cid=test_el_page($container);
$outline=WP_MCP_Elementor_Editor::dispatch('wp_elementor_outline',array('id'=>$cid));
$res=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$cid,'expected_sha256'=>$outline['layout_sha256'],'position'=>'inside_start','anchor_id'=>'def12346','widgets'=>array(array('kind'=>'heading','text'=>'First nested'))));
$tree=json_decode(get_post_meta($cid,'_elementor_data',true),true);
check_mcp_elementor($tree[0]['elements'][0]['elements'][0]['id']===$res['widget_ids'][0]&&$tree[0]['elements'][0]['elements'][1]['id']==='def12347','Nested flex container insertion at start');
$live=test_el_page($classic,'publish');$raw=get_post_meta($live,'_elementor_data',true);
$res=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$live,'expected_sha256'=>hash('sha256',$raw),'position'=>'inside_end','anchor_id'=>'abc12346','widgets'=>array(array('kind'=>'paragraph','text'=>'Preview only'))));
check_mcp_elementor($res['state']==='pending'&&get_post_status($res['draft_id'])==='draft','Published page receives preview draft and proposal');
check_mcp_elementor(get_post_meta($live,'_elementor_data',true)===$raw&&get_post_status($live)==='publish','Published source unchanged before approval');
// Private review method is invoked only to test the publication transaction on a
// disposable installation. The public browser handler separately enforces a nonce.
$review=new ReflectionMethod('WP_MCP_Elementor_Editor','decide');$review->setAccessible(true);
$applied=$review->invoke(null,$res['proposal_id'],'apply');
$live_tree=json_decode(get_post_meta($live,'_elementor_data',true),true);
check_mcp_elementor($applied['state']==='applied'&&get_post_status($live)==='publish'&&count($live_tree[0]['elements'][0]['elements'])===2,'Approved insertion applied to original published page');
check_mcp_elementor($live_tree[0]['elements'][0]['elements'][0]['id']==='abc12347','Original element retained after live apply');
$rolled=$review->invoke(null,$res['proposal_id'],'rollback');
check_mcp_elementor($rolled['state']==='rolled_back'&&json_decode(get_post_meta($live,'_elementor_data',true),true)===json_decode($raw,true),'Original layout restored');
$checkpoint=WP_MCP_Content_Recovery::dispatch('wp_create_content_checkpoint',array('id'=>$live));
$edit=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$live,'expected_sha256'=>hash('sha256',get_post_meta($live,'_elementor_data',true)),'position'=>'inside_end','anchor_id'=>'abc12346','widgets'=>array(array('kind'=>'paragraph','text'=>'Independent recovery fixture'))));
$review->invoke(null,$edit['proposal_id'],'apply');
$state=WP_MCP_Content_Recovery::dispatch('wp_get_content_checkpoint_state',array('id'=>$live));
$recovery=WP_MCP_Content_Recovery::dispatch('wp_request_content_checkpoint_restore',array('id'=>$live,'checkpoint_id'=>$checkpoint['checkpoint_id'],'expected_sha256'=>$state['sha256']));
$confirm=new ReflectionMethod('WP_MCP_Operation_Review','decide');$confirm->setAccessible(true);
$restored=$confirm->invoke(null,$recovery['proposal_id'],'approve');
check_mcp_elementor($restored['state']==='applied'&&json_decode(get_post_meta($live,'_elementor_data',true),true)===json_decode($raw,true),'Independent content checkpoint restores native Elementor layout: '.wp_json_encode($restored));
$second=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_widgets',array('id'=>$live,'expected_sha256'=>hash('sha256',get_post_meta($live,'_elementor_data',true)),'position'=>'inside_end','anchor_id'=>'abc12346','widgets'=>array(array('kind'=>'paragraph','text'=>'New proposal'))));
wp_update_post(array('ID'=>$live,'post_title'=>'Changed outside MCP'));
$blocked=false;try{$review->invoke(null,$second['proposal_id'],'apply');}catch(Exception $e){$blocked=true;}
check_mcp_elementor($blocked,'Changed source page invalidates preview approval');
wp_delete_post($second['draft_id'],true);

$source_raw=get_post_meta($id,'_elementor_data',true);$destination_raw=get_post_meta($cid,'_elementor_data',true);
$copy_args=array('id'=>$cid,'expected_sha256'=>hash('sha256',$destination_raw),'source_id'=>$id,'source_sha256'=>hash('sha256',$source_raw),'section_id'=>'abc12345','position'=>'root_end');
$copy_result=WP_MCP_Elementor_Editor::dispatch('wp_elementor_copy_section',$copy_args);
$copied=json_decode(get_post_meta($cid,'_elementor_data',true),true);
check_mcp_elementor($copy_result['state']==='draft_updated'&&count($copied)===2&&$copied[0]===json_decode($destination_raw,true)[0]&&$copied[1]['id']!=='abc12345'&&$copied[1]['elements'][0]['elements'][0]['settings']['title']===json_decode($source_raw,true)[0]['elements'][0]['elements'][0]['settings']['title'],'Native section copy preserves source settings and destination, regenerates IDs');
check_mcp_elementor(get_post_meta($id,'_elementor_data',true)===$source_raw,'Source page unchanged by copy');
$copy_args['expected_sha256']=hash('sha256',get_post_meta($cid,'_elementor_data',true));$copy_args['source_sha256']=str_repeat('0',64);$blocked=false;
try{WP_MCP_Elementor_Editor::dispatch('wp_elementor_copy_section',$copy_args);}catch(Exception $e){$blocked=true;}
check_mcp_elementor($blocked,'Stale section source rejected');
$template=WP_MCP_Elementor_Editor::dispatch('wp_elementor_save_section_template',array('source_id'=>$id,'source_sha256'=>hash('sha256',$source_raw),'section_id'=>'abc12345','name'=>'سکشن آزمایشی خدمات','category'=>'services'));
$list=WP_MCP_Elementor_Editor::dispatch('wp_elementor_list_section_templates',array());
check_mcp_elementor(in_array($template['template_id'],array_column($list['templates'],'template_id'),true)&&$template['category']==='services','Reusable native section saved in private library');
$before_template=get_post_meta($cid,'_elementor_data',true);
$args=array('id'=>$cid,'expected_sha256'=>hash('sha256',$before_template),'template_id'=>$template['template_id'],'template_sha256'=>$template['sha256'],'position'=>'root_start');
$result=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_section_template',$args);
$after_template=json_decode(get_post_meta($cid,'_elementor_data',true),true);
check_mcp_elementor($result['state']==='draft_updated'&&count($after_template)===3&&array_slice($after_template,1)===json_decode($before_template,true)&&$after_template[0]['id']!==$after_template[2]['id'],'Library insertion preserves destination and generates unique IDs');
$live_before=get_post_meta($live,'_elementor_data',true);
$args['id']=$live;$args['expected_sha256']=hash('sha256',$live_before);
$result=WP_MCP_Elementor_Editor::dispatch('wp_elementor_insert_section_template',$args);
check_mcp_elementor($result['state']==='pending'&&get_post_meta($live,'_elementor_data',true)===$live_before,'Library insert on published page creates preview only');
wp_delete_post($result['draft_id'],true);
$deleted=WP_MCP_Elementor_Editor::dispatch('wp_elementor_delete_section_template',array('template_id'=>$template['template_id'],'template_sha256'=>$template['sha256']));
check_mcp_elementor($deleted['deleted']&&json_decode(get_post_meta($cid,'_elementor_data',true),true)===$after_template,'Removing library snapshot does not modify existing pages');
$subscriber=get_user_by('login','mcp-test-subscriber');if(!$subscriber)throw new RuntimeException('Subscriber fixture missing.');
wp_set_current_user($subscriber->ID);$blocked=false;
try{WP_MCP_Elementor_Editor::dispatch('wp_elementor_outline',array('id'=>$live));}catch(Exception $e){$blocked=true;}
check_mcp_elementor($blocked,'Subscriber cannot read editable layout');
wp_set_current_user($admin->ID);
foreach(array($id,$cid,$live,$res['draft_id']) as $pid)wp_delete_post($pid,true);
echo "Elementor integration complete.\n";
