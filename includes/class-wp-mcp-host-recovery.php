<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Host-only recovery. No HTTP, REST, MCP, or browser access. */
final class WP_MCP_Host_Recovery {
	public static function boot() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		$instance = new self();
		WP_CLI::add_command( 'mcp-recovery status', array( $instance, 'status' ) );
		WP_CLI::add_command( 'mcp-recovery checkpoint-holds', array( $instance, 'checkpoint_holds' ), array( 'synopsis' => '<post-id>' ) );
		WP_CLI::add_command( 'mcp-recovery release-checkpoint-hold', array( $instance, 'release_checkpoint_hold' ), array( 'synopsis' => '<post-id> <checkpoint-id> <fingerprint> --confirm-quiesced=<yes> --confirm-reconciled=<yes>' ) );
		WP_CLI::add_command( 'mcp-recovery reconcile-package', array( $instance, 'reconcile_package' ), array( 'synopsis' => '<journal-id> --confirm-quiesced=<yes>' ) );
		WP_CLI::add_command( 'mcp-recovery release-lock', array( $instance, 'release_lock' ), array( 'synopsis' => '<lock-key> <fingerprint> --confirm-quiesced=<yes> --confirm-reconciled=<yes> [--confirm-gateway-reconciled=<yes>]' ) );
	}
	private static function gate( $assoc ) {
		if ( ! defined( 'WP_MCP_EMERGENCY_STOP' ) || WP_MCP_EMERGENCY_STOP !== true || ( $assoc['confirm-quiesced'] ?? '' ) !== 'yes' ) {
			WP_CLI::error( 'Set WP_MCP_EMERGENCY_STOP=true; stop and drain ALL PHP workers, cron, queue runners and native package updates; then pass --confirm-quiesced=yes.' );
		}
	}
	private static function eligible( $name, $value ) {
		return is_string( $name ) && preg_match( '/^wp_mcp_[a-zA-Z0-9_]+$/D', $name ) && is_string( $value ) && ( preg_match( '/^mcp-lock:[a-f0-9]{48}$/D', $value ) || ( ctype_digit( $value ) && preg_match( '/(?:_lock(?:_[a-zA-Z0-9_]+)?|_refund_order_[0-9]+)$/D', $name ) ) );
	}
	public function status( $args, $assoc ) {
		global $wpdb;
		$prefix = $wpdb->esc_like( 'wp_mcp_' ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND OCTET_LENGTH(option_value)<=128 AND (option_value LIKE %s OR option_name LIKE %s OR option_name LIKE %s) ORDER BY option_name LIMIT 2000", $prefix, $wpdb->esc_like( 'mcp-lock:' ) . '%', '%' . $wpdb->esc_like( '_lock' ) . '%', $wpdb->esc_like( 'wp_mcp_refund_order_' ) . '%' ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			WP_CLI::error( 'Lock inventory unavailable.' );
		}
		$out = array();foreach ( $rows as $r ) {
			if ( self::eligible( $r['option_name'], $r['option_value'] ) ) {
				$out[] = array(
					'key'         => $r['option_name'],
					'fingerprint' => hash( 'sha256', $r['option_value'] ),
				);
			}
		}
		WP_CLI::line(
			wp_json_encode(
				array(
					'locks'           => $out,
					'scan_limit'      => 2000,
					'restore_journal' => WP_MCP_Package_Recovery::host_journal(),
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}
	private static function post_id( $v ) {
		if ( ! is_string( $v ) || ! preg_match( '/^[1-9][0-9]{0,17}$/D', $v ) || (int) $v < 1 ) {
			WP_CLI::error( 'Provide a valid post ID.' );
		}
		return (int) $v;
	}
	public function checkpoint_holds( $args, $assoc ) {
		try {
			WP_CLI::line( wp_json_encode( WP_MCP_Content_Recovery::host_holds( self::post_id( $args[0] ?? '' ) ) ) );} catch ( Throwable $e ) {
			WP_CLI::error( 'Checkpoint hold inventory unavailable.' );}
	}
	public function release_checkpoint_hold( $args, $assoc ) {
		self::gate( $assoc );
		if ( ( $assoc['confirm-reconciled'] ?? '' ) !== 'yes' ) {
			WP_CLI::error( 'Inspect all related recovery journals and back up the checkpoint before releasing its hold.' );
		}
		try {
			WP_MCP_Content_Recovery::host_release_hold( self::post_id( $args[0] ?? '' ), $args[1] ?? '', $args[2] ?? '' );} catch ( Throwable $e ) {
			WP_CLI::error( 'Checkpoint hold not released; inspect state and fingerprint.' );}
			WP_CLI::success( 'Retention hold released; no checkpoint deleted or restored.' );
	}
	public function reconcile_package( $args, $assoc ) {
		self::gate( $assoc );
		$id = $args[0] ?? '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			WP_CLI::error( 'Provide the journal ID.' );
		}
		try {
			$result = WP_MCP_Package_Recovery::host_restore_original( $id );
			WP_CLI::line( wp_json_encode( $result ) );} catch ( Throwable $e ) {
			WP_CLI::error( $e->getMessage() );}
	}
	public function release_lock( $args, $assoc ) {
		self::gate( $assoc );
		global $wpdb;
		$key         = $args[0] ?? '';
		$fingerprint = $args[1] ?? '';
		$value       = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $key ) );
		if ( ! self::eligible( $key, $value ) || ! is_string( $fingerprint ) || ! hash_equals( hash( 'sha256', $value ), $fingerprint ) ) {
			WP_CLI::error( 'Lock missing, changed, or not recognized.' );
		}
		if ( ( $assoc['confirm-reconciled'] ?? '' ) !== 'yes' ) {
			WP_CLI::error( 'Inspect the underlying operation and any external effects first; then pass --confirm-reconciled=yes.' );
		}
		if ( $key === 'wp_mcp_package_recovery_lock' && WP_MCP_Package_Recovery::host_journal() !== null ) {
			WP_CLI::error( 'Reconcile package journal first.' );
		}
		if ( strpos( $key, 'wp_mcp_refund_order_' ) === 0 && ( $assoc['confirm-gateway-reconciled'] ?? '' ) !== 'yes' ) {
			WP_CLI::error( 'Check the actual payment provider and order; pass --confirm-gateway-reconciled=yes only after reconciliation.' );
		}
		$ok = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s", $key, $value ) );
		if ( $ok !== 1 ) {
			WP_CLI::error( 'Lock changed or deletion failed.' );
		}
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		WP_MCP_Admin_Tools::log( 'host_lock_reconciled', true );
		WP_CLI::success( 'Lock removed. No operation replayed. Inspect queued/proposal state before resuming.' );
	}
}
