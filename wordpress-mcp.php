<?php
/**
 * Plugin Name: WordPress MCP Bridge
 * Description: Exposes a permission-aware Model Context Protocol endpoint for managing WordPress content.
 * Version: 1.0.0-rc.1
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: MIT
 */

if (!defined('ABSPATH')) { exit; }

require_once __DIR__ . '/includes/class-wp-mcp-public-error.php';
require_once __DIR__ . '/includes/class-wp-mcp-lock.php';
require_once __DIR__ . '/includes/class-wp-mcp-receipt.php';
WP_MCP_Receipt::boot();
require_once __DIR__ . '/includes/class-wp-mcp-stock.php';
require_once __DIR__ . '/includes/class-wp-mcp-stable-file.php';
require_once __DIR__ . '/includes/class-wp-mcp-temp.php';
WP_MCP_Temp::boot();
require_once __DIR__ . '/includes/class-wp-mcp-security-policy.php';
require_once __DIR__ . '/includes/class-wp-mcp-step-up.php';
require_once __DIR__ . '/includes/class-wp-mcp-audit-log.php';
WP_MCP_Audit_Log::boot();
WP_MCP_Security_Policy::boot();

require_once __DIR__ . '/includes/class-wp-mcp-oauth.php';
require_once __DIR__ . '/includes/class-wp-mcp-store-tools.php';
require_once __DIR__ . '/includes/class-wp-mcp-skills.php';
WP_MCP_OAuth::boot();
WP_MCP_Skills::boot();
require_once __DIR__ . '/includes/class-wp-mcp-image-receiver.php';
WP_MCP_Image_Receiver::boot();
require_once __DIR__ . '/includes/class-wp-mcp-editorial.php';
WP_MCP_Editorial::boot();
require_once __DIR__ . '/includes/class-wp-mcp-yoast.php';
require_once __DIR__ . '/includes/class-wp-mcp-builders.php';
require_once __DIR__ . '/includes/class-wp-mcp-admin-tools.php';
WP_MCP_Admin_Tools::boot();
require_once __DIR__ . '/includes/class-wp-mcp-batch.php';
WP_MCP_Batch::boot();
require_once __DIR__ . '/includes/class-wp-mcp-theme-preview.php';
require_once __DIR__ . '/includes/class-wp-mcp-pagespeed.php';
WP_MCP_Theme_Preview::boot();
require_once __DIR__ . '/includes/class-wp-mcp-block-theme.php';
WP_MCP_Block_Theme::boot();
require_once __DIR__ . '/includes/class-wp-mcp-elementor-editor.php';
WP_MCP_Elementor_Editor::boot();
require_once __DIR__ . '/includes/class-wp-mcp-elementor-shop.php';
WP_MCP_Elementor_Shop::boot();
require_once __DIR__ . '/includes/class-wp-mcp-catalog.php';
require_once __DIR__ . '/includes/class-wp-mcp-commerce.php';
WP_MCP_Commerce::boot();
require_once __DIR__ . '/includes/class-wp-mcp-integrations.php';
require_once __DIR__ . '/includes/class-wp-mcp-operation-review.php';
WP_MCP_Operation_Review::boot();
require_once __DIR__ . '/includes/class-wp-mcp-package-integrity.php';
require_once __DIR__ . '/includes/class-wp-mcp-plugin-packages.php';
require_once __DIR__ . '/includes/class-wp-mcp-theme-workspace.php';
WP_MCP_Theme_Workspace::boot();
require_once __DIR__ . '/includes/class-wp-mcp-file-transfer.php';
require_once __DIR__ . '/includes/class-wp-mcp-site-settings.php';
require_once __DIR__ . '/includes/class-wp-mcp-content-recovery.php';
require_once __DIR__ . '/includes/class-wp-mcp-package-recovery.php';
require_once __DIR__ . '/includes/class-wp-mcp-host-recovery.php';
WP_MCP_Host_Recovery::boot();
require_once __DIR__ . '/includes/class-wp-mcp-security-review.php';
require_once __DIR__ . '/includes/class-wp-mcp-theme-packages.php';
require_once __DIR__ . '/includes/class-wp-mcp-seo-audit.php';
require_once __DIR__ . '/includes/class-wp-mcp-image-optimization.php';
require_once __DIR__ . '/includes/class-wp-mcp-store-reports.php';
require_once __DIR__ . '/includes/class-wp-mcp-rank-math.php';
require_once __DIR__ . '/includes/class-wp-mcp-link-audit.php';
require_once __DIR__ . '/includes/class-wp-mcp-internal-link-engine.php';
require_once __DIR__ . '/includes/class-wp-mcp-internal-linking.php';
WP_MCP_Internal_Linking::boot();
require_once __DIR__ . '/includes/class-wp-mcp-elementor-kit.php';
require_once __DIR__ . '/includes/class-wp-mcp-widget-layout.php';
require_once __DIR__ . '/includes/class-wp-mcp-php-log-summary.php';
register_activation_hook(__FILE__,array('WP_MCP_Admin_Tools','activate'));
register_activation_hook(__FILE__,array('WP_MCP_Audit_Log','install'));
register_deactivation_hook(__FILE__,array('WP_MCP_Admin_Tools','deactivate'));
register_activation_hook(__FILE__, array('WP_MCP_OAuth', 'install'));
register_deactivation_hook(__FILE__, array('WP_MCP_OAuth', 'deactivate'));

final class WordPress_MCP_Bridge {
    const VERSION = '1.0.0-rc.1';
    const NS = 'wp-mcp/v1';

    const PROTOCOLS = array('2025-11-25','2025-06-18','2025-03-26');
    private static $delegation=null;
    public static function delegation(){return self::$delegation;}
    public static function boot() { add_action('rest_api_init', array(__CLASS__, 'routes')); }

    public static function routes() {
        register_rest_route(self::NS, '/mcp', array(
            'methods' => array('GET', 'POST', 'DELETE'),
            'callback' => array(__CLASS__, 'handle'),
            'permission_callback' => array(__CLASS__, 'authorized'),
        ));
    }

    public static function authorized(WP_REST_Request $request) {
        if(WP_MCP_Security_Policy::stopped())return WP_MCP_Security_Policy::stop_error();
        if (!is_ssl()) return new WP_Error('mcp_https_required','HTTPS required.',array('status'=>403));
        $origin = (string) $request->get_header('origin');
        if ($origin !== '' && $origin !== WP_MCP_OAuth::issuer()) {
            return new WP_Error('invalid_origin', 'Origin not allowed.', array('status'=>403));
        }
        // Discovery may be public when OAuth is enabled; all actual calls are checked below.
        return WP_MCP_OAuth::enabled() || is_user_logged_in() ? true : new WP_Error('rest_not_logged_in', 'Authentication required.', array('status' => 401));
    }

