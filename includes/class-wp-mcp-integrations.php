<?php
if (!defined('ABSPATH')) exit;
/** Explicit owner allowlists. No arbitrary REST proxy or arbitrary PHP execution. */
final class WP_MCP_Integrations {
    private static function schema($p,$r=array()){return array('type'=>'object','properties'=>$p,'required'=>$r,'additionalProperties'=>false);}
    public static function definitions(){
        $name=array('type'=>'string','maxLength'=>180);
        $json=array('type'=>'string','maxLength'=>30000);
        return array(
            array('wp_list_allowed_integrations','Discover the exact owner-allowlisted REST read routes and native read abilities.',self::schema(array()),true),
            array('wp_integration_rest_read','Invoke an exact owner-allowlisted GET route using native REST permissions; bounded response.',self::schema(array('route'=>$name,'query_json'=>$json),array('route')),true),
            array('wp_integration_ability_info','Get a registered and owner-allowlisted read ability schema.',self::schema(array('name'=>$name),array('name')),true),
            array('wp_integration_run_read_ability','Execute a specifically owner-reviewed read-only WordPress ability with native input validation and permission callback.',self::schema(array('name'=>$name,'input_json'=>$json),array('name')),true)
        );
    }
    public static function find($n){foreach(self::definitions() as $d)if($d[0]===$n)return $d;return null;}
    private static function cap(){if(!current_user_can('manage_options'))throw new Exception('Administrator permission required.');}
    private static function config($constant,$pattern){
        if(!defined($constant))return array();
        $raw=constant($constant);if(!is_array($raw)||count($raw)>100)throw new Exception('Invalid integration allowlist.');
        $out=array();
        foreach($raw as $v)if(is_string($v)&&preg_match($pattern,$v))$out[]=$v;
        return array_values(array_unique($out));
    }
    private static function routes(){
        // Exact literal paths only. No wildcards, URLs, query strings, encoded
        // paths, or access to the MCP endpoints themselves.
        $routes=self::config('WP_MCP_ALLOWED_REST_READS','~^/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+){1,9}$~D');
        return array_values(array_filter($routes,function($r){return strpos($r,'/wp-mcp/')!==0;}));
    }
    private static function abilities(){return self::config('WP_MCP_ALLOWED_READ_ABILITIES','~^[a-z0-9-]+/[a-z0-9-]+$~D');}
    private static function decode($json,$object=false){
        if(!is_string($json)||strlen($json)>30000)throw new Exception('Invalid JSON input.');
        $value=json_decode($json,false,24);
        if(json_last_error()!==JSON_ERROR_NONE||($object&&!is_object($value)))throw new Exception('Invalid JSON object.');
        return json_decode($json,true,24);
    }
    private static function bounded($data){
        if(is_wp_error($data))throw new Exception('Native operation failed: '.$data->get_error_code());
        $json=wp_json_encode($data);
        if(!is_string($json)||strlen($json)>300000)throw new Exception('Response exceeds 300 KB.');
        return $data;
    }
    private static function ability($name){
        if(!in_array($name,self::abilities(),true)||!function_exists('wp_get_ability')||!($a=wp_get_ability($name)))throw new Exception('Ability not installed or not explicitly allowlisted.');
        // Require native read-only annotation as well as operator review.
        $meta=$a->get_meta();
        if(($meta['show_in_rest']??false)!==true||($meta['annotations']['readonly']??null)!==true)throw new Exception('Ability lacks a native read-only annotation.');
        return $a;
    }
    public static function dispatch($n,$a){
        self::cap();
        if($n==='wp_list_allowed_integrations')return array('rest_get_routes'=>self::routes(),'read_abilities'=>self::abilities(),'abilities_available'=>function_exists('wp_get_ability'),'policy'=>'Owner-reviewed exact allowlists; no generic writes.');
        if($n==='wp_integration_rest_read'){
            $route=$a['route'];
            if(!in_array($route,self::routes(),true))throw new Exception('REST route not allowlisted.');
            $q=self::decode($a['query_json']??'{}',true);
            // Block transport/control parameters which can change routing or
            // impersonate another request. Limit pagination and response scope.
            foreach($q as $k=>$v){
                if(!is_string($k)||!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D',$k)||in_array(strtolower($k),array('rest_route','context','_method','_wpnonce','_jsonp','password','token','authorization'),true)||(!is_scalar($v)&&$v!==null))throw new Exception('Unsupported query parameter.');
            }
            if(isset($q['per_page'])&&(!is_numeric($q['per_page'])||(int)$q['per_page']<1||(int)$q['per_page']>50))throw new Exception('per_page must be 1..50.');
            $q['context']='view';
            $req=new WP_REST_Request('GET',$route);$req->set_query_params($q);$res=rest_do_request($req);
            if($res->is_error())throw new Exception('Native REST operation rejected: '.$res->get_status());
            return self::bounded($res->get_data());
        }
        $ab=self::ability($a['name']);
        if($n==='wp_integration_ability_info')return self::bounded(array('name'=>$a['name'],'description'=>$ab->get_description(),'input_schema'=>$ab->get_input_schema(),'output_schema'=>$ab->get_output_schema(),'read_only'=>true));
        if($n==='wp_integration_run_read_ability'){
            // execute() checks native permissions, input and output schemas.
            $input=isset($a['input_json'])?self::decode($a['input_json']):null;
            return self::bounded($ab->execute($input));
        }
        throw new Exception('Unknown integration operation.');
    }
}
