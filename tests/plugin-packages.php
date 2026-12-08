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
add_filter('plugins_api',$api,10,3);add_filter('upgrader_pre_download',$download,10,2);
$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);
$info=WP_MCP_Plugin_Packages::dispatch('wp_plugin_directory_info',array('slug'=>$slug));
pkg_assert($info['version']==='1.0.0'&&$fetches===0,'Official directory metadata fixture');
$p=WP_MCP_Plugin_Packages::dispatch('wp_request_plugin_install',array('slug'=>$slug,'expected_version'=>'1.0.0'));
pkg_assert($p['state']==='pending'&&!file_exists(WP_PLUGIN_DIR.'/'.$slug)&&$fetches===0,'Install proposal does not write or download');
$r=$review->invoke(null,$p['proposal_id'],'approve');
wp_clean_plugins_cache(false);$installed=get_plugins();
pkg_assert($r['state']==='applied'&&($installed[$key]['Version']??null)==='1.0.0'&&!is_plugin_active($key)&&$fetches===1,'Native approved install succeeds without activation: '.wp_json_encode($r));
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
$checkpoint=$r['result']['undo_checkpoint'];
$state=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'plugin','slug'=>$slug));
$p=WP_MCP_Package_Recovery::dispatch('wp_request_package_restore',array('checkpoint_id'=>$checkpoint,'expected_sha256'=>$state['sha256']));
pkg_assert(get_plugins()[$key]['Version']==='1.1.0','Package restore is staged, not applied');
$r=$review->invoke(null,$p['proposal_id'],'approve');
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
remove_filter('plugins_api',$api,10);remove_filter('upgrader_pre_download',$download,10);
require_once ABSPATH.'wp-admin/includes/file.php';
WP_Filesystem();global $wp_filesystem;$wp_filesystem->delete(WP_PLUGIN_DIR.'/'.$slug,true);
wp_clean_plugins_cache(true);
echo "Native plugin package tests complete with synthetic official metadata and ZIP; no external package downloaded.\n";
