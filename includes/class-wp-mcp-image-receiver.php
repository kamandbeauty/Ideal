<?php
if (!defined('ABSPATH')) exit;
/** Receive actual file bytes from a client using HTTPS multipart/form-data. */
final class WP_MCP_Image_Receiver {
    public static function boot(){add_action('rest_api_init',array(__CLASS__,'routes'));}
    public static function routes(){
        register_rest_route('wp-mcp/v1','/images',array('methods'=>'POST','permission_callback'=>array(__CLASS__,'authorize'),'callback'=>array(__CLASS__,'receive')));
    }
    public static function authorize(WP_REST_Request $r){
        if(!is_ssl())return new WP_Error('mcp_https_required','HTTPS required.',array('status'=>403));
        $origin=(string)$r->get_header('origin');
        if($origin!==''&&$origin!==WP_MCP_OAuth::issuer())return new WP_Error('mcp_origin','Origin denied.',array('status'=>403));
        $h=(string)$r->get_header('authorization');
        if(stripos($h,'Bearer ')===0){
            $identity=WP_MCP_OAuth::identity($h);
            if(!$identity||!in_array(WP_MCP_OAuth::WRITE,$identity['scopes'],true))return new WP_Error('mcp_auth','Valid write token required.',array('status'=>401));
            wp_set_current_user($identity['uid']);
        } elseif(stripos($h,'Basic ')!==0||!is_user_logged_in()){
            return new WP_Error('mcp_auth','Authenticated write client required.',array('status'=>401));
        }
        return current_user_can('upload_files')?true:new WP_Error('mcp_permission','Upload permission required.',array('status'=>403));
    }
    public static function receive(WP_REST_Request $r){
        $files=$r->get_file_params();$f=$files['image']??null;
        if(!is_array($f)||($f['error']??1)!==UPLOAD_ERR_OK||!isset($f['tmp_name'])||!is_uploaded_file($f['tmp_name']))return new WP_Error('mcp_image','Send a multipart image file.',array('status'=>400));
        $size=filesize($f['tmp_name']);
        if(!$size||$size>5*1024*1024)return new WP_Error('mcp_size','Maximum 5 MiB.',array('status'=>413));
        $data=array('filename'=>sanitize_file_name($f['name']),'base64'=>base64_encode(file_get_contents($f['tmp_name'])));
        $p=$r->get_body_params();
        foreach(array('alt','title','caption','description') as $k){
            if(isset($p[$k])){
                if(!is_string($p[$k])||strlen($p[$k])>20000)return new WP_Error('mcp_metadata','Invalid image metadata.',array('status'=>400));
                $data[$k]=sanitize_textarea_field($p[$k]);
            }
        }
        if(trim($data['alt']??'')==='')return new WP_Error('mcp_alt','Provide meaningful image ALT text.',array('status'=>400));
        try{
            $result=WP_MCP_Store_Tools::dispatch('wp_upload_image',$data);
            return new WP_REST_Response($result,201,array('Cache-Control'=>'no-store'));
        }catch(Throwable $e){return new WP_Error('mcp_upload_failed',$e->getMessage(),array('status'=>400));}
    }
}
