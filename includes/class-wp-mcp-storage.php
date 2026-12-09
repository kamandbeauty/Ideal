<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Trusted host inventory and conservative admission limits. No cleanup of evidence. */
final class WP_MCP_Storage {
	const JOURNAL_LIMIT = 2000;
	private static function prefixes() {
		return array(
			'group_restore' => 'wp_mcp_group_restore_',
			'stored_links'  => 'wp_mcp_stored_links_',
		);
	}
	public static function check_journal_capacity( $type ) {
		global $wpdb;
		$prefix = self::prefixes()[ $type ] ?? null;
		if ( ! $prefix ) {
			throw new Exception( 'Invalid journal category.' );
		}
		// Include all matching keys conservatively; this is not a transactional quota.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		if ( $wpdb->last_error !== '' || $count === null || (int) $count >= self::JOURNAL_LIMIT ) {
			throw new Exception( 'Recovery journal capacity reached; host archive review required.' );
		}
	}
	private static function category( $name ) {
		$groups = array(
			'checkpoints'      => 'wp_mcp_checkpoint_',
			'group_restore'    => 'wp_mcp_group_restore_',
			'stored_links'     => 'wp_mcp_stored_links_',
			'receipts'         => 'wp_mcp_receipt_',
			'queue'            => 'wp_mcp_job_',
			'operations'       => 'wp_mcp_operation_',
			'commerce'         => 'wp_mcp_commerce_',
			'legacy_approvals' => 'wp_mcp_approval_',
			'workspaces'       => 'wp_mcp_workspace_',
			'oauth'            => 'wp_mcp_oauth_',
		);
		foreach ( $groups as $category => $prefix ) {
			if ( strpos( $name, $prefix ) === 0 ) {
				return $category;
			}
		}
		return 'other_mcp_options';
	}
	public static function page( $after = 0, $limit = 500 ) {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! is_int( $after ) || $after < 0 || ! is_int( $limit ) || $limit < 1 || $limit > 1000 ) {
			throw new Exception( 'Trusted host storage inventory required.' );
		}
		global $wpdb;
		// The result contains only counts and serialized byte lengths,
		// never the values or record names. Cursor is a database row ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name,OCTET_LENGTH(option_value) AS bytes,autoload FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id ASC LIMIT %d", $after, $wpdb->esc_like( 'wp_mcp_' ) . '%', $limit + 1 ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Exception( 'Storage inventory unavailable.' );
		}
		$more = count( $rows ) > $limit;
		if ( $more ) {
			array_pop( $rows );
		}
		$next       = $more ? (int) end( $rows )['option_id'] : 0;
		$groups     = array();
		$bytes      = 0;
		$autoloaded = 0;
		foreach ( $rows as $r ) {
			$g = self::category( $r['option_name'] );
			$n = (int) $r['bytes'];
			if ( ! isset( $groups[ $g ] ) ) {
				$groups[ $g ] = array(
					'records'          => 0,
					'serialized_bytes' => 0,
					'autoloaded_bytes' => 0,
				);
			}
			$groups[ $g ]['records']++;
			$groups[ $g ]['serialized_bytes'] += $n;
			$bytes                            += $n;
			if ( in_array( $r['autoload'], array( 'yes', 'on', 'auto', 'auto-on' ), true ) ) {
				$groups[ $g ]['autoloaded_bytes'] += $n;
				$autoloaded                       += $n;}
		}
		ksort( $groups );
		return array(
			'records_on_page'                      => count( $rows ),
			'serialized_bytes_on_page'             => $bytes,
			'autoloaded_bytes_on_page'             => $autoloaded,
			'categories'                           => $groups,
			'next_after_id'                        => $next,
			'journal_admission_limit_per_category' => self::JOURNAL_LIMIT,
			'scope'                                => 'MCP-prefixed options only; not disk usage or consistent multi-page snapshot',
		);
	}
	public static function cli( $args, $assoc ) {
		$after = $assoc['after-id'] ?? '0';
		$limit = $assoc['limit'] ?? '500';
		if ( ! is_scalar( $after ) || ! is_scalar( $limit ) || ! preg_match( '/^[0-9]{1,18}$/D', (string) $after ) || ! preg_match( '/^[0-9]{1,4}$/D', (string) $limit ) ) {
			WP_CLI::error( 'Invalid cursor or limit.' );
		}
		try {
			WP_CLI::line( wp_json_encode( self::page( (int) $after, (int) $limit ), JSON_PRETTY_PRINT ) );} catch ( Throwable $e ) {
			WP_CLI::error( 'Storage inventory unavailable.' );}
	}
	public static function boot() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'mcp-storage report', array( __CLASS__, 'cli' ), array( 'synopsis' => '[--after-id=<id>] [--limit=<limit>]' ) );
		}
	}
}
