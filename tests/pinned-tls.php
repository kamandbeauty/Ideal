<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
function pin_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$pin=getenv('MCP_FIXTURE_PIN');
pin_assert($pin==='93.184.216.34','First resolver answer points at isolated local fixture address');
pin_assert(gethostbyname('mcp-rebind.test')==='127.0.0.1','Resolver has switched to the private fixture address');
$download=new ReflectionMethod('WP_MCP_File_Transfer','pinned_download');$download->setAccessible(true);
$bytes=$download->invoke(null,'https://mcp-rebind.test/image',$pin);
pin_assert($bytes==='PUBLIC-PIN','TLS connection remained on original validated address despite resolver change');
foreach(array('https://mcp-rebind.test/redirect','https://mcp-rebind.test/large','https://mcp-wrong.test/image') as $url){
    $denied=false;try{$download->invoke(null,$url,$pin);}catch(Throwable $e){$denied=true;}
    pin_assert($denied,'Redirect, oversized response or wrong TLS hostname rejected');
}
define('WP_MCP_ALLOWED_IMAGE_HOSTS',array('mcp-rebind.test'));
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$denied=false;try{WP_MCP_File_Transfer::dispatch('wp_import_image_url',array('url'=>'https://mcp-rebind.test/image','alt'=>'fixture'));}catch(Throwable $e){$denied=$e->getMessage()==='Private or reserved image destination denied.';}
pin_assert($denied,'New request rejects private DNS result before any connection');
