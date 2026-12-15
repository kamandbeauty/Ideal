<?php
/** Restaurant-specific presentation settings; existing tenant access is required. */
if (!defined('ABSPATH')) { exit; }
function srm_menu_templates() {
    return array('classic'=>'مینیمال فهرستی','grid'=>'تصویری دو ستونه','cafe'=>'کافه با رنگ‌های گرم','dark'=>'تیره مدرن');
}
function srm_design_values($raw) {
    $raw=is_array($raw)?$raw:array();
    $theme=$raw['theme']??''; $color=$raw['accent']??'';
    $theme=is_string($theme)&&isset(srm_menu_templates()[$theme])?$theme:'classic';
    $default=array('classic'=>'#176849','grid'=>'#6941c6','cafe'=>'#86542d','dark'=>'#e6b95d');
    $color=is_string($color)&&preg_match('/^#[0-9a-fA-F]{6}$/D',$color)?strtolower($color):$default[$theme];
    $logo=$raw['logo']??0;
    return array('theme'=>$theme,'accent'=>$color,'logo'=>is_scalar($logo)?absint($logo):0);
}
function srm_design_ink($color) {
    if (!is_string($color)||!preg_match('/^#[0-9a-f]{6}$/iD',$color)) { $color='#176849'; }
    $rgb=array_map(function($v){$v=hexdec($v)/255;return $v<=0.04045?$v/12.92:pow(($v+0.055)/1.055,2.4);},str_split(substr($color,1),2));
    $l=0.2126*$rgb[0]+0.7152*$rgb[1]+0.0722*$rgb[2];
    return $l>0.179?'#000000':'#ffffff';
}
function srm_design($rid) { return srm_design_values(get_post_meta($rid,'_srm_design',true)); }
function srm_design_logo($rid,$design) {
    $id=$design['logo'];
    if (!$id || get_post_type($id)!=='attachment' || !wp_attachment_is_image($id) || (int)get_post_field('post_parent',$id)!==(int)$rid) { return ''; }
    return wp_get_attachment_image_url($id,'medium')?:'';
}
function srm_save_design() {
    $rid=srm_require_tenant(); $old=srm_design($rid);
    $theme=srm_text('theme');$accent=srm_text('accent');
    if (!isset(srm_menu_templates()[$theme]) || ($accent!==''&&!preg_match('/^#[0-9a-f]{6}$/iD',$accent))) { srm_go('invalid',$rid); }
    $logo=srm_text('reset_logo')==='1'?0:$old['logo'];
    $upload=srm_upload_food_image($rid,'menu_logo');
    if (is_wp_error($upload)) { srm_go('design_image_failed',$rid); }
    if ($upload) { $logo=$upload; }
    $settings=srm_design_values(array('theme'=>$theme,'accent'=>$accent,'logo'=>$logo));
    update_post_meta($rid,'_srm_design',$settings);
    srm_go('saved',$rid);
}
add_action('admin_post_srm_save_design','srm_save_design');
function srm_design_panel($rid) {
    $d=srm_design($rid); $logo=srm_design_logo($rid,$d);
    echo '<details class="srm-design-panel"><summary>ظاهر و شخصی‌سازی منو</summary>';
    srm_tenant_form_start('srm_save_design',$rid,true);
    echo '<p><label>قالب منو <select name="theme">';
    foreach(srm_menu_templates() as $key=>$name) { echo '<option value="'.esc_attr($key).'" '.selected($d['theme'],$key,false).'>'.esc_html($name).'</option>'; }
    echo '</select></label></p><p><label>رنگ اصلی (کد هگز، خالی = رنگ پیش‌فرض قالب) <input name="accent" dir="ltr" maxlength="7" pattern="#[0-9a-fA-F]{6}" value="'.esc_attr($d['accent']).'"></label></p>';
    if ($logo) { echo '<p><img width="80" height="80" style="object-fit:contain;background:#fff" src="'.esc_url($logo).'" alt="لوگوی فعلی"></p>'; }
    echo '<p><label>لوگوی رستوران <input name="menu_logo" type="file" accept="image/jpeg,image/png,image/webp"></label></p><p><label><input name="reset_logo" type="checkbox" value="1"> حذف لوگو</label></p><button type="submit">ذخیره ظاهر منو</button></form><p><a href="'.esc_url(srm_public_url($rid)).'" target="_blank" rel="noopener">مشاهده نتیجه در منوی عمومی</a></p></details>';
}
