<?php
/**
 * Plugin Name: WordPress MCP Bridge
 * Description: Exposes a permission-aware Model Context Protocol endpoint for managing WordPress content.
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: MIT
 */

if (!defined('ABSPATH')) { exit; }

final class WordPress_MCP_Bridge {
    const VERSION = '0.1.0';
    const NS = 'wp-mcp/v1';

    public static function boot() { add_action('rest_api_init', array(__CLASS__, 'routes')); }

    public static function routes() {
        register_rest_route(self::NS, '/mcp', array(
            'methods' => array('GET', 'POST', 'DELETE'),
            'callback' => array(__CLASS__, 'handle'),
            'permission_callback' => array(__CLASS__, 'authorized'),
        ));
    }

    public static function authorized() {
        // WordPress REST authentication (Application Passwords, cookie + nonce, or a trusted auth plugin)
        // must establish a logged-in user. Never expose this endpoint anonymously.
        return is_user_logged_in() ? true : new WP_Error('rest_not_logged_in', 'Authentication required.', array('status' => 401));
    }

    public static function handle(WP_REST_Request $request) {
        if ($request->get_method() === 'GET') {
            return new WP_REST_Response(null, 405, array('Allow' => 'POST, DELETE'));
        }
        if ($request->get_method() === 'DELETE') { return new WP_REST_Response(null, 200); }

        $body = $request->get_json_params();
        if (!is_array($body) || empty($body['jsonrpc']) || $body['jsonrpc'] !== '2.0' || empty($body['method'])) {
            return self::rpc_error(isset($body['id']) ? $body['id'] : null, -32600, 'Invalid JSON-RPC request.');
        }
        $id = array_key_exists('id', $body) ? $body['id'] : null;
        $params = isset($body['params']) && is_array($body['params']) ? $body['params'] : array();
        switch ($body['method']) {
            case 'initialize':
                return self::rpc_result($id, array(
                    'protocolVersion' => isset($params['protocolVersion']) ? $params['protocolVersion'] : '2024-11-05',
                    'capabilities' => array('tools' => array()),
                    'serverInfo' => array('name' => 'wordpress-mcp-bridge', 'version' => self::VERSION),
                ));
            case 'notifications/initialized':
                return new WP_REST_Response(null, 202);
            case 'ping':
                return self::rpc_result($id, (object) array());
            case 'tools/list':
                return self::rpc_result($id, array('tools' => self::tools()));
            case 'tools/call':
                return self::call_tool($id, $params);
            default:
                return self::rpc_error($id, -32601, 'Method not found.');
        }
    }

