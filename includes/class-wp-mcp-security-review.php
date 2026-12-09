<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Local configuration evidence; deliberately not an external vulnerability scanner. */
final class WP_MCP_Security_Review {
	public static function definitions() {
		return array(
			array(
				'wp_security_review',
				'Read-only site security configuration review; no secrets, exploitation, malware scanning or external vulnerability claims.',
				array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				true,
			),
		);}
	public static function find( $n ) {
		return $n === 'wp_security_review' ? self::definitions()[0] : null;}
	public static function dispatch( $n, $a ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		$checks = array();
		$add    = function ( $id, $state, $note ) use ( &$checks ) {
			$checks[] = array(
				'check' => $id,
				'state' => $state,
				'note'  => $note,
			);
		};
		$https  = is_ssl() && wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) === 'https' && wp_parse_url( site_url( '/' ), PHP_URL_SCHEME ) === 'https';
		$add( 'https', $https ? 'pass' : 'warning', 'HTTPS configuration and current request; certificate and proxy security are not independently tested.' );
		$add( 'oauth_config', WP_MCP_OAuth::enabled() ? 'pass' : 'warning', 'OAuth availability; real external ChatGPT consent must be tested separately.' );
		$add( 'debug_display', ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) ? 'warning' : 'pass', 'Public debug output may disclose paths or secrets.' );
		$add( 'file_editor', defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ? 'pass' : 'warning', 'Disable native live PHP file editor if not needed.' );
		$add( 'file_modification_policy', wp_is_file_mod_allowed( 'plugin' ) ? 'review' : 'pass', 'Package updates use reviewed native APIs; file modification capability is a site policy decision.' );
		$add( 'single_site', is_multisite() ? 'warning' : 'pass', 'This MCP is intended for a single site, not network administration.' );
		$add( 'maintenance', wp_next_scheduled( 'wp_mcp_maintenance' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? 'pass' : 'review', 'Verify host cron runs scheduled cleanup if WP-Cron is disabled.' );
		$recovery = WP_MCP_Package_Recovery::dispatch( 'wp_package_recovery_status', array() );
		$add( 'package_checkpoint_storage', $recovery['ready'] ? 'pass' : 'warning', 'Private package backup storage must be configured before approved package update.' );
		$admins = count_users();
		$count  = (int) ( $admins['avail_roles']['administrator'] ?? 0 );
		$add( 'administrator_accounts', 'review', 'Review ' . $count . ' administrator accounts and enforce least privilege and MFA outside this plugin.' );
		$plugins = get_site_transient( 'update_plugins' );
		$themes  = get_site_transient( 'update_themes' );
		$add( 'plugin_update_metadata', is_object( $plugins ) ? ( empty( $plugins->response ) ? 'pass' : 'warning' ) : 'review', 'Cached WordPress plugin update metadata only; not a vulnerability assessment.' );
		$add( 'theme_update_metadata', is_object( $themes ) ? ( empty( $themes->response ) ? 'pass' : 'warning' ) : 'review', 'Cached WordPress theme update metadata only.' );
		$add( 'external_vulnerability_and_malware_scan', 'not_tested', 'No external CVE, dependency, malware, web-server, firewall, penetration or authentication-provider assessment was performed.' );
		return array(
			'scope'       => 'local_configuration_only',
			'checks'      => $checks,
			'limitations' => 'No claim of complete security; native provider callbacks, server configuration and actual production login require independent verification.',
		);
	}
}
