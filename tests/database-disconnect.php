<?php
// Only the disposable CI installation may run these destructive fixture tests.
if(!defined('ABSPATH')||wp_get_environment_type()!=='local'||!defined('WP_CLI')||!WP_CLI||DB_NAME!=='wordpress'||DB_USER!=='root')throw new RuntimeException('Disposable CI database required.');
global $wpdb;
function dc_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
$original=$wpdb;
$killer=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
$killer->suppress_errors(true);
$key='wp_mcp_ci_disconnect_'.bin2hex(random_bytes(6));
$pending=array('state'=>'pending');$running=array('state'=>'executing');$done=array('state'=>'applied');
add_option($key,$pending,'',false);
try{
    // Kill only our dedicated fixture session. WordPress may reconnect;
    // either a verified CAS or a fail-closed exception is acceptable.
    $isolated=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    $isolated->suppress_errors(true);
    $connection=(int)$isolated->get_var('SELECT CONNECTION_ID()');
    dc_assert($connection>0&&$connection!==(int)$original->get_var('SELECT CONNECTION_ID()')&&$connection!==(int)$killer->get_var('SELECT CONNECTION_ID()'),'Independent fixture connection identified');
    dc_assert($killer->query('KILL CONNECTION '.$connection)!==false,'Fixture database connection terminated');
    $returned=false;
    try{
        $wpdb=$isolated;
        WP_MCP_Lock::transition($key,$pending,$running);
        $returned=true;
    }catch(Throwable $e){
        // No provider side effect is attempted when the durable transition fails.
    }finally{$wpdb=$original;}
    $state=WP_MCP_Lock::fresh_option($key);
    dc_assert(($state===$pending||$state===$running)&&(!$returned||$state===$running),'Disconnect cannot report success without committed state');
    if($state===$pending)WP_MCP_Lock::transition($key,$pending,$running);
    // Simulated effect has now occurred once; kill the separate completion session.
    $completion=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
    $completion->suppress_errors(true);
    $connection=(int)$completion->get_var('SELECT CONNECTION_ID()');
    dc_assert($connection>0&&$connection!==(int)$original->get_var('SELECT CONNECTION_ID()')&&$connection!==(int)$killer->get_var('SELECT CONNECTION_ID()'),'Completion fixture connection identified');
    dc_assert($killer->query('KILL CONNECTION '.$connection)!==false,'Completion connection terminated');
    $returned=false;
    try{$wpdb=$completion;WP_MCP_Lock::transition($key,$running,$done);$returned=true;}
    catch(Throwable $e){}finally{$wpdb=$original;}
    $state=WP_MCP_Lock::fresh_option($key);
    dc_assert(($state===$running||$state===$done)&&(!$returned||$state===$done),'Final-state disconnect cannot claim false completion');
    $blocked=false;try{WP_MCP_Lock::transition($key,$pending,$running);}catch(Exception $e){$blocked=true;}
    dc_assert($blocked,'Replay denied after connection loss and committed execution state');
}finally{$wpdb=$original;delete_option($key);$killer->close();}

// Real opposing InnoDB row locks using two independent native connections.
// Asynchronous first wait lets the second statement close the dependency cycle.
mysqli_report(MYSQLI_REPORT_OFF);
$host='127.0.0.1';$port=3306;
$a=new mysqli($host,DB_USER,DB_PASSWORD,DB_NAME,$port);
$b=new mysqli($host,DB_USER,DB_PASSWORD,DB_NAME,$port);
$table='mcp_ci_deadlock_'.bin2hex(random_bytes(6));
try{
    dc_assert(!$a->connect_errno&&!$b->connect_errno,'Two native database sessions connected');
    dc_assert($a->query("CREATE TABLE `$table` (id INT PRIMARY KEY, n INT NOT NULL) ENGINE=InnoDB")===true,'Isolated deadlock fixture table created');
    dc_assert($a->query("INSERT INTO `$table` VALUES (1,0),(2,0)")===true,'Deadlock fixture rows created');
    foreach(array($a,$b) as $conn){$conn->query('SET SESSION innodb_lock_wait_timeout=5');$conn->begin_transaction();}
    dc_assert($a->query("UPDATE `$table` SET n=n+1 WHERE id=1")&&$b->query("UPDATE `$table` SET n=n+1 WHERE id=2"),'Opposing row locks acquired');
    dc_assert($a->query("UPDATE `$table` SET n=n+1 WHERE id=2",MYSQLI_ASYNC)===true,'First blocked statement submitted');
    usleep(100000);
    $rb=$b->query("UPDATE `$table` SET n=n+1 WHERE id=1");
    $eb=$b->errno;
    // If B wins, A has already been selected as victim; release B promptly.
    if($rb)$b->commit();else $b->rollback();
    $read=array($a);$errors=array($a);$reject=array($a);
    dc_assert(mysqli_poll($read,$errors,$reject,10)>0,'Asynchronous deadlock result arrived');
    $ra=$a->reap_async_query();$ea=$a->errno;
    if($ra)$a->commit();else $a->rollback();
    dc_assert(($ea===1213&&$rb===true)||($eb===1213&&$ra===true),'Exactly one transaction selected as real deadlock victim');
    $rows=$a->query("SELECT n FROM `$table` ORDER BY id")->fetch_all(MYSQLI_NUM);
    dc_assert((int)$rows[0][0]===1&&(int)$rows[1][0]===1,'Victim rolled back; surviving transaction applied exactly once');
}finally{
    @$a->rollback();@$b->rollback();@$a->query("DROP TABLE IF EXISTS `$table`");
    $a->close();$b->close();
}
