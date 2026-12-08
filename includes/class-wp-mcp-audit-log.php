<?php
if (!defined('ABSPATH')) exit;
/** Append-only application log with per-record authentication; external anchoring required for deletion detection. */
final class WP_MCP_Audit_Log {
    private static function table(){global $wpdb;return $wpdb->prefix.'mcp_audit_events';}
    public static function boot(){
        add_action('admin_init',array(__CLASS__,'upgrade'));
        add_action('wp_mcp_maintenance',array(__CLASS__,'cleanup'));
    }
    public static function upgrade(){if(get_option('wp_mcp_audit_db_version')!=='1')self::install();}
    public static function install(){
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table();$charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id char(32) NOT NULL,
            occurred_at bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            tool varchar(96) NOT NULL,
            success tinyint(1) unsigned NOT NULL,
            signature char(64) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_id (event_id),
            KEY occurred_at (occurred_at)
        ) $charset;");
        if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table)update_option('wp_mcp_audit_db_version','1',false);
    }
    private static function signature($r){
        $data=array((string)$r['event_id'],(int)$r['occurred_at'],(int)$r['user_id'],(string)$r['tool'],(int)$r['success']);
        return hash_hmac('sha256',wp_json_encode($data),wp_salt('auth').'|wp-mcp-audit-v1');
    }
    public static function append($name,$success){
        if(!is_string($name)||!preg_match('/^[a-zA-Z0-9_]{1,96}$/D',$name))$name='unclassified';
        try{
            global $wpdb;
            $r=array('event_id'=>bin2hex(random_bytes(16)),'occurred_at'=>time(),'user_id'=>get_current_user_id(),'tool'=>$name,'success'=>$success?1:0);
            $r['signature']=self::signature($r);
            if($wpdb->insert(self::table(),$r,array('%s','%d','%d','%s','%d','%s'))!==1){error_log('WordPress MCP: audit event persistence failed.');return false;}
            // Optional host-managed collector can anchor these events externally.
            // Never provide request arguments, raw error messages or credentials.
            $r['id']=(int)$wpdb->insert_id;
            try{do_action('wp_mcp_signed_audit_event',$r);}catch(Throwable $e){error_log('WordPress MCP: external audit delivery failed.');}
            return true;
        }catch(Throwable $e){error_log('WordPress MCP: audit event persistence failed.');return false;}
    }
    public static function recent(){
        if(!current_user_can('manage_options'))throw new Exception('Administrator permission required.');
        global $wpdb;
        $rows=$wpdb->get_results("SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM ".self::table()." ORDER BY id DESC LIMIT 200",ARRAY_A);
        if(!is_array($rows)||$wpdb->last_error!=='')throw new Exception('Audit log unavailable.');
        $out=array();
        foreach($rows as $r){
            $out[]=array('id'=>(int)$r['id'],'event_id'=>$r['event_id'],'time'=>gmdate('c',(int)$r['occurred_at']),'user_id'=>(int)$r['user_id'],'tool'=>$r['tool'],'success'=>(bool)$r['success'],'integrity_verified'=>hash_equals(self::signature($r),$r['signature']));
        }
        return $out;
    }
    public static function cleanup(){
        global $wpdb;
        // Bounded retention; no deletion interface is exposed to MCP.
        $wpdb->query($wpdb->prepare("DELETE FROM ".self::table()." WHERE occurred_at<%d ORDER BY occurred_at ASC LIMIT 5000",time()-90*DAY_IN_SECONDS));
    }
}
