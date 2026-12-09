<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function wl_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$old=get_option('sidebars_widgets',array());
register_sidebar(array('id'=>'mcp-ci-sidebar-a','name'=>'CI Sidebar A'));
register_sidebar(array('id'=>'mcp-ci-sidebar-b','name'=>'CI Sidebar B'));
wp_register_sidebar_widget('mcp-ci-widget','CI widget',function(){echo 'CI';});
$fixture=$old;$fixture['mcp-ci-sidebar-a']=array('mcp-ci-widget');$fixture['mcp-ci-sidebar-b']=array();wp_set_sidebars_widgets($fixture);
$before=WP_MCP_Widget_Layout::dispatch('wp_get_widget_layout',array());
$a=array('expected_sha256'=>$before['sha256'],'widget_id'=>'mcp-ci-widget','from_sidebar'=>'mcp-ci-sidebar-a','to_sidebar'=>'mcp-ci-sidebar-b','position'=>0);
$p=WP_MCP_Widget_Layout::dispatch('wp_request_widget_move',$a);
wl_assert($p['state']==='pending'&&get_option('sidebars_widgets')['mcp-ci-sidebar-a']===array('mcp-ci-widget'),'Widget move waits for approval');
$review=new ReflectionMethod('WP_MCP_Operation_Review','decide');$review->setAccessible(true);
$r=$review->invoke(null,$p['proposal_id'],'approve');
wl_assert($r['state']==='applied'&&get_option('sidebars_widgets')['mcp-ci-sidebar-b']===array('mcp-ci-widget'),'Native widget reassignment verified');
$undo=$r['result']['undo'];$undo['expected_sha256']=$r['result']['undo_expected_sha256'];
$r=$review->invoke(null,WP_MCP_Widget_Layout::dispatch('wp_request_widget_move',$undo)['proposal_id'],'approve');
wl_assert($r['state']==='applied'&&get_option('sidebars_widgets')['mcp-ci-sidebar-a']===array('mcp-ci-widget'),'Native widget assignment restored');
wp_set_sidebars_widgets($old);
$log=tempnam(sys_get_temp_dir(),'mcp-ci-log-');chmod($log,0600);
file_put_contents($log,"[08-Dec-2026 12:00:00 UTC] PHP Warning: TOKEN_SUPER_PRIVATE\n[08-Dec-2026 12:00:01 UTC] PHP Fatal error: /private/path.php\nStack trace:\n");
define('WP_MCP_PHP_LOG_FILE',realpath($log));
$summary=WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());
wl_assert($summary['severity_counts']['warning']===1&&$summary['severity_counts']['fatal']===1,'Private PHP log severity summary verified');
wl_assert(strpos(wp_json_encode($summary),'TOKEN_SUPER_PRIVATE')===false&&strpos(wp_json_encode($summary),'/private/path.php')===false,'Raw log messages and paths never returned');
// A tail beginning exactly on a line boundary must preserve that complete entry.
$entry="PHP Warning: FIRST_COMPLETE\n";
$tail=$entry.str_repeat('x',262144-strlen($entry)-1)."\n";
file_put_contents($log,"discarded\n".$tail);
clearstatcache(true,$log);
$summary=WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());
wl_assert($summary['tail_only']&&$summary['bytes_examined']===262144&&$summary['severity_counts']['warning']===1,'Exact tail boundary preserves complete PHP entry');
// A tail starting in a line must discard only that partial line, including CR-only logs.
$entry="PHP Notice: COMPLETE_AFTER_PARTIAL\r";
$tail="PHP Warning: PARTIAL\r".$entry.str_repeat('x',262144-strlen("PHP Warning: PARTIAL\r")-strlen($entry));
file_put_contents($log,"prefix-without-newline".$tail);
clearstatcache(true,$log);
$summary=WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());
wl_assert($summary['severity_counts']['warning']===0&&$summary['severity_counts']['notice']===1,'Partial CR-delimited tail line ignored');
// Rotation to a new inode must never return the old log.
$rotated=$log.'.1';rename($log,$rotated);
file_put_contents($log,"PHP Notice: current inode\nPHP Warning: unfinished");
chmod($log,0600);
$summary=WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());
wl_assert($summary['severity_counts']['notice']===1&&$summary['severity_counts']['warning']===0,'Rotated current log and unfinished tail handled');
wl_assert(WP_MCP_Stable_File::snapshot($log,1024)==="PHP Notice: current inode\nPHP Warning: unfinished",'Stable file snapshot reads replacement, not cached inode');
unlink($rotated);
unlink($log);
$missing=false;
try{WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());}catch(Exception $e){$missing=true;}
wl_assert($missing,'Missing configured log fails closed');
$sub=get_user_by('login','mcp-test-subscriber');wp_set_current_user($sub->ID);$blocked=false;
try{WP_MCP_PHP_Log_Summary::dispatch('wp_php_log_summary',array());}catch(Exception $e){$blocked=true;}
wl_assert($blocked,'Subscriber denied log summary');
