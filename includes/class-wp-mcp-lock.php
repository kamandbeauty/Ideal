<?php
if (!defined('ABSPATH')) exit;
/** Persistent database mutex; never automatically steal an uncertain lock. */
final class WP_MCP_Lock {
    private static $owners=array();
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
        $result=$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$key,$owner));
        if($result!==false)unset(self::$owners[$key]);
        self::clear_cache($key);
        return $result===1;
    }
}
