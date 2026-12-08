<?php
if (!defined('ABSPATH')) exit;
/** Narrow native builder support: safe editable widgets/blocks, draft first. */
final class WP_MCP_Builders {
    public static function definitions(){
        $id=array('type'=>'integer','minimum'=>1);$txt=array('type'=>'string','maxLength'=>12000);
        $item=array('type'=>'object','additionalProperties'=>false,'properties'=>array(
            'kind'=>array('type'=>'string','enum'=>array('heading','paragraph','image','button','spacer','divider')),
            'text'=>$txt,'level'=>array('type'=>'integer','enum'=>array(2,3,4)),
            'image_id'=>$id,'alt'=>array('type'=>'string','maxLength'=>500),'target_id'=>$id,'height'=>array('type'=>'integer','minimum'=>8,'maximum'=>120)
        ),'required'=>array('kind'));
        $props=array('title'=>array('type'=>'string','maxLength'=>200),'items'=>array('type'=>'array','minItems'=>1,'maxItems'=>60,'items'=>$item));
        $out=array(
            array('wp_builder_status','Identify supported native page builders and theme types.',array('type'=>'object'),true),
            array('wp_create_gutenberg_page','Create draft editable Gutenberg page with native core blocks.',array('type'=>'object','properties'=>$props,'required'=>array('title','items')),false),
            array('wp_get_page_builder','Inspect a page builder type and bounded native layout information.',array('type'=>'object','properties'=>array('id'=>$id),'required'=>array('id')),true)
        );
        if(did_action('elementor/loaded')&&class_exists('\Elementor\Plugin')){
            $out[]=array('wp_create_elementor_page','Create draft Elementor page using native editable widgets, not HTML widget.',array('type'=>'object','properties'=>$props,'required'=>array('title','items')),false);
            $out[]=array('wp_list_elementor_widgets','List registered Elementor widget names and titles.',array('type'=>'object'),true);
        }
        return $out;
    }
    public static function find($n){foreach(self::definitions() as $d)if($d[0]===$n)return $d;return null;}
    private static function cap($c,$id=null){if(!($id===null?current_user_can($c):current_user_can($c,$id)))throw new Exception('Permission denied.');}
    private static function page($id){$p=get_post($id);if(!$p||$p->post_type!=='page')throw new Exception('Page required.');self::cap('edit_post',$id);return $p;}
    private static function img($i){
        $id=(int)($i['image_id']??0);$p=get_post($id);
        if(!$p||$p->post_type!=='attachment'||!wp_attachment_is_image($id))throw new Exception('Invalid image ID.');
        self::cap('read_post',$id);if($p->post_parent)self::cap('read_post',$p->post_parent);
        $alt=sanitize_text_field($i['alt']??get_post_meta($id,'_wp_attachment_image_alt',true));
        if($alt==='')throw new Exception('Image ALT required.');
        return array('id'=>$id,'url'=>wp_get_attachment_url($id),'alt'=>$alt);
    }
    private static function url($i){
        $p=get_post((int)($i['target_id']??0));
        if(!$p||!is_post_publicly_viewable($p)||$p->post_status!=='publish'||$p->post_password!=='')throw new Exception('Public target required.');
        return get_permalink($p);
    }
    private static function block($name,$attrs,$html,$children=array(),$parts=null){
        return array('blockName'=>'core/'.$name,'attrs'=>$attrs,'innerBlocks'=>$children,'innerHTML'=>$html,'innerContent'=>$parts??array($html));
    }
    private static function gutenberg($items){
        $blocks=array();
        foreach($items as $i){
            $t=esc_html($i['text']??'');$level=(int)($i['level']??2);
            switch($i['kind']){
                case 'heading':$blocks[]=self::block('heading',array('level'=>$level),'<h'.$level.' class="wp-block-heading">'.$t.'</h'.$level.'>');break;
                case 'paragraph':$blocks[]=self::block('paragraph',array(),'<p>'.$t.'</p>');break;
                case 'image':$m=self::img($i);$blocks[]=self::block('image',array('id'=>$m['id'],'sizeSlug'=>'full','linkDestination'=>'none'),'<figure class="wp-block-image size-full"><img src="'.esc_url($m['url']).'" alt="'.esc_attr($m['alt']).'" class="wp-image-'.$m['id'].'"/></figure>');break;
                case 'button':$b=self::block('button',array(),'<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="'.esc_url(self::url($i)).'">'.$t.'</a></div>');$blocks[]=self::block('buttons',array(),'<div class="wp-block-buttons"></div>',array($b),array('<div class="wp-block-buttons">',null,'</div>'));break;
                case 'spacer':$h=(int)($i['height']??24).'px';$blocks[]=self::block('spacer',array('height'=>$h),'<div style="height:'.$h.'" aria-hidden="true" class="wp-block-spacer"></div>');break;
                case 'divider':$blocks[]=self::block('separator',array(),'<hr class="wp-block-separator has-alpha-channel-opacity"/>');break;
            }
        }
        return serialize_blocks($blocks);
    }
    private static function uid(){return substr(str_replace('-','',wp_generate_uuid4()),0,8);}
    private static function elementor($items){
        $widgets=array();
        foreach($items as $i){
            $t=sanitize_text_field($i['text']??'');$settings=array();$type='';
            switch($i['kind']){
                case 'heading':$type='heading';$settings=array('title'=>$t,'header_size'=>'h'.(int)($i['level']??2));break;
                case 'paragraph':$type='text-editor';$settings=array('editor'=>'<p>'.esc_html($i['text']??'').'</p>');break;
                case 'image':$type='image';$m=self::img($i);if(get_post_meta($m['id'],'_wp_attachment_image_alt',true)!==$m['alt'])throw new Exception('Set media ALT via wp_update_image first.');$settings=array('image'=>array('id'=>$m['id'],'url'=>$m['url']),'image_size'=>'large');break;
                case 'button':$type='button';$settings=array('text'=>$t,'link'=>array('url'=>self::url($i),'is_external'=>'','nofollow'=>''));break;
                case 'spacer':$type='spacer';$settings=array('space'=>array('unit'=>'px','size'=>(int)($i['height']??24),'sizes'=>array()));break;
                case 'divider':$type='divider';break;
            }
            if(!\Elementor\Plugin::$instance->widgets_manager->get_widget_types($type))throw new Exception('Widget not installed: '.$type);
            $widgets[]=array('id'=>self::uid(),'elType'=>'widget','widgetType'=>$type,'settings'=>$settings?: (object)array(),'elements'=>array(),'isInner'=>false);
        }
        return array(array('id'=>self::uid(),'elType'=>'section','settings'=>array('layout'=>'boxed'),'isInner'=>false,'elements'=>array(array('id'=>self::uid(),'elType'=>'column','settings'=>array('_column_size'=>100),'isInner'=>false,'elements'=>$widgets))));
    }
    public static function dispatch($n,$a){
        self::cap('edit_pages');
        if($n==='wp_builder_status')return array('gutenberg'=>function_exists('serialize_blocks'),'elementor'=>defined('ELEMENTOR_VERSION')?ELEMENTOR_VERSION:null,'elementor_pro'=>defined('ELEMENTOR_PRO_VERSION')?ELEMENTOR_PRO_VERSION:null,'block_theme'=>function_exists('wp_is_block_theme')&&wp_is_block_theme(),'theme'=>wp_get_theme()->get('Name'),'supported_writes'=>array('native_gutenberg_draft','native_elementor_draft_when_available'),'other_builders'=>'not_supported');
        if($n==='wp_list_elementor_widgets'){
            $rows=array();foreach(\Elementor\Plugin::$instance->widgets_manager->get_widget_types() as $k=>$w)$rows[]=array('name'=>$k,'title'=>$w->get_title());return $rows;
        }
        if($n==='wp_get_page_builder'){
            $p=self::page($a['id']);$raw=get_post_meta($p->ID,'_elementor_data',true);
            if(is_string($raw)&&$raw!=='')return array('id'=>$p->ID,'builder'=>'elementor','layout_bytes'=>strlen($raw),'layout_sha256'=>hash('sha256',$raw),'elements'=>strlen($raw)<=150000?json_decode($raw,true):null);
            return array('id'=>$p->ID,'builder'=>has_blocks($p)?'gutenberg':'classic_or_other','blocks'=>strlen($p->post_content)<=150000?parse_blocks($p->post_content):null);
        }
        $title=sanitize_text_field($a['title']);if(!$title)throw new Exception('Title required.');
        $elementor=$n==='wp_create_elementor_page';
        $data=$elementor?self::elementor($a['items']):self::gutenberg($a['items']);
        $id=wp_insert_post(wp_slash(array('post_type'=>'page','post_status'=>'draft','post_title'=>$title,'post_content'=>$elementor?'':$data,'post_author'=>get_current_user_id())),true);
        if(is_wp_error($id))throw new Exception($id->get_error_message());
        if($elementor){
            try{
                $doc=\Elementor\Plugin::$instance->documents->get($id);
                if(!$doc||!is_callable(array($doc,'save'))||!is_callable(array($doc,'set_is_built_with_elementor')))throw new Exception('Unsupported Elementor document API.');
                $doc->set_is_built_with_elementor(true);
                if(!$doc->save(array('elements'=>$data)))throw new Exception('Elementor document save failed.');
                if(get_post_status($id)!=='draft'||!get_post_meta($id,'_elementor_data',true))throw new Exception('Elementor save verification failed.');
            }catch(Throwable $e){wp_trash_post($id);throw new Exception('Draft creation failed and cleanup attempted: '.$e->getMessage());}
        }
        return array('id'=>$id,'status'=>get_post_status($id),'builder'=>$elementor?'elementor':'gutenberg','edit_url'=>$elementor?admin_url('post.php?post='.$id.'&action=elementor'):get_edit_post_link($id,'raw'),'preview_url'=>get_preview_post_link($id));
    }
}
