<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$root=getenv('MCP_BACKUP_TEST_DIR');
define('WP_MCP_BACKUP_STATUS_DIR',$root);
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$m=new ReflectionMethod('WP_MCP_Backup_Dashboard','inventory');$m->setAccessible(true);
$r=$m->invoke(null);
if(!$r['configured']||$r['status']['state']!=='created'||!$r['last']['size_matches']||count($r['files'])!==1)throw new RuntimeException('Backup panel metadata mismatch.');
echo "OK: scheduled backup report and archive inventory visible\n";
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);
$denied=false;try{$m->invoke(null);}catch(Exception $e){$denied=true;}
if(!$denied)throw new RuntimeException('Subscriber accessed backup inventory.');
echo "OK: backup inventory denied to subscriber\n";
