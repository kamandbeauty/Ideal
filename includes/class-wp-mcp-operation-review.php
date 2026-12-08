<?php
if (!defined('ABSPATH')) exit;
/** Single-site review queue. Browser confirmation is separate from MCP calls. */
final class WP_MCP_Operation_Review {
    public static function boot(){
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_wp_mcp_operation_review',array(__CLASS__,'review'));
        add_action('wp_mcp_maintenance',array(__CLASS__,'cleanup'));
    }
    private static function cap(){if(!current_user_can('manage_options'))throw new Exception('Administrator permission required.');}
    private static function key($id){return 'wp_mcp_operation_'.$id;}
    private static function load($id){
        self::cap();
        if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new Exception('Invalid proposal ID.');
        $r=get_option(self::key($id));if(!is_array($r)||$r['uid']!==get_current_user_id())throw new Exception('Proposal unavailable.');
        return $r;
    }
    private static function execute($kind,$args,$write){
        switch($kind){
            case 'rest_write':case 'ability_write':return WP_MCP_Integrations::review_operation($kind,$args,$write);
            case 'plugin_install':case 'plugin_update':return WP_MCP_Plugin_Packages::review_operation($kind,$args,$write);
            case 'site_settings':case 'menu_layout':case 'menu_add':case 'menu_remove':case 'menu_rename':case 'menu_assignment':case 'cache_purge':return WP_MCP_Site_Settings::review_operation($kind,$args,$write);
            case 'content_checkpoint_restore':return WP_MCP_Content_Recovery::review_operation($kind,$args,$write);
            case 'package_restore':case 'package_checkpoint_delete':return WP_MCP_Package_Recovery::review_operation($kind,$args,$write);
            case 'theme_install':case 'theme_update':case 'theme_switch':return WP_MCP_Theme_Packages::review_operation($kind,$args,$write);
            case 'elementor_global_styles':return WP_MCP_Elementor_Kit::review_operation($kind,$args,$write);
            case 'widget_move':return WP_MCP_Widget_Layout::review_operation($kind,$args,$write);
            default:throw new Exception('Unknown operation.');
        }
    }
    public static function stage($kind,$args){
        self::cap();
        self::execute($kind,$args,false);
        $id=bin2hex(random_bytes(16));$r=array('id'=>$id,'uid'=>get_current_user_id(),'kind'=>$kind,'args'=>$args,'created'=>time(),'expires'=>time()+1800,'state'=>'pending');
        if(!add_option(self::key($id),$r,'',false))throw new Exception('Cannot save proposal.');
        return self::summary($r);
    }
    private static function summary($r){
        return array('proposal_id'=>$r['id'],'kind'=>$r['kind'],'state'=>$r['state']==='pending'&&$r['expires']<time()?'expired':$r['state'],'review_url'=>admin_url('options-general.php?page=wp-mcp-operation-review&proposal_id='.$r['id']),'result'=>$r['result']??null);
    }
    public static function definitions(){
        return array(array('wp_get_operation_review','Read the status of your single-site administrator-approved integration or package operation.',array('type'=>'object','properties'=>array('proposal_id'=>array('type'=>'string','pattern'=>'^[a-f0-9]{32}$')),'required'=>array('proposal_id'),'additionalProperties'=>false),true));
    }
    public static function find($n){return $n==='wp_get_operation_review'?self::definitions()[0]:null;}
    public static function dispatch($n,$a){return self::summary(self::load($a['proposal_id']));}
    private static function decide($id,$decision){
        self::load($id);$lock=self::key($id).'_lock';
        if(!add_option($lock,time(),'',false))throw new Exception('Proposal busy or already attempted.');
        try{
            $r=self::load($id);
            if($r['state']!=='pending'||$r['expires']<time())throw new Exception('Proposal expired or handled.');
            if($decision==='deny'){$r['state']='denied';update_option(self::key($id),$r,false);return self::summary($r);}
            if($decision!=='approve')throw new Exception('Invalid decision.');
            // Persist executing before effects; never automatically replay.
            $r['state']='executing';
            if(!update_option(self::key($id),$r,false))throw new Exception('Could not persist execution state.');
            try{$r['result']=self::execute($r['kind'],$r['args'],true);$r['state']='applied';}
            catch(Throwable $e){$r['state']='needs_review';$r['result']=array('error'=>'Operation failed or result uncertain. Inspect native WordPress state before any new request.');}
            update_option(self::key($id),$r,false);
            WP_MCP_Admin_Tools::log('review_'.$r['kind'],$r['state']==='applied');
            return self::summary($r);
        }finally{delete_option($lock);}
    }
    public static function menu(){add_options_page('MCP Operation Review','MCP بررسی عملیات','manage_options','wp-mcp-operation-review',array(__CLASS__,'page'));}
    public static function page(){
        try{$r=self::load(isset($_GET['proposal_id'])&&is_string($_GET['proposal_id'])?wp_unslash($_GET['proposal_id']):'');}
        catch(Throwable $e){echo '<div class="wrap">Open the proposal review link.</div>';return;}
        $s=self::summary($r);
        echo '<div class="wrap" dir="rtl"><h1>بررسی عملیات MCP همین سایت</h1><p>وضعیت: '.esc_html($s['state']).'</p><p>عملیات زیر ممکن است سایت را تغییر دهد. قبل از تأیید، نسخه پشتیبان و اثر عملیات را بررسی کنید.</p><pre dir="ltr" style="white-space:pre-wrap">'.esc_html(wp_json_encode(array('kind'=>$r['kind'],'arguments'=>$r['args']),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
        if($s['state']==='pending'){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="wp_mcp_operation_review"><input type="hidden" name="id" value="'.esc_attr($r['id']).'">';
            wp_nonce_field('wp_mcp_operation_'.$r['id']);echo '<button class="button button-primary" name="decision" value="approve">تأیید و اجرا</button> <button class="button" name="decision" value="deny">رد</button></form>';
        }
        echo '</div>';
    }
    public static function review(){
        try{$id=isset($_POST['id'])&&is_string($_POST['id'])?wp_unslash($_POST['id']):'';check_admin_referer('wp_mcp_operation_'.$id);self::decide($id,isset($_POST['decision'])&&is_string($_POST['decision'])?wp_unslash($_POST['decision']):'');wp_safe_redirect(admin_url('options-general.php?page=wp-mcp-operation-review&proposal_id='.$id));exit;}
        catch(Throwable $e){wp_die(esc_html($e->getMessage()),'',array('response'=>409));}
    }
    public static function cleanup(){
        global $wpdb;$keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500",$wpdb->esc_like('wp_mcp_operation_').'%'));
        foreach($keys as $k){$r=get_option($k);if(is_array($r)&&($r['expires']??0)<time()-7*DAY_IN_SECONDS&&in_array($r['state']??'',array('applied','denied','pending'),true))delete_option($k);}
    }
}
