<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Owner security policy: emergency stop and opt-in per-account exact tool lists. */
final class WP_MCP_Security_Policy {
	const STOP = 'wp_mcp_emergency_stop';
	public static function boot() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_gate' ), -100, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wp_mcp_security_switch', array( __CLASS__, 'switch_mode' ) );
		foreach ( array( 'wp_mcp_authorize', 'wp_mcp_css_decide', 'mcp_download_theme', 'wp_mcp_elementor_review', 'wp_mcp_theme_workspace_zip', 'wp_mcp_operation_review', 'wp_mcp_approve', 'wp_mcp_commerce_review', 'wp_mcp_internal_linking_save', 'wp_mcp_internal_linking_export' ) as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'browser_gate' ), -100 );
		}
		add_action( 'admin_post_nopriv_wp_mcp_authorize', array( __CLASS__, 'browser_gate' ), -100 );
	}
	public static function stopped() {
		if ( defined( 'WP_MCP_EMERGENCY_STOP' ) && WP_MCP_EMERGENCY_STOP === true ) {
			return true;
		}
		global $wpdb;
		// Read the database rather than a potentially stale persistent cache.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::STOP ) );
		return $wpdb->last_error !== '' || $value === 'yes';
	}
	public static function stop_error() {
		return new WP_Error( 'mcp_emergency_stop', 'MCP is stopped by site security policy.', array( 'status' => 503 ) );}
	public static function rest_gate( $result, $server, $request ) {
		if ( stripos( $request->get_route(), '/wp-mcp/v1/' ) === 0 && self::stopped() ) {
			return self::stop_error();
		}
		return $result;
	}
	public static function browser_gate() {
		if ( self::stopped() ) {
			wp_die( 'MCP is stopped by site security policy.', '', array( 'response' => 503 ) );
		}}
	public static function allows( $uid, $tool ) {
		if ( ! (int) $uid || ! is_string( $tool ) ) {
			return false;
		}
		if ( defined( 'WP_MCP_ALLOWED_TOOLS_BY_USER' ) ) {
			$rules = WP_MCP_ALLOWED_TOOLS_BY_USER;
			if ( ! is_array( $rules ) ) {
				return false;
			}
			$list = $rules[ (int) $uid ] ?? null;
			if ( ! is_array( $list ) || count( $list ) > 500 || ! in_array( $tool, $list, true ) ) {
				return false;
			}
		}
		return WP_MCP_Tool_Policy::allows( $uid, $tool );
	}
	public static function admit( $uid, $tool ) {
		if ( self::stopped() ) {
			return self::stop_error();
		}
		if ( ! self::allows( $uid, $tool ) ) {
			return new WP_Error( 'mcp_policy', 'Tool denied by owner policy.', array( 'status' => 403 ) );
		}
		if ( ! WP_MCP_OAuth::throttle( 'mcp_user', 'user:' . (int) $uid, 120 ) ) {
			return new WP_Error( 'mcp_rate_limit', 'Account request limit reached.', array( 'status' => 429 ) );
		}
		return true;
	}
	public static function menu() {
		add_options_page( 'MCP Security', 'MCP امنیت', 'manage_options', 'wp-mcp-security', array( __CLASS__, 'page' ) );}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap" dir="rtl"><h1>امنیت MCP</h1><p>وضعیت: ' . esc_html( self::stopped() ? 'متوقف' : 'فعال' ) . '</p><p>توقف، درخواست‌های جدید و مراحل بعدی صف را مسدود می‌کند؛ عملیات در حال اجرا ممکن است پایان یابد. انتشارهای زمان‌بندی‌شده بومی وردپرس لغو نمی‌شوند.</p>';
		if ( defined( 'WP_MCP_EMERGENCY_STOP' ) && WP_MCP_EMERGENCY_STOP === true ) {
			echo '<p>توقف اجباری در wp-config.php فعال است.</p>';
		} else {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wp_mcp_security_switch">';
			wp_nonce_field( 'wp_mcp_security_switch' );
			WP_MCP_Step_Up::field();
			echo '<button class="button button-primary" name="mode" value="stop">توقف اضطراری MCP</button> <button class="button" name="mode" value="resume">فعال‌سازی مجدد</button></form>';
		}
		echo '<p>پیش از فعال‌سازی مجدد، دسترسی‌های OAuth و عملیات در انتظار را بررسی کنید.</p></div>';
	}
	public static function switch_mode() {
		if ( ! current_user_can( 'manage_options' ) || ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
			wp_die( 'Permission denied.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wp_mcp_security_switch' );
		$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? wp_unslash( $_POST['mode'] ) : '';
		if ( ! in_array( $mode, array( 'stop', 'resume' ), true ) ) {
			wp_die( 'Invalid mode.', '', array( 'response' => 400 ) );
		}
		if ( 'resume' === $mode ) {
			WP_MCP_Step_Up::require_code();
		}
		$value = 'stop' === $mode ? 'yes' : 'no';
		update_option( self::STOP, $value, false );
		global $wpdb;
		$saved = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", self::STOP ) );
		if ( $saved !== $value ) {
			wp_die( 'Could not verify security switch.', '', array( 'response' => 503 ) );
		}
		WP_MCP_Admin_Tools::log( 'security_' . $mode, true );
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-mcp-security' ) );
		exit;
	}
}
