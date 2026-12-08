<?php
// Linking rules: Mohsen Tavoosi, https://mohsentavoosi.com/en/p-en/automate-internal-links-en/
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
function il_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo "OK: $msg\n";}
function il_group($words,$target='a',$cap=1,$extra=array()){
    return array_merge(array('url'=>home_url('/'.$target.'/'),'keywords'=>$words,'max_per_page'=>$cap),$extra);
}
function il_config($groups,$extra=array()){return array_merge(array('enabled'=>true,'groups'=>$groups),$extra);}
function il_render($groups,$areas,$extra=array(),$page='source',$id=123){
    $r=WP_MCP_Internal_Link_Engine::render($areas,il_config($groups,$extra),home_url('/'.$page.'/'),$id);
    il_assert($r['status']==='ok','Matcher completed without fallback');return $r;
}
function il_links($r){
    $out=array();
    foreach($r['areas'] as $i=>$html){
        $d=new DOMDocument('1.0','UTF-8');$old=libxml_use_internal_errors(true);
        try{$d->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET);}
        finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        foreach($d->getElementsByTagName('a') as $a)$out[]=array($a->textContent,$a->getAttribute('href'),$i);
    }
    return $out;
}
function il_texts($r){return array_column(il_links($r),0);}
function il_target($r,$i,$target){return (il_links($r)[$i][1]??null)===home_url('/'.$target.'/');}
function il_invalid($config){
    try{WP_MCP_Internal_Link_Engine::validate($config);return false;}catch(WP_MCP_Public_Error $e){return true;}
}
$g=il_group(array('book'));
$r=il_render(array($g),array('<p>a new notebook</p>'));il_assert($r['inserted']===0,'01 whole-word exclusion');
$r=il_render(array($g),array('<p>this book is great</p>'));il_assert(il_texts($r)===array('book'),'02 whole-word match');
$r=il_render(array(il_group(array('Second Home Loan','Get Second Home Loan'))),array('<p>how to Get Second Home Loan</p>'));il_assert(il_texts($r)===array('Get Second Home Loan'),'03 longest phrase wins');
$r=il_render(array(il_group(array('Second Home Loan'))),array('<p>how to Get Second Home Loan</p>'));il_assert(il_texts($r)===array('Second Home Loan'),'04 shorter phrase when alone in configuration');
$garage=array(il_group(array('garage door opener'),'a'),il_group(array('garage door'),'b'));
$r=il_render($garage,array('<p>garage door opener</p>'));il_assert(il_texts($r)===array('garage door opener')&&il_target($r,0,'a'),'05 cross-group longest phrase');
$fa=il_group(array('طراحی سایت'));
$zwnj="طراحی\u{200c}سایت";
$r=il_render(array($fa),array('<p>'.$zwnj.'</p>'));il_assert(il_texts($r)===array($zwnj),'06 ZWNJ enabled preserves exact text');
$r=il_render(array($fa),array('<p>'.$zwnj.'</p>'),array('zwnj_as_space'=>false));il_assert($r['inserted']===0,'07 ZWNJ disabled');
$r=il_render(array(il_group(array('security cameras'))),array('<p><a href="/manual/">network security cameras</a></p>'));il_assert($r['inserted']===0&&$r['rewritten']===0&&il_texts($r)===array('network security cameras'),'08 longer manual anchor untouched');
$r=il_render(array(il_group(array('home loan'))),array('<p><a href="/wrong/">home loan</a></p>'));il_assert($r['rewritten']===1&&il_target($r,0,'a'),'09 exact manual anchor wrong destination corrected at render time');
$r=il_render(array(il_group(array('SEO'))),array('<code>SEO</code><p title="SEO">No matching text</p>'));il_assert($r['inserted']===0,'10 forbidden nodes and attributes');
$r=il_render(array(il_group(array('SEO'),'source')),array('<p>SEO</p>'));il_assert($r['inserted']===0,'11 no self-link');
$r=il_render(array(il_group(array('SEO'))),array('<p>SEO SEO</p>','<p>SEO</p>'));il_assert($r['inserted']===1,'12 one cap across content areas');
$r=il_render(array(il_group(array('R&D'))),array('<p>R&amp;D</p>'));il_assert(il_texts($r)===array('R&D'),'13 decoded HTML entity matches');
il_assert(il_invalid(il_config(array(il_group(array('second mortgage'),'a'),il_group(array('second mortgage'),'b')))),'14 duplicate keyword rejected');
$r=il_render(array(il_group(array('SEO'))),array('<p>seo tips</p>'));il_assert(il_texts($r)===array('seo'),'15 case-insensitive preserves original');
$r=il_render($garage,array('<p>garage door opener … garage door opener again</p>'));il_assert(il_texts($r)===array('garage door opener'),'16 capped longest still reserves shorter span');
$r=il_render($garage,array('<p>garage door opener … what is a garage door</p>'));il_assert(il_texts($r)===array('garage door opener','garage door')&&il_target($r,1,'b'),'17 standalone shorter phrase');
$shoes=il_group(array('running shoes','running sneakers','jogging shoes'),'a',2);
$html='<p>jogging shoes … running sneakers … running shoes … jogging shoes</p>';
$r=il_render(array($shoes),array($html));il_assert(il_texts($r)===array('running sneakers','running shoes'),'18 ordered keyword diversity');
$r=il_render(array($shoes),array($html),array('diversity'=>false));il_assert(il_texts($r)===array('jogging shoes','running sneakers'),'19 textual order without diversity');
$r=il_render(array(il_group(array('running shoes','running sneakers'))),array('<p>running sneakers</p>','<p>running shoes</p>'));il_assert(il_texts($r)===array('running shoes')&&il_links($r)[0][2]===1,'20 diversity across two areas');
$r=il_render($garage,array('<p>garage door opener … garage door opener again</p>'),array('release_long_after_cap'=>true));il_assert(il_texts($r)===array('garage door opener','garage door')&&il_target($r,1,'b'),'21 release shorter phrase after longer cap');
// Additional security and edge regressions.
$r=il_render($garage,array('<p>garage door opener … garage door opener again</p>'),array('short_once_inside_long'=>true));il_assert(il_texts($r)===array('garage door opener','garage door'),'M3 second option once');
$r=il_render(array(il_group(array('SEO'),'a',4,array('max_per_paragraph'=>1))),array('<p>SEO SEO<br>SEO</p><p>SEO</p>'));il_assert($r['inserted']===3,'Tag and br paragraph boundaries');
$r=il_render(array(il_group(array('SEO'),'a',4,array('max_per_paragraph'=>1,'paragraph_mode'=>'heading'))),array('<p>SEO SEO</p><h2>Section</h2><p>SEO</p><p>SEO</p>','<h3>Other</h3><p>SEO</p>'));il_assert($r['inserted']===3,'Heading paragraph boundaries across fragments');
$r=il_render(array(il_group(array('SEO','search optimization'),'a',2)),array('<a href="/a/">SEO</a> SEO search optimization'));il_assert(il_texts($r)===array('SEO','search optimization'),'Correct manual link counts toward cap and diversity');
$r=il_render(array($fa),array('<p>طراحی سایت‌سازی</p>'));il_assert($r['inserted']===0,'ZWNJ suffix boundary excluded');
$r=il_render(array(il_group(array('home loan'))),array('<a href="#">home loan</a> <a href="mailto:a@example.test">home loan</a> <a>home loan</a>'));il_assert($r['rewritten']===0&&$r['inserted']===0,'Special manual anchors untouched');
$r=il_render(array(il_group(array('SEO'))),array('<nav>SEO</nav><div hidden>SEO</div><svg><text>SEO</text></svg><p>SEO</p>'));il_assert($r['inserted']===1&&il_texts($r)===array('SEO'),'Excluded regions and hidden nodes untouched');
il_assert(il_invalid(il_config(array(il_group(array('one'),'a'),il_group(array('two'),'a')))),'Duplicate target rejected');
il_assert(il_invalid(il_config(array(il_group(array('طراحی سایت'),'a'),il_group(array($zwnj),'b')))),'Normalized duplicate rejected');
il_assert(il_invalid(il_config(array(array('url'=>'javascript:alert(1)','keywords'=>array('bad'))))),'Javascript URL rejected');
il_assert(il_invalid(il_config(array(array('url'=>'https://external.example/','keywords'=>array('bad'))))),'External URL rejected by site policy');
il_assert(il_invalid(il_config(array($g),array('write_to_stored_content'=>true))),'Stored mode fails closed until recovery workflow');
$raw=array('<p>book</p>');
$r=WP_MCP_Internal_Link_Engine::render($raw,il_config(array($g),array('enabled'=>false)),home_url('/source/'),123);il_assert($r['areas']===$raw,'Off switch preserves bytes');
$r=WP_MCP_Internal_Link_Engine::render($raw,il_config(array($g),array('excluded_pages'=>array(123))),home_url('/source/'),123);il_assert($r['areas']===$raw,'Excluded page unchanged');
$r=il_render(array(il_group(array('book'),'a',1,array('only_on'=>array(456)))),$raw);il_assert($r['inserted']===0,'Group test-page restriction');
$r=WP_MCP_Internal_Link_Engine::render($raw,il_config(array($g)),home_url('/'),123,true);il_assert($r['areas']===$raw,'Home excluded by default');
// Native WordPress tool registration and staged configuration.
$admin=get_user_by('login','mcp-test-admin');$sub=get_user_by('login','mcp-test-subscriber');
if(!$admin||!$sub)throw new RuntimeException('Missing user fixtures.');
wp_set_current_user($admin->ID);
$names=array_column(WordPress_MCP_Bridge::registered_tools(),'name');
il_assert(in_array('wp_preview_internal_links',$names,true)&&in_array('wp_request_internal_linking',$names,true),'MCP tools registered');
$before=WP_MCP_Internal_Linking::dispatch('wp_get_internal_linking',array());$id=0;$proposal=null;
try{
    $id=wp_insert_post(array('post_title'=>'Internal linking CI fixture','post_content'=>'<p>book</p>','post_type'=>'post','post_status'=>'publish'),true);
    if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
    $config=il_config(array($g));
    $suggested=wp_insert_post(array('post_title'=>'book','post_content'=>'A published title fixture','post_type'=>'post','post_status'=>'publish'),true);
    if(is_wp_error($suggested))throw new RuntimeException($suggested->get_error_message());
    try{
        $suggestions=WP_MCP_Internal_Linking::dispatch('wp_suggest_internal_links',array('id'=>$id,'limit'=>20));
        il_assert(in_array($suggested,array_column($suggestions['suggestions'],'target_id'),true)&&$suggestions['stored_content_changed']===false,'Read-only title matching suggests actual published destination');
    }finally{wp_delete_post($suggested,true);}
    $other=wp_insert_post(array('post_title'=>'Second internal linking CI fixture','post_content'=>'<p>book</p>','post_type'=>'post','post_status'=>'publish'),true);
    if(is_wp_error($other))throw new RuntimeException($other->get_error_message());
    try{
        $group_render=new ReflectionMethod('WP_MCP_Internal_Linking','render_groups');$group_render->setAccessible(true);
        $areas=$group_render->invoke(null,array('<p>book</p>','<p>book</p>','<p>book</p>'),array($id=>array(0,1),$other=>array(2)),array('url'=>home_url('/'),'id'=>0,'home'=>false,'config'=>$config));
        il_assert(substr_count(implode('',$areas),'<a href=')===2&&strpos($areas[1],'<a href=')===false,'Listing fragments share one cap per post, not per listing');
    }finally{wp_delete_post($other,true);}
    $p=WP_MCP_Internal_Linking::dispatch('wp_preview_internal_links',array('id'=>$id,'config_json'=>wp_json_encode($config)));
    il_assert($p['inserted']===1&&get_post($id)->post_content==='<p>book</p>','Read-only preview leaves stored content intact');
    $args=array('expected_sha256'=>$before['sha256'],'config_json'=>wp_json_encode($config));
    $proposal=WP_MCP_Internal_Linking::dispatch('wp_request_internal_linking',$args);
    il_assert($proposal['state']==='pending'&&WP_MCP_Internal_Linking::dispatch('wp_get_internal_linking',array())['sha256']===$before['sha256'],'MCP config write requires browser review');
    $decide=new ReflectionMethod('WP_MCP_Operation_Review','decide');$decide->setAccessible(true);
    $res=$decide->invoke(null,$proposal['proposal_id'],'approve');
    il_assert($res['state']==='applied'&&WP_MCP_Internal_Linking::dispatch('wp_get_internal_linking',array())['config']['enabled'],'Reviewed config applied');
    $bad=$args;$bad['config_json']='{"enabled":true,"groups":[{"url":"javascript:alert(1)","keywords":["book"]}]}';
    $blocked=false;try{WP_MCP_Internal_Linking::review_operation($bad,true);}catch(WP_MCP_Public_Error $e){$blocked=true;}
    il_assert($blocked&&WP_MCP_Internal_Linking::dispatch('wp_get_internal_linking',array())['config']['enabled'],'Invalid replacement does not change existing settings');
    wp_set_current_user($sub->ID);$blocked=false;
    try{WP_MCP_Internal_Linking::dispatch('wp_get_internal_linking',array());}catch(WP_MCP_Public_Error $e){$blocked=true;}
    il_assert($blocked,'Subscriber denied settings');
}finally{
    wp_set_current_user($admin->ID);update_option(WP_MCP_Internal_Linking::OPTION,$before['config'],false);
    if(is_int($id)&&$id)wp_delete_post($id,true);
    if($proposal)delete_option('wp_mcp_operation_'.$proposal['proposal_id']);
}
echo "Internal linking regression suite finished.\n";
