<?php
/** A short, local optional video never replaces a food photo. */
if (!defined('ABSPATH')) { exit; }

function srm_food_video_meta_allowed($metadata) {
    return is_array($metadata) && ($metadata['fileformat']??'')==='mp4'
        && in_array($metadata['mime_type']??'',array('video/mp4','video/quicktime'),true)
        && ($metadata['length']??0)>0 && $metadata['length']<=20
        && ($metadata['width']??0)>0 && $metadata['width']<=1920
        && ($metadata['height']??0)>0 && $metadata['height']<=1920;
}

function srm_validate_food_video_upload() {
    if (!isset($_FILES['food_video'])) { return true; }
    $f=$_FILES['food_video'];
    if (!is_array($f)) { return false; }
    if (($f['error']??null)===UPLOAD_ERR_NO_FILE) { return true; }
    if (!isset($f['name'],$f['tmp_name'],$f['size'],$f['error'])
        || !is_string($f['name']) || !is_string($f['tmp_name']) || !is_int($f['size'])
        || $f['error']!==UPLOAD_ERR_OK || $f['size']<1 || $f['size']>5*1024*1024
        || !preg_match('/\.mp4$/iD',$f['name']) || !is_uploaded_file($f['tmp_name'])) { return false; }
    require_once ABSPATH.'wp-admin/includes/media.php';
    return srm_food_video_meta_allowed(wp_read_video_metadata($f['tmp_name']));
}

function srm_upload_food_video($food,$uid) {
    if (!isset($_FILES['food_video']) || ($_FILES['food_video']['error']??null)===UPLOAD_ERR_NO_FILE) { return 0; }
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/media.php';
    require_once ABSPATH.'wp-admin/includes/image.php';
    return media_handle_upload('food_video',$food,array('post_author'=>$uid),array('test_form'=>false,'mimes'=>array('mp4'=>'video/mp4')));
}

function srm_food_video_url($food) {
    $id=(int)get_post_meta($food->ID,'_srm_video',true);
    if (!$id) { return ''; }
    $attachment=get_post($id);
    if (!$attachment || $attachment->post_type!=='attachment' || $attachment->post_status!=='inherit'
        || (int)$attachment->post_parent!==(int)$food->ID || (int)$attachment->post_author!==(int)$food->post_author
        || get_post_mime_type($id)!=='video/mp4') { return ''; }
    return wp_get_attachment_url($id)?:'';
}