    private static function tools() {
        $object = array('type' => 'object');
        return array(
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
    }

    private static function tool($name, $description, $schema) {
        $read_only = in_array($name, array('wp_list_content', 'wp_get_content', 'wp_list_categories', 'wp_list_media', 'wp_get_media', 'wp_list_users'), true);
        $annotations = array(
            'title' => $description,
            'readOnlyHint' => $read_only,
            'destructiveHint' => $name === 'wp_delete_content',
            'idempotentHint' => $read_only,
            'openWorldHint' => false,
        );
        return array('name' => $name, 'description' => $description, 'inputSchema' => $schema, 'annotations' => $annotations);
    }

    private static function call_tool($id, $params) {
        $name = isset($params['name']) ? sanitize_key($params['name']) : '';
        $args = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();
        try {
            $data = self::dispatch($name, $args);
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))), 'structuredContent' => $data, 'isError' => false));
        } catch (Throwable $e) {
            return self::rpc_result($id, array('content' => array(array('type' => 'text', 'text' => $e->getMessage())), 'isError' => true));
        }
    }

    private static function dispatch($name, $a) {
        $type = isset($a['type']) && in_array($a['type'], array('post', 'page'), true) ? $a['type'] : 'post';
        switch ($name) {
            case 'wp_list_content':
                $q = array('post_type' => $type, 'posts_per_page' => self::limit($a), 'orderby' => 'date', 'order' => 'DESC', 's' => isset($a['search']) ? sanitize_text_field($a['search']) : '');
                if (!empty($a['status']) && in_array($a['status'], array('publish', 'draft', 'pending', 'private'), true)) $q['post_status'] = $a['status'];
                else $q['post_status'] = current_user_can('edit_others_posts') ? array('publish', 'draft', 'pending', 'private') : 'publish';
                return array_map(array(__CLASS__, 'content_data'), get_posts($q));
            case 'wp_get_content':
                $p = self::get_content($a); return self::content_data($p);
            case 'wp_create_content':
                if (!current_user_can($type === 'page' ? 'edit_pages' : 'edit_posts')) self::deny();
                $status = self::status($a, 'draft');
                if ($status === 'publish' && !current_user_can($type === 'page' ? 'publish_pages' : 'publish_posts')) self::deny();
                $r = wp_insert_post(array('post_type' => $type, 'post_title' => sanitize_text_field(isset($a['title']) ? $a['title'] : ''), 'post_content' => wp_kses_post(isset($a['content']) ? $a['content'] : ''), 'post_excerpt' => sanitize_textarea_field(isset($a['excerpt']) ? $a['excerpt'] : ''), 'post_status' => $status, 'post_author' => get_current_user_id()), true);
                if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return self::content_data(get_post($r));
            case 'wp_update_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'edit_page' : 'edit_post', $p->ID)) self::deny();
                $update = array('ID' => $p->ID);
                if (array_key_exists('title', $a)) $update['post_title'] = sanitize_text_field($a['title']);
                if (array_key_exists('content', $a)) $update['post_content'] = wp_kses_post($a['content']);
                if (array_key_exists('excerpt', $a)) $update['post_excerpt'] = sanitize_textarea_field($a['excerpt']);
                if (isset($a['status'])) { $update['post_status'] = self::status($a, $p->post_status); if ($update['post_status'] === 'publish' && !current_user_can($pt === 'page' ? 'publish_pages' : 'publish_posts')) self::deny(); }
                $r = wp_update_post($update, true); if (is_wp_error($r)) throw new Exception($r->get_error_message());
                return self::content_data(get_post($r));
            case 'wp_delete_content':
                $p = self::get_content($a); $pt = get_post_type($p);
                if (!current_user_can($pt === 'page' ? 'delete_page' : 'delete_post', $p->ID)) self::deny();
                $r = wp_trash_post($p->ID); if (!$r) throw new Exception('Could not move content to trash.'); return array('id' => $p->ID, 'trashed' => true);
            case 'wp_list_categories':
                $tax = isset($a['taxonomy']) && $a['taxonomy'] === 'post_tag' ? 'post_tag' : 'category';
                $terms = get_terms(array('taxonomy' => $tax, 'hide_empty' => false, 'number' => 100));
                if (is_wp_error($terms)) throw new Exception($terms->get_error_message());
                return array_map(function($t) { return array('id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count); }, $terms);
            case 'wp_list_media':
                if (!current_user_can('upload_files')) self::deny();
                $items = get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => self::limit($a), 's' => isset($a['search']) ? sanitize_text_field($a['search']) : ''));
                return array_map(array(__CLASS__, 'media_data'), $items);
            case 'wp_get_media':
                if (!current_user_can('upload_files')) self::deny();
                $m = get_post(absint(isset($a['id']) ? $a['id'] : 0)); if (!$m || $m->post_type !== 'attachment') throw new Exception('Media item not found.'); return self::media_data($m);
            case 'wp_list_users':
                if (!current_user_can('list_users')) self::deny();
                $users = get_users(array('number' => self::limit($a), 'search' => isset($a['search']) ? '*' . esc_attr($a['search']) . '*' : '', 'fields' => array('ID', 'display_name', 'user_login', 'user_email', 'roles')));
                return array_map(function($u) { return array('id' => (int) $u->ID, 'name' => $u->display_name, 'username' => $u->user_login, 'email' => $u->user_email, 'roles' => $u->roles); }, $users);
            default: throw new Exception('Unknown tool.');
        }
    }

    private static function get_content($a) {
        $p = get_post(absint(isset($a['id']) ? $a['id'] : 0));
        if (!$p || !in_array($p->post_type, array('post', 'page'), true)) throw new Exception('Post or page not found.');
        if (!current_user_can($p->post_type === 'page' ? 'read_page' : 'read_post', $p->ID) && $p->post_status !== 'publish') self::deny();
        return $p;
    }
    public static function content_data($p) { return array('id' => (int) $p->ID, 'type' => $p->post_type, 'title' => get_the_title($p), 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'status' => $p->post_status, 'url' => get_permalink($p), 'date' => $p->post_date_gmt, 'author' => (int) $p->post_author); }
    public static function media_data($m) { return array('id' => (int) $m->ID, 'title' => get_the_title($m), 'url' => wp_get_attachment_url($m->ID), 'mimeType' => get_post_mime_type($m), 'alt' => get_post_meta($m->ID, '_wp_attachment_image_alt', true)); }
    private static function limit($a) { return max(1, min(50, isset($a['limit']) ? absint($a['limit']) : 20)); }
    private static function status($a, $fallback) { $s = isset($a['status']) ? sanitize_key($a['status']) : $fallback; if (!in_array($s, array('draft', 'publish', 'pending', 'private'), true)) throw new Exception('Invalid content status.'); return $s; }
    private static function deny() { throw new Exception('The authenticated WordPress user does not have permission to perform this action.'); }
    private static function rpc_result($id, $result) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result), 200); }
    private static function rpc_error($id, $code, $message) { return new WP_REST_Response(array('jsonrpc' => '2.0', 'id' => $id, 'error' => array('code' => $code, 'message' => $message)), 200); }
}
WordPress_MCP_Bridge::boot();
