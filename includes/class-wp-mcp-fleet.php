<?php
if (!defined('ABSPATH')) exit;
/** Opt-in read-only hub for independently hosted WordPress MCP sites.
 * Credentials are provisioned by the site owner in wp-config.php, never by MCP.
 * No arbitrary URL, tool name or write operation is accepted.
 */
final class WP_MCP_Fleet {
    private static function schema($p=array(),$r=array()){return array('type'=>'object','properties'=>$p,'required'=>$r,'additionalProperties'=>false);}
    public static function definitions(){
        $key=array('type'=>'string','pattern'=>'^[a-z0-9][a-z0-9-]{0,47}$');
        return array(
            array('wp_fleet_list_sites','List the locally configured independent sites without credentials. Administrator only.',self::schema(),true),
            array('wp_fleet_check_sites','Read identity and connectivity of up to five configured sites. No remote writes.',self::schema(array('sites'=>array('type'=>'array','items'=>$key,'minItems'=>1,'maxItems'=>5,'uniqueItems'=>true)),array('sites')),true),
            array('wp_fleet_request_plugin_actions','Submit separate browser approval requests for installed plugin actions on up to five configured sites; no plugin is changed by this tool.',self::schema(array('items'=>array('type'=>'array','minItems'=>1,'maxItems'=>5,'items'=>self::schema(array('site'=>$key,'plugin'=>array('type'=>'string','maxLength'=>200),'action'=>array('type'=>'string','enum'=>array('activate','deactivate'))),array('site','plugin','action')))),array('items')),false),
            array('wp_fleet_inventory','Read plugin and theme inventories for a configured site; its remote account must have the necessary capabilities.',self::schema(array('site'=>$key,'kind'=>array('type'=>'string','enum'=>array('plugins','themes','health'))),array('site','kind')),true)
        );
    }
    public static function find($n){foreach(self::definitions() as $d)if($d[0]===$n)return $d;return null;}
    private static function cap(){if(!current_user_can('manage_options'))throw new Exception('Administrator permission required.');}
    private static function configured(){
        $all=defined('WP_MCP_FLEET_SITES')?WP_MCP_FLEET_SITES:array();$out=array();
        if(!is_array($all))return $out;
        foreach(array_slice($all,0,50,true) as $key=>$v){
            if(!is_string($key)||!preg_match('/^[a-z0-9][a-z0-9-]{0,47}$/D',$key)||!is_array($v))continue;
            $url=$v['endpoint']??'';$user=$v['username']??'';$pass=$v['application_password']??'';
            if(!is_string($url)||!is_string($user)||!is_string($pass)||$user===''||$pass===''||strpos($user,':')!==false||preg_match('/[\r\n]/',$user.$pass))continue;
            $u=wp_parse_url($url);
            if(!is_array($u)||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])||isset($u['fragment'])||isset($u['query'])||($u['port']??443)!==443||!preg_match('~/wp-json/wp-mcp/v1/mcp/?$~D',$u['path']??''))continue;
            if(!wp_http_validate_url($url))continue;
            $label=is_string($v['label']??null)?sanitize_text_field($v['label']):$key;
            $out[$key]=array('endpoint'=>$url,'username'=>$user,'password'=>$pass,'label'=>$label,'allow_approval_requests'=>($v['allow_approval_requests']??false)===true);
        }
        return $out;
    }
    private static function call($site,$tool,$args=array()){
        $allowed=array('wp_site_info','wp_system_health','wp_list_installed_plugins','wp_list_installed_themes','wp_request_plugin_action');
        if($tool==='wp_request_plugin_action'&&!$site['allow_approval_requests'])throw new Exception('Remote approval requests not enabled for this site.');
        if(!in_array($tool,$allowed,true))throw new Exception('Remote tool not allowlisted.');
        $id=bin2hex(random_bytes(12));
        $res=wp_safe_remote_post($site['endpoint'],array(
            'timeout'=>6,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>350000,
            'headers'=>array('Authorization'=>'Basic '.base64_encode($site['username'].':'.$site['password']),'Content-Type'=>'application/json','Accept'=>'application/json'),
            'body'=>wp_json_encode(array('jsonrpc'=>'2.0','id'=>$id,'method'=>'tools/call','params'=>array('name'=>$tool,'arguments'=>(object)$args)))
        ));
        if(is_wp_error($res))throw new Exception('Remote connection failed.');
        if(wp_remote_retrieve_response_code($res)!==200)throw new Exception('Remote HTTP status '.wp_remote_retrieve_response_code($res).'.');
        $j=json_decode(wp_remote_retrieve_body($res),true);
        if(!is_array($j)||($j['jsonrpc']??'')!=='2.0'||($j['id']??'')!==$id||!empty($j['error'])||!empty($j['result']['isError'])||!isset($j['result']['structuredContent']['result']))throw new Exception('Remote tool rejected or returned an incompatible response.');
        $result=$j['result']['structuredContent']['result'];
        // Never forward unvalidated arbitrary data, or response text containing credentials.
        if($tool==='wp_request_plugin_action'){
            if(!is_array($result)||($result['state']??'')!=='pending'||!preg_match('/^[a-f0-9]{32}$/D',$result['approval_id']??''))throw new Exception('Invalid remote approval response.');
            $url=$result['approval_url']??'';$u=wp_parse_url($url);$base=wp_parse_url($site['endpoint']);
            if(!is_array($u)||($u['scheme']??'')!=='https'||strcasecmp($u['host']??'',$base['host']??'')!==0||isset($u['user'])||isset($u['pass'])||($u['port']??443)!==443||!preg_match('~/wp-admin/options-general\.php$~D',$u['path']??''))throw new Exception('Invalid remote review URL.');
            return array('approval_id'=>$result['approval_id'],'state'=>'pending','approval_url'=>esc_url_raw($url),'expires_in'=>(int)($result['expires_in']??0));
        }
        if($tool==='wp_site_info'){
            if(!is_array($result))throw new Exception('Invalid remote identity.');
            $out=array();foreach(array('name','url','locale','wordpress','woocommerce','currency') as $k)if(isset($result[$k])&&is_scalar($result[$k]))$out[$k]=sanitize_text_field((string)$result[$k]);return $out;
        }
        if($tool==='wp_system_health'){
            if(!is_array($result))throw new Exception('Invalid remote health.');
            $out=array();foreach(array('wordpress','php','https','multisite','theme','memory_limit','upload_limit','cron_disabled','debug_enabled','scope') as $k)if(isset($result[$k])&&is_scalar($result[$k]))$out[$k]=is_string($result[$k])?sanitize_text_field($result[$k]):$result[$k];return $out;
        }
        if(!is_array($result))throw new Exception('Invalid inventory.');
        $out=array();foreach(array_slice($result,0,300) as $row){if(!is_array($row))continue;$item=array();foreach(array('plugin','theme','name','version','active','update') as $k)if(isset($row[$k])&&is_scalar($row[$k]))$item[$k]=is_string($row[$k])?sanitize_text_field($row[$k]):$row[$k];$out[]=$item;}return $out;
    }
    public static function dispatch($n,$a){
        self::cap();$all=self::configured();
        if($n==='wp_fleet_list_sites'){
            $rows=array();foreach($all as $key=>$site)$rows[]=array('id'=>$key,'label'=>$site['label'],'endpoint'=>$site['endpoint'],'approval_requests'=>$site['allow_approval_requests']);return array('sites'=>$rows,'mode'=>'configured_read_only','limit'=>50);
        }
        if($n==='wp_fleet_check_sites'){
            $rows=array();foreach($a['sites'] as $key){if(!isset($all[$key])){$rows[]=array('site'=>$key,'ok'=>false,'error'=>'Site not configured.');continue;}
                try{$rows[]=array('site'=>$key,'ok'=>true,'identity'=>self::call($all[$key],'wp_site_info'));}
                catch(Throwable $e){$rows[]=array('site'=>$key,'ok'=>false,'error'=>$e->getMessage());}
            }return $rows;
        }
        if($n==='wp_fleet_request_plugin_actions'){
            $rows=array();$seen=array();
            foreach($a['items'] as $item){
                $key=$item['site'];$fingerprint=$key.'|'.$item['plugin'];
                if(isset($seen[$fingerprint])){$rows[]=array('site'=>$key,'ok'=>false,'error'=>'Duplicate site/plugin pair.');continue;}
                $seen[$fingerprint]=true;
                if(!isset($all[$key])){$rows[]=array('site'=>$key,'ok'=>false,'error'=>'Site not configured.');continue;}
                try{$rows[]=array('site'=>$key,'plugin'=>$item['plugin'],'ok'=>true,'approval'=>self::call($all[$key],'wp_request_plugin_action',array('plugin'=>$item['plugin'],'action'=>$item['action'])));}
                catch(Throwable $e){$rows[]=array('site'=>$key,'plugin'=>$item['plugin'],'ok'=>false,'error'=>$e->getMessage());}
            }
            return array('results'=>$rows,'mode'=>'approval_requests_only','remote_changes_applied'=>false);
        }
        if($n==='wp_fleet_inventory'){
            $key=$a['site'];if(!isset($all[$key]))throw new Exception('Site not configured.');
            $tools=array('plugins'=>'wp_list_installed_plugins','themes'=>'wp_list_installed_themes','health'=>'wp_system_health');return array('site'=>$key,'data'=>self::call($all[$key],$tools[$a['kind']]));
        }
        throw new Exception('Unknown fleet tool.');
    }
}
