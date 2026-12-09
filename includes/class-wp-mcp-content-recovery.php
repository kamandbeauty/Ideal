<?php
if (!defined('ABSPATH')) exit;
/** Bounded, exact-record checkpoints independent of WordPress revision settings. */
final class WP_MCP_Content_Recovery {
    private static function schema($p,$r=array()){return array('type'=>'object','properties'=>$p,'required'=>$r,'additionalProperties'=>false);}
    public static function definitions(){
        $id=array('type'=>'integer','minimum'=>1);$key=array('type'=>'string','pattern'=>'^[a-f0-9]{32}$');$hash=array('type'=>'string','pattern'=>'^[a-f0-9]{64}$');
        return array(
            array('wp_get_content_checkpoint_state','Read a post/page fingerprint and checkpoint support, including trash.',self::schema(array('id'=>$id),array('id')),true),
            array('wp_create_content_checkpoint','Save an independent checkpoint of a supported post/page and its selected metadata.',self::schema(array('id'=>$id),array('id')),false),
            array('wp_list_content_checkpoints','List available checkpoints for a specific post/page without exposing stored raw content.',self::schema(array('id'=>$id),array('id')),true),
            array('wp_request_content_checkpoint_restore','Stage restoration of a checkpoint to the same original post/page with current-state hash and browser approval.',self::schema(array('id'=>$id,'checkpoint_id'=>$key,'expected_sha256'=>$hash),array('id','checkpoint_id','expected_sha256')),false)
        );
    }
    public static function find($n){foreach(self::definitions() as $d)if($d[0]===$n)return $d;return null;}
    private static function post($id){
        $p=get_post($id);
        if(!$p||!in_array($p->post_type,array('post','page'),true)||!current_user_can('edit_post',$id)||$p->post_password!==''||!in_array($p->post_status,array('draft','pending','private','publish','future','trash'),true))throw new Exception('Editable supported post/page required; password-protected content is excluded.');
        return $p;
    }
    private static function state($id){
        $p=self::post($id);$fields=array();
        foreach(array('post_title','post_content','post_excerpt','post_status','post_name','post_parent','post_date','post_date_gmt','menu_order','comment_status','ping_status') as $k)$fields[$k]=$p->$k;
        $meta=array();
        foreach(array('_thumbnail_id','_wp_page_template','_elementor_data','_elementor_page_settings','_elementor_edit_mode','_elementor_template_type') as $key)if(metadata_exists('post',$id,$key))$meta[$key]=get_post_meta($id,$key,true);
        $unsupported=get_post_meta($id,'_bricks_page_content_2',true)||get_post_meta($id,'_et_pb_use_builder',true)==='on'||has_shortcode($p->post_content,'vc_row')||has_shortcode($p->post_content,'et_pb_section')||strpos($p->post_content,'<!-- wp:divi/')!==false;
        $terms=array();foreach(array('category','post_tag') as $tax)if(is_object_in_taxonomy($p->post_type,$tax)){
            $ids=wp_get_object_terms($id,$tax,array('fields'=>'ids'));if(is_wp_error($ids))throw new Exception('Cannot read terms.');$ids=array_map('intval',$ids);sort($ids);$terms[$tax]=$ids;
        }
        $r=array('id'=>(int)$id,'type'=>$p->post_type,'fields'=>$fields,'meta'=>$meta,'terms'=>$terms,'builder'=>$unsupported?'unsupported':(isset($meta['_elementor_data'])?'elementor':'native'));
        $json=wp_json_encode($r);if(!is_string($json)||strlen($json)>2*1024*1024)throw new Exception('Checkpoint exceeds 2 MiB.');
        $r['sha256']=hash('sha256',$json);return $r;
    }
    private static function index($id){$v=WP_MCP_Lock::fresh_option('wp_mcp_checkpoint_index_'.$id,array());return is_array($v)?$v:array();}
    public static function capture($id,$reason='manual'){
        $state=self::state($id);if($state['builder']==='unsupported')throw new Exception('Unsupported builder cannot be fully checkpointed.');
        $key='wp_mcp_checkpoint_lock_'.$id;if(!WP_MCP_Lock::acquire($key))throw new Exception('Checkpoint busy.');
        try{
            $list=self::index($id);$first=reset($list);
            if(is_array($first)&&$first['sha256']===$state['sha256']&&get_option('wp_mcp_checkpoint_'.$first['checkpoint_id']))return $first;
            $cid=bin2hex(random_bytes(16));
            $record=array('checkpoint_id'=>$cid,'post_id'=>(int)$id,'created'=>gmdate('c'),'reason'=>$reason,'sha256'=>$state['sha256'],'builder'=>$state['builder'],'status'=>$state['fields']['post_status']);
            if(!add_option('wp_mcp_checkpoint_'.$cid,array('record'=>$record,'state'=>$state),'',false))throw new Exception('Cannot persist checkpoint.');
            array_unshift($list,$record);$expired=array_slice($list,10);$list=array_slice($list,0,10);
            if(!update_option('wp_mcp_checkpoint_index_'.$id,$list,false)){delete_option('wp_mcp_checkpoint_'.$cid);throw new Exception('Cannot persist checkpoint index.');}
            foreach($expired as $r)delete_option('wp_mcp_checkpoint_'.$r['checkpoint_id']);
            return $record;
        }finally{WP_MCP_Lock::release($key);}
    }
    public static function capture_supported($id,$reason){
        // Unsupported proprietary builder data must not be silently represented
        // as a complete checkpoint. Generic edits can be made only after manual backup.
        return self::capture($id,$reason);
    }
    public static function dispatch($n,$a){
        $id=$a['id'];self::post($id);
        if($n==='wp_get_content_checkpoint_state'){$s=self::state($id);return array('id'=>$id,'sha256'=>$s['sha256'],'builder'=>$s['builder'],'status'=>$s['fields']['post_status']);}
        if($n==='wp_create_content_checkpoint')return self::capture($id);
        if($n==='wp_list_content_checkpoints')return self::index($id);
        if($n==='wp_request_content_checkpoint_restore')return WP_MCP_Operation_Review::stage('content_checkpoint_restore',$a);
        throw new Exception('Unknown checkpoint operation.');
    }
    private static function target($a){
        if(!preg_match('/^[a-f0-9]{32}$/D',$a['checkpoint_id']))throw new Exception('Invalid checkpoint.');
        $r=get_option('wp_mcp_checkpoint_'.$a['checkpoint_id']);
        if(!is_array($r)||$r['record']['post_id']!==(int)$a['id'])throw new Exception('Checkpoint unavailable for this post.');
        return $r['state'];
    }
    public static function review_operation($kind,$a,$write){
        if(!current_user_can('manage_options'))throw new Exception('Administrator approval required.');
        $id=$a['id'];$fn=function()use($id,$a,$write){
            $current=self::state($id);$target=self::target($a);
            if(!hash_equals($current['sha256'],$a['expected_sha256']))throw new Exception('Content changed; read again.');
            if($target['type']!==$current['type']||$current['builder']!==$target['builder']||$target['builder']==='unsupported')throw new Exception('Builder/type migration requires manual recovery.');
            $status=$target['fields']['post_status'];
            if($status==='future'||$status==='trash')throw new Exception('Restoring future or trashed checkpoints requires native scheduling/trash review.');
            if(in_array($status,array('publish','private'),true)&&!current_user_can($target['type']==='page'?'publish_pages':'publish_posts'))throw new Exception('Publishing permission required.');
            $parent=(int)$target['fields']['post_parent'];if($parent&&(!get_post($parent)||wp_is_post_revision($parent)||!current_user_can('read_post',$parent)))throw new Exception('Original parent unavailable.');
            if(!empty($target['meta']['_thumbnail_id'])&&(!wp_attachment_is_image((int)$target['meta']['_thumbnail_id'])||!current_user_can('read_post',(int)$target['meta']['_thumbnail_id'])))throw new Exception('Original featured image unavailable.');
            foreach($target['terms'] as $tax=>$ids){$obj=get_taxonomy($tax);if(!$obj||!current_user_can($obj->cap->assign_terms))throw new Exception('Term assignment denied.');foreach($ids as $tid)if(!term_exists($tid,$tax))throw new Exception('Original term missing.');}
            if($target['builder']==='elementor'){
                if(!did_action('elementor/loaded')||!class_exists('WP_MCP_Elementor_Editor'))throw new Exception('Elementor unavailable.');
                WP_MCP_Elementor_Editor::validate_checkpoint($id,$target['meta']['_elementor_data']);
                // Page settings are restored only if unchanged; native adapter
                // handles elements, not arbitrary plugin metadata migration.
                foreach(array('_elementor_page_settings','_elementor_edit_mode','_elementor_template_type') as $k)if(($target['meta'][$k]??null)!==($current['meta'][$k]??null))throw new Exception('Changed Elementor document settings require native editor review.');
            }
            if(!$write)return;
            require_once ABSPATH.'wp-admin/includes/post.php';if(wp_check_post_lock($id))throw new Exception('Content currently open in another editor.');
            $backup=self::capture($id,'before_restore');
            if($current['fields']['post_status']==='trash'){
                if(!wp_untrash_post($id))throw new Exception('Untrash failed.');
            }
            $patch=$target['fields'];$patch['ID']=$id;
            $r=wp_update_post(wp_slash($patch),true);if(is_wp_error($r)||!$r)throw new Exception('Native content restore failed.');
            foreach(array('_thumbnail_id','_wp_page_template') as $k){
                if(array_key_exists($k,$target['meta']))update_post_meta($id,$k,wp_slash($target['meta'][$k]));
                else delete_post_meta($id,$k);
            }
            foreach($target['terms'] as $tax=>$ids){$r=wp_set_object_terms($id,$ids,$tax,false);if(is_wp_error($r))throw new Exception('Term restore failed.');}
            if($target['builder']==='elementor')WP_MCP_Elementor_Editor::restore_checkpoint($id,$target['meta']['_elementor_data']);
            $actual=self::state($id);
            if($actual['builder']==='elementor'){
                // Elementor may regenerate the textual fallback. Verify native
                // element tree separately; all other checkpoint fields must match.
                foreach(array('post_content') as $k){unset($actual['fields'][$k],$target['fields'][$k]);}
                unset($actual['meta']['_elementor_data'],$target['meta']['_elementor_data']);
            }
            if($actual['fields']!==$target['fields']||$actual['meta']!==$target['meta']||$actual['terms']!==$target['terms'])throw new Exception('Restore readback differs; inspect original and recovery checkpoint.');
            return array('id'=>$id,'restored_checkpoint'=>$a['checkpoint_id'],'undo_checkpoint'=>$backup['checkpoint_id'],'status'=>get_post_status($id),'database_wide_restore'=>false);
        };
        if(!$write)return $fn();
        $lock='wp_mcp_builder_lock_'.$id;if(!WP_MCP_Lock::acquire($lock))throw new Exception('Content edit busy.');
        try{return $fn();}finally{WP_MCP_Lock::release($lock);}
    }
}
