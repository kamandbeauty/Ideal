<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function pkg_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
require_once ABSPATH.'wp-admin/includes/plugin.php';
$slug='mcp-ci-fixture';$key=$slug.'/'.$slug.'.php';$target='1.0.0';$fetches=0;
if(file_exists(WP_PLUGIN_DIR.'/'.$slug))throw new RuntimeException('Fixture already exists.');
if(!defined('FS_METHOD'))define('FS_METHOD','direct');
$recovery_dir=sys_get_temp_dir().'/mcp-package-recovery-'.bin2hex(random_bytes(8));mkdir($recovery_dir,0700);
define('WP_MCP_RECOVERY_DIR',$recovery_dir);
$status=WP_MCP_Package_Recovery::dispatch('wp_package_recovery_status',array());
pkg_assert($status['ready']&&!$status['storage_initialized']&&count(scandir($recovery_dir))===2,'Read-only recovery status does not initialize storage');
$api=function($pre,$action,$args)use($slug,&$target){
    if($action!=='plugin_information'||($args->slug??null)!==$slug)return $pre;
    return (object)array('slug'=>$slug,'name'=>'MCP CI Fixture','version'=>$target,'requires'=>'6.2','requires_php'=>'7.4','download_link'=>'https://downloads.wordpress.org/plugin/'.$slug.'.'.$target.'.zip');
};
$download=function($reply,$package)use($slug,&$target,&$fetches){
    if($package!=='https://downloads.wordpress.org/plugin/'.$slug.'.'.$target.'.zip')return $reply;
    $fetches++;
    $tmp=wp_tempnam($slug.'.zip');$zip=new ZipArchive();
    if(!$tmp||$zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Fixture ZIP failed.');
    $zip->addFromString($slug.'/'.$slug.'.php',"<?php\n/**\n * Plugin Name: MCP CI Fixture\n * Version: ".$target."\n */\nif(!defined('ABSPATH'))exit;\n");
    $zip->close();return $tmp;
};
define('WP_MCP_REQUIRE_PLUGIN_SHA256',true);
$manifest_mock=function($pre,$args,$url)use($slug,&$target){
    if($url!=='https://downloads.wordpress.org/plugin-checksums/'.$slug.'/'.$target.'.json')return $pre;
    $body="<?php\n/**\n * Plugin Name: MCP CI Fixture\n * Version: ".$target."\n */\nif(!defined('ABSPATH'))exit;\n";
    return array('headers'=>array(),'body'=>wp_json_encode(array('files'=>array($slug.'.php'=>array('sha256'=>hash('sha256',$body))))),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$manifest_mock,10,3);
add_filter('plugins_api',$api,10,3);add_filter('upgrader_pre_download',$download,10,2);
$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);
$info=WP_MCP_Plugin_Packages::dispatch('wp_plugin_directory_info',array('slug'=>$slug));
pkg_assert($info['version']==='1.0.0'&&$fetches===0,'Official directory metadata fixture');
$p=WP_MCP_Plugin_Packages::dispatch('wp_request_plugin_install',array('slug'=>$slug,'expected_version'=>'1.0.0'));
pkg_assert($p['state']==='pending'&&!file_exists(WP_PLUGIN_DIR.'/'.$slug)&&$fetches===0,'Install proposal does not write or download');
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_plugins_cache(false);$installed=get_plugins();
pkg_assert($r['state']==='applied'&&($installed[$key]['Version']??null)==='1.0.0'&&!is_plugin_active($key)&&$fetches===1,'Native approved install succeeds without activation: '.wp_json_encode($r));
pkg_assert($r['result']['official_sha256_verified']===true,'Official manifest checked before installation');
$replay=false;try{$review->invoke(null,$p['proposal_id'],'approve');}catch(Exception $e){$replay=true;}
pkg_assert($replay&&$fetches===1,'Install approval cannot be replayed');
$target='1.1.0';
$updates=(object)array('last_checked'=>time(),'checked'=>array($key=>'1.0.0'),'response'=>array($key=>(object)array('id'=>'w.org/plugins/'.$slug,'slug'=>$slug,'plugin'=>$key,'new_version'=>$target,'url'=>'https://wordpress.org/plugins/'.$slug.'/','package'=>'https://downloads.wordpress.org/plugin/'.$slug.'.'.$target.'.zip')),'no_update'=>array());
set_site_transient('update_plugins',$updates);
$p=WP_MCP_Plugin_Packages::dispatch('wp_request_plugin_update',array('slug'=>$slug,'plugin'=>$key,'installed_version'=>'1.0.0','target_version'=>$target));
pkg_assert(get_plugins()[$key]['Version']==='1.0.0'&&$fetches===1,'Update proposal does not change installed version');
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_plugins_cache(false);$installed=get_plugins();
pkg_assert($r['state']==='applied'&&($installed[$key]['Version']??null)==='1.1.0'&&!is_plugin_active($key)&&$fetches===2,'Native approved update verifies target version: '.wp_json_encode($r));
pkg_assert($r['result']['official_sha256_verified']===true,'Official manifest checked before update');
$checkpoint=$r['result']['undo_checkpoint'];
pkg_assert(WP_MCP_Package_Recovery::host_journal()===null,'No interrupted restore journal before restoration');
$state=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'plugin','slug'=>$slug));
$p=WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$checkpoint,'expected_sha256'=>$state['sha256']));
pkg_assert(get_plugins()[$key]['Version']==='1.1.0','Package restore is staged, not applied');
$r=$review->invoke(null,$p['proposal_id'],'approve');
pkg_assert(WP_MCP_Package_Recovery::host_journal()===null,'Successful restore finalizes durable journal');
wp_clean_plugins_cache(false);pkg_assert($r['state']==='applied'&&get_plugins()[$key]['Version']==='1.0.0'&&!is_plugin_active($key),'Whole plugin file rollback to original version: '.wp_json_encode($r));
// Separate inactive theme fixture: verify deleted and changed files are restored
// and files added after backup are removed.
$theme_slug='mcp-ci-recovery-theme';$theme_path=get_theme_root().'/'.$theme_slug;
if(file_exists($theme_path))throw new RuntimeException('Theme fixture exists.');
mkdir($theme_path,0755);mkdir($theme_path.'/assets',0755);
file_put_contents($theme_path.'/style.css',"/*\nTheme Name: MCP Recovery Theme\nVersion: 1.0.0\n*/\n");
file_put_contents($theme_path.'/index.php',"<?php /* original theme index */");
file_put_contents($theme_path.'/assets/old.txt','original bytes');
wp_clean_themes_cache(true);
$theme_checkpoint=WP_MCP_Package_Recovery::dispatch('wp_create_package_checkpoint',array('kind'=>'theme','slug'=>$theme_slug));
file_put_contents($theme_path.'/index.php',"<?php /* changed theme index */");
unlink($theme_path.'/assets/old.txt');file_put_contents($theme_path.'/assets/new.txt','new bytes');
$state=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'theme','slug'=>$theme_slug));
$stale=false;try{WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$theme_checkpoint['checkpoint_id'],'expected_sha256'=>$theme_checkpoint['sha256']));}catch(Exception $e){$stale=true;}
pkg_assert($stale,'Stale package fingerprint rejected');
$proposal=WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$theme_checkpoint['checkpoint_id'],'expected_sha256'=>$state['sha256']));
$r=$review->invoke(null,$proposal['proposal_id'],'approve');
pkg_assert($r['state']==='applied'&&file_get_contents($theme_path.'/index.php')==="<?php /* original theme index */"&&file_get_contents($theme_path.'/assets/old.txt')==='original bytes'&&!file_exists($theme_path.'/assets/new.txt'),'Whole theme file rollback restores changed/deleted files and removes new files: '.wp_json_encode($r));
$after=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'theme','slug'=>$theme_slug));
pkg_assert($after['sha256']===$theme_checkpoint['sha256'],'Restored theme tree matches exact checkpoint fingerprint');
$protected=false;try{WP_MCP_Package_Recovery::dispatch('wp_create_package_checkpoint',array('kind'=>'plugin','slug'=>'wordpress-mcp'));}catch(Exception $e){$protected=true;}
pkg_assert($protected,'MCP executable self-restore blocked');
require_once ABSPATH.'wp-admin/includes/file.php';
WP_Filesystem();global $wp_filesystem;$wp_filesystem->delete($theme_path,true);wp_clean_themes_cache(true);
// Native theme package install and update through the real Upgrader.
$official_theme='mcp-ci-official-theme';$theme_version='1.0.0';$theme_fetches=0;
$theme_api=function($pre,$action,$args)use($official_theme,&$theme_version){
    if($action!=='theme_information'||($args->slug??null)!==$official_theme)return $pre;
    return (object)array('slug'=>$official_theme,'name'=>'MCP Official Theme Fixture','version'=>$theme_version,'requires'=>'6.2','requires_php'=>'7.4','download_link'=>'https://downloads.wordpress.org/theme/'.$official_theme.'.'.$theme_version.'.zip');
};
$theme_download=function($reply,$package)use($official_theme,&$theme_version,&$theme_fetches){
    if($package!=='https://downloads.wordpress.org/theme/'.$official_theme.'.'.$theme_version.'.zip')return $reply;
    $theme_fetches++;$tmp=wp_tempnam($official_theme.'.zip');$zip=new ZipArchive();
    if(!$tmp||$zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Theme fixture ZIP failed.');
    $zip->addFromString($official_theme.'/style.css',"/*\nTheme Name: MCP Official Theme Fixture\nVersion: ".$theme_version."\n*/\n");
    $zip->addFromString($official_theme.'/index.php',"<?php /* fixture theme */");
    $zip->close();return $tmp;
};
add_filter('themes_api',$theme_api,10,3);add_filter('upgrader_pre_download',$theme_download,10,2);
$initial=WP_MCP_Theme_Packages::dispatch('wp_get_active_theme_state',array());
$p=WP_MCP_Theme_Packages::dispatch('wp_request_theme_install',array('slug'=>$official_theme,'expected_version'=>$theme_version));
pkg_assert(!wp_get_theme($official_theme)->exists()&&$theme_fetches===0,'Theme install proposal has no file effect');
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_themes_cache(true);
pkg_assert($r['state']==='applied'&&wp_get_theme($official_theme)->get('Version')==='1.0.0'&&get_stylesheet()===$initial['stylesheet']&&$theme_fetches===1,'Native approved theme install without activation: '.wp_json_encode($r));
$theme_version='1.1.0';
set_site_transient('update_themes',(object)array('last_checked'=>time(),'checked'=>array($official_theme=>'1.0.0'),'response'=>array($official_theme=>array('theme'=>$official_theme,'new_version'=>$theme_version,'url'=>'https://wordpress.org/themes/'.$official_theme.'/','package'=>'https://downloads.wordpress.org/theme/'.$official_theme.'.'.$theme_version.'.zip')),'no_update'=>array()));
$p=WP_MCP_Theme_Packages::dispatch('wp_request_theme_update',array('slug'=>$official_theme,'installed_version'=>'1.0.0','target_version'=>$theme_version));
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_themes_cache(true);
pkg_assert($r['state']==='applied'&&wp_get_theme($official_theme)->get('Version')==='1.1.0'&&!empty($r['result']['undo_checkpoint'])&&$theme_fetches===2,'Native theme update with mandatory checkpoint: '.wp_json_encode($r));
$theme_checkpoint=$r['result']['undo_checkpoint'];
$state=WP_MCP_Theme_Packages::dispatch('wp_get_active_theme_state',array());
$p=WP_MCP_Theme_Packages::dispatch('wp_request_theme_switch',array('slug'=>$official_theme,'expected_sha256'=>$state['sha256'],'expected_version'=>'1.1.0'));
pkg_assert(get_stylesheet()===$initial['stylesheet'],'Theme switch remains pending until approved');
$r=$review->invoke(null,$p['proposal_id'],'approve');
pkg_assert($r['state']==='applied'&&get_stylesheet()===$official_theme&&$r['result']['switch_back_slug']===$initial['stylesheet'],'Theme switched and previous theme preserved');
$fingerprint=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'theme','slug'=>$official_theme));
$denied=false;try{WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$theme_checkpoint,'expected_sha256'=>$fingerprint['sha256']));}catch(Exception $e){$denied=true;}
pkg_assert($denied,'Active theme file restoration denied');
$state=WP_MCP_Theme_Packages::dispatch('wp_get_active_theme_state',array());
$p=WP_MCP_Theme_Packages::dispatch('wp_request_theme_switch',array('slug'=>$initial['stylesheet'],'expected_sha256'=>$state['sha256'],'expected_version'=>$initial['version']));
$r=$review->invoke(null,$p['proposal_id'],'approve');
pkg_assert($r['state']==='applied'&&get_stylesheet()===$initial['stylesheet'],'Approved switch back to previous theme');
$p=WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$theme_checkpoint,'expected_sha256'=>$fingerprint['sha256']));
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_themes_cache(true);
pkg_assert($r['state']==='applied'&&wp_get_theme($official_theme)->get('Version')==='1.0.0','Updated theme rolled back to exact prior version');
// Simulate process interruption after the first rename. The fixture is inactive,
// all workers are local to this disposable process, and the original stays private.
$crash=bin2hex(random_bytes(16));
$target_dir=realpath(WP_PLUGIN_DIR.'/'.$slug);
$before_crash=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'plugin','slug'=>$slug));
$root_method=new ReflectionMethod('WP_MCP_Package_Recovery','root');$root_method->setAccessible(true);
$private_root=$root_method->invoke(null,false);
$previous=$private_root.'/previous-'.$crash;
$journal=array('id'=>$crash,'kind'=>'plugin','slug'=>$slug,'target'=>$target_dir,'before'=>$before_crash['sha256'],'after'=>str_repeat('f',64),'undo_checkpoint'=>'ci-fixture','created'=>time());
pkg_assert(add_option(WP_MCP_Package_Recovery::JOURNAL,$journal,'',false)&&rename($target_dir,$previous),'Simulated interruption between package moves');
try{
    $blocked=false;
    try{WP_MCP_Package_Recovery::lock(function(){throw new RuntimeException('Unexpected package operation');});}catch(Exception $e){$blocked=strpos($e->getMessage(),'Interrupted package restore')!==false;}
    pkg_assert($blocked,'Persistent journal blocks subsequent package writes');
    if(!defined('WP_MCP_EMERGENCY_STOP'))define('WP_MCP_EMERGENCY_STOP',true);
    $recovered=WP_MCP_Package_Recovery::host_restore_original($crash);
    pkg_assert($recovered['state']==='original_restored'&&is_file($target_dir.'/'.$slug.'.php')&&WP_MCP_Package_Recovery::host_journal()===null,'Host recovery restores original tree after interrupted rename');
    $after_crash=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'plugin','slug'=>$slug));
    pkg_assert($after_crash['sha256']===$before_crash['sha256'],'Recovered original matches exact pre-interruption fingerprint');
}finally{
    if(!is_dir($target_dir)&&is_dir($previous))rename($previous,$target_dir);
    delete_option(WP_MCP_Package_Recovery::JOURNAL);
}
remove_filter('themes_api',$theme_api,10);remove_filter('upgrader_pre_download',$theme_download,10);
$wp_filesystem->delete(get_theme_root().'/'.$official_theme,true);wp_clean_themes_cache(true);
remove_filter('pre_http_request',$manifest_mock,10);
remove_filter('plugins_api',$api,10);remove_filter('upgrader_pre_download',$download,10);
require_once ABSPATH.'wp-admin/includes/file.php';
WP_Filesystem();global $wp_filesystem;$wp_filesystem->delete(WP_PLUGIN_DIR.'/'.$slug,true);
wp_clean_plugins_cache(true);
echo "Native plugin package tests complete with synthetic official metadata and ZIP; no external package downloaded.\n";

