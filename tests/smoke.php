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
// Native ability discovery must not grant execution or expose nonpublic abilities.
mcp_assert(in_array('wp_discover_native_abilities',$names,true),'ability discovery tool registered');
$discovery=WP_MCP_Integrations::dispatch('wp_discover_native_abilities',array('page'=>1,'limit'=>1));
mcp_assert($discovery['available']===function_exists('wp_get_abilities')&&count($discovery['abilities'])<=1,'ability discovery is bounded and handles older core');
if($discovery['available']){
    foreach($discovery['abilities'] as $entry){
        $native=wp_get_ability($entry['name']);
        mcp_assert($native&&true===($native->get_meta()['show_in_rest']??false),'discovery returns only REST-visible registered abilities');
    }
    $empty=WP_MCP_Integrations::dispatch('wp_discover_native_abilities',array('page'=>1000,'limit'=>50));
    mcp_assert(count($empty['abilities'])<=50,'ability discovery respects page limit');
}
$denied=false;
try{WP_MCP_Integrations::dispatch('wp_integration_run_read_ability',array('name'=>'mcp-test/not-allowlisted'));}catch(Exception $e){$denied=true;}
mcp_assert($denied,'discovery does not grant ability execution');
// Native administration fixtures; only disposable core data, no external services.
define('WP_MCP_ALLOWED_CONTENT_TYPES',array('mcp_ci_content'));
define('WP_MCP_WRITABLE_CONTENT_TYPES',array('mcp_ci_content'));
define('WP_MCP_ALLOWED_TAXONOMIES',array('mcp_ci_topic'));
define('WP_MCP_WRITABLE_TAXONOMIES',array('mcp_ci_topic'));
define('WP_MCP_ALLOWED_POST_FIELDS',array('mcp_ci_score'));
define('WP_MCP_ASSIGNABLE_ROLES',array('subscriber','contributor'));
register_post_type('mcp_ci_content',array('public'=>true,'show_ui'=>true,'supports'=>array('title','editor','excerpt','revisions')));
register_taxonomy('mcp_ci_topic',array('mcp_ci_content'),array('public'=>true,'show_ui'=>true,'hierarchical'=>true));
register_post_meta('mcp_ci_content','mcp_ci_score',array('type'=>'integer','single'=>true,'show_in_rest'=>true,'auth_callback'=>function(){return current_user_can('manage_options');}));
$native_ids=array();$native_terms=array();$native_proposals=array();$native_uid=0;$native_comment=0;
try{
    $inventory=WP_MCP_Integrations::dispatch('wp_list_native_content_types',array());
    mcp_assert(in_array('mcp_ci_content',array_column($inventory['types'],'type'),true),'Native content discovery includes fixture CPT');
    $created=WP_MCP_Integrations::dispatch('wp_create_custom_content',array('type'=>'mcp_ci_content','title'=>'MCP CPT fixture','content'=>'Plain draft'));
    $cid=$created['record']['id'];$native_ids[]=$cid;
    mcp_assert($created['verified']&&get_post($cid)->post_status==='draft','Native custom draft creation verified');
    $edited=WP_MCP_Integrations::dispatch('wp_update_custom_content',array('id'=>$cid,'expected_sha256'=>$created['record']['sha256'],'title'=>'Edited fixture'));
    mcp_assert($edited['verified']&&get_post($cid)->post_title==='Edited fixture'&&$edited['revision_id']>0,'Custom edit preserves pre-edit revision');
    $denied=false;try{WP_MCP_Integrations::dispatch('wp_update_custom_content',array('id'=>$cid,'expected_sha256'=>$created['record']['sha256'],'title'=>'Stale'));}catch(Exception $e){$denied=true;}
    mcp_assert($denied,'Stale custom content hash rejected');
    add_post_meta($cid,'mcp_ci_score',7,true);
    $field=WP_MCP_Integrations::dispatch('wp_get_editable_custom_field',array('id'=>$cid,'provider'=>'native','field'=>'mcp_ci_score'));
    $changed=WP_MCP_Integrations::dispatch('wp_update_editable_custom_field',array('id'=>$cid,'provider'=>'native','field'=>'mcp_ci_score','expected_sha256'=>$field['sha256'],'value_json'=>'9'));
    mcp_assert($changed['verified']&&(int)get_post_meta($cid,'mcp_ci_score',true)===9,'Native registered integer metadata update verified');
    $denied=false;try{WP_MCP_Integrations::dispatch('wp_get_editable_custom_field',array('id'=>$cid,'provider'=>'native','field'=>'_edit_lock'));}catch(Exception $e){$denied=true;}
    mcp_assert($denied,'Protected metadata not exposed');
    foreach(array('Source fixture','Target fixture','Other fixture') as $label){
        $term=WP_MCP_Integrations::dispatch('wp_create_native_term',array('taxonomy'=>'mcp_ci_topic','name'=>$label));
        mcp_assert($term['verified'],'Native term created');
        $native_terms[]=$term['term']['id'];
    }
    $assigned=WP_MCP_Integrations::dispatch('wp_set_native_term_assignments',array('taxonomy'=>'mcp_ci_topic','post_id'=>$cid,'expected_term_ids'=>array(),'term_ids'=>array($native_terms[0],$native_terms[2])));
    mcp_assert($assigned['verified'],'Native term assignments verified');
    $plan=WP_MCP_Integrations::dispatch('wp_preview_native_term_merge',array('taxonomy'=>'mcp_ci_topic','source_id'=>$native_terms[0],'target_id'=>$native_terms[1]));
    mcp_assert(count($plan['items'])===1&&in_array($native_terms[2],$plan['items'][0]['term_ids'],true),'Merge preview preserves unrelated term');
    $proposal=WP_MCP_Integrations::dispatch('wp_request_native_term_merge',array('taxonomy'=>'mcp_ci_topic','source_id'=>$native_terms[0],'target_id'=>$native_terms[1],'expected_sha256'=>$plan['sha256']));
    $native_proposals[]=$proposal['proposal_id'];
    mcp_assert($proposal['state']==='pending'&&in_array($native_terms[0],wp_get_object_terms($cid,'mcp_ci_topic',array('fields'=>'ids')),true),'Merge proposal does not write before approval');
    $native_comment=wp_insert_comment(array('comment_post_ID'=>$cid,'comment_content'=>'Fixture comment','comment_author'=>'Fixture','comment_author_email'=>'fixture@example.test','comment_author_IP'=>'192.0.2.1','comment_approved'=>0));
    $comment=WP_MCP_Integrations::dispatch('wp_get_native_comment',array('id'=>(int)$native_comment));
    mcp_assert(!isset($comment['comment_author_email'],$comment['comment_author_IP'])&&$comment['status']==='0','Comment read excludes email and IP');
    $moderation=WP_MCP_Integrations::dispatch('wp_request_comment_moderation',array('id'=>(int)$native_comment,'expected_sha256'=>$comment['sha256'],'action'=>'approve'));
    $native_proposals[]=$moderation['proposal_id'];
    mcp_assert($moderation['state']==='pending'&&get_comment($native_comment)->comment_approved==='0','Moderation requires separate approval');
    $native_uid=wp_insert_user(array('user_login'=>'mcp-ci-'.bin2hex(random_bytes(5)),'user_pass'=>wp_generate_password(32,true,true),'role'=>'subscriber'));
    if(is_wp_error($native_uid))throw new RuntimeException('Fixture user creation failed');
    $user=WP_MCP_Integrations::dispatch('wp_get_native_user',array('id'=>(int)$native_uid));
    $role=WP_MCP_Integrations::dispatch('wp_request_user_role_change',array('id'=>(int)$native_uid,'role'=>'contributor','expected_sha256'=>$user['sha256']));
    $native_proposals[]=$role['proposal_id'];
    mcp_assert($role['state']==='pending'&&get_userdata($native_uid)->roles===array('subscriber'),'Role proposal has no immediate effect');
    wp_set_current_user($native_uid);
    $denied=false;try{WP_MCP_Integrations::dispatch('wp_list_native_roles',array());}catch(Exception $e){$denied=true;}
    mcp_assert($denied,'Low privilege user denied administration tools');
}finally{
    wp_set_current_user($admin->ID);
    if($native_comment)wp_delete_comment($native_comment,true);
    foreach($native_ids as $id)wp_delete_post($id,true);
    foreach($native_terms as $id)wp_delete_term($id,'mcp_ci_topic');
    if(is_int($native_uid)&&$native_uid>0){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($native_uid);}
    $decision=new ReflectionMethod('WP_MCP_Operation_Review','decide');$decision->setAccessible(true);
    foreach($native_proposals as $id)$decision->invoke(null,$id,'deny');
    unregister_taxonomy('mcp_ci_topic');unregister_post_type('mcp_ci_content');
}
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
wp_set_current_user($sub);
$denied=false;
try{WP_MCP_Integrations::dispatch('wp_discover_native_abilities',array());}catch(Exception $e){$denied=true;}
finally{wp_set_current_user($admin->ID);}
mcp_assert($denied,'subscriber cannot discover administrator integrations');
$css=WP_MCP_Theme_Preview::dispatch('wp_create_css_preview',array('css'=>'.mcp-smoke{color:#123456;}','mode'=>'replace'));
mcp_assert($css['state']==='pending'&&$css['scope']==='additional_css_only','private CSS preview staged');
mcp_assert(WP_MCP_Theme_Preview::dispatch('wp_get_theme_css',array())['css']!=='.mcp-smoke{color:#123456;}','CSS stage does not publish');
$blocked=false;try{WP_MCP_Theme_Preview::dispatch('wp_create_css_preview',array('css'=>'@import "https://example.test/x.css";','mode'=>'replace'));}catch(Exception $e){$blocked=true;}
mcp_assert($blocked,'CSS external import blocked');
mcp_assert(!class_exists('WP_MCP_Fleet')&&!in_array('wp_fleet_list_sites',$names,true),'single-site architecture: fleet disabled');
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
// Real native gallery, exact duplicate reporting and optional WebP crop.
$gallery_page=0;$second_media=0;$cropped_media=0;
try{
    $copy=WP_MCP_Store_Tools::dispatch('wp_upload_image',array('filename'=>'mcp-smoke-copy.png','base64'=>base64_encode($png),'alt'=>'Duplicate test square'));
    $second_media=(int)$copy['id'];
    $dup=WP_MCP_Image_Optimization::dispatch('wp_compare_media_duplicates',array('ids'=>array((int)$media['id'],$second_media)));
    mcp_assert(count($dup['duplicate_groups'])===1&&$dup['verified_count']===2,'Exact selected-image duplicate group verified');
    $page=WP_MCP_Builders::dispatch('wp_create_gutenberg_page',array('title'=>'MCP gallery fixture','items'=>array(array('kind'=>'paragraph','text'=>'Keep existing paragraph'))));
    $gallery_page=(int)$page['id'];$before=get_post($gallery_page)->post_content;
    $result=WP_MCP_Builders::dispatch('wp_append_gutenberg_gallery',array('id'=>$gallery_page,'expected_sha256'=>hash('sha256',$before),'image_ids'=>array((int)$media['id'],$second_media),'columns'=>2,'crop'=>true));
    $after=get_post($gallery_page)->post_content;
    $blocks=array_values(array_filter(parse_blocks($after),function($b){return $b['blockName']==='core/gallery';}));
    mcp_assert(strpos($after,$before)===0&&count($blocks)===1&&count($blocks[0]['innerBlocks'])===2,'Gallery retains previous content and stores two editable image blocks');
    mcp_assert($blocks[0]['innerBlocks'][0]['attrs']['id']===(int)$media['id']&&$blocks[0]['innerBlocks'][1]['attrs']['id']===$second_media,'Gallery preserves exact media IDs');
    if(wp_image_editor_supports(array('mime_type'=>'image/webp'))){
        $info=WP_MCP_Image_Optimization::dispatch('wp_get_image_optimization_info',array('id'=>(int)$media['id']));
        $crop=WP_MCP_Image_Optimization::dispatch('wp_create_cropped_image',array('id'=>(int)$media['id'],'expected_sha256'=>$info['sha256'],'x'=>4,'y'=>4,'width'=>16,'height'=>16,'alt'=>'Cropped test square'));
        $cropped_media=(int)$crop['attachment_id'];
        mcp_assert($crop['width']===16&&$crop['height']===16&&get_post_mime_type($cropped_media)==='image/webp','Actual native WebP crop dimensions verified');
        mcp_assert(WP_MCP_Image_Optimization::dispatch('wp_get_image_optimization_info',array('id'=>(int)$media['id']))['sha256']===$info['sha256'],'Crop preserves original image bytes');
    }
}finally{
    if($gallery_page)wp_delete_post($gallery_page,true);
    if($second_media)wp_delete_attachment($second_media,true);
    if($cropped_media)wp_delete_attachment($cropped_media,true);
}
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
// Inventory is available only to administrators and never returns credential material.
mcp_assert(in_array('wp_list_mcp_connections',$names,true),'OAuth connection inventory tool registered');
$inventory=WP_MCP_Integrations::dispatch('wp_list_mcp_connections',array('page'=>1,'limit'=>50));
mcp_assert($inventory['available']&&count($inventory['connections'])>0&&count($inventory['connections'])<=50,'active connection appears in bounded inventory');
$encoded=wp_json_encode($inventory);
mcp_assert(strpos($encoded,$tokens['access_token'])===false&&strpos($encoded,$tokens['refresh_token'])===false&&strpos($encoded,hash('sha256',$identity['family']))===false&&strpos($encoded,$identity['family'])===false,'connection inventory excludes access refresh and family credentials');
foreach($inventory['connections'] as $connection){
    mcp_assert(array_keys($connection)===array('connection_ref','user_id','client_id','scopes','expires_utc')&&preg_match('/^[a-f0-9]{64}$/D',$connection['connection_ref']),'inventory exposes only reviewed metadata');
}
wp_set_current_user($sub);
$denied=false;
try{WP_MCP_Integrations::dispatch('wp_list_mcp_connections',array());}catch(Exception $e){$denied=true;}
finally{wp_set_current_user($admin->ID);}
mcp_assert($denied,'subscriber cannot read OAuth inventory');
$selector=array_intersect_key($inventory['connections'][0],array_flip(array('connection_ref','user_id','client_id','expires_utc')));
mcp_assert(WP_MCP_OAuth::review_connection_revocation($selector,false)===null,'exact connection can be reviewed without revoking it');
$proposal=WP_MCP_Integrations::dispatch('wp_request_mcp_connection_revocation',$selector);
mcp_assert($proposal['state']==='pending'&&WP_MCP_OAuth::identity('Bearer '.$tokens['access_token']),'MCP revocation proposal does not revoke active token');
$wrong=$selector;$wrong['connection_ref']=str_repeat('0',64);
$denied=false;
try{WP_MCP_OAuth::review_connection_revocation($wrong,false);}catch(Exception $e){$denied=true;}
mcp_assert($denied,'unmatched connection reference rejected');