    private static function authorize_tool(WP_REST_Request $request, $id, $params) {
        $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
        $scope = null;
        foreach (self::tools() as $tool) {
            if ($tool['name'] === $name) {
                $scope = WP_MCP_OAuth::tool_scope($name,$tool['annotations']['readOnlyHint']);
                break;
            }
        }
        if ($scope === null) return self::rpc_error($id,-32602,'Unknown tool.');
        $header = (string) $request->get_header('authorization');
        if (stripos($header,'Bearer') === 0) {
            $identity = WP_MCP_OAuth::identity($header);
            if ($identity && in_array($scope,$identity['scopes'],true)) {
                $admit=WP_MCP_Security_Policy::admit($identity['uid'],$name);
                if(is_wp_error($admit))return $admit;
                $prior=get_current_user_id();$old=self::$delegation;
                try{
                    wp_set_current_user($identity['uid']);
                    self::$delegation=WP_MCP_OAuth::job_authority($identity,$name);
                    $response=self::call_tool($id,$params);
                    $response->header('Cache-Control','no-store');
                    return $response;
                }finally{self::$delegation=$old;wp_set_current_user($prior);}
            }
            $error = $identity ? 'insufficient_scope' : 'invalid_token';
            if (WP_MCP_OAuth::enabled()) return new WP_REST_Response(array('error'=>$error),$identity ? 403 : 401,array('WWW-Authenticate'=>WP_MCP_OAuth::challenge($scope,$error),'Cache-Control'=>'no-store'));
        } elseif (is_user_logged_in() && !WP_MCP_OAuth::granular()) {
            $admit=WP_MCP_Security_Policy::admit(get_current_user_id(),$name);
            if(is_wp_error($admit))return $admit;
            $response = self::call_tool($id,$params);
            $response->header('Cache-Control','no-store');
            return $response;
        } else {
            $error = 'invalid_token';
        }
        if (!WP_MCP_OAuth::enabled()) return new WP_REST_Response(array('error'=>'unauthorized'),401);
        $challenge = WP_MCP_OAuth::challenge($scope,$error);
        $response = self::rpc_result($id,array('isError'=>true,'content'=>array(array('type'=>'text','text'=>'Authorization required.')),'_meta'=>array('mcp/www_authenticate'=>array($challenge))));
        $response->header('WWW-Authenticate',$challenge);
        $response->header('Cache-Control','no-store');
        return $response;
    }

    public static function handle(WP_REST_Request $request) {
        if(WP_MCP_Security_Policy::stopped())return WP_MCP_Security_Policy::stop_error();
        if ($request->get_method() === 'GET') {
            return new WP_REST_Response(null, 405, array('Allow' => 'POST'));
        }
        if ($request->get_method() === 'DELETE') { return new WP_REST_Response(null, 405, array('Allow'=>'POST')); }

        $principal=get_current_user_id()?'user:'.get_current_user_id():'ip:'.WP_MCP_OAuth::remote_address();
        if(!WP_MCP_OAuth::throttle('mcp_global','site',600)||!WP_MCP_OAuth::throttle('mcp',$principal,180))return new WP_REST_Response(array('error'=>'rate_limit'),429,array('Retry-After'=>'60','Cache-Control'=>'no-store'));
        $body_raw=$request->get_body();
        if(strlen($body_raw)>8*1024*1024)return new WP_REST_Response(array('error'=>'request_too_large'),413,array('Cache-Control'=>'no-store'));
        $content_type=strtolower(trim(explode(';',(string)$request->get_header('content-type'))[0]));
        if($content_type!=='application/json')return new WP_REST_Response(array('error'=>'unsupported_media_type'),415,array('Cache-Control'=>'no-store'));
        $accept=strtolower((string)$request->get_header('accept'));
        // Streamable HTTP clients may advertise both JSON and SSE; this stateless
        // server returns JSON only. Wildcards and JSON-only legacy clients work.
        if($accept!==''&&strpos($accept,'application/json')===false&&strpos($accept,'*/*')===false&&strpos($accept,'application/*')===false)return new WP_REST_Response(array('error'=>'not_acceptable'),406);
        $version=(string)$request->get_header('mcp-protocol-version');
        if($version!==''&&!in_array($version,self::PROTOCOLS,true))return new WP_REST_Response(array('error'=>'unsupported_protocol_version'),400);
        $decoded=json_decode($body_raw,false,64);
        if(json_last_error()!==JSON_ERROR_NONE)return self::rpc_error(null,-32700,'Parse error.');
        if(!is_object($decoded)||($decoded->jsonrpc??null)!=='2.0'||!isset($decoded->method)||!is_string($decoded->method)||$decoded->method===''||(property_exists($decoded,'id')&&!is_string($decoded->id)&&!is_int($decoded->id)&&$decoded->id!==null)||(isset($decoded->params)&&!is_object($decoded->params)))return self::rpc_error(null,-32600,'Invalid JSON-RPC request.');
        $body=json_decode($body_raw,true,64);$id=$body['id']??null;$params=$body['params']??array();
        // Notifications must never trigger writes or produce a JSON-RPC response.
        if(!property_exists($decoded,'id'))return new WP_REST_Response(null,202,array('Cache-Control'=>'no-store'));
        if($decoded->method==='initialize'){
            if(!isset($params['protocolVersion'],$params['clientInfo'])||!is_string($params['protocolVersion'])||!is_array($params['clientInfo']))return self::rpc_error($id,-32602,'Invalid initialize parameters.');
            return self::rpc_result($id,array(
                'protocolVersion'=>in_array($params['protocolVersion'],self::PROTOCOLS,true)?$params['protocolVersion']:self::PROTOCOLS[0],
                'capabilities'=>array('tools'=>(object)array()),
                'instructions'=>'For every content, page, product or category creation or relevant edit, automatically apply the enabled compatible SEO and Schema workflows (wp_check_skill and wp_get_skill for yoast-professional and schema-markup), even without an explicit SEO request. Perform ordinary authorized in-scope SEO work, preserve intentional indexability and URLs, read back stored fields and audit published output. If Rank Math is the sole active SEO provider instead of Yoast, use rank_math_status, rank_math_get_seo and rank_math_apply_seo for supported ordinary metadata, followed by public output audit. Do not write to two SEO providers or invent business facts or change site-wide settings without explicit authorization. For relevant internal linking work, consult the internal-linking-smart skill, inspect the current rules and preview candidates; never enable or replace site-wide rules without administrator approval. For write tools send a unique idempotency_key (UTC YYYYMMDD followed by a hyphen and 32 lowercase random hexadecimal characters), and reuse exactly the same key and arguments after an uncertain network response; never invent a new key to retry an uncertain effect. Skills never grant permissions or bypass approvals. Report unavailable steps accurately.',
                'serverInfo'=>array('name'=>'wordpress-mcp-bridge','version'=>self::VERSION)
            ));
        }
        switch($decoded->method){
            case 'ping':return self::rpc_result($id,(object)array());
            case 'tools/list':return self::rpc_result($id,array('tools'=>self::tools()));
            case 'tools/call':
                if(!isset($decoded->params->name)||!is_string($decoded->params->name)||(isset($decoded->params->arguments)&&!is_object($decoded->params->arguments)))return self::rpc_error($id,-32602,'Invalid tool call parameters.');
                return self::authorize_tool($request,$id,$params);
            default:return self::rpc_error($id,-32601,'Method not found.');
        }
    }

