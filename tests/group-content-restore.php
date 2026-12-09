<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function gr_assert($v,$msg){if(!$v)throw new RuntimeException($msg);echo "OK: $msg\n";}
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$decide=new ReflectionMethod('WP_MCP_Operation_Review','decide');$decide->setAccessible(true);
$ids=array();$items=array();$proposals=array();
function gr_stage($items){return WP_MCP_Content_Recovery::dispatch('wp_request_group_content_restore',array('items'=>$items));}
try{
    for($i=0;$i<2;$i++){
        $id=wp_insert_post(array('post_type'=>'post','post_status'=>'draft','post_title'=>'Group original '.$i,'post_content'=>'Original group body '.$i),true);
        if(is_wp_error($id))throw new RuntimeException('Fixture creation failed.');
        $ids[]=$id;$cp=WP_MCP_Content_Recovery::capture($id);
        wp_update_post(array('ID'=>$id,'post_title'=>'Group changed '.$i));
        $state=WP_MCP_Content_Recovery::dispatch('wp_get_content_checkpoint_state',array('id'=>$id));
        $items[]=array('id'=>$id,'checkpoint_id'=>$cp['checkpoint_id'],'expected_sha256'=>$state['sha256']);
    }
    $blocked=false;try{gr_stage(array($items[0],$items[0]));}catch(Exception $e){$blocked=true;}
    gr_assert($blocked,'Duplicate group targets denied');
    $p=gr_stage($items);$proposals[]=$p['proposal_id'];
    gr_assert(get_post($ids[0])->post_title==='Group changed 0','Group waits for approval');
    $lock='wp_mcp_builder_lock_'.$ids[1];gr_assert(WP_MCP_Lock::acquire($lock),'Competing content lock acquired');
    try{$r=$decide->invoke(null,$p['proposal_id'],'approve');gr_assert($r['state']==='needs_review'&&get_post($ids[0])->post_title==='Group changed 0','Busy second item prevents every content write');}
    finally{WP_MCP_Lock::release($lock);}
    $p=gr_stage($items);$proposals[]=$p['proposal_id'];
    wp_update_post(array('ID'=>$ids[1],'post_title'=>'Concurrent change'));
    $r=$decide->invoke(null,$p['proposal_id'],'approve');
    gr_assert($r['state']==='needs_review'&&get_post($ids[0])->post_title==='Group changed 0','Stale second item prevents every content write');
    $items[1]['expected_sha256']=WP_MCP_Content_Recovery::dispatch('wp_get_content_checkpoint_state',array('id'=>$ids[1]))['sha256'];
    $p=gr_stage($items);$proposals[]=$p['proposal_id'];
    $r=$decide->invoke(null,$p['proposal_id'],'approve');
    gr_assert($r['state']==='applied'&&get_post($ids[0])->post_title==='Group original 0'&&get_post($ids[1])->post_title==='Group original 1','Approved group restored both originals');
    $j=$r['group_journal'];
    gr_assert($j['state']==='completed'&&count($j['items'])===2&&$j['items'][$ids[0]]['state']==='restored'&&!empty($j['items'][$ids[1]]['undo']),'Durable per-item journal contains undo checkpoints');
    // Restore pre-group state with the recorded undo checkpoints.
    $undo=array();
    foreach($ids as $id)$undo[]=array('id'=>$id,'checkpoint_id'=>$j['items'][$id]['undo'],'expected_sha256'=>WP_MCP_Content_Recovery::dispatch('wp_get_content_checkpoint_state',array('id'=>$id))['sha256']);
    $p=gr_stage($undo);$proposals[]=$p['proposal_id'];$r=$decide->invoke(null,$p['proposal_id'],'approve');
    gr_assert($r['state']==='applied'&&get_post($ids[0])->post_title==='Group changed 0'&&get_post($ids[1])->post_title==='Concurrent change','Group undo checkpoints restore pre-group content');
}finally{
    foreach($ids as $id)wp_delete_post($id,true);
    foreach($proposals as $p){delete_option('wp_mcp_operation_'.$p);delete_option('wp_mcp_group_restore_'.$p);}
}
