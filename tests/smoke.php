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
mcp_assert(count(WP_MCP_Skills::catalog())>=45,'bundled skill catalog');
$g=WP_MCP_Builders::dispatch('wp_create_gutenberg_page',array('title'=>'MCP smoke page','items'=>array(array('kind'=>'heading','text'=>'Smoke heading'),array('kind'=>'paragraph','text'=>'Smoke body'))));
mcp_assert($g['status']==='draft'&&has_blocks(get_post($g['id'])),'native Gutenberg draft');
$old=get_post($g['id'])->post_content;$digest=hash('sha256',$old);
$added=WP_MCP_Builders::dispatch('wp_append_gutenberg_blocks',array('id'=>$g['id'],'expected_sha256'=>$digest,'items'=>array(array('kind'=>'paragraph','text'=>'New editable block'))));
mcp_assert(strpos(get_post($g['id'])->post_content,$old)===0&&strpos(get_post($g['id'])->post_content,'New editable block')!==false,'append retains existing blocks');
$blocked=false;try{WP_MCP_Builders::dispatch('wp_append_gutenberg_blocks',array('id'=>$g['id'],'expected_sha256'=>$digest,'items'=>array(array('kind'=>'paragraph','text'=>'Stale edit'))));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'stale builder hash rejected');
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
// Real image bytes, native media sideload, metadata and article embedding.
$im=imagecreatetruecolor(32,32);imagefill($im,0,0,imagecolorallocate($im,20,110,130));ob_start();imagepng($im);$png=ob_get_clean();imagedestroy($im);
$media=WP_MCP_Store_Tools::dispatch('wp_upload_image',array('filename'=>'mcp-smoke-image.png','base64'=>base64_encode($png),'alt'=>'Turquoise test square','title'=>'Test image','caption'=>'Test caption'));
mcp_assert(!empty($media['id'])&&wp_attachment_is_image($media['id']),'real PNG uploaded into media library');
mcp_assert(get_post_meta($media['id'],'_wp_attachment_image_alt',true)==='Turquoise test square','image ALT persisted');
$with_image=WP_MCP_Editorial::dispatch('wp_create_styled_article',array('title'=>'MCP image article','featured_image_id'=>$media['id'],'blocks'=>array(array('kind'=>'image','image_id'=>$media['id']))));
mcp_assert((int)get_post_thumbnail_id($with_image['id'])===(int)$media['id'],'featured image assigned');
$report=WP_MCP_Editorial::dispatch('wp_article_seo_audit',array('id'=>$with_image['id']));
mcp_assert($report['images']===1&&empty($report['missing_alt']),'embedded image and ALT audit');
$blocked=false;try{WP_MCP_Store_Tools::dispatch('wp_upload_image',array('filename'=>'bad.png','base64'=>base64_encode('not an image')));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'invalid image rejected');
wp_delete_post($with_image['id'],true);wp_delete_attachment($media['id'],true);
// Exercise token endpoint and refresh replay using a seeded PKCE code.
// Browser consent and network-level OAuth remain separate integration tests.
define('WP_MCP_OAUTH_CLIENT_ID','mcp-test-client');
define('WP_MCP_OAUTH_REDIRECT_URI','https://client.example.test/callback');
$_SERVER['HTTPS']='on';
global $wp_rewrite;$wp_rewrite->set_permalink_structure('/%postname%/');
WP_MCP_OAuth::install();
mcp_assert(WP_MCP_OAuth::enabled(),'OAuth test configuration available');
$verifier=str_repeat('a',64);
$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
$store=new ReflectionMethod('WP_MCP_OAuth','store');$store->setAccessible(true);
$code=$store->invoke(null,'code',$admin->ID,array('challenge'=>$challenge,'scopes'=>array('wp:read'),'resource'=>WP_MCP_OAuth::resource(),'client_id'=>'mcp-test-client','redirect_uri'=>'https://client.example.test/callback'),300);
$req=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
$params=array('grant_type'=>'authorization_code','client_id'=>'mcp-test-client','code'=>$code,'code_verifier'=>str_repeat('b',64),'resource'=>WP_MCP_OAuth::resource(),'redirect_uri'=>'https://client.example.test/callback');
$req->set_body_params($params);mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'wrong PKCE rejected');
$params['code_verifier']=$verifier;$req->set_body_params($params);
$res=WP_MCP_OAuth::token($req);$tokens=$res->get_data();mcp_assert($res->get_status()===200&&!empty($tokens['refresh_token']),'PKCE exchange issues access and refresh');
mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'authorization code replay rejected');
$identity=WP_MCP_OAuth::identity('Bearer '.$tokens['access_token']);mcp_assert($identity&&$identity['scopes']===array('wp:read'),'access token scope preserved');
$upload_req=new WP_REST_Request('POST','/wp-mcp/v1/images');$upload_req->set_header('Authorization','Bearer '.$tokens['access_token']);
mcp_assert(is_wp_error(WP_MCP_Image_Receiver::authorize($upload_req)),'read token cannot upload image');
$req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>'mcp-test-client','refresh_token'=>$tokens['refresh_token'],'scope'=>'wp:write'));
mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'refresh cannot expand scopes');
$req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>'mcp-test-client','refresh_token'=>$tokens['refresh_token']));
$res=WP_MCP_OAuth::token($req);$next=$res->get_data();mcp_assert($res->get_status()===200&&$next['refresh_token']!==$tokens['refresh_token'],'refresh token rotates');
mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'refresh replay rejected');
mcp_assert(!WP_MCP_OAuth::identity('Bearer '.$next['access_token']),'refresh replay revokes token family');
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
