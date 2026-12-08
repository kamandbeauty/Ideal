<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function recovery_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);
$dispatch=new ReflectionMethod('WordPress_MCP_Bridge','dispatch');$dispatch->setAccessible(true);
function rt($n,$a=array()){return WP_MCP_Content_Recovery::dispatch($n,$a);}
function st($n,$a=array()){return WP_MCP_Site_Settings::dispatch($n,$a);}
function approved($p){$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);return $review->invoke(null,$p['proposal_id'],'approve');}
function blocked($fn){try{$fn();return false;}catch(Throwable $e){return true;}}
$id=wp_insert_post(array('post_title'=>'Recovery fixture','post_content'=>'Original body','post_excerpt'=>'Original excerpt','post_status'=>'publish','post_type'=>'post'),true);
$before=rt('wp_get_content_checkpoint_state',array('id'=>$id));
$changed=$dispatch->invoke(null,'wp_update_content',array('id'=>$id,'title'=>'Changed title','content'=>'Changed body','excerpt'=>'Changed excerpt'));
recovery_assert(!empty($changed['undo_checkpoint'])&&get_post($id)->post_title==='Changed title','Automatic independent checkpoint before generic update');
$now=rt('wp_get_content_checkpoint_state',array('id'=>$id));
$p=rt('wp_request_content_checkpoint_restore',array('id'=>$id,'checkpoint_id'=>$changed['undo_checkpoint'],'expected_sha256'=>$now['sha256']));
recovery_assert(get_post($id)->post_title==='Changed title','Restore waits for browser approval');
$r=approved($p);
recovery_assert($r['state']==='applied'&&get_post($id)->post_title==='Recovery fixture'&&get_post($id)->post_content==='Original body','Restore original content/title: '.wp_json_encode($r));
recovery_assert(!empty($r['result']['undo_checkpoint']),'Restoration itself is reversible');
recovery_assert(blocked(function()use($id,$changed,$now){rt('wp_request_content_checkpoint_restore',array('id'=>$id,'checkpoint_id'=>$changed['undo_checkpoint'],'expected_sha256'=>$now['sha256']));}),'Stale content restore denied');
$deleted=$dispatch->invoke(null,'wp_delete_content',array('id'=>$id));$now=rt('wp_get_content_checkpoint_state',array('id'=>$id));
$p=rt('wp_request_content_checkpoint_restore',array('id'=>$id,'checkpoint_id'=>$deleted['undo_checkpoint'],'expected_sha256'=>$now['sha256']));
$r=approved($p);
recovery_assert($r['state']==='applied'&&get_post_status($id)==='publish','Trash recovery preserves original ID and published status: '.wp_json_encode($r));
$page=wp_insert_post(array('post_title'=>'MCP Homepage fixture','post_type'=>'page','post_status'=>'publish'),true);
$old=st('wp_get_site_settings');$proposal=st('wp_request_site_settings',array('expected_sha256'=>$old['sha256'],'show_on_front'=>'page','front_page_id'=>$page,'posts_page_id'=>0));
recovery_assert((int)get_option('page_on_front')!==$page,'Homepage not changed before approval');
$r=approved($proposal);recovery_assert($r['state']==='applied'&&(int)get_option('page_on_front')===$page,'Homepage switched by approved native settings: '.wp_json_encode($r));
$menu=wp_create_nav_menu('Recovery fixture menu');
$s=st('wp_get_menu_layout',array('menu_id'=>$menu));
$r=approved(st('wp_request_menu_item_add',array('menu_id'=>$menu,'expected_sha256'=>$s['sha256'],'kind'=>'page','object_id'=>$page)));
recovery_assert($r['state']==='applied','Menu page added');
$one=$r['result']['item_id'];$s=st('wp_get_menu_layout',array('menu_id'=>$menu));
$r=approved(st('wp_request_menu_item_add',array('menu_id'=>$menu,'expected_sha256'=>$s['sha256'],'kind'=>'custom','title'=>'Contact','url'=>'https://example.test/contact')));
recovery_assert($r['state']==='applied','Menu custom link added');
$two=$r['result']['item_id'];$s=st('wp_get_menu_layout',array('menu_id'=>$menu));
recovery_assert(blocked(function()use($menu,$s,$one,$two){st('wp_request_menu_layout',array('menu_id'=>$menu,'expected_sha256'=>$s['sha256'],'items'=>array(array('id'=>$one,'parent_id'=>$two),array('id'=>$two,'parent_id'=>$one))));}),'Cyclic submenu rejected');
$r=approved(st('wp_request_menu_layout',array('menu_id'=>$menu,'expected_sha256'=>$s['sha256'],'items'=>array(array('id'=>$two,'parent_id'=>0,'title'=>'Support'),array('id'=>$one,'parent_id'=>$two)))));
recovery_assert($r['state']==='applied','Menu reorder and hierarchy saved: '.wp_json_encode($r));
$s=st('wp_get_menu_layout',array('menu_id'=>$menu));
$r=approved(st('wp_request_menu_item_remove',array('menu_id'=>$menu,'expected_sha256'=>$s['sha256'],'item_id'=>$one)));
recovery_assert($r['state']==='applied'&&get_post($page)!==null,'Menu removal preserves linked content');
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);
recovery_assert(blocked(function()use($id){rt('wp_list_content_checkpoints',array('id'=>$id));}),'Subscriber denied checkpoint access');
recovery_assert(blocked(function(){WP_MCP_Security_Review::dispatch('wp_security_review',array());}),'Subscriber denied security review');
wp_set_current_user($admin->ID);$report=WP_MCP_Security_Review::dispatch('wp_security_review',array());
recovery_assert($report['scope']==='local_configuration_only'&&count($report['checks'])>=10,'Security review reports bounded evidence only');
wp_delete_nav_menu($menu);foreach(array('show_on_front'=>'show_on_front','front_page_id'=>'page_on_front','posts_page_id'=>'page_for_posts') as $k=>$v)update_option($v,$old[$k]);wp_delete_post($page,true);
echo "Content recovery, settings and security tests complete.\n";
