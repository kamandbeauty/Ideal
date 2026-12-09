<?php
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
$call=new ReflectionMethod('WordPress_MCP_Bridge','call_tool');$call->setAccessible(true);
$content='<p id="mcp-safe">Visible fixture</p><script>window.__mcp_xss=1;</script><img src="/missing-fixture.png" onerror="window.__mcp_xss=2"><a id="mcp-link" href="javascript:window.__mcp_xss=3">Unsafe link</a>';
$res=$call->invoke(null,1,array('name'=>'wp_create_content','arguments'=>array('type'=>'post','title'=>'Browser XSS fixture','content'=>$content,'status'=>'publish')))->get_data()['result'];
if($res['isError'])throw new RuntimeException('Fixture creation failed');
$id=$res['structuredContent']['result']['id'];
$settings=WP_MCP_Site_Settings::dispatch('wp_get_site_settings',array());
$proposal=WP_MCP_Site_Settings::dispatch('wp_request_site_settings',array('expected_sha256'=>$settings['sha256'],'title'=>'Browser approval fixture','tagline'=>'<img id="mcp-review-injection" src=x onerror="window.__mcp_xss=4">Safe tagline'));
echo wp_json_encode(array('post_id'=>$id,'proposal_id'=>$proposal['proposal_id'],'review_url'=>$proposal['review_url'],'old_title'=>$settings['title']));
