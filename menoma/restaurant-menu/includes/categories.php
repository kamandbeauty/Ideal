<?php
if (!defined('ABSPATH')) { exit; }
function srm_category_name($name) {
    $name=trim(sanitize_text_field($name));
    if(strlen($name)>240) {return '';}
    $name=preg_replace('/\s+/u',' ',$name);
    return is_string($name)?$name:'';
}
function srm_group_foods($foods) {
    $groups=array();
    foreach($foods as $food){
        $name=srm_category_name((string)get_post_meta($food->ID,'_srm_category',true));
        $groups[$name!==''?$name:'سایر غذاها'][]=$food;
    }
    return $groups;
}
