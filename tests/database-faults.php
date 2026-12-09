<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
global $wpdb;
function df_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$key='wp_mcp_ci_fault_'.bin2hex(random_bytes(6));$effect=$key.'_effect';$trigger='mcp_ci_fault_'.bin2hex(random_bytes(6));
$pending=array('state'=>'pending');$running=array('state'=>'executing');$done=array('state'=>'applied');
add_option($key,$pending,'',false);add_option($effect,0,'',false);
$old_suppress=$wpdb->suppress_errors(true);
try{
    // MySQL itself rejects the exact fixture's state update. No live table
    // mutations other than our disposable option records are affected.
    $create=function()use($wpdb,$trigger,$key){
        $sql=$wpdb->prepare("CREATE TRIGGER `$trigger` BEFORE UPDATE ON `{$wpdb->options}` FOR EACH ROW BEGIN IF OLD.option_name=%s THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='CI state write fault'; END IF; END",$key);
        df_assert($wpdb->query($sql)!==false,'Database fault trigger installed');
    };
    $drop=function()use($wpdb,$trigger){df_assert($wpdb->query("DROP TRIGGER IF EXISTS `$trigger`")!==false,'Database fault trigger removed');};
    $create();
    try{
        $blocked=false;
        try{
            WP_MCP_Lock::transition($key,$pending,$running);
            update_option($effect,1,false);
        }catch(Exception $e){$blocked=true;}
        df_assert($blocked&&WP_MCP_Lock::fresh_option($key)===$pending&&(int)WP_MCP_Lock::fresh_option($effect)===0,'Failed execution-state persistence prevents effect');
    }finally{$drop();}
    WP_MCP_Lock::transition($key,$pending,$running);
    df_assert(update_option($effect,1,false),'Fixture effect executed once');
    $create();
    try{
        $blocked=false;try{WP_MCP_Lock::transition($key,$running,$done);}catch(Exception $e){$blocked=true;}
        df_assert($blocked&&WP_MCP_Lock::fresh_option($key)===$running&&(int)WP_MCP_Lock::fresh_option($effect)===1,'Failed final-state persistence preserves executing record');
    }finally{$drop();}
    $blocked=false;
    try{WP_MCP_Lock::transition($key,$pending,$running);update_option($effect,2,false);}catch(Exception $e){$blocked=true;}
    df_assert($blocked&&(int)WP_MCP_Lock::fresh_option($effect)===1,'Stale replay denied after final persistence failure');
    // Use a separate database session holding an uncommitted unique option row.
    // Test session timeout is intentionally short; production DB timeout is
    // host-controlled and not changed by this test outside the disposable site.
    $other=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    $other->suppress_errors(true);
    $mutex=$key.'_lock';
    $timeout=(int)$wpdb->get_var('SELECT @@SESSION.innodb_lock_wait_timeout');
    try{
        df_assert($other->query('START TRANSACTION')!==false,'Second database session opened transaction');
        df_assert($other->query($other->prepare("INSERT INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')",$mutex,'uncommitted-ci-owner'))===1,'Uncommitted competing lock created');
        df_assert($wpdb->query('SET SESSION innodb_lock_wait_timeout=1')!==false,'Short lock wait configured in test session');
        $start=microtime(true);$won=WP_MCP_Lock::acquire($mutex);$elapsed=microtime(true)-$start;
        df_assert(!$won&&$elapsed<8,'InnoDB lock timeout fails closed instead of entering critical section');
    }finally{
        $other->query('ROLLBACK');$other->close();
        $wpdb->query($wpdb->prepare('SET SESSION innodb_lock_wait_timeout=%d',$timeout));
    }
    df_assert(WP_MCP_Lock::acquire($mutex)&&WP_MCP_Lock::release($mutex),'Lock usable after competing transaction rollback');
}finally{
    $wpdb->query("DROP TRIGGER IF EXISTS `$trigger`");
    $wpdb->suppress_errors($old_suppress);
    delete_option($key);delete_option($effect);
}
