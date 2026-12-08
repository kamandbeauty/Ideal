<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function opt_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$status=WP_MCP_Image_Optimization::dispatch('wp_image_optimization_status',array());opt_assert($status['webp_encoder'],'Native WebP encoder available');
$im=imagecreatetruecolor(800,600);
for($i=0;$i<800;$i++){ $color=imagecolorallocate($im,$i%256,($i*3)%256,($i*7)%256);imageline($im,$i,0,$i,599,$color); }
ob_start();imagepng($im,null,0);$bytes=ob_get_clean();imagedestroy($im);
$original=WP_MCP_Store_Tools::dispatch('wp_upload_image',array('filename'=>'mcp-ci-opt.png','base64'=>base64_encode($bytes),'alt'=>'تصویر آزمایشی'));
$id=$original['id'];$info=WP_MCP_Image_Optimization::dispatch('wp_get_image_optimization_info',array('id'=>$id));
$r=WP_MCP_Image_Optimization::dispatch('wp_create_webp_copies',array('images'=>array(array('id'=>$id,'expected_sha256'=>$info['sha256'])),'quality'=>80,'max_width'=>400));
$item=$r['items'][0];
opt_assert($item['state']==='created'&&get_post_mime_type($item['attachment_id'])==='image/webp'&&$item['saved_bytes']>0,'Real optimized WebP attachment created: '.wp_json_encode($item));
opt_assert(hash_file('sha256',get_attached_file($id))===$info['sha256']&&get_post_meta($item['attachment_id'],'_wp_attachment_image_alt',true)==='تصویر آزمایشی','Source bytes and Persian ALT preserved');
$stale=WP_MCP_Image_Optimization::dispatch('wp_create_webp_copies',array('images'=>array(array('id'=>$id,'expected_sha256'=>str_repeat('0',64)))));
opt_assert($stale['items'][0]['state']==='failed_or_uncertain','Stale source hash rejected');
wp_delete_attachment($item['attachment_id'],true);wp_delete_attachment($id,true);
