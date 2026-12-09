<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Durable per-account client request receipts; no raw payload or result retained. */
final class WP_MCP_Receipt {
	const PREFIX      = 'wp_mcp_receipt_';
	const MAX_RECORDS = 20000;
	public static function boot() {
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );}
	public static function required() {
		return defined( 'WP_MCP_REQUIRE_IDEMPOTENCY' ) && WP_MCP_REQUIRE_IDEMPOTENCY === true;}
	private static function canonical( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( array_values( $value ) !== $value ) {
			ksort( $value, SORT_STRING );
		}
		foreach ( $value as &$v ) {
			$v = self::canonical( $v );
		}
		unset( $v );
		return $value;
	}
	private static function valid_key( $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/^([0-9]{8})-[a-f0-9]{32}$/D', $key, $m ) || ! in_array( $m[1], array( gmdate( 'Ymd' ), gmdate( 'Ymd', time() - DAY_IN_SECONDS ) ), true ) ) {
			throw new Exception( 'Use a current UTC day idempotency key.' );
		}
	}
	private static function existing( $key, $uid, $tool, $digest ) {
		$r = WP_MCP_Lock::fresh_option( $key );
		if ( ! is_array( $r ) || ( $r['uid'] ?? null ) !== $uid || ( $r['tool'] ?? null ) !== $tool || ! is_string( $r['digest'] ?? null ) || ! hash_equals( $r['digest'], $digest ) || ! in_array( $r['state'] ?? '', array( 'executing', 'returned', 'needs_review', 'reconciled' ), true ) ) {
			throw new Exception( 'Idempotency key conflicts with an existing request.' );
		}
		return array(
			'key'    => $key,
			'record' => $r,
			'new'    => false,
		);
	}
	public static function begin( $tool, $args, $key ) {
		if ( $key === null || $key === '' ) {
			if ( self::required() ) {
				throw new Exception( 'Idempotency key required for write operations.' );
			}
			return null;
		}
		self::valid_key( $key );
		$uid = get_current_user_id();
		if ( ! $uid ) {
			throw new Exception( 'Permission denied.' );
		}
		$encoded = wp_json_encode( self::canonical( $args ) );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 12 * 1024 * 1024 ) {
			throw new Exception( 'Idempotency payload unavailable.' );
		}
		$digest = hash_hmac( 'sha256', $tool . '|' . $encoded, wp_salt( 'auth' ) . '|wp-mcp-receipt-v1' );
		$option = self::PREFIX . hash( 'sha256', $uid . '|' . $key );
		if ( WP_MCP_Lock::fresh_option( $option, false ) !== false ) {
			return self::existing( $option, $uid, $tool, $digest );
		}
		global $wpdb;
		// A conservative admission budget; simultaneous admissions can exceed
		// this threshold slightly. Never evict active or uncertain receipts.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		if ( $wpdb->last_error !== '' || $count === null || (int) $count >= self::MAX_RECORDS ) {
			throw new Exception( 'Idempotency receipt capacity reached; contact the site owner.' );
		}
		$record = array(
			'uid'     => $uid,
			'tool'    => $tool,
			'digest'  => $digest,
			'state'   => 'executing',
			'created' => time(),
		);
		$insert = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $option, maybe_serialize( $record ) ) );
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( $insert === 0 ) {
			return self::existing( $option, $uid, $tool, $digest );
		}
		if ( $insert !== 1 || WP_MCP_Lock::fresh_option( $option ) !== $record ) {
			throw new Exception( 'Could not persist idempotency receipt.' );
		}
		return array(
			'key'    => $option,
			'record' => $record,
			'new'    => true,
		);
	}
	public static function finish( $ticket, $result ) {
		if ( ! $ticket || ! $ticket['new'] ) {
			return;
		}
		$r             = $ticket['record'];
		$uncertain     = is_array( $result ) && ( ! empty( $result['needs_review'] ) || in_array( $result['state'] ?? '', array( 'needs_review', 'partial_failure' ), true ) );
		$r['state']    = $uncertain ? 'needs_review' : 'returned';
		$r['finished'] = time();
		WP_MCP_Lock::transition( $ticket['key'], $ticket['record'], $r );
	}
	public static function uncertain( $ticket ) {
		if ( ! $ticket || ! $ticket['new'] ) {
			return;
		}
		$r             = $ticket['record'];
		$r['state']    = 'needs_review';
		$r['finished'] = time();
		try {
			WP_MCP_Lock::transition( $ticket['key'], $ticket['record'], $r );} catch ( Throwable $e ) {
			error_log( 'WordPress MCP: idempotency receipt requires reconciliation.' );}
	}
	public static function replay( $ticket ) {
		return array(
			'duplicate'       => true,
			'receipt_state'   => $ticket['record']['state'],
			'effect_replayed' => false,
			'message'         => 'Request already recorded. Inspect the original outcome; do not retry with a new key.',
		);
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'receipt_cleanup',
			function () {
				global $wpdb;
				$cursor = max( 0, (int) WP_MCP_Lock::fresh_option( 'wp_mcp_receipt_cleanup_cursor', 0 ) );
				$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name,option_value FROM {$wpdb->options} WHERE option_id>%d AND option_name LIKE %s ORDER BY option_id ASC LIMIT 500", $cursor, $wpdb->esc_like( self::PREFIX ) . '%' ), ARRAY_A );
				if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
					return;
				}
				foreach ( $rows as $row ) {
					$cursor = (int) $row['option_id'];
					$key    = $row['option_name'];
					if ( ! preg_match( '/^wp_mcp_receipt_[a-f0-9]{64}$/D', $key ) ) {
						continue;
					}
					$r = maybe_unserialize( $row['option_value'] );
					// Only returned records with expired keys are safe to remove.
					if ( ! is_array( $r ) || ! in_array( $r['state'] ?? '', array( 'returned', 'reconciled' ), true ) || max( (int) ( $r['created'] ?? PHP_INT_MAX ), (int) ( $r['reconciled_at'] ?? 0 ) ) > time() - 7 * DAY_IN_SECONDS ) {
						continue;
					}
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s", $key, $row['option_value'] ) );
					wp_cache_delete( $key, 'options' );
					wp_cache_delete( 'notoptions', 'options' );
				}
				update_option( 'wp_mcp_receipt_cleanup_cursor', count( $rows ) < 500 ? 0 : $cursor, false );
			}
		);
	}
}
