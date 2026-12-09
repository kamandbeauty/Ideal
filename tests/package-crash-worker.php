<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
$dir=getenv('MCP_CRASH_FIXTURE_DIR');
if(!$dir||!is_dir($dir))throw new RuntimeException('Missing private fixture directory.');
$admin=get_user_by('login','mcp-ci');wp_set_current_user($admin->ID);
$slug='mcp-crash-fixture';$target=WP_PLUGIN_DIR.'/'.$slug;
if(file_exists($target)||!mkdir($target,0700))throw new RuntimeException('Fixture already exists.');
file_put_contents($target.'/'.$slug.'.php',"<?php\n/* Plugin Name: MCP crash fixture\nVersion: 1.0.0 */\n");
$rootMethod=new ReflectionMethod('WP_MCP_Package_Recovery','root');$rootMethod->setAccessible(true);
$root=$rootMethod->invoke(null,true);
$before=WP_MCP_Package_Recovery::dispatch('wp_get_package_fingerprint',array('kind'=>'plugin','slug'=>$slug))['sha256'];
$temp=WP_MCP_Temp::create();file_put_contents($temp,'private abandoned fixture');
touch(dirname($temp),time()-2*DAY_IN_SECONDS);
WP_MCP_Package_Recovery::lock(function()use($root,$target,$slug,$before,$temp,$dir){
    $id=bin2hex(random_bytes(16));$journal=array('id'=>$id,'kind'=>'plugin','slug'=>$slug,'target'=>$target,'before'=>$before,'after'=>str_repeat('f',64),'undo_checkpoint'=>'ci-fixture','created'=>time());
    if(!add_option(WP_MCP_Package_Recovery::JOURNAL,$journal,'',false)||!rename($target,$root.'/previous-'.$id))throw new RuntimeException('Fixture interruption failed.');
    file_put_contents($dir.'/ready.tmp',wp_json_encode(array('id'=>$id,'before'=>$before,'temp'=>$temp,'pid'=>getmypid())));
    rename($dir.'/ready.tmp',$dir.'/ready');
    // External SIGKILL will bypass the ordinary finally handlers.
    sleep(120);
    throw new RuntimeException('Crash fixture not terminated.');
});
