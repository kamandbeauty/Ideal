<?php
if (!defined('ABSPATH')) exit;
/** Expose only reviewed official Yoast abilities. Core enforces their native permissions. */
final class WP_MCP_Yoast {
    private static function abilities(){
        $out=array();
        if(!defined('WPSEO_VERSION')||!function_exists('wp_get_abilities'))return $out;
        $read=array('get-post-seo-data','get-term-seo-data','get-archive-and-special-page-seo-settings','get-author-seo-data','get-seo-scores','get-readability-scores','get-inclusive-language-scores','get-blocked-bots');
        $write=array('update-post-seo-data','update-term-seo-data','update-archive-and-special-page-seo-settings','update-author-seo-data','update-author-schema','update-site-representation','set-xml-sitemap-status','set-open-graph-status','set-x-card-status','set-schema-framework-status','set-schema-aggregation-endpoint-status','set-llms-txt-status','set-blocked-bots');
        foreach(wp_get_abilities() as $key=>$ability){
            if(strpos($key,'yoast-seo/')!==0)continue;
            $slug=substr($key,10);
            if(!in_array($slug,$read,true)&&!in_array($slug,$write,true))continue;
            $schema=$ability->get_input_schema();
            if($schema&&(!is_array($schema)||($schema['type']??'')!=='object'))continue;
            $name='yoast_'.str_replace('-','_',$slug);
            $out[$name]=array('ability'=>$ability,'read'=>in_array($slug,$read,true),'schema'=>$schema?:array('type'=>'object'),'no_input'=>!$schema);
        }
        return $out;
    }
    private static function fields(){return array('seo_title'=>'title','meta_description'=>'metadesc','focus_keyphrase'=>'focuskw','og_title'=>'opengraph-title','og_description'=>'opengraph-description','twitter_title'=>'twitter-title','twitter_description'=>'twitter-description');}
    private static function supported_fields($p){
        $registered=get_registered_meta_keys('post',$p->post_type);$global=get_registered_meta_keys('post');
        $map=self::abilities();$native=$map['yoast_update_post_seo_data']['schema']['properties']??array();
        $pt=get_post_type_object($p->post_type);$rest=$pt&&$pt->show_in_rest&&post_type_supports($p->post_type,'custom-fields');
        $out=array();
        foreach(self::fields() as $k=>$v){
            $key='_yoast_wpseo_'.$v;$reg=$registered[$key]??$global[$key]??null;
            $n=array('og_title'=>'open_graph_title','og_description'=>'open_graph_description')[$k]??$k;
            $out[$k]=array('rest'=>$rest&&$reg&&!empty($reg['show_in_rest'])&&current_user_can('edit_post_meta',$p->ID,$key),'native'=>isset($native[$n]));
        }
        foreach(array('schema_page_type','schema_article_type') as $k)$out[$k]=array('rest'=>false,'native'=>isset($native[$k]));
        return $out;
    }
    public static function definitions(){
        if(!defined('WPSEO_VERSION'))return array();
        $p=array('id'=>array('type'=>'integer','minimum'=>1));
        foreach(self::fields() as $k=>$v)$p[$k]=array('type'=>'string','maxLength'=>500);
        $out=array(
            array('yoast_status','Discover Yoast version, compatible native abilities and WordPress indexing configuration.',array('type'=>'object'),true),
            array('yoast_get_basic_post_meta','Read stored Yoast SEO metadata and actual field availability for the default SEO workflow.',array('type'=>'object','properties'=>array('id'=>$p['id']),'required'=>array('id')),true),
            array('yoast_update_basic_post_meta','Set basic SEO metadata via Yoast registered WordPress REST fields. Unsupported fields are rejected.',array('type'=>'object','properties'=>$p,'required'=>array('id')),false)
        );
        foreach(self::abilities() as $name=>$a)$out[]=array($name,$a['ability']->get_description(),$a['schema'],$a['read']);
        return $out;
    }
    public static function find($name){foreach(self::definitions() as $d)if($d[0]===$name)return $d;return null;}
    private static function meta_read($p){$out=array('id'=>$p->ID);foreach(self::fields() as $k=>$v)$out[$k]=get_post_meta($p->ID,'_yoast_wpseo_'.$v,true);$out['supported_write_fields']=self::supported_fields($p);return $out;}
    private static function post($id){
        $p=get_post($id);
        if(!$p||!in_array($p->post_type,array('post','page','product'),true)||!current_user_can('edit_post',$p->ID)||(!current_user_can('wpseo_edit_advanced_metadata')&&!current_user_can('manage_options')))throw new Exception('Permission denied or unsupported post.');
        return $p;
    }
    private static function meta_write($p,$a){
        $registered=get_registered_meta_keys('post',$p->post_type);$global=get_registered_meta_keys('post');$meta=array();
        foreach(self::fields() as $k=>$v)if(array_key_exists($k,$a)){
            $key='_yoast_wpseo_'.$v;$reg=$registered[$key]??$global[$key]??null;
            if(!$reg||empty($reg['show_in_rest']))throw new Exception('This Yoast version does not expose '.$key.' for supported REST writes.');
            if(!current_user_can('edit_post_meta',$p->ID,$key))throw new Exception('Permission denied for SEO field.');
            $meta[$key]=sanitize_text_field($a[$k]);
        }
        if(!$meta)throw new Exception('Provide at least one SEO field.');
        $pt=get_post_type_object($p->post_type);
        if(!$pt||!$pt->show_in_rest)throw new Exception('Post type not exposed by REST.');
        $req=new WP_REST_Request('POST','/'.($pt->rest_namespace?:'wp/v2').'/'.($pt->rest_base?:$p->post_type).'/'.$p->ID);$req->set_body_params(array('meta'=>$meta));
        $res=rest_do_request($req);
        if($res->is_error())throw new Exception('Yoast REST update failed: '.$res->as_error()->get_error_message());
        $actual=self::meta_read($p);
        foreach(self::fields() as $k=>$v)if(isset($meta['_yoast_wpseo_'.$v])&&(string)$actual[$k]!==$meta['_yoast_wpseo_'.$v])throw new Exception('Yoast metadata readback differs; inspect stored values before retrying.');
        return $actual;
    }
    public static function dispatch($name,$a){
        if(!defined('WPSEO_VERSION'))throw new Exception('Yoast SEO unavailable.');
        if($name==='yoast_status'){
            if(!current_user_can('wpseo_manage_options')&&!current_user_can('manage_options'))throw new Exception('Permission denied.');
            return array('yoast_version'=>WPSEO_VERSION,'wordpress_version'=>get_bloginfo('version'),'public_indexing'=>(bool)get_option('blog_public'),'available_native_tools'=>array_keys(self::abilities()),'sitemap_candidate'=>home_url('/sitemap_index.xml'));
        }
        if($name==='yoast_get_basic_post_meta')return self::meta_read(self::post($a['id']));
        if($name==='yoast_update_basic_post_meta')return self::meta_write(self::post($a['id']),$a);
        $map=self::abilities();if(!isset($map[$name]))throw new Exception('Yoast ability unavailable.');
        $item=$map[$name];$result=$item['ability']->execute($item['no_input']?null:$a);
        if(is_wp_error($result))throw new Exception($result->get_error_message());
        return $result;
    }
}