$upload_req=new WP_REST_Request('POST','/wp-mcp/v1/images');$upload_req->set_header('Authorization','Bearer '.$tokens['access_token']);
mcp_assert(is_wp_error(WP_MCP_Image_Receiver::authorize($upload_req)),'read token cannot upload image');
// Exercise the shared authorization gate for every declared write tool with
// a read-only token, even when the surrounding WordPress context is administrator.
$gate=new ReflectionMethod('WordPress_MCP_Bridge','authorize_tool');$gate->setAccessible(true);
$write_count=0;$prior_uid=get_current_user_id();
foreach(WordPress_MCP_Bridge::registered_tools() as $tool){
    if($tool['annotations']['readOnlyHint']===true)continue;
    $call=new WP_REST_Request('POST','/wp-mcp/v1/mcp');
    $call->set_header('Authorization','Bearer '.$tokens['access_token']);
    $denied=$gate->invoke(null,$call,1,array('name'=>$tool['name'],'arguments'=>array()));
    mcp_assert($denied->get_status()===403&&get_current_user_id()===$prior_uid,'Read token denied write tool '.$tool['name']);
    $write_count++;
}
mcp_assert($write_count>0,'Write-scope matrix exercised');
mcp_assert(WP_MCP_Public_Error::text('Permission denied.')==='Permission denied.','Fixed public permission error retained');
mcp_assert(strpos(WP_MCP_Public_Error::text('PRIVATE_API_KEY /var/www/private.php'),'PRIVATE_API_KEY')===false,'Stored historical native error redacted');
$req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>'mcp-test-client','refresh_token'=>$tokens['refresh_token'],'scope'=>'wp:write'));
mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'refresh cannot expand scopes');
$req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>'mcp-test-client','refresh_token'=>$tokens['refresh_token']));
$res=WP_MCP_OAuth::token($req);$next=$res->get_data();mcp_assert($res->get_status()===200&&$next['refresh_token']!==$tokens['refresh_token'],'refresh token rotates');
mcp_assert(WP_MCP_OAuth::token($req)->get_status()===400,'refresh replay rejected');
mcp_assert(!WP_MCP_OAuth::identity('Bearer '.$next['access_token']),'refresh replay revokes token family');
$after_revoke=WP_MCP_Integrations::dispatch('wp_list_mcp_connections',array('page'=>1,'limit'=>50));
mcp_assert(count($after_revoke['connections'])<count($inventory['connections']),'revoked family disappears from inventory');
// Independent public clients, restricted scopes, lifetime and exact review.
$original_clients=get_option('wp_mcp_oauth_clients',null);
$client_a='mcp-ci-a-'.bin2hex(random_bytes(6));
$client_b='mcp-ci-b-'.bin2hex(random_bytes(6));
$callback_a='https://a.example.test/callback';
$callback_b='https://b.example.test/callback';
$fixture_clients=array(
    $client_a=>array('enabled'=>true,'redirect_uri'=>$callback_a,'scopes'=>array('wp:read'),'requests_per_minute'=>1,'access_minutes'=>5,'connection_days'=>1,'revision'=>'ci-a'),
    $client_b=>array('enabled'=>true,'redirect_uri'=>$callback_b,'scopes'=>array('wp:read','wp:write'),'requests_per_minute'=>5,'access_minutes'=>10,'connection_days'=>2,'revision'=>'ci-b'),
);
try {
    update_option('wp_mcp_oauth_clients',$fixture_clients,false);
    mcp_assert(WP_MCP_OAuth::client_config($client_a)['scopes']===array('wp:read'),'additional client has independent configured scopes');
    $make_code=function($client,$callback,$scopes)use($store,$admin,$challenge){
        return $store->invoke(null,'code',$admin->ID,array('challenge'=>$challenge,'scopes'=>$scopes,'resource'=>WP_MCP_OAuth::resource(),'client_id'=>$client,'redirect_uri'=>$callback),300);
    };
    $exchange=function($client,$callback,$code)use($verifier){
        $r=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
        $r->set_body_params(array('grant_type'=>'authorization_code','client_id'=>$client,'code'=>$code,'code_verifier'=>$verifier,'resource'=>WP_MCP_OAuth::resource(),'redirect_uri'=>$callback));
        return WP_MCP_OAuth::token($r);
    };
    $code_a=$make_code($client_a,$callback_a,array('wp:read'));
    mcp_assert($exchange($client_b,$callback_b,$code_a)->get_status()===400,'client B cannot redeem client A code');
    mcp_assert($exchange($client_a,$callback_b,$code_a)->get_status()===400,'wrong callback rejected without consuming code');
    $response_a=$exchange($client_a,$callback_a,$code_a);
    $token_a=$response_a->get_data();
    mcp_assert($response_a->get_status()===200&&$token_a['expires_in']<=300&&$token_a['expires_in']>0,'client A receives configured short token lifetime');
    $response_b=$exchange($client_b,$callback_b,$make_code($client_b,$callback_b,array('wp:read','wp:write')));
    $token_b=$response_b->get_data();
    mcp_assert($response_b->get_status()===200&&$token_b['expires_in']<=600&&$token_b['expires_in']>0,'client B receives its own configured token lifetime');
    $id_a=WP_MCP_OAuth::identity('Bearer '.$token_a['access_token']);
    $id_b=WP_MCP_OAuth::identity('Bearer '.$token_b['access_token']);
    mcp_assert($id_a&&$id_b&&$id_a['client_id']===$client_a&&$id_b['client_id']===$client_b&&$id_a['scopes']===array('wp:read'),'both clients authenticate independently');
    mcp_assert($id_a['family_exp']<=time()+DAY_IN_SECONDS&&$id_b['family_exp']<=time()+2*DAY_IN_SECONDS,'independent connection lifetime respected');
    $bad_code=$make_code($client_a,$callback_a,array('wp:write'));
    mcp_assert($exchange($client_a,$callback_a,$bad_code)->get_status()===400,'stored code cannot exceed configured client scopes');
    $refresh_req=new WP_REST_Request('POST','/wp-mcp/v1/oauth-token');
    $refresh_req->set_body_params(array('grant_type'=>'refresh_token','client_id'=>$client_b,'refresh_token'=>$token_a['refresh_token']));
    mcp_assert(WP_MCP_OAuth::token($refresh_req)->get_status()===400&&WP_MCP_OAuth::identity('Bearer '.$token_a['access_token']),'cross-client refresh denied without revoking legitimate client');
    $minute=(int)floor(time()/60);
    mcp_assert(WP_MCP_OAuth::admit_client($id_a),'first client A quota request accepted');
    $second=WP_MCP_OAuth::admit_client($id_a);
    if($minute===(int)floor(time()/60))mcp_assert(!$second,'client A quota independently exhausted');
    mcp_assert(WP_MCP_OAuth::admit_client($id_b),'client B quota unaffected');
    $all=WP_MCP_OAuth::connection_inventory(1,50);
    $target=null;
    foreach($all['connections'] as $entry){if($entry['client_id']===$client_a)$target=array_intersect_key($entry,array_flip(array('connection_ref','user_id','client_id','expires_utc')));}
    mcp_assert(is_array($target),'client A has a selectable connection');
    $pending=WP_MCP_Integrations::dispatch('wp_request_mcp_connection_revocation',$target);
    mcp_assert($pending['state']==='pending'&&WP_MCP_OAuth::identity('Bearer '.$token_a['access_token']),'revocation requires approval');
    // Simulate the already authenticated browser decision; nonce and TOTP are
    // tested separately. Never exercise this reflection path in production.
    $decision=new ReflectionMethod('WP_MCP_Operation_Review','decide');$decision->setAccessible(true);
    $approved=$decision->invoke(null,$pending['proposal_id'],'approve');
    mcp_assert($approved['state']==='applied'&&!WP_MCP_OAuth::identity('Bearer '.$token_a['access_token'])&&WP_MCP_OAuth::identity('Bearer '.$token_b['access_token']),'approved exact revocation leaves other client active');
    $fixture_clients[$client_b]['enabled']=false;
    $fixture_clients[$client_b]['revision']='ci-b-disabled';
    update_option('wp_mcp_oauth_clients',$fixture_clients,false);
    mcp_assert(!WP_MCP_OAuth::identity('Bearer '.$token_b['access_token']),'disabled client loses previously issued authority');
    $fixture_clients[$client_b]['enabled']=true;
    $fixture_clients[$client_b]['revision']='ci-b-reenabled';
    update_option('wp_mcp_oauth_clients',$fixture_clients,false);
    mcp_assert(!WP_MCP_OAuth::identity('Bearer '.$token_b['access_token']),'re-enabled client cannot resurrect old authority');
} finally {
    if(null===$original_clients)delete_option('wp_mcp_oauth_clients');else update_option('wp_mcp_oauth_clients',$original_clients,false);
}
// Exercise the real registered REST route, not only direct tool dispatch.
function mcp_http($payload,$token=null,$headers=array()){
    $r=new WP_REST_Request('POST','/wp-mcp/v1/mcp');
    $r->set_header('Content-Type','application/json');$r->set_header('Accept','application/json, text/event-stream');
    foreach($headers as $key=>$value)$r->set_header($key,$value);
    if($token)$r->set_header('Authorization','Bearer '.$token);
    $r->set_body(is_string($payload)?$payload:wp_json_encode($payload));
    return rest_do_request($r);
}
function mcp_request($method,$params=array(),$id=1){return array('jsonrpc'=>'2.0','id'=>$id,'method'=>$method,'params'=>(object)$params);}
$init=mcp_http(mcp_request('initialize',array('protocolVersion'=>'2025-11-25','clientInfo'=>array('name'=>'CI','version'=>'1.0'),'capabilities'=>(object)array())));
mcp_assert($init->get_status()===200&&$init->get_data()['result']['protocolVersion']==='2025-11-25','REST MCP initialize');
$valid_init_params = array('protocolVersion' => '2025-11-25', 'clientInfo' => array('name' => 'CI', 'version' => '1.0'), 'capabilities' => (object) array());
foreach (array(
    array('capabilities' => array()),
    array('capabilities' => null),
    array('clientInfo' => array('CI', '1.0')),
    array('clientInfo' => array('name' => 'CI')),
    array('clientInfo' => array('name' => 'CI', 'version' => 1)),
) as $invalid_init) {
    $rejected = mcp_http(mcp_request('initialize', array_replace($valid_init_params, $invalid_init), 'init-test'));
    mcp_assert($rejected->get_data()['error']['code'] === -32602 && $rejected->get_data()['id'] === 'init-test', 'Malformed initialization rejected with original string ID');
}
$null_id = mcp_http(mcp_request('ping', array(), null));
mcp_assert($null_id->get_data()['error']['code'] === -32600, 'Explicit null request ID rejected');
$text_id = mcp_http(mcp_request('ping', array(), '00042'));
mcp_assert($text_id->get_data()['id'] === '00042', 'String request ID preserved exactly');
$catalog_caps = $init->get_data()['result']['capabilities'];
mcp_assert(isset($catalog_caps['prompts'], $catalog_caps['resources']) && is_object($catalog_caps['prompts']) && is_object($catalog_caps['resources']), 'Initialization declares both static catalog capabilities');
$plist = mcp_http(mcp_request('prompts/list'))->get_data()['result'];
mcp_assert(count($plist['prompts']) === 15 && !isset($plist['nextCursor']) && !isset($plist['prompts'][0]['text']), 'Prompt discovery returns one page of descriptors');
$prompt = mcp_http(mcp_request('prompts/get', array('name' => 'audit_public_page', 'arguments' => (object) array())))->get_data()['result'];
mcp_assert($prompt['messages'][0]['role'] === 'user' && $prompt['messages'][0]['content']['type'] === 'text', 'Prompt can be selected as a user message');
$prompt = mcp_http(mcp_request('prompts/get', array('name' => 'audit_public_page', 'arguments' => array('unexpected' => 'value'))))->get_data();
mcp_assert($prompt['error']['code'] === -32602, 'Static prompts refuse unexpected arguments');
$dynamic_prompt=mcp_http(mcp_request('prompts/get',array('name'=>'optimize_seo','arguments'=>array('content_id'=>'42'))))->get_data();
mcp_assert(isset($dynamic_prompt['result']['messages'][0]['content']['text'])&&strpos($dynamic_prompt['result']['messages'][0]['content']['text'],'"content_id":"42"')!==false,'Parameterized prompt binds explicit task data');
foreach(array(array(),array('content_id'=>'../42'),array('content_id'=>42),array('content_id'=>'42','extra'=>'x')) as $bad_prompt_args){
    $bad_prompt=mcp_http(mcp_request('prompts/get',array('name'=>'optimize_seo','arguments'=>(object)$bad_prompt_args)))->get_data();
    mcp_assert($bad_prompt['error']['code']===-32602,'Parameterized prompt rejects missing invalid and unexpected arguments');
}

