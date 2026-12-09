<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI)throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
global $wpdb;$keys=array();$ids=array();
function budget_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
$scan=new ReflectionMethod('WP_MCP_Operation_Monitor','scan');$scan->setAccessible(true);
$before=(int)$wpdb->get_var("SELECT MAX(option_id) FROM {$wpdb->options}");
try{
    for($i=0;$i<24;$i++){
        $id=bin2hex(random_bytes(16));$key='wp_mcp_job_'.$id;$keys[]=$key;$ids[]=$id;
        add_option($key,array('uid'=>$admin->ID,'state'=>'needs_review','created'=>time(),'kind'=>'fixture','private'=>str_repeat('p',100)),'',false);
    }
    $oversize=bin2hex(random_bytes(16));$key='wp_mcp_job_'.$oversize;$keys[]=$key;
    add_option($key,array('uid'=>$admin->ID,'state'=>'needs_review','private'=>str_repeat('x',66000)),'',false);
    $payload_queries=0;$filter=function($sql)use(&$payload_queries){
        if(strpos($sql,'SELECT option_name,option_value FROM')===0&&strpos($sql,'OCTET_LENGTH(option_value)<=65536')!==false)$payload_queries++;
        return $sql;
    };
    add_filter('query',$filter);
    try{$r=$scan->invoke(null,'batch',0,'attention');}finally{remove_filter('query',$filter);}
    $found=array_column($r['rows'],'id');
    budget_assert(count(array_intersect($ids,$found))===24&&!in_array($oversize,$found,true)&&$r['skipped']>=1,'Monitor batches preserve eligible records and exclude oversized payload');
    budget_assert($payload_queries>=3&&$payload_queries<=10,'At most ten bounded payload queries per page: '.$payload_queries);
    $page=WP_MCP_Storage::page($before,10);
    budget_assert($page['records_on_page']===10&&$page['next_after_id']>$before&&$page['categories']['queue']['records']===10,'Host storage report bounded cursor');
    $all=WP_MCP_Storage::page($before,100);
    budget_assert($all['categories']['queue']['records']===25&&$all['serialized_bytes_on_page']>=66000&&strpos(wp_json_encode($all),$keys[0])===false,'Storage report returns aggregate bytes without record names');
    // Simulate only the exact count query at the capacity boundary; no huge DB fixture.
    $mock=function($sql){if(strpos($sql,'SELECT COUNT(*) FROM')===0&&strpos($sql,'group')!==false)return 'SELECT '.WP_MCP_Storage::JOURNAL_LIMIT;return $sql;};
    add_filter('query',$mock);
    $blocked=false;try{WP_MCP_Storage::check_journal_capacity('group_restore');}catch(Exception $e){$blocked=$e->getMessage()==='Recovery journal capacity reached; host archive review required.';}finally{remove_filter('query',$mock);}
    budget_assert($blocked,'Journal admission refuses full category without evicting records');
}finally{foreach($keys as $key)delete_option($key);}
