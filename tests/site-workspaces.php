<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function workspace_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
function ws($n,$a=array()){return WP_MCP_Theme_Workspace::dispatch($n,$a);}
function ws_denied($n,$a,$msg){$blocked=false;try{ws($n,$a);}catch(Exception $e){$blocked=true;}workspace_assert($blocked,$msg);}
$original=get_stylesheet();$root=get_stylesheet_directory();$source_css=hash_file('sha256',$root.'/style.css');
$draft=ws('wp_theme_workspace_create',array('mode'=>'classic','slug'=>'mcp-ci-classic','name'=>'CI Classic Theme'));$id=$draft['workspace_id'];
workspace_assert($draft['files']>=5&&!wp_get_theme('mcp-ci-classic')->exists(),'Classic theme created in private storage only');
$css=ws('wp_theme_workspace_read',array('workspace_id'=>$id,'path'=>'style.css'));
$changed=ws('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'style.css','content'=>$css['content']."\nbody{color:#167d9a;}","expected_sha256"=>$css['sha256']));
workspace_assert($changed['sha256']!==$css['sha256']&&strpos(ws('wp_theme_workspace_read',array('workspace_id'=>$id,'path'=>'style.css'))['content'],'#167d9a')!==false,'Workspace CSS edit verified');
ws_denied('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'style.css','content'=>'stale','expected_sha256'=>$css['sha256']),'Stale file edit rejected');
ws_denied('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'../outside.php','content'=>'bad'),'Path traversal rejected');
ws_denied('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'theme.json','content'=>'bad JSON'),'Invalid theme JSON rejected');
$new=ws('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'inc/test.php','content'=>'<?php update_option("mcp_ci_php_executed",true);'));
workspace_assert(get_option('mcp_ci_php_executed',false)===false,'Workspace PHP stored but never executed');
ws('wp_theme_workspace_delete_file',array('workspace_id'=>$id,'path'=>'inc/test.php','expected_sha256'=>$new['sha256']));
$search=ws('wp_theme_workspace_search',array('workspace_id'=>$id,'query'=>'#167d9a'));
workspace_assert(count($search['matches'])===1&&$search['matches'][0]['path']==='style.css','Literal source search returns correct file and line');
$new=ws('wp_theme_workspace_write',array('workspace_id'=>$id,'path'=>'assets/test.css','content'=>'.test{display:block;}'));
$renamed=ws('wp_theme_workspace_rename_file',array('workspace_id'=>$id,'path'=>'assets/test.css','new_path'=>'assets/renamed.css','expected_sha256'=>$new['sha256']));
workspace_assert($renamed['sha256']===$new['sha256']&&$renamed['references_not_rewritten'],'File rename preserves bytes and reports references');
ws_denied('wp_theme_workspace_read',array('workspace_id'=>$id,'path'=>'assets/test.css'),'Old file path no longer exists');
$record=get_option('wp_mcp_theme_workspace_'.$id);$temp=tempnam(sys_get_temp_dir(),'mcp-theme-');
WP_MCP_Theme_Workspace::package($record,$temp);
$zip=new ZipArchive();workspace_assert($zip->open($temp)===true&&$zip->locateName('mcp-ci-classic/index.php')!==false&&$zip->locateName('mcp-ci-classic/inc/test.php')===false,'ZIP contains valid draft entries and excludes deleted file');$zip->close();unlink($temp);
workspace_assert(get_stylesheet()===$original&&hash_file('sha256',$root.'/style.css')===$source_css,'Active theme unchanged');
ws('wp_theme_workspace_discard',array('workspace_id'=>$id));
workspace_assert(!get_option('wp_mcp_theme_workspace_'.$id),'Workspace discarded without live change');
// Native ChatGPT file schema plus actual image bytes, using mocked HTTPS.
$tools=array_column(WordPress_MCP_Bridge::registered_tools(),null,'name');
$tool=$tools['wp_import_chatgpt_image'];$file=$tool['inputSchema']['properties']['file'];
workspace_assert($tool['_meta']['openai/fileParams']===array('file')&&$file['required']===array('download_url','file_id')&&count($file['properties'])===4,'ChatGPT official four-field file descriptor');
$im=imagecreatetruecolor(24,24);ob_start();imagepng($im);$png=ob_get_clean();imagedestroy($im);
$fetches=0;$mock=function($pre,$args,$url)use($png,&$fetches){$fetches++;if(strpos($url,'https://files.oaiusercontent.com/')!==0)throw new RuntimeException('Unexpected fetch');return array('headers'=>array('content-type'=>'image/png'),'body'=>$png,'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array(),'filename'=>null);};
add_filter('pre_http_request',$mock,10,3);
$args=array('file'=>array('download_url'=>'https://files.oaiusercontent.com/ci-fixture?temporary=do-not-log','file_id'=>'file_ci_fixture','file_name'=>'sample.png'),'alt'=>'CI image transfer');
$import=WP_MCP_File_Transfer::dispatch('wp_import_chatgpt_image',$args);
$id=$import['attachment']['id'];workspace_assert(wp_attachment_is_image($id)&&get_post_meta($id,'_wp_attachment_image_alt',true)==='CI image transfer'&&$import['sha256']===hash('sha256',$png)&&$fetches===1,'Actual image bytes imported into native library');
workspace_assert(strpos(wp_json_encode($import),'do-not-log')===false,'Signed download URL not returned');
$draft=ws('wp_theme_workspace_create',array('mode'=>'classic','slug'=>'mcp-ci-media','name'=>'CI Media Theme'));
$asset=ws('wp_theme_workspace_add_image',array('workspace_id'=>$draft['workspace_id'],'path'=>'assets/sample.png','attachment_id'=>$id));
workspace_assert($asset['sha256']===hash_file('sha256',get_attached_file($id))&&!$asset['live_theme_changed'],'Native media copied into inert theme asset');
ws_denied('wp_theme_workspace_add_image',array('workspace_id'=>$draft['workspace_id'],'path'=>'assets/sample.jpg','attachment_id'=>$id),'Mismatched image extension denied');
ws('wp_theme_workspace_discard',array('workspace_id'=>$draft['workspace_id']));

$bad=$args;$bad['file']['download_url']='https://127.0.0.1/secret';
$blocked=false;try{WP_MCP_File_Transfer::dispatch('wp_import_chatgpt_image',$bad);}catch(Exception $e){$blocked=true;}
workspace_assert($blocked&&$fetches===1,'Private host rejected without download');
foreach(array(
    'http://files.oaiusercontent.com/sample.png',
    'https://files.oaiusercontent.com.evil.example/sample.png',
    'https://files.oaiusercontent.com@evil.example/sample.png',
    'https://user:pass@files.oaiusercontent.com/sample.png',
    'https://files.oaiusercontent.com:8443/sample.png',
    'https://files.oaiusercontent.com/sample.png#fragment',
    'https://[::1]/sample.png'
) as $unsafe){
    $bad=$args;$bad['file']['download_url']=$unsafe;$blocked=false;
    try{WP_MCP_File_Transfer::dispatch('wp_import_chatgpt_image',$bad);}catch(Exception $e){$blocked=true;}
    workspace_assert($blocked&&$fetches===1,'Ambiguous or nonallowlisted image URL denied before HTTP');
}
$redirect_seen=false;
$redirect_mock=function($pre,$http_args,$url)use(&$redirect_seen){
    $redirect_seen=($http_args['redirection']??null)===0&&($http_args['sslverify']??null)===true;
    return array('headers'=>array('location'=>'https://127.0.0.1/secret'),'body'=>'','response'=>array('code'=>302,'message'=>'Found'),'cookies'=>array(),'filename'=>null);
};
add_filter('pre_http_request',$redirect_mock,20,3);
$blocked=false;
try{WP_MCP_File_Transfer::dispatch('wp_import_chatgpt_image',$args);}catch(Exception $e){$blocked=true;}
remove_filter('pre_http_request',$redirect_mock,20);
workspace_assert($blocked&&$redirect_seen,'Redirect response rejected and TLS verification requested');

remove_filter('pre_http_request',$mock,10);wp_delete_attachment($id,true);
echo "Single-site theme and file tests complete.\n";
