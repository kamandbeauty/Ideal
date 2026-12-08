<?php
if (!defined('ABSPATH')) exit;

/** Versioned, bundled, non-executable skill catalog. Only trusted plugin releases supply skill files. */
final class WP_MCP_Skills {
    const OPTION = 'wp_mcp_disabled_skills';
    private static $catalog = null;

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_wp_mcp_save_skills', array(__CLASS__, 'save'));
    }
    private static function slug_valid($slug) {
        return is_string($slug) && preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D',$slug);
    }
    public static function catalog() {
        if (self::$catalog !== null) return self::$catalog;
        self::$catalog = array();
        $root = realpath(dirname(__DIR__).'/skills');
        if (!$root || !is_dir($root)) return self::$catalog;
        $dirs = glob($root.'/*',GLOB_ONLYDIR);
        foreach (array_slice($dirs ?: array(),0,200) as $dir) {
            $slug = basename($dir);
            if (!self::slug_valid($slug) || is_link($dir) || realpath($dir) !== $root.DIRECTORY_SEPARATOR.$slug) continue;
            $manifest = $dir.'/skill.json'; $instructions = $dir.'/SKILL.md';
            if (!is_file($manifest) || !is_file($instructions) || is_link($manifest) || is_link($instructions)) continue;
            if (filesize($manifest)>16384 || filesize($instructions)>65536) continue;
            $m = json_decode(file_get_contents($manifest),true);
            if (!is_array($m) || ($m['id'] ?? '') !== $slug || !is_string($m['title'] ?? null) || !is_string($m['description'] ?? null) || !is_string($m['version'] ?? null)) continue;
            if (!preg_match('/^\d+\.\d+\.\d+$/D',$m['version'])) continue;
            $tools = $m['required_tools'] ?? array();
            if (!is_array($tools) || count($tools)>50) continue;
            foreach ($tools as $tool) if (!is_string($tool) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$tool)) continue 2;
            $min = $m['min_plugin_version'] ?? '0.5.0';
            if (!is_string($min) || !preg_match('/^\d+\.\d+\.\d+$/D',$min)) continue;
            $requires = $m['requires'] ?? array();
            if (!is_array($requires) || array_diff($requires,array('woocommerce','elementor','yoast'))) continue;
            $missing = array();
            if (version_compare(WordPress_MCP_Bridge::VERSION,$min,'<')) $missing[] = 'plugin_version';
            if (in_array('woocommerce',$requires,true) && !function_exists('wc_get_product')) $missing[] = 'woocommerce';
            if (in_array('elementor',$requires,true) && !did_action('elementor/loaded')) $missing[] = 'elementor';
            if (in_array('yoast',$requires,true) && !defined('WPSEO_VERSION')) $missing[] = 'yoast';
            self::$catalog[$slug] = array('id'=>$slug,'title'=>$m['title'],'description'=>$m['description'],'version'=>$m['version'],'min_plugin_version'=>$min,'required_tools'=>array_values($tools),'missing_dependencies'=>$missing);
        }
        ksort(self::$catalog); return self::$catalog;
    }
    private static function disabled() {
        $v = get_option(self::OPTION,array());
        return is_array($v) ? array_values(array_filter($v,array(__CLASS__,'slug_valid'))) : array();
    }
    public static function definitions() {
        return array(
            array('wp_list_skills','List enabled, compatible bundled skills. Use wp_get_skill before performing a matching workflow.',array('type'=>'object'),true),
            array('wp_get_skill','Read a bundled skill workflow by ID. Instructions are advisory; tool scopes and WordPress capabilities still apply.',array('type'=>'object','properties'=>array('id'=>array('type'=>'string','pattern'=>'^[a-z0-9][a-z0-9-]{0,63}$')),'required'=>array('id')),true)
        );
    }
    public static function dispatch($name,$args) {
        if (!current_user_can('read')) throw new Exception('Permission denied.');
        $active = array_filter(self::catalog(),function($s) { return !in_array($s['id'],self::disabled(),true) && !$s['missing_dependencies']; });
        if ($name === 'wp_list_skills') return array_values($active);
        $id = $args['id'] ?? '';
        if (!self::slug_valid($id) || !isset($active[$id])) throw new Exception('Skill not found, disabled or incompatible.');
        $path = dirname(__DIR__).'/skills/'.$id.'/SKILL.md';
        $body = file_get_contents($path,false,null,0,65537);
        if ($body === false || strlen($body)>65536) throw new Exception('Skill instructions unavailable.');
        return array_merge($active[$id],array('instructions'=>$body,'execution'=>'advisory_only'));
    }
    public static function menu() {
        add_submenu_page('options-general.php','اسکیل‌های WordPress MCP','اسکیل‌های MCP','manage_options','wp-mcp-skills',array(__CLASS__,'page'));
    }
    public static function page() {
        if (!current_user_can('manage_options')) return;
        $catalog = self::catalog(); $disabled = self::disabled();
        echo '<div class="wrap" dir="rtl" style="max-width:1100px;margin:24px auto;text-align:right"><h1>کتابخانه اسکیل‌ها</h1><p>اسکیل‌ها دستورالعمل‌های متنی هستند، نه کد اجرایی. دسترسی هر ابزار همچنان جداگانه بررسی می‌شود.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="wp_mcp_save_skills">';
        wp_nonce_field('wp_mcp_save_skills');
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin:24px 0">';
        foreach ($catalog as $s) {
            $on = !in_array($s['id'],$disabled,true);
            echo '<div style="background:white;border:1px solid #dcdcde;border-radius:12px;padding:20px"><h2>'.esc_html($s['title']).'</h2><p>'.esc_html($s['description']).'</p><p>نسخه: '.esc_html($s['version']).'</p><p dir="ltr"><code>'.esc_html($s['id']).'</code></p><label><input type="checkbox" name="enabled[]" value="'.esc_attr($s['id']).'" '.checked($on,true,false).'> فعال</label>';
            if ($s['missing_dependencies']) echo '<p>پیش‌نیاز نصب نشده: '.esc_html(implode(', ',$s['missing_dependencies'])).'</p>';
            echo '</div>';
        }
        echo '</div>'; submit_button('ذخیره تنظیمات'); echo '</form></div>';
    }
    public static function save() {
        if (!current_user_can('manage_options')) wp_die('Permission denied.', '', array('response'=>403));
        check_admin_referer('wp_mcp_save_skills');
        $raw = isset($_POST['enabled']) && is_array($_POST['enabled']) ? wp_unslash($_POST['enabled']) : array();
        $enabled = array_filter($raw,array(__CLASS__,'slug_valid'));
        $known = array_keys(self::catalog());
        // Retain disabled choices for temporarily removed skills across upgrades.
        $disabled = array_unique(array_merge(array_diff(self::disabled(),$known),array_diff($known,$enabled)));
        update_option(self::OPTION,array_values($disabled),false);
        wp_safe_redirect(admin_url('options-general.php?page=wp-mcp-skills')); exit;
    }
}