    /** Names and schemas for advisory skill compatibility; registration is not authorization. */
    public static function registered_tools(){return self::tools();}
    private static function tools() {
        $object = array('type' => 'object');
        $tools = array(
            self::tool('wp_list_content', 'List posts or pages, optionally filtered by search and status.', array('type' => 'object', 'properties' => array('type' => array('type' => 'string', 'enum' => array('post', 'page')), 'search' => array('type' => 'string'), 'status' => array('type' => 'string', 'enum' => array('publish', 'draft', 'pending', 'private')), 'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50)), 'required' => array('type'))),
            self::tool('wp_get_content', 'Get a post or page by numeric ID.', array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')), 'required' => array('id'))),
            self::tool('wp_create_content', 'Create a post or page. New content is draft by default.', array('type' => 'object', 'properties' => array('type' => array('type' => 'string', 'enum' => array('post', 'page')), 'title' => array('type' => 'string'), 'content' => array('type' => 'string'), 'status' => array('type' => 'string', 'enum' => array('draft', 'publish', 'pending', 'private')), 'excerpt' => array('type' => 'string')), 'required' => array('type', 'title', 'content'))),
            self::tool('wp_update_content', 'Update selected fields of an existing post or page.', array('type' => 'object', 'properties' => array('id' => array('type' => 'integer'), 'title' => array('type' => 'string'), 'content' => array('type' => 'string'), 'status' => array('type' => 'string', 'enum' => array('draft', 'publish', 'pending', 'private')), 'excerpt' => array('type' => 'string')), 'required' => array('id'))),
            self::tool('wp_delete_content', 'Move a post or page to the trash (not permanent deletion).', array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')), 'required' => array('id'))),
            self::tool('wp_list_categories', 'List categories or tags.', array('type' => 'object', 'properties' => array('taxonomy' => array('type' => 'string', 'enum' => array('category', 'post_tag'))))),
            self::tool('wp_list_media', 'List media library items.', array('type' => 'object', 'properties' => array('search' => array('type' => 'string'), 'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50)))),
            self::tool('wp_get_media', 'Get a media item by attachment ID.', array('type' => 'object', 'properties' => array('id' => array('type' => 'integer')), 'required' => array('id'))),
            self::tool('wp_list_users', 'List users visible to the current account. Requires list_users capability.', array('type' => 'object', 'properties' => array('search' => array('type' => 'string'), 'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50)))),
        );
        if (function_exists('wc_get_product')) {
            $id = array('type' => 'integer', 'minimum' => 1);
            $limit = array('type' => 'integer', 'minimum' => 1, 'maximum' => 50);
            $price = array('type'=>'string','pattern'=>'^[0-9]+(\.[0-9]{1,6})?$');
            $tools[] = self::tool('wc_list_products', 'List WooCommerce products and variations; use parent_id for variations.', array('type'=>'object','properties'=>array('limit'=>$limit,'page'=>$id,'parent_id'=>$id,'sku'=>array('type'=>'string'))));
            $tools[] = self::tool('wc_get_product', 'Read WooCommerce product or variation by ID.', array('type'=>'object','properties'=>array('id'=>$id),'required'=>array('id')));
            $tools[] = self::tool('wc_update_product_price', 'Set regular or sale price; empty sale_price clears sale.', array('type'=>'object','properties'=>array('id'=>$id,'regular_price'=>$price,'sale_price'=>array('type'=>'string','pattern'=>'^([0-9]+(\.[0-9]{1,6})?)?$')),'required'=>array('id')));
            $tools[] = self::tool('wc_update_product_stock', 'Adjust tracked stock using explicit mode and fresh expected quantity; relative_increase preserves native checkout decrements; absolute_quiesced requires host maintenance. Untracked stock permits status only.', array('type'=>'object','properties'=>array('id'=>$id,'quantity'=>array('type'=>'integer','minimum'=>0,'maximum'=>1000000000),'expected_quantity'=>array('type'=>'integer','minimum'=>0,'maximum'=>1000000000),'mode'=>array('type'=>'string','enum'=>array('relative_increase','absolute_quiesced')),'status'=>array('type'=>'string','enum'=>array('instock','outofstock','onbackorder'))),'required'=>array('id')));
        }
        $tools[] = self::tool('wp_site_info', 'Read site identity and store currency.', array('type'=>'object'));
        foreach (WP_MCP_Store_Tools::definitions() as $def) $tools[] = self::tool($def[0],$def[1],$def[2]);
        foreach (WP_MCP_Skills::definitions() as $def) $tools[] = self::tool($def[0],$def[1],$def[2]);
        foreach (array_merge(WP_MCP_Editorial::definitions(),WP_MCP_Yoast::definitions(),WP_MCP_Builders::definitions(),WP_MCP_Admin_Tools::definitions(),WP_MCP_Batch::definitions(),WP_MCP_Theme_Preview::definitions(),WP_MCP_PageSpeed::definitions(),WP_MCP_Block_Theme::definitions(),WP_MCP_Elementor_Editor::definitions(),WP_MCP_Catalog::definitions(),WP_MCP_Commerce::definitions(),WP_MCP_Integrations::definitions(),WP_MCP_Operation_Review::definitions(),WP_MCP_Plugin_Packages::definitions(),WP_MCP_Theme_Workspace::definitions(),WP_MCP_File_Transfer::definitions(),WP_MCP_Site_Settings::definitions(),WP_MCP_Content_Recovery::definitions(),WP_MCP_Package_Recovery::definitions(),WP_MCP_Security_Review::definitions(),WP_MCP_Theme_Packages::definitions(),WP_MCP_SEO_Audit::definitions(),WP_MCP_Image_Optimization::definitions(),WP_MCP_Store_Reports::definitions(),WP_MCP_Rank_Math::definitions(),WP_MCP_Link_Audit::definitions(),WP_MCP_Internal_Linking::definitions(),WP_MCP_Elementor_Kit::definitions(),WP_MCP_Widget_Layout::definitions(),WP_MCP_PHP_Log_Summary::definitions()) as $def) $tools[] = self::tool($def[0],$def[1],$def[2]);
        return $tools;
    }

    private static function tool($name, $description, $schema) {
        $read_only = in_array($name, array('wp_list_content', 'wp_get_content', 'wp_list_categories', 'wp_list_media', 'wp_get_media', 'wp_list_users', 'wc_list_products', 'wc_get_product', 'wp_site_info'), true);
        $read_only = $read_only || in_array($name, WP_MCP_Store_Tools::read_only_names(), true);
        $read_only = $read_only || in_array($name,array('wp_list_skills','wp_get_skill','wp_check_skill'),true);
        $extra = WP_MCP_Editorial::find($name) ?: WP_MCP_Yoast::find($name) ?: WP_MCP_Builders::find($name) ?: WP_MCP_Admin_Tools::find($name) ?: WP_MCP_Batch::find($name) ?: WP_MCP_Theme_Preview::find($name) ?: WP_MCP_PageSpeed::find($name) ?: WP_MCP_Block_Theme::find($name) ?: WP_MCP_Elementor_Editor::find($name) ?: WP_MCP_Catalog::find($name) ?: WP_MCP_Commerce::find($name) ?: WP_MCP_Integrations::find($name) ?: WP_MCP_Operation_Review::find($name) ?: WP_MCP_Plugin_Packages::find($name) ?: WP_MCP_Theme_Workspace::find($name) ?: WP_MCP_File_Transfer::find($name) ?: WP_MCP_Site_Settings::find($name) ?: WP_MCP_Content_Recovery::find($name) ?: WP_MCP_Package_Recovery::find($name) ?: WP_MCP_Security_Review::find($name) ?: WP_MCP_Theme_Packages::find($name) ?: WP_MCP_SEO_Audit::find($name) ?: WP_MCP_Image_Optimization::find($name) ?: WP_MCP_Store_Reports::find($name) ?: WP_MCP_Rank_Math::find($name) ?: WP_MCP_Link_Audit::find($name) ?: WP_MCP_Internal_Linking::find($name) ?: WP_MCP_Elementor_Kit::find($name) ?: WP_MCP_Widget_Layout::find($name) ?: WP_MCP_PHP_Log_Summary::find($name);
        if ($extra) $read_only = $extra[3];
        $annotations = array(
            'title' => $description,
            'readOnlyHint' => $read_only,
            'destructiveHint' => !$read_only,
            'idempotentHint' => $read_only,
            'openWorldHint' => false,
        );
        if(!$read_only){
            $schema['properties']['idempotency_key']=array('type'=>'string','pattern'=>'^[0-9]{8}-[a-f0-9]{32}$','description'=>'Unique request key; reuse only for the exact same operation after network uncertainty.');
            if(WP_MCP_Receipt::required()){$schema['required']=$schema['required']??array();$schema['required'][]='idempotency_key';}
        }
        if (empty($schema['properties'])) unset($schema['properties']);
        $tool = array('name' => $name, 'description' => $description, 'inputSchema' => $schema, 'annotations' => $annotations);
        if (WP_MCP_OAuth::enabled()) {
            $schemes = array(array('type'=>'oauth2','scopes'=>array(WP_MCP_OAuth::tool_scope($name,$read_only))));
            $tool['securitySchemes'] = $schemes;
            $tool['_meta'] = array('securitySchemes'=>$schemes);
        }
        $meta=WP_MCP_File_Transfer::metadata($name);
        if($meta){$tool['_meta']=array_merge($tool['_meta']??array(),$meta);$tool['annotations']['openWorldHint']=true;}
        return $tool;
    }

    private static function call_tool($id, $params) {
        $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();
        $ticket=null;
        try {
            $schema = null;$write=false;
            foreach (self::tools() as $tool) {
                if ($tool['name'] === $name) { $schema = $tool['inputSchema'];$write=!$tool['annotations']['readOnlyHint'];break; }
            }
            if (!$schema) throw new Exception('Unknown or unavailable tool.');
            $schema['additionalProperties'] = false;
            $valid = rest_validate_value_from_schema($args, $schema, 'arguments');
            if (is_wp_error($valid)) throw new WP_MCP_Public_Error('Tool arguments do not match the input schema.');
            $args = rest_sanitize_value_from_schema($args,$schema,'arguments');
            if (is_wp_error($args)) throw new WP_MCP_Public_Error('Tool arguments could not be sanitized.');
            if (in_array($name,array('wp_update_content','wp_delete_content'),true) && !empty($args['id'])) {
                $p=get_post($args['id']);
                if ($p && $name==='wp_update_content' && isset($args['content']) && (get_post_meta($p->ID,'_elementor_data',true)||get_post_meta($p->ID,'_bricks_page_content_2',true)||get_post_meta($p->ID,'_et_pb_use_builder',true)==='on'||has_shortcode($p->post_content,'et_pb_section')||has_shortcode($p->post_content,'vc_row')||strpos($p->post_content,'<!-- wp:divi/')!==false)) throw new Exception('Use the native builder editor; generic content writes are blocked for detected builder pages.');
            }
            if($write){
                $request_key=$args['idempotency_key']??null;unset($args['idempotency_key']);
                $ticket=WP_MCP_Receipt::begin($name,$args,$request_key);
                if($ticket&&!$ticket['new']){
                    $data=WP_MCP_Receipt::replay($ticket);
                    return self::rpc_result($id,array('content'=>array(array('type'=>'text','text'=>wp_json_encode($data))),'structuredContent'=>array('result'=>$data),'isError'=>$data['receipt_state']!=='returned'));
                }
            }
            $data = self::dispatch($name, $args);
            WP_MCP_Receipt::finish($ticket,$data);
            if (get_current_user_id()) WP_MCP_Admin_Tools::log($name,true);
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))), 'structuredContent' => array('result' => $data), 'isError' => false));
        } catch (Throwable $e) {
            WP_MCP_Receipt::uncertain($ticket);
            if (get_current_user_id()) WP_MCP_Admin_Tools::log($name,false);
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => WP_MCP_Public_Error::message($e))), 'isError' => true));
        }
    }

    private static function dispatch($name, $a) {
        if (WP_MCP_PHP_Log_Summary::find($name)) return WP_MCP_PHP_Log_Summary::dispatch($name,$a);
        if (WP_MCP_Widget_Layout::find($name)) return WP_MCP_Widget_Layout::dispatch($name,$a);
        if (WP_MCP_Elementor_Kit::find($name)) return WP_MCP_Elementor_Kit::dispatch($name,$a);
        if (WP_MCP_Internal_Linking::find($name)) return WP_MCP_Internal_Linking::dispatch($name,$a);
        if (WP_MCP_Link_Audit::find($name)) return WP_MCP_Link_Audit::dispatch($name,$a);
        if (WP_MCP_Rank_Math::find($name)) return WP_MCP_Rank_Math::dispatch($name,$a);
        if (WP_MCP_Store_Reports::find($name)) return WP_MCP_Store_Reports::dispatch($name,$a);
        if (WP_MCP_Image_Optimization::find($name)) return WP_MCP_Image_Optimization::dispatch($name,$a);
        if (WP_MCP_SEO_Audit::find($name)) return WP_MCP_SEO_Audit::dispatch($name,$a);
        if (WP_MCP_Theme_Packages::find($name)) return WP_MCP_Theme_Packages::dispatch($name,$a);
        if (WP_MCP_Security_Review::find($name)) return WP_MCP_Security_Review::dispatch($name,$a);
        if (WP_MCP_Package_Recovery::find($name)) return WP_MCP_Package_Recovery::dispatch($name,$a);
        if (WP_MCP_Content_Recovery::find($name)) return WP_MCP_Content_Recovery::dispatch($name,$a);
        if (WP_MCP_Site_Settings::find($name)) return WP_MCP_Site_Settings::dispatch($name,$a);
        if (WP_MCP_File_Transfer::find($name)) return WP_MCP_File_Transfer::dispatch($name,$a);
        if (WP_MCP_Theme_Workspace::find($name)) return WP_MCP_Theme_Workspace::dispatch($name,$a);
        if (WP_MCP_Plugin_Packages::find($name)) return WP_MCP_Plugin_Packages::dispatch($name,$a);
        if (WP_MCP_Operation_Review::find($name)) return WP_MCP_Operation_Review::dispatch($name,$a);
        if (WP_MCP_Integrations::find($name)) return WP_MCP_Integrations::dispatch($name,$a);
        if (WP_MCP_Commerce::find($name)) return WP_MCP_Commerce::dispatch($name,$a);
        if (WP_MCP_Catalog::find($name)) return WP_MCP_Catalog::dispatch($name,$a);
        if (WP_MCP_Elementor_Editor::find($name)) return WP_MCP_Elementor_Editor::dispatch($name,$a);
        if (WP_MCP_Block_Theme::find($name)) return WP_MCP_Block_Theme::dispatch($name,$a);
        if (WP_MCP_Theme_Preview::find($name)) return WP_MCP_Theme_Preview::dispatch($name,$a);
        if (WP_MCP_PageSpeed::find($name)) return WP_MCP_PageSpeed::dispatch($name,$a);
        if (WP_MCP_Batch::find($name)) return WP_MCP_Batch::dispatch($name,$a);
        if (WP_MCP_Admin_Tools::find($name)) return WP_MCP_Admin_Tools::dispatch($name,$a);
        if (WP_MCP_Builders::find($name)) return WP_MCP_Builders::dispatch($name,$a);
        if (WP_MCP_Yoast::find($name)) return WP_MCP_Yoast::dispatch($name,$a);
        if (WP_MCP_Editorial::find($name)) return WP_MCP_Editorial::dispatch($name,$a);
        if (in_array($name,array('wp_list_skills','wp_get_skill','wp_check_skill'),true)) return WP_MCP_Skills::dispatch($name,$a);
        if (WP_MCP_Store_Tools::supports($name)) return WP_MCP_Store_Tools::dispatch($name,$a);
        $type = isset($a['type']) && in_array($a['type'], array('post', 'page'), true) ? $a['type'] : 'post';
        switch ($name) {
            case 'wp_list_content':
                $q = array('post_type' => $type, 'posts_per_page' => self::limit($a), 'orderby' => 'date', 'order' => 'DESC', 's' => isset($a['search']) ? sanitize_text_field($a['search']) : '');
                if (!empty($a['status']) && in_array($a['status'], array('publish', 'draft', 'pending', 'private'), true)) $q['post_status'] = $a['status'];
                else $q['post_status'] = current_user_can($type === 'page' ? 'edit_others_pages' : 'edit_others_posts') ? array('publish', 'draft', 'pending', 'private') : 'publish';
                $items = array_filter(get_posts($q), array(__CLASS__, 'can_read_content'));
                return array_values(array_map(array(__CLASS__, 'content_data'), $items));
            case 'wp_get_content':
                $p = self::get_content($a); return self::content_data($p);
            case 'wp_create_content':
                if (!current_user_can($type === 'page' ? 'edit_pages' : 'edit_posts')) self::deny();
                $status = self::status($a, 'draft');
                if (in_array($status, array('publish','private'), true) && !current_user_can($type === 'page' ? 'publish_pages' : 'publish_posts')) self::deny();
                $r = wp_insert_post(array('post_type' => $type, 'post_title' => sanitize_text_field(isset($a['title']) ? $a['title'] : ''), 'post_content' => wp_kses_post(isset($a['content']) ? $a['content'] : ''), 'post_excerpt' => sanitize_textarea_field(isset($a['excerpt']) ? $a['excerpt'] : ''), 'post_status' => $status, 'post_author' => get_current_user_id()), true);
                if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return self::content_data(get_post($r));
            case 'wp_update_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'edit_page' : 'edit_post', $p->ID)) self::deny();
                $lock='wp_mcp_builder_lock_'.(int)$p->ID;
                if(!WP_MCP_Lock::acquire($lock))throw new Exception('Content edit busy.');
                try{
                clean_post_cache($p->ID);$p=self::get_content($a);$pt=get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'edit_page' : 'edit_post', $p->ID)) self::deny();
                $update = array('ID' => $p->ID);
                if (array_key_exists('title', $a)) $update['post_title'] = sanitize_text_field($a['title']);
                if (array_key_exists('content', $a)) $update['post_content'] = wp_kses_post($a['content']);
                if (array_key_exists('excerpt', $a)) $update['post_excerpt'] = sanitize_textarea_field($a['excerpt']);
                if (isset($a['status'])) { $update['post_status'] = self::status($a, $p->post_status); if (in_array($update['post_status'], array('publish','private'), true) && !current_user_can($pt === 'page' ? 'publish_pages' : 'publish_posts')) self::deny(); }
                $checkpoint=WP_MCP_Content_Recovery::capture_supported($p->ID,'before_update');
                $r = wp_update_post(wp_slash($update), true); if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return array_merge(self::content_data(get_post($r)),array('undo_checkpoint'=>$checkpoint['checkpoint_id']));
                }finally{WP_MCP_Lock::release($lock);}
            case 'wp_delete_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'delete_page' : 'delete_post', $p->ID)) self::deny();
                $lock='wp_mcp_builder_lock_'.(int)$p->ID;
                if(!WP_MCP_Lock::acquire($lock))throw new Exception('Content edit busy.');
                try{
                clean_post_cache($p->ID);$p=self::get_content($a);$pt=get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'delete_page' : 'delete_post', $p->ID)) self::deny();
                // Core wp_trash_post permanently deletes when EMPTY_TRASH_DAYS is zero.
                if (!defined('EMPTY_TRASH_DAYS') || (int) EMPTY_TRASH_DAYS < 1) throw new Exception('Trash is disabled; permanent deletion is not permitted by MCP.');
                $checkpoint=WP_MCP_Content_Recovery::capture_supported($p->ID,'before_trash');
                $r = wp_trash_post($p->ID);
                if (!$r || get_post_status($p->ID) !== 'trash') throw new Exception('Trash result not verified; inspect native content state before retrying.');
                return array('id' => $p->ID, 'trashed' => true,'undo_checkpoint'=>$checkpoint['checkpoint_id']);
                }finally{WP_MCP_Lock::release($lock);}
            case 'wp_list_categories':
                $tax = isset($a['taxonomy']) && $a['taxonomy'] === 'post_tag' ? 'post_tag' : 'category';
                $terms = get_terms(array('taxonomy' => $tax, 'hide_empty' => false, 'number' => 100));
                if (is_wp_error($terms)) throw new Exception($terms->get_error_message());
                return array_map(function($t) { return array('id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count); }, $terms);
            case 'wp_list_media':
                if (!current_user_can('upload_files')) self::deny();
                $items = get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => self::limit($a), 's' => isset($a['search']) ? sanitize_text_field($a['search']) : ''));
                return array_values(array_map(array(__CLASS__, 'media_data'),array_filter($items,function($m){return self::can_read_content($m)&&(!$m->post_parent||(($parent=get_post($m->post_parent))&&self::can_read_content($parent)));})));
            case 'wp_get_media':
                if (!current_user_can('upload_files')) self::deny();
                $m = get_post(absint(isset($a['id']) ? $a['id'] : 0)); if (!$m || $m->post_type !== 'attachment'||!self::can_read_content($m)||($m->post_parent&&(!($parent=get_post($m->post_parent))||!self::can_read_content($parent)))) throw new Exception('Media item not found or inaccessible.'); return self::media_data($m);
            case 'wp_list_users':
                if (!current_user_can('list_users')) self::deny();
                $users = get_users(array('number' => self::limit($a), 'search' => isset($a['search']) ? '*' . esc_attr($a['search']) . '*' : '', 'fields' => 'all'));
                return array_map(function($u) { return array('id' => (int) $u->ID, 'name' => $u->display_name, 'username' => $u->user_login, 'roles' => $u->roles); }, $users);
            case 'wp_site_info':
                return array('name'=>get_bloginfo('name'),'url'=>home_url('/'),'locale'=>get_locale(),'wordpress'=>get_bloginfo('version'),'woocommerce'=>defined('WC_VERSION') ? WC_VERSION : null,'currency'=>function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null);
            case 'wc_list_products':
            case 'wc_get_product':
            case 'wc_update_product_price':
            case 'wc_update_product_stock':
                return self::woocommerce($name, $a);
            default: throw new Exception('Unknown tool.');
        }
    }

    private static function get_content($a) {
        $p = get_post(absint(isset($a['id']) ? $a['id'] : 0));
        if (!$p || !in_array($p->post_type, array('post', 'page'), true)) throw new Exception('Post or page not found.');
        if (!self::can_read_content($p)) self::deny();
        return $p;
    }
    public static function can_read_content($p) {
        if (!current_user_can('read_post', $p->ID)) return false;
        if ($p->post_password !== '' && !current_user_can('edit_post', $p->ID)) return false;
        return true;
    }

    private static function product_data($p) {
        return array('id'=>$p->get_id(),'parent_id'=>$p->get_parent_id(),'type'=>$p->get_type(),'name'=>$p->get_name(),'sku'=>$p->get_sku(),'status'=>$p->get_status(),'regular_price'=>$p->get_regular_price(),'sale_price'=>$p->get_sale_price(),'price'=>$p->get_price(),'currency'=>get_woocommerce_currency(),'manage_stock'=>$p->get_manage_stock(),'stock_quantity'=>$p->get_stock_quantity(),'stock_status'=>$p->get_stock_status(),'attributes'=>$p->get_type() === 'variation' ? $p->get_attributes() : array());
    }

    private static function woocommerce($name, $a) {
        if (!function_exists('wc_get_product') || !current_user_can('edit_products')) self::deny();
        if ($name === 'wc_list_products') {
            $q = array('limit'=>self::limit($a),'page'=>isset($a['page']) ? min(10000, $a['page']) : 1,'status'=>array('publish','draft','pending','private'),'orderby'=>'ID','order'=>'ASC');
            if (isset($a['parent_id'])) {
                $parent = wc_get_product($a['parent_id']);
                if (!$parent || !current_user_can('edit_post', $parent->get_id())) self::deny();
                $q['parent'] = $parent->get_id(); $q['type'] = 'variation';
            }
            if (isset($a['sku'])) $q['sku'] = sanitize_text_field($a['sku']);
            $rows = array();
            foreach (wc_get_products($q) as $p) {
                if (current_user_can('edit_post', $p->get_id())) $rows[] = self::product_data($p);
            }
            return $rows;
        }
        $p = wc_get_product($a['id']);
        if (!$p || !current_user_can('edit_post', $p->get_id())) self::deny();
        if ($name === 'wc_get_product') return self::product_data($p);
        return WP_MCP_Lock::product($a['id'],function()use($name,$a){
        $p=wc_get_product($a['id']);if(!$p||!current_user_can('edit_post',$p->get_id()))self::deny();
        if (!in_array($p->get_type(), array('simple','variation'), true)) throw new Exception('Update a simple product or individual variation, not a variable parent.');
        if ($p->get_parent_id() && !current_user_can('edit_post', $p->get_parent_id())) self::deny();
        if ($name === 'wc_update_product_price') {
            if (!isset($a['regular_price']) && !isset($a['sale_price'])) throw new Exception('Provide regular_price or sale_price.');
            $regular = isset($a['regular_price']) ? wc_format_decimal($a['regular_price'], wc_get_price_decimals()) : $p->get_regular_price('edit');
            $sale = isset($a['sale_price']) ? ($a['sale_price'] === '' ? '' : wc_format_decimal($a['sale_price'], wc_get_price_decimals())) : $p->get_sale_price('edit');
            if ($sale !== '' && ($regular === '' || (float)$sale >= (float)$regular)) throw new Exception('Sale price must be below regular price.');
            $p->set_regular_price($regular); $p->set_sale_price($sale);
            $p->set_price($p->is_on_sale('edit') ? $sale : $regular);
        } elseif ($name === 'wc_update_product_stock') {
            if (!isset($a['quantity']) && !isset($a['status'])) throw new Exception('Provide quantity or status.');
            if ($p->get_manage_stock() === 'parent' || (method_exists($p,'get_stock_managed_by_id') && $p->get_stock_managed_by_id() !== $p->get_id())) throw new Exception('Variation stock is managed by its parent.');
            if (isset($a['quantity'])) {
                if (!$p->managing_stock()) throw new Exception('Stock quantity tracking is not enabled for this product.');
                if (isset($a['status'])) throw new Exception('Set quantity alone for tracked inventory.');
                $adjustment=WP_MCP_Stock::adjust($p,$a);
                return array_merge(self::product_data(wc_get_product($p->get_id())),$adjustment);
            } else {
                if ($p->managing_stock()) throw new Exception('Set quantity for tracked inventory.');
                $p->set_stock_status($a['status']);
            }
        }
        $p->save();
        return self::product_data(wc_get_product($p->get_id()));
        });
    }

    public static function content_data($p) { return array('id' => (int) $p->ID, 'type' => $p->post_type, 'title' => get_the_title($p), 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'status' => $p->post_status, 'url' => get_permalink($p), 'date' => $p->post_date_gmt, 'author' => (int) $p->post_author); }
    public static function media_data($m) { return array('id' => (int) $m->ID, 'title' => get_the_title($m), 'url' => wp_get_attachment_url($m->ID), 'mimeType' => get_post_mime_type($m), 'alt' => get_post_meta($m->ID, '_wp_attachment_image_alt', true), 'caption'=>$m->post_excerpt, 'description'=>$m->post_content); }
    private static function limit($a) { return max(1, min(50, isset($a['limit']) ? absint($a['limit']) : 20)); }
    private static function status($a, $fallback) { $s = isset($a['status']) ? sanitize_key($a['status']) : $fallback; if (!in_array($s, array('draft', 'publish', 'pending', 'private'), true)) throw new Exception('Invalid content status.'); return $s; }
    private static function deny() { throw new Exception('The authenticated WordPress user does not have permission to perform this action.'); }
    private static function rpc_result($id, $result) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), 200,array('Cache-Control'=>'no-store')); }
    private static function rpc_error($id, $code, $message) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message)), 200,array('Cache-Control'=>'no-store')); }
}
WordPress_MCP_Bridge::boot();
,'description'=>'Unique request key; reuse only for the exact same operation after network uncertainty.');
            if(WP_MCP_Receipt::required()){$schema['required']=$schema['required']??array();$schema['required'][]='idempotency_key';}
        }
        if (empty($schema['properties'])) unset($schema['properties']);
        $tool = array('name' => $name, 'description' => $description, 'inputSchema' => $schema, 'annotations' => $annotations);
        if (WP_MCP_OAuth::enabled()) {
            $schemes = array(array('type'=>'oauth2','scopes'=>array(WP_MCP_OAuth::tool_scope($name,$read_only))));
            $tool['securitySchemes'] = $schemes;
            $tool['_meta'] = array('securitySchemes'=>$schemes);
        }
        $meta=WP_MCP_File_Transfer::metadata($name);
        if($meta){$tool['_meta']=array_merge($tool['_meta']??array(),$meta);$tool['annotations']['openWorldHint']=true;}
        return $tool;
    }

    private static function call_tool($id, $params) {
        $name = isset($params['name']) && is_string($params['name']) ? $params['name'] : '';
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();
        try {
            $schema = null;
            foreach (self::tools() as $tool) {
                if ($tool['name'] === $name) { $schema = $tool['inputSchema']; break; }
            }
            if (!$schema) throw new Exception('Unknown or unavailable tool.');
            $schema['additionalProperties'] = false;
            $valid = rest_validate_value_from_schema($args, $schema, 'arguments');
            if (is_wp_error($valid)) throw new WP_MCP_Public_Error('Tool arguments do not match the input schema.');
            $args = rest_sanitize_value_from_schema($args,$schema,'arguments');
            if (is_wp_error($args)) throw new WP_MCP_Public_Error('Tool arguments could not be sanitized.');
            if (in_array($name,array('wp_update_content','wp_delete_content'),true) && !empty($args['id'])) {
                $p=get_post($args['id']);
                if ($p && $name==='wp_update_content' && isset($args['content']) && (get_post_meta($p->ID,'_elementor_data',true)||get_post_meta($p->ID,'_bricks_page_content_2',true)||get_post_meta($p->ID,'_et_pb_use_builder',true)==='on'||has_shortcode($p->post_content,'et_pb_section')||has_shortcode($p->post_content,'vc_row')||strpos($p->post_content,'<!-- wp:divi/')!==false)) throw new Exception('Use the native builder editor; generic content writes are blocked for detected builder pages.');
            }
            $data = self::dispatch($name, $args);
            if (get_current_user_id()) WP_MCP_Admin_Tools::log($name,true);
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))), 'structuredContent' => array('result' => $data), 'isError' => false));
        } catch (Throwable $e) {
            if (get_current_user_id()) WP_MCP_Admin_Tools::log($name,false);
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => WP_MCP_Public_Error::message($e))), 'isError' => true));
        }
    }

    private static function dispatch($name, $a) {
        if (WP_MCP_PHP_Log_Summary::find($name)) return WP_MCP_PHP_Log_Summary::dispatch($name,$a);
        if (WP_MCP_Widget_Layout::find($name)) return WP_MCP_Widget_Layout::dispatch($name,$a);
        if (WP_MCP_Elementor_Kit::find($name)) return WP_MCP_Elementor_Kit::dispatch($name,$a);
        if (WP_MCP_Internal_Linking::find($name)) return WP_MCP_Internal_Linking::dispatch($name,$a);
        if (WP_MCP_Link_Audit::find($name)) return WP_MCP_Link_Audit::dispatch($name,$a);
        if (WP_MCP_Rank_Math::find($name)) return WP_MCP_Rank_Math::dispatch($name,$a);
        if (WP_MCP_Store_Reports::find($name)) return WP_MCP_Store_Reports::dispatch($name,$a);
        if (WP_MCP_Image_Optimization::find($name)) return WP_MCP_Image_Optimization::dispatch($name,$a);
        if (WP_MCP_SEO_Audit::find($name)) return WP_MCP_SEO_Audit::dispatch($name,$a);
        if (WP_MCP_Theme_Packages::find($name)) return WP_MCP_Theme_Packages::dispatch($name,$a);
        if (WP_MCP_Security_Review::find($name)) return WP_MCP_Security_Review::dispatch($name,$a);
        if (WP_MCP_Package_Recovery::find($name)) return WP_MCP_Package_Recovery::dispatch($name,$a);
        if (WP_MCP_Content_Recovery::find($name)) return WP_MCP_Content_Recovery::dispatch($name,$a);
        if (WP_MCP_Site_Settings::find($name)) return WP_MCP_Site_Settings::dispatch($name,$a);
        if (WP_MCP_File_Transfer::find($name)) return WP_MCP_File_Transfer::dispatch($name,$a);
        if (WP_MCP_Theme_Workspace::find($name)) return WP_MCP_Theme_Workspace::dispatch($name,$a);
        if (WP_MCP_Plugin_Packages::find($name)) return WP_MCP_Plugin_Packages::dispatch($name,$a);
        if (WP_MCP_Operation_Review::find($name)) return WP_MCP_Operation_Review::dispatch($name,$a);
        if (WP_MCP_Integrations::find($name)) return WP_MCP_Integrations::dispatch($name,$a);
        if (WP_MCP_Commerce::find($name)) return WP_MCP_Commerce::dispatch($name,$a);
        if (WP_MCP_Catalog::find($name)) return WP_MCP_Catalog::dispatch($name,$a);
        if (WP_MCP_Elementor_Editor::find($name)) return WP_MCP_Elementor_Editor::dispatch($name,$a);
        if (WP_MCP_Block_Theme::find($name)) return WP_MCP_Block_Theme::dispatch($name,$a);
        if (WP_MCP_Theme_Preview::find($name)) return WP_MCP_Theme_Preview::dispatch($name,$a);
        if (WP_MCP_PageSpeed::find($name)) return WP_MCP_PageSpeed::dispatch($name,$a);
        if (WP_MCP_Batch::find($name)) return WP_MCP_Batch::dispatch($name,$a);
        if (WP_MCP_Admin_Tools::find($name)) return WP_MCP_Admin_Tools::dispatch($name,$a);
        if (WP_MCP_Builders::find($name)) return WP_MCP_Builders::dispatch($name,$a);
        if (WP_MCP_Yoast::find($name)) return WP_MCP_Yoast::dispatch($name,$a);
        if (WP_MCP_Editorial::find($name)) return WP_MCP_Editorial::dispatch($name,$a);
        if (in_array($name,array('wp_list_skills','wp_get_skill','wp_check_skill'),true)) return WP_MCP_Skills::dispatch($name,$a);
        if (WP_MCP_Store_Tools::supports($name)) return WP_MCP_Store_Tools::dispatch($name,$a);
        $type = isset($a['type']) && in_array($a['type'], array('post', 'page'), true) ? $a['type'] : 'post';
        switch ($name) {
            case 'wp_list_content':
                $q = array('post_type' => $type, 'posts_per_page' => self::limit($a), 'orderby' => 'date', 'order' => 'DESC', 's' => isset($a['search']) ? sanitize_text_field($a['search']) : '');
                if (!empty($a['status']) && in_array($a['status'], array('publish', 'draft', 'pending', 'private'), true)) $q['post_status'] = $a['status'];
                else $q['post_status'] = current_user_can($type === 'page' ? 'edit_others_pages' : 'edit_others_posts') ? array('publish', 'draft', 'pending', 'private') : 'publish';
                $items = array_filter(get_posts($q), array(__CLASS__, 'can_read_content'));
                return array_values(array_map(array(__CLASS__, 'content_data'), $items));
            case 'wp_get_content':
                $p = self::get_content($a); return self::content_data($p);
            case 'wp_create_content':
                if (!current_user_can($type === 'page' ? 'edit_pages' : 'edit_posts')) self::deny();
                $status = self::status($a, 'draft');
                if (in_array($status, array('publish','private'), true) && !current_user_can($type === 'page' ? 'publish_pages' : 'publish_posts')) self::deny();
                $r = wp_insert_post(array('post_type' => $type, 'post_title' => sanitize_text_field(isset($a['title']) ? $a['title'] : ''), 'post_content' => wp_kses_post(isset($a['content']) ? $a['content'] : ''), 'post_excerpt' => sanitize_textarea_field(isset($a['excerpt']) ? $a['excerpt'] : ''), 'post_status' => $status, 'post_author' => get_current_user_id()), true);
                if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return self::content_data(get_post($r));
            case 'wp_update_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'edit_page' : 'edit_post', $p->ID)) self::deny();
                $lock='wp_mcp_builder_lock_'.(int)$p->ID;
                if(!WP_MCP_Lock::acquire($lock))throw new Exception('Content edit busy.');
                try{
                clean_post_cache($p->ID);$p=self::get_content($a);$pt=get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'edit_page' : 'edit_post', $p->ID)) self::deny();
                $update = array('ID' => $p->ID);
                if (array_key_exists('title', $a)) $update['post_title'] = sanitize_text_field($a['title']);
                if (array_key_exists('content', $a)) $update['post_content'] = wp_kses_post($a['content']);
                if (array_key_exists('excerpt', $a)) $update['post_excerpt'] = sanitize_textarea_field($a['excerpt']);
                if (isset($a['status'])) { $update['post_status'] = self::status($a, $p->post_status); if (in_array($update['post_status'], array('publish','private'), true) && !current_user_can($pt === 'page' ? 'publish_pages' : 'publish_posts')) self::deny(); }
                $checkpoint=WP_MCP_Content_Recovery::capture_supported($p->ID,'before_update');
                $r = wp_update_post(wp_slash($update), true); if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return array_merge(self::content_data(get_post($r)),array('undo_checkpoint'=>$checkpoint['checkpoint_id']));
                }finally{WP_MCP_Lock::release($lock);}
            case 'wp_delete_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'delete_page' : 'delete_post', $p->ID)) self::deny();
                $lock='wp_mcp_builder_lock_'.(int)$p->ID;
                if(!WP_MCP_Lock::acquire($lock))throw new Exception('Content edit busy.');
                try{
                clean_post_cache($p->ID);$p=self::get_content($a);$pt=get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'delete_page' : 'delete_post', $p->ID)) self::deny();
                // Core wp_trash_post permanently deletes when EMPTY_TRASH_DAYS is zero.
                if (!defined('EMPTY_TRASH_DAYS') || (int) EMPTY_TRASH_DAYS < 1) throw new Exception('Trash is disabled; permanent deletion is not permitted by MCP.');
                $checkpoint=WP_MCP_Content_Recovery::capture_supported($p->ID,'before_trash');
                $r = wp_trash_post($p->ID);
                if (!$r || get_post_status($p->ID) !== 'trash') throw new Exception('Trash result not verified; inspect native content state before retrying.');
                return array('id' => $p->ID, 'trashed' => true,'undo_checkpoint'=>$checkpoint['checkpoint_id']);
                }finally{WP_MCP_Lock::release($lock);}
            case 'wp_list_categories':
                $tax = isset($a['taxonomy']) && $a['taxonomy'] === 'post_tag' ? 'post_tag' : 'category';
                $terms = get_terms(array('taxonomy' => $tax, 'hide_empty' => false, 'number' => 100));
                if (is_wp_error($terms)) throw new Exception($terms->get_error_message());
                return array_map(function($t) { return array('id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count); }, $terms);
            case 'wp_list_media':
                if (!current_user_can('upload_files')) self::deny();
                $items = get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => self::limit($a), 's' => isset($a['search']) ? sanitize_text_field($a['search']) : ''));
                return array_values(array_map(array(__CLASS__, 'media_data'),array_filter($items,function($m){return self::can_read_content($m)&&(!$m->post_parent||(($parent=get_post($m->post_parent))&&self::can_read_content($parent)));})));
            case 'wp_get_media':
                if (!current_user_can('upload_files')) self::deny();
                $m = get_post(absint(isset($a['id']) ? $a['id'] : 0)); if (!$m || $m->post_type !== 'attachment'||!self::can_read_content($m)||($m->post_parent&&(!($parent=get_post($m->post_parent))||!self::can_read_content($parent)))) throw new Exception('Media item not found or inaccessible.'); return self::media_data($m);
            case 'wp_list_users':
                if (!current_user_can('list_users')) self::deny();
                $users = get_users(array('number' => self::limit($a), 'search' => isset($a['search']) ? '*' . esc_attr($a['search']) . '*' : '', 'fields' => 'all'));
                return array_map(function($u) { return array('id' => (int) $u->ID, 'name' => $u->display_name, 'username' => $u->user_login, 'roles' => $u->roles); }, $users);
            case 'wp_site_info':
                return array('name'=>get_bloginfo('name'),'url'=>home_url('/'),'locale'=>get_locale(),'wordpress'=>get_bloginfo('version'),'woocommerce'=>defined('WC_VERSION') ? WC_VERSION : null,'currency'=>function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null);
            case 'wc_list_products':
            case 'wc_get_product':
            case 'wc_update_product_price':
            case 'wc_update_product_stock':
                return self::woocommerce($name, $a);
            default: throw new Exception('Unknown tool.');
        }
    }

    private static function get_content($a) {
        $p = get_post(absint(isset($a['id']) ? $a['id'] : 0));
        if (!$p || !in_array($p->post_type, array('post', 'page'), true)) throw new Exception('Post or page not found.');
        if (!self::can_read_content($p)) self::deny();
        return $p;
    }
    public static function can_read_content($p) {
        if (!current_user_can('read_post', $p->ID)) return false;
        if ($p->post_password !== '' && !current_user_can('edit_post', $p->ID)) return false;
        return true;
    }

    private static function product_data($p) {
        return array('id'=>$p->get_id(),'parent_id'=>$p->get_parent_id(),'type'=>$p->get_type(),'name'=>$p->get_name(),'sku'=>$p->get_sku(),'status'=>$p->get_status(),'regular_price'=>$p->get_regular_price(),'sale_price'=>$p->get_sale_price(),'price'=>$p->get_price(),'currency'=>get_woocommerce_currency(),'manage_stock'=>$p->get_manage_stock(),'stock_quantity'=>$p->get_stock_quantity(),'stock_status'=>$p->get_stock_status(),'attributes'=>$p->get_type() === 'variation' ? $p->get_attributes() : array());
    }

    private static function woocommerce($name, $a) {
        if (!function_exists('wc_get_product') || !current_user_can('edit_products')) self::deny();
        if ($name === 'wc_list_products') {
            $q = array('limit'=>self::limit($a),'page'=>isset($a['page']) ? min(10000, $a['page']) : 1,'status'=>array('publish','draft','pending','private'),'orderby'=>'ID','order'=>'ASC');
            if (isset($a['parent_id'])) {
                $parent = wc_get_product($a['parent_id']);
                if (!$parent || !current_user_can('edit_post', $parent->get_id())) self::deny();
                $q['parent'] = $parent->get_id(); $q['type'] = 'variation';
            }
            if (isset($a['sku'])) $q['sku'] = sanitize_text_field($a['sku']);
            $rows = array();
            foreach (wc_get_products($q) as $p) {
                if (current_user_can('edit_post', $p->get_id())) $rows[] = self::product_data($p);
            }
            return $rows;
        }
        $p = wc_get_product($a['id']);
        if (!$p || !current_user_can('edit_post', $p->get_id())) self::deny();
        if ($name === 'wc_get_product') return self::product_data($p);
        return WP_MCP_Lock::product($a['id'],function()use($name,$a){
        $p=wc_get_product($a['id']);if(!$p||!current_user_can('edit_post',$p->get_id()))self::deny();
        if (!in_array($p->get_type(), array('simple','variation'), true)) throw new Exception('Update a simple product or individual variation, not a variable parent.');
        if ($p->get_parent_id() && !current_user_can('edit_post', $p->get_parent_id())) self::deny();
        if ($name === 'wc_update_product_price') {
            if (!isset($a['regular_price']) && !isset($a['sale_price'])) throw new Exception('Provide regular_price or sale_price.');
            $regular = isset($a['regular_price']) ? wc_format_decimal($a['regular_price'], wc_get_price_decimals()) : $p->get_regular_price('edit');
            $sale = isset($a['sale_price']) ? ($a['sale_price'] === '' ? '' : wc_format_decimal($a['sale_price'], wc_get_price_decimals())) : $p->get_sale_price('edit');
            if ($sale !== '' && ($regular === '' || (float)$sale >= (float)$regular)) throw new Exception('Sale price must be below regular price.');
            $p->set_regular_price($regular); $p->set_sale_price($sale);
            $p->set_price($p->is_on_sale('edit') ? $sale : $regular);
        } elseif ($name === 'wc_update_product_stock') {
            if (!isset($a['quantity']) && !isset($a['status'])) throw new Exception('Provide quantity or status.');
            if ($p->get_manage_stock() === 'parent' || (method_exists($p,'get_stock_managed_by_id') && $p->get_stock_managed_by_id() !== $p->get_id())) throw new Exception('Variation stock is managed by its parent.');
            if (isset($a['quantity'])) {
                if (!$p->managing_stock()) throw new Exception('Stock quantity tracking is not enabled for this product.');
                if (isset($a['status'])) throw new Exception('Set quantity alone for tracked inventory.');
                $adjustment=WP_MCP_Stock::adjust($p,$a);
                return array_merge(self::product_data(wc_get_product($p->get_id())),$adjustment);
            } else {
                if ($p->managing_stock()) throw new Exception('Set quantity for tracked inventory.');
                $p->set_stock_status($a['status']);
            }
        }
        $p->save();
        return self::product_data(wc_get_product($p->get_id()));
        });
    }

    public static function content_data($p) { return array('id' => (int) $p->ID, 'type' => $p->post_type, 'title' => get_the_title($p), 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'status' => $p->post_status, 'url' => get_permalink($p), 'date' => $p->post_date_gmt, 'author' => (int) $p->post_author); }
    public static function media_data($m) { return array('id' => (int) $m->ID, 'title' => get_the_title($m), 'url' => wp_get_attachment_url($m->ID), 'mimeType' => get_post_mime_type($m), 'alt' => get_post_meta($m->ID, '_wp_attachment_image_alt', true), 'caption'=>$m->post_excerpt, 'description'=>$m->post_content); }
    private static function limit($a) { return max(1, min(50, isset($a['limit']) ? absint($a['limit']) : 20)); }
    private static function status($a, $fallback) { $s = isset($a['status']) ? sanitize_key($a['status']) : $fallback; if (!in_array($s, array('draft', 'publish', 'pending', 'private'), true)) throw new Exception('Invalid content status.'); return $s; }
    private static function deny() { throw new Exception('The authenticated WordPress user does not have permission to perform this action.'); }
    private static function rpc_result($id, $result) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), 200,array('Cache-Control'=>'no-store')); }
    private static function rpc_error($id, $code, $message) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message)), 200,array('Cache-Control'=>'no-store')); }
}
WordPress_MCP_Bridge::boot();
