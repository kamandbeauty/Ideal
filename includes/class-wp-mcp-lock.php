<?php
if (!defined('ABSPATH')) exit;
/** Persistent database mutex; never automatically steal an uncertain lock. */
final class WP_MCP_Lock {
    private static $owners=array();
    private static $maintenance=array();
    private static function clear_cache($key){
        wp_cache_delete($key,'options');
        wp_cache_delete('notoptions','options');
    }
    public static function fresh_option($key,$default=false){
        global $wpdb;
        $value=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
        if($wpdb->last_error!=='')throw new Exception('Database state unavailable.');
        return $value===null?$default:maybe_unserialize($value);
    }
    /** Compare exact serialized bytes for MCP-owned, non-autoloaded state. */
    public static function transition($key,$before,$after){
        global $wpdb;
        if(!is_string($key)||!preg_match('/^wp_mcp_[a-zA-Z0-9_]+$/D',$key)||!is_array($before)||!is_array($after))throw new Exception('Invalid state transition.');
        if($before===$after){
            if(self::fresh_option($key)!==$before)throw new Exception('Operation state changed; inspect before retrying.');
            return;
        }
        $old=maybe_serialize($before);$new=maybe_serialize($after);
        $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",$new,$key,$old));
        self::clear_cache($key);
        if($changed!==1)throw new Exception('Operation state changed; inspect before retrying.');
        if(self::fresh_option($key)!==$after)throw new Exception('Operation state could not be verified.');
    }
    /** Shared parent-product mutex across MCP catalog, pricing, stock and cost writers. */
    private static function product_family($id){
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare("SELECT ID,post_parent,post_type FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
        if(!is_array($row)||!in_array($row['post_type'],array('product','product_variation'),true))throw new Exception('Product unavailable.');
        $parent=$row['post_type']==='product_variation'?(int)$row['post_parent']:(int)$row['ID'];
        if($parent<1)throw new Exception('Product unavailable.');
        return $parent;
    }
    public static function product($id,$callback){
        $id=(int)$id;$parent=self::product_family($id);
        $key='wp_mcp_catalog_lock_'.$parent;
        if(!self::acquire($key))throw new Exception('Another MCP catalog edit is active.');
        try{
            if(self::product_family($id)!==$parent)throw new Exception('Product changed; read again.');
            clean_post_cache($parent);
            if($id!==$parent)clean_post_cache($id);
            return $callback();
        }finally{self::release($key);}
    }
    /**
     * Session-bound, automatically released orchestration lock. Only for
     * idempotent maintenance scans; actual record mutations keep persistent
     * owner-bound guards. Never use for refunds, publication or filesystem swaps.
     */
    public static function maintenance($name,$callback){
        global $wpdb;
        if(!in_array($name,array('batch_cleanup','operation_cleanup','audit_cleanup','workspace_cleanup','receipt_cleanup','commerce_cleanup'),true)||!is_callable($callback)||isset(self::$maintenance[$name]))return false;
        if(!defined('DB_NAME'))return false;
        $key='mcp:'.substr(hash('sha256',DB_NAME.'|'.$wpdb->options.'|'.$name),0,60);
        $session=$wpdb->get_var('SELECT CONNECTION_ID()');
        if($session===null||$wpdb->last_error!=='')return false;
        $ok=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$key));
        if((string)$ok!=='1'||$wpdb->last_error!=='')return false;
        self::$maintenance[$name]=true;
        try{
            // A reconnect may discard named locks. Do not begin work if the
            // session changed. Later loss is safe only because callbacks are
            // idempotent and use their ordinary per-record protection.
            if((string)$wpdb->get_var('SELECT CONNECTION_ID()')!==(string)$session||(string)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$key))!==(string)$session)return false;
            $callback();return true;
        }finally{
            if((string)$wpdb->get_var('SELECT CONNECTION_ID()')===(string)$session)$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));
            unset(self::$maintenance[$name]);
        }
    }
    public static function acquire($key){
        global $wpdb;
        if(!is_string($key)||strlen($key)>191||!preg_match('/^wp_mcp_[a-zA-Z0-9_]+$/D',$key)||isset(self::$owners[$key]))return false;
        $owner='mcp-lock:'.bin2hex(random_bytes(24));
        // INSERT IGNORE with the unique option_name index returns 1 only for
        // a new row; never overwrites an existing owner, including legacy locks.
        $result=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$key,$owner));
        if($result!==1)return false;
        self::$owners[$key]=$owner;
        self::clear_cache($key);
        return true;
    }
    public static function release($key){
        global $wpdb;
        if(!isset(self::$owners[$key]))return false;
        $owner=self::$owners[$key];
        $result=$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s",$key,$owner));
        if($result!==false)unset(self::$owners[$key]);
        self::clear_cache($key);
        return $result===1;
    }
}
