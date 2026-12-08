<?php
if (!defined('ABSPATH')||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable WordPress required.');
$admin=get_user_by('login','mcp-test-admin');wp_set_current_user($admin->ID);
function skill_assert($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$root=dirname(__DIR__).'/skills';
$catalog=WP_MCP_Skills::catalog();
$names=array_column(WordPress_MCP_Bridge::registered_tools(),null,'name');
$checks=0;$skipped=0;
foreach(glob($root.'/*/skill.json') as $path){
    $m=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $id=basename(dirname($path));$body=file_get_contents(dirname($path).'/SKILL.md');
    skill_assert($m['id']===$id&&preg_match('/^[23]\.\d+\.\d+$/D',$m['version'])===1&&isset($catalog[$id]),'Invalid manifest '.$id);
    foreach(array('محدوده و سازگاری','پیش‌نیاز و ورودی','مراحل عملیاتی','نمونه فراخوانی ابزار','خطاها و مسیر جایگزین','معیار پذیرش و کنترل کیفیت','امنیت و گزارش نهایی','منابع رسمی برای بازبینی دوره‌ای') as $heading)skill_assert(strpos($body,'## '.$heading)!==false,'Missing section '.$id.' '.$heading);
    $state=WP_MCP_Skills::dispatch('wp_check_skill',array('id'=>$id));
    $missing=array_values(array_diff($m['required_tools'],array_keys($names)));
    skill_assert($state['missing_tools']===$missing,'Wrong missing tools: '.$id);
    skill_assert($state['ready']===(!$missing&&!$state['missing_dependencies']&&$state['enabled']),'Wrong readiness: '.$id);
    skill_assert(!empty($state['references'])&&$state['reviewed_on']===$m['reviewed_on'],'Review metadata missing: '.$id);
    if($state['ready']){
        $got=WP_MCP_Skills::dispatch('wp_get_skill',array('id'=>$id));
        skill_assert($got['instructions']===$body&&$got['execution']==='advisory_only','Skill load mismatch '.$id);
    }
    skill_assert(preg_match('/\x60\x60\x60json\s*(.*?)\s*\x60\x60\x60/s',$body,$matches)===1,'Missing JSON example '.$id);
    $example=json_decode($matches[1],true,512,JSON_THROW_ON_ERROR);
    skill_assert(in_array($example['name'],$m['required_tools'],true),'Example tool not required: '.$id);
    if(!isset($names[$example['name']])){$skipped++;continue;}
    $args=json_decode(str_replace(array('<HASH>','<CONTAINER_ID>','<ELEMENT_ID>'),array(str_repeat('a',64),'abc12345','abc12345'),wp_json_encode($example['arguments'])),true);
    $schema=$names[$example['name']]['inputSchema'];$schema['additionalProperties']=false;
    $ok=rest_validate_value_from_schema($args,$schema,'arguments');
    skill_assert(!is_wp_error($ok),'Example schema mismatch '.$id.': '.(is_wp_error($ok)?$ok->get_error_message():''));
    $checks++;
}
skill_assert(count($catalog)>=45&&$checks>0,'Expected complete catalog');
$old=get_option(WP_MCP_Skills::OPTION,array());
try{
    update_option(WP_MCP_Skills::OPTION,array_merge($old,array('wordpress-content')));
    $r=WP_MCP_Skills::dispatch('wp_check_skill',array('id'=>'wordpress-content'));
    skill_assert(!$r['enabled']&&!$r['ready'],'Disabled skill marked ready');
    $denied=false;try{WP_MCP_Skills::dispatch('wp_get_skill',array('id'=>'wordpress-content'));}catch(Exception $e){$denied=true;}
    skill_assert($denied,'Disabled skill load allowed');
}finally{update_option(WP_MCP_Skills::OPTION,$old);}
echo "OK: ".count($catalog)." skill manifests and guides; $checks available examples schema-validated; $skipped examples skipped for unavailable tools. No sample writes executed.\n";
