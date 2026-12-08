<?php
// Installed as a must-use plugin only on the disposable CI WordPress instance.
if(!defined('ABSPATH')||wp_get_environment_type()!=='local')return;
add_action('wp_abilities_api_categories_init',function(){
    wp_register_ability_category('mcp-ci',array('label'=>'MCP CI','description'=>'Disposable integration tests'));
});
add_action('wp_abilities_api_init',function(){
    foreach(array('echo-read','permission-denied','write-test','internal-test') as $name){
        wp_register_ability('mcp-ci/'.$name,array(
            'label'=>$name,'description'=>'Disposable integration fixture','category'=>'mcp-ci',
            'input_schema'=>array('type'=>'object','properties'=>array('value'=>array('type'=>'integer')),'required'=>array('value'),'additionalProperties'=>false),
            'output_schema'=>array('type'=>'object','properties'=>array('value'=>array('type'=>'integer')),'required'=>array('value')),
            'execute_callback'=>function($input)use($name){if($name==='write-test')update_option('mcp_ci_ability_value',$input['value'],false);return array('value'=>$input['value']);},
            'permission_callback'=>function()use($name){return $name!=='permission-denied'&&current_user_can('manage_options');},
            'meta'=>array('show_in_rest'=>$name!=='internal-test','annotations'=>array('readonly'=>$name!=='write-test','destructive'=>false))
        ));
    }
});
add_action('rest_api_init',function(){
    register_rest_route('mcp-ci/v1','/read',array('methods'=>'GET','permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>function($r){return array('value'=>$r->get_param('value'),'context'=>$r->get_param('context'));}));
    register_rest_route('mcp-ci/v1','/denied',array('methods'=>'GET','permission_callback'=>'__return_false','callback'=>function(){return array('secret'=>'must not return');}));
});

add_action('rest_api_init',function(){
    register_rest_route('mcp-ci/v1','/write',array('methods'=>'POST','permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>function($r){update_option('mcp_ci_rest_value',(int)$r->get_param('value'),false);return new WP_REST_Response(array('ok'=>true),201);},'args'=>array('value'=>array('type'=>'integer','required'=>true))));
});