$resources = mcp_http(mcp_request('resources/list'))->get_data()['result']['resources'];
$resource = mcp_http(mcp_request('resources/read', array('uri' => $resources[0]['uri'])))->get_data()['result']['contents'][0];
mcp_assert($resource['uri'] === $resources[0]['uri'] && $resource['mimeType'] === 'text/plain' && $resource['text'] !== '', 'Discovered guide can be read in exact resource format');
$missing = mcp_http(mcp_request('resources/read', array('uri' => 'wordpress-mcp://guides/not-bundled')))->get_data();
mcp_assert($missing['error']['code'] === -32002, 'Unlisted guide returns resource not found');
$templates = mcp_http(mcp_request('resources/templates/list'))->get_data()['result'];
mcp_assert(count($templates['resourceTemplates']) === 2, 'Content and media resource templates advertised');
mcp_assert(WP_MCP_Guidance::resource_tool('wordpress-mcp://content/123') === array('name'=>'wp_get_content','arguments'=>array('id'=>123)), 'Content resource resolves to existing read tool');
mcp_assert(WP_MCP_Guidance::resource_tool('wordpress-mcp://media/42') === array('name'=>'wp_get_media','arguments'=>array('id'=>42)), 'Media resource resolves to existing read tool');
foreach(array('wordpress-mcp://content/0','wordpress-mcp://content/../123','wordpress-mcp://content/123?x=1','wordpress-mcp://media/%31','file:///etc/passwd','https://example.test/123') as $bad_uri){
    mcp_assert(WP_MCP_Guidance::resource_tool($bad_uri)===null,'Invalid or external resource URI rejected');
}
$cursor = mcp_http(mcp_request('prompts/list', array('cursor' => 'next')))->get_data();
mcp_assert($cursor['error']['code'] === -32602, 'Invalid catalog cursor rejected');
function mcp_modern($method, $params = array(), $headers = array(), $token = null, $version = '2026-07-28') {
    $params['_meta'] = (object) array(
        'io.modelcontextprotocol/protocolVersion' => $version,
        'io.modelcontextprotocol/clientCapabilities' => (object) array(),
    );
    return mcp_http(mcp_request($method, $params, 'mcp-2026'), $token, array_replace(array('MCP-Protocol-Version' => $version, 'Mcp-Method' => $method), $headers));
}
$modern = mcp_modern('server/discover');
$modern_discovery = $modern->get_data()['result'];
mcp_assert($modern->get_status() === 200 && $modern->get_data()['id'] === 'mcp-2026' && $modern_discovery['resultType'] === 'complete' && in_array('2026-07-28', $modern_discovery['supportedVersions'], true) && isset($modern_discovery['_meta']['io.modelcontextprotocol/serverInfo']), 'Sessionless discovery includes supported versions, status and server identity');
$modern = mcp_modern('tools/list');
mcp_assert($modern->get_status() === 200 && $modern->get_data()['result']['resultType'] === 'complete' && count($modern->get_data()['result']['tools']) > 30, 'Sessionless clients can discover tools without initialize');
$modern = mcp_modern('prompts/get', array('name' => 'audit_public_page'), array('Mcp-Name' => '=?base64?' . base64_encode('audit_public_page') . '?='));
mcp_assert($modern->get_status() === 200 && $modern->get_data()['result']['messages'][0]['role'] === 'user', 'Sessionless name header supports its encoded form');
$modern = mcp_modern('resources/read', array('uri' => 'wordpress-mcp://guides/not-bundled'), array('Mcp-Name' => 'wordpress-mcp://guides/not-bundled'));
mcp_assert($modern->get_status() === 400 && $modern->get_data()['error']['code'] === -32602, 'Modern unknown resource uses the current error code');
$modern = mcp_modern('server/discover', array(), array(), null, '2027-01-01');
mcp_assert($modern->get_status() === 400 && $modern->get_data()['error']['code'] === -32022 && in_array('2025-11-25', $modern->get_data()['error']['data']['supported'], true), 'Future version receives structured compatibility choices');
$modern = mcp_modern('initialize');
mcp_assert($modern->get_status() === 404 && $modern->get_data()['error']['code'] === -32601, 'Initialize is not a sessionless method');
$modern = mcp_modern('ping', array(), array('MCP-Protocol-Version' => ''));
mcp_assert($modern->get_status() === 400 && $modern->get_data()['error']['code'] === -32020, 'Modern metadata requires a version header');
$modern = mcp_http(mcp_request('ping', array('_meta' => (object) array('io.modelcontextprotocol/protocolVersion' => '2026-07-28'))), null, array('MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'ping'));
mcp_assert($modern->get_status() === 400 && $modern->get_data()['error']['code'] === -32602, 'Modern clients declare capabilities on each request');
$modern = mcp_modern('prompts/get', array('name' => 'audit_public_page'), array('Mcp-Name' => 'plan_safe_update'));
mcp_assert($modern->get_status() === 400 && $modern->get_data()['error']['code'] === -32020, 'Modern routing metadata must match the selected prompt');
foreach (array('2025-03-26','2025-06-18','2025-11-25') as $legacy_version) {
    $legacy = mcp_http(mcp_request('initialize', array_replace($valid_init_params, array('protocolVersion' => $legacy_version))));
    mcp_assert($legacy->get_status() === 200 && $legacy->get_data()['result']['protocolVersion'] === $legacy_version && !isset($legacy->get_data()['result']['resultType']), 'Legacy handshake remains unchanged: ' . $legacy_version);
}
$list=mcp_http(mcp_request('tools/list'));mcp_assert(count($list->get_data()['result']['tools'])>30,'REST MCP tool discovery');
$bad=mcp_http(mcp_request('ping'),null,array('MCP-Protocol-Version'=>'1900-01-01'));mcp_assert($bad->get_status()===400,'Unknown MCP protocol header rejected');
$bad=mcp_http(mcp_request('ping'),null,array('Content-Type'=>'text/plain'));mcp_assert($bad->get_status()===415,'Invalid content type rejected');
$bad=mcp_http(mcp_request('ping'),null,array('Origin'=>'https://foreign.example.test'));mcp_assert($bad->get_status()===403,'Foreign origin rejected');
foreach (array('application/json-seq', 'application/json;q=0, */*;q=1', 'text/event-stream') as $accept) {
    $not_acceptable = mcp_http(mcp_request('ping'), null, array('Accept' => $accept));
    mcp_assert($not_acceptable->get_status() === 406, 'MCP rejects an Accept header which excludes JSON');
}
foreach (array('application/*;q=0.5', 'text/event-stream, application/json;q=0.8', 'Application/JSON', '*/*') as $accept) {
    $accepted = mcp_http(mcp_request('ping'), null, array('Accept' => $accept));
    mcp_assert($accepted->get_status() === 200 && isset($accepted->get_data()['result']), 'MCP accepts a valid JSON media range');
}
$null_params = mcp_http(array('jsonrpc' => '2.0', 'method' => 'ping', 'id' => 11, 'params' => null));
mcp_assert($null_params->get_data()['error']['code'] === -32600, 'Explicit null JSON-RPC params rejected');
$null_arguments = mcp_http(mcp_request('tools/call', array('name' => 'wp_site_info', 'arguments' => null), 12));
mcp_assert($null_arguments->get_data()['error']['code'] === -32602, 'Explicit null tool arguments rejected');
$mcp_notice = new WP_REST_Request('POST', '/wp-mcp/v1/mcp');
$other_notice = new WP_REST_Request('POST', '/unrelated/v1/foo');
$empty_accepted = new WP_REST_Response(null, 202);
mcp_assert(apply_filters('rest_pre_serve_request', false, $empty_accepted, $mcp_notice, rest_get_server()), 'MCP accepted notification produces no HTTP body');
mcp_assert(!apply_filters('rest_pre_serve_request', false, $empty_accepted, $other_notice, rest_get_server()), 'Unrelated routes keep their normal HTTP body');
$notification=array('jsonrpc'=>'2.0','method'=>'tools/call','params'=>array('name'=>'wp_create_content','arguments'=>array('type'=>'post','title'=>'MCP notification must not write','content'=>'x')));
mcp_assert(mcp_http($notification)->get_status()===202&&!get_page_by_title('MCP notification must not write',OBJECT,'post'),'Notification cannot write');
$bad=mcp_http(mcp_request('tools/call',array('name'=>'wp_site_info','arguments'=>array('unexpected'=>true))));
mcp_assert($bad->get_data()['result']['isError']===true,'Unknown tool arguments rejected');
$code=$store->invoke(null,'code',$admin->ID,array('challenge'=>$challenge,'scopes'=>array('wp:read','wp:write'),'resource'=>WP_MCP_OAuth::resource(),'client_id'=>'mcp-test-client','redirect_uri'=>'https://client.example.test/callback'),300);
$params['code']=$code;$req->set_body_params($params);$write_tokens=WP_MCP_OAuth::token($req)->get_data();
mcp_assert(!empty($write_tokens['access_token']),'OAuth write grant issued');
$draft=wp_insert_post(array('post_title'=>'MCP queue revocation fixture','post_type'=>'post','post_status'=>'draft','post_author'=>$admin->ID),true);
if(is_wp_error($draft))throw new RuntimeException($draft->get_error_message());
$utc=gmdate('Y-m-d\TH:i:s\Z',time()+7200);
wp_set_current_user(0);
$upload_req->set_header('Authorization','Bearer '.$write_tokens['access_token']);
mcp_assert(WP_MCP_Image_Receiver::authorize($upload_req)===true&&get_current_user_id()===0,'Multipart permission check preserves prior identity');
$missing_image=WP_MCP_Image_Receiver::receive($upload_req);
mcp_assert(is_wp_error($missing_image)&&$missing_image->get_error_code()==='mcp_image'&&get_current_user_id()===0,'Multipart validation failure restores prior identity');
$read=mcp_http(mcp_request('tools/call',array('name'=>'wp_site_info','arguments'=>(object)array())),$write_tokens['access_token']);
mcp_assert($read->get_status()===200&&!$read->get_data()['result']['isError']&&get_current_user_id()===0,'Bearer tool call restores request user');
$modern_args = array('type' => 'post', 'title' => 'پیش‌نویس تست نشست‌ندار', 'content' => 'این متن فقط برای آزمون محلی است.', 'status' => 'draft');
$modern = mcp_modern('tools/call', array('name' => 'wp_create_content', 'arguments' => $modern_args), array('Mcp-Name' => 'wp_create_content'), $write_tokens['access_token']);
$created = $modern->get_data()['result'];
$created_id = $created['structuredContent']['result']['id'] ?? 0;
mcp_assert($modern->get_status() === 200 && $created['resultType'] === 'complete' && !$created['isError'] && get_post_status($created_id) === 'draft' && get_post($created_id)->post_title === $modern_args['title'] && get_current_user_id() === 0, 'Authorized modern write creates only an unpublished Persian draft and restores identity');
$modern = mcp_modern('tools/call', array('name' => 'wp_get_content', 'arguments' => array('id' => $created_id)), array('Mcp-Name' => 'wp_get_content'), $write_tokens['access_token']);
mcp_assert($modern->get_status() === 200 && $modern->get_data()['result']['structuredContent']['result']['content'] === $modern_args['content'], 'A separate modern read confirms the stored draft');
wp_delete_post($created_id, true);
$queued=mcp_http(mcp_request('tools/call',array('name'=>'wp_queue_article_schedule','arguments'=>array('items'=>array(array('id'=>$draft,'utc'=>$utc))))),$write_tokens['access_token']);
$result=$queued->get_data()['result'];
mcp_assert(!$result['isError']&&$result['structuredContent']['result']['state']==='queued','OAuth bound queue submitted through REST');
$job_id=$result['structuredContent']['result']['job_id'];
$job=get_option('wp_mcp_job_'.$job_id);
mcp_assert(isset($job['authority']['family_hash'])&&strpos(wp_json_encode($job),$write_tokens['access_token'])===false,'Queue stores no bearer credential');
$revoker=new ReflectionMethod('WP_MCP_OAuth','revoke_family');$revoker->setAccessible(true);
$revoker->invoke(null,WP_MCP_OAuth::identity('Bearer '.$write_tokens['access_token']));
WP_MCP_Batch::tick($job_id);
mcp_assert(get_option('wp_mcp_job_'.$job_id)['state']==='revoked'&&get_post_status($draft)==='draft','Revoked grant stops queued writes');
wp_clear_scheduled_hook('wp_mcp_batch_tick',array($job_id));wp_delete_post($draft,true);
$denied=mcp_http(mcp_request('tools/call',array('name'=>'wp_site_info','arguments'=>(object)array())),$write_tokens['access_token']);
mcp_assert($denied->get_status()===401,'Revoked bearer rejected by actual REST route');
$modern = mcp_modern('tools/call', array('name' => 'wp_site_info'), array('Mcp-Name' => 'wp_site_info'), $write_tokens['access_token']);
mcp_assert($modern->get_status() === 401, 'Revoked bearer remains denied in the sessionless transport');

$limited=true;for($i=0;$i<4;$i++)$limited=WP_MCP_OAuth::throttle('register','CI unique test identity',3);
mcp_assert(!$limited,'Atomic rate limiter rejects fourth request');
$upload_limit=true;for($i=0;$i<4;$i++)$upload_limit=WP_MCP_OAuth::throttle('image','CI unique upload identity',3);
mcp_assert(!$upload_limit,'Independent image rate limiter rejects excess requests');
wp_set_current_user($sub);


$denied=false;try{WP_MCP_Builders::dispatch('wp_create_gutenberg_page',array('title'=>'Denied','items'=>array(array('kind'=>'paragraph','text'=>'x'))));}catch(Exception $e){$denied=true;}
mcp_assert($denied,'subscriber cannot create page');
$denied=false;try{WP_MCP_Admin_Tools::dispatch('wp_system_health',array());}catch(Exception $e){$denied=true;}
mcp_assert($denied,'subscriber cannot read admin diagnostics');
wp_set_current_user($admin->ID);
wp_delete_post($g['id'],true);wp_delete_post($a['id'],true);
$lock='wp_mcp_ci_atomic_lock';
mcp_assert(WP_MCP_Lock::acquire($lock),'Atomic lock acquired');
mcp_assert(!WP_MCP_Lock::acquire($lock),'Nonreentrant duplicate lock rejected');
global $wpdb;
$owner=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$lock));
mcp_assert(is_string($owner)&&strpos($owner,'mcp-lock:')===0,'Unique lock owner stored');
$wpdb->update($wpdb->options,array('option_value'=>'other-owner'),array('option_name'=>$lock));
mcp_assert(!WP_MCP_Lock::release($lock),'Old owner cannot delete replacement lock');
mcp_assert($wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$lock))==='other-owner','Replacement lock preserved');
delete_option($lock);
mcp_assert(WP_MCP_Lock::acquire($lock)&&WP_MCP_Lock::release($lock),'Lock can be reacquired and released by its owner');
$state_key='wp_mcp_ci_cas_'.bin2hex(random_bytes(6));$pending=array('state'=>'pending');$running=array('state'=>'executing');
add_option($state_key,$pending,'',false);
try{
    $cached=get_option($state_key);
    WP_MCP_Lock::transition($state_key,$pending,$running);
    wp_cache_set($state_key,maybe_serialize($pending),'options');
    mcp_assert(WP_MCP_Lock::fresh_option($state_key)===$running,'Direct read ignores injected stale option cache');
    $rejected=false;try{WP_MCP_Lock::transition($state_key,$cached,array('state'=>'denied'));}catch(Exception $e){$rejected=true;}
    mcp_assert($rejected&&WP_MCP_Lock::fresh_option($state_key)===$running,'Compare-and-swap rejects stale transition');
}finally{wp_cache_delete($state_key,'options');delete_option($state_key);}
update_option(WP_MCP_Security_Policy::STOP,'yes',false);
try{
    $stopped=mcp_http(mcp_request('ping'));
    mcp_assert($stopped->get_status()===503,'Emergency stop blocks real REST MCP requests');
    mcp_assert(is_wp_error(WP_MCP_Image_Receiver::authorize($upload_req)),'Emergency stop blocks multipart authorization');
}finally{delete_option(WP_MCP_Security_Policy::STOP);}
define('WP_MCP_ALLOWED_TOOLS_BY_USER',array($admin->ID=>array('wp_site_info')));
mcp_assert(WP_MCP_Security_Policy::allows($admin->ID,'wp_site_info')&&!WP_MCP_Security_Policy::allows($admin->ID,'wp_create_content'),'Exact per-account tool policy restricts administrator');
mcp_assert(!WP_MCP_Security_Policy::allows($sub,'wp_site_info'),'Unlisted account denied when policy is enabled');
$policy_denied=mcp_http(mcp_request('tools/call',array('name'=>'wp_create_content','arguments'=>array('type'=>'post','title'=>'Policy denied fixture','content'=>'x'))));
mcp_assert($policy_denied->get_status()===403&&!get_page_by_title('Policy denied fixture',OBJECT,'post'),'Policy blocks real REST mutation before dispatch');
define('WP_MCP_REQUIRE_TOTP',true);
// Public RFC test vector, never a deployment secret.
define('WP_MCP_TOTP_SECRETS',array($admin->ID=>'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'));
$verify=new ReflectionMethod('WP_MCP_Step_Up','verify');$verify->setAccessible(true);
$otp_key='wp_mcp_totp_step_'.$admin->ID;
try{
    delete_option($otp_key);
    mcp_assert($verify->invoke(null,$admin->ID,'287082',59),'RFC 6238 test vector accepted');
    mcp_assert(!$verify->invoke(null,$admin->ID,'287082',59),'TOTP replay rejected atomically');
    mcp_assert(!$verify->invoke(null,$admin->ID,'000000',59),'Incorrect TOTP rejected');
    mcp_assert(!$verify->invoke(null,(int)$sub,'287082',59),'Unconfigured account denied TOTP');
}finally{delete_option($otp_key);}
WP_MCP_Audit_Log::install();
mcp_assert(WP_MCP_Audit_Log::append('ci_audit_fixture',true),'Dedicated audit table append succeeds');
$rows=WP_MCP_Audit_Log::recent();$row=$rows[0];
mcp_assert($row['tool']==='ci_audit_fixture'&&$row['integrity_verified']===true,'Audit event authenticates');
global $wpdb;
$audit_table=$wpdb->prefix.'mcp_audit_events';
$wpdb->update($audit_table,array('tool'=>'ci_audit_modified'),array('event_id'=>$row['event_id']));
$rows=WP_MCP_Audit_Log::recent();
mcp_assert($rows[0]['integrity_verified']===false,'Changed audit record detected');
$wpdb->delete($audit_table,array('event_id'=>$row['event_id']));
echo "Smoke test completed.\n";
