<?php
// Execute only on a disposable WordPress install: wp eval-file tests/smoke.php.
if (!defined('ABSPATH') || wp_get_environment_type() !== 'local') throw new RuntimeException('Local test environment required.');
function mcp_assert($ok,$message){if(!$ok)throw new RuntimeException($message);echo "OK: $message\n";}
$admin=get_user_by('login','mcp-test-admin');
if(!$admin)throw new RuntimeException('Test admin missing.');
wp_set_current_user($admin->ID);
mcp_assert(class_exists('WordPress_MCP_Bridge'),'plugin boots');
$ref=new ReflectionMethod('WordPress_MCP_Bridge','tools');$ref->setAccessible(true);
$tools=$ref->invoke(null);$names=array_column($tools,'name');
mcp_assert(count($names)===count(array_unique($names)),'tool names unique');
mcp_assert(in_array('wp_create_gutenberg_page',$names,true)&&in_array('wp_create_styled_article',$names,true)&&in_array('wp_get_batch',$names,true),'new tools registered');
mcp_assert(count(WP_MCP_Skills::catalog())>=35,'bundled skill catalog');
$g=WP_MCP_Builders::dispatch('wp_create_gutenberg_page',array('title'=>'MCP smoke page','items'=>array(array('kind'=>'heading','text'=>'Smoke heading'),array('kind'=>'paragraph','text'=>'Smoke body'))));
mcp_assert($g['status']==='draft'&&has_blocks(get_post($g['id'])),'native Gutenberg draft');
$a=WP_MCP_Editorial::dispatch('wp_create_styled_article',array('title'=>'MCP smoke article','direction'=>'rtl','summary'=>'Summary','blocks'=>array(array('kind'=>'heading','title'=>'Test heading'),array('kind'=>'paragraph','text'=>'Test body'))));
mcp_assert($a['status']==='draft'&&$a['palette']==='javid','Javid default draft');
mcp_assert(strpos(get_post($a['id'])->post_content,'mcp-editorial-javid')!==false,'editorial HTML saved');
$links=WP_MCP_Editorial::dispatch('wp_find_internal_links',array('search'=>'MCP smoke'));
mcp_assert(count($links)===0,'drafts excluded from internal links');
$r=WP_MCP_Editorial::dispatch('wp_article_seo_audit',array('id'=>$a['id']));
mcp_assert($r['headings']['h2']===1,'SEO headings audit');
$sub=wp_insert_user(array('user_login'=>'mcp-test-subscriber','user_pass'=>wp_generate_password(),'role'=>'subscriber'));
if(is_wp_error($sub))throw new RuntimeException($sub->get_error_message());
$css=WP_MCP_Theme_Preview::dispatch('wp_create_css_preview',array('css'=>'.mcp-smoke{color:#123456;}','mode'=>'replace'));
mcp_assert($css['state']==='pending'&&$css['scope']==='additional_css_only','private CSS preview staged');
mcp_assert(WP_MCP_Theme_Preview::dispatch('wp_get_theme_css',array())['css']!=='.mcp-smoke{color:#123456;}','CSS stage does not publish');
$blocked=false;try{WP_MCP_Theme_Preview::dispatch('wp_create_css_preview',array('css'=>'@import "https://example.test/x.css";','mode'=>'replace'));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'CSS external import blocked');
mcp_assert(WP_MCP_Fleet::dispatch('wp_fleet_list_sites',array())['mode']==='configured_read_only','fleet default read only');
$theme=WP_MCP_Block_Theme::package(array('name'=>'MCP Test Theme','slug'=>'mcp-test-theme'));
mcp_assert(isset($theme['templates/index.html'],$theme['parts/header.html'],$theme['parts/footer.html']),'native block theme files generated');
mcp_assert(json_decode($theme['theme.json'],true)['version']===2,'valid theme JSON');
$blocked=false;try{WP_MCP_Block_Theme::package(array('name'=>'Bad','slug'=>'../bad'));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'theme path traversal rejected');
$blocked=false;try{WP_MCP_Block_Theme::package(array('name'=>'Bad','slug'=>'bad-theme','primary'=>'invalid'));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'invalid theme palette rejected');
wp_set_current_user($sub);
$blocked=false;try{WP_MCP_Fleet::dispatch('wp_fleet_list_sites',array());}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'subscriber cannot access fleet');

$denied=false;try{WP_MCP_Builders::dispatch('wp_create_gutenberg_page',array('title'=>'Denied','items'=>array(array('kind'=>'paragraph','text'=>'x'))));}catch(Exception $e){$denied=true;}
mcp_assert($denied,'subscriber cannot create page');
$denied=false;try{WP_MCP_Admin_Tools::dispatch('wp_system_health',array());}catch(Exception $e){$denied=true;}
mcp_assert($denied,'subscriber cannot read admin diagnostics');
wp_set_current_user($admin->ID);
wp_delete_post($g['id'],true);wp_delete_post($a['id'],true);
echo "Smoke test completed.\n";