$verify_root=sys_get_temp_dir().'/mcp-integrity-'.bin2hex(random_bytes(6));mkdir($verify_root,0700);mkdir($verify_root.'/fixture',0700);
try{
    $file=$verify_root.'/fixture/a.php';file_put_contents($file,'official bytes');
    $manifest=array('a.php'=>array(hash('sha256','official bytes')));
    pkg_assert(WP_MCP_Package_Integrity::verify_tree($verify_root.'/fixture',$verify_root,'fixture',$manifest),'Exact extracted package fixture accepted');
    file_put_contents($file,'altered bytes');
    $blocked=false;try{WP_MCP_Package_Integrity::verify_tree($verify_root.'/fixture',$verify_root,'fixture',$manifest);}catch(Exception $e){$blocked=true;}
    pkg_assert($blocked,'Modified extracted package rejected');
    file_put_contents($file,'official bytes');file_put_contents($verify_root.'/fixture/extra.php','unexpected');
    $blocked=false;try{WP_MCP_Package_Integrity::verify_tree($verify_root.'/fixture',$verify_root,'fixture',$manifest);}catch(Exception $e){$blocked=true;}
    pkg_assert($blocked,'Unexpected executable file rejected before installation');
}finally{foreach(glob($verify_root.'/fixture/*') as $f)unlink($f);rmdir($verify_root.'/fixture');rmdir($verify_root);}
