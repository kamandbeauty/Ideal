<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Append-only application log with per-record authentication; external anchoring required for deletion detection. */
final class WP_MCP_Audit_Log {
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'mcp_audit_events';}
	public static function boot() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'mcp-audit export-day', array( __CLASS__, 'host_export' ), array( 'synopsis' => '<utc-day> [--after-id=<id>] [--limit=<limit>]' ) );
		}
		add_action( 'admin_init', array( __CLASS__, 'upgrade' ) );
		add_action( 'wp_mcp_maintenance', array( __CLASS__, 'cleanup' ) );
	}
	public static function upgrade() {
		if ( get_option( 'wp_mcp_audit_db_version' ) !== '1' ) {
			self::install();
		}}
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id char(32) NOT NULL,
            occurred_at bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            tool varchar(96) NOT NULL,
            success tinyint(1) unsigned NOT NULL,
            signature char(64) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_id (event_id),
            KEY occurred_at (occurred_at)
        ) $charset;"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( 'wp_mcp_audit_db_version', '1', false );
		}
	}
	private static function signature( $r ) {
		$data = array( (string) $r['event_id'], (int) $r['occurred_at'], (int) $r['user_id'], (string) $r['tool'], (int) $r['success'] );
		return hash_hmac( 'sha256', wp_json_encode( $data ), wp_salt( 'auth' ) . '|wp-mcp-audit-v1' );
	}
	public static function append( $name, $success ) {
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_]{1,96}$/D', $name ) ) {
			$name = 'unclassified';
		}
		try {
			global $wpdb;
			$r              = array(
				'event_id'    => bin2hex( random_bytes( 16 ) ),
				'occurred_at' => time(),
				'user_id'     => get_current_user_id(),
				'tool'        => $name,
				'success'     => $success ? 1 : 0,
			);
			$r['signature'] = self::signature( $r );
			if ( $wpdb->insert( self::table(), $r, array( '%s', '%d', '%d', '%s', '%d', '%s' ) ) !== 1 ) {
				error_log( 'WordPress MCP: audit event persistence failed.' );
				return false;}
			// Optional host-managed collector can anchor these events externally.
			// Never provide request arguments, raw error messages or credentials.
			$r['id'] = (int) $wpdb->insert_id;
			try {
				do_action( 'wp_mcp_signed_audit_event', $r );} catch ( Throwable $e ) {
				error_log( 'WordPress MCP: external audit delivery failed.' );}
				return true;
		} catch ( Throwable $e ) {
			error_log( 'WordPress MCP: audit event persistence failed.' );
			return false;}
	}
	/**
	 * Record a client-attributed outcome in the existing authenticated log.
	 * The client reference is a non-secret stable digest, not a credential.
	 *
	 * @param string $client_id Authenticated public client identifier.
	 * @param bool $success Tool outcome.
	 * @return bool Persistence result.
	 */
	public static function append_client( $client_id, $success ) {
		if ( ! is_string( $client_id ) || '' === $client_id || strlen( $client_id ) > 256 ) {
			return false;
		}
		return self::append( 'oauth_client_' . hash( 'sha256', $client_id ), $success );
	}

	/**
	 * Read a bounded history for a public client identifier.
	 *
	 * @param string $client_id Public identifier.
	 * @param int $before Exclusive event cursor.
	 * @param int $limit Maximum returned events.
	 * @return array Verified activity metadata.
	 */
	public static function client_activity( $client_id, $before = 0, $limit = 20 ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		if ( ! is_string( $client_id ) || '' === $client_id || strlen( $client_id ) > 256 ) {
			throw new Exception( 'Invalid client identifier.' );
		}
		$before = max( 0, (int) $before );
		$limit = max( 1, min( 50, (int) $limit ) );
		$tag = 'oauth_client_' . hash( 'sha256', $client_id );
		global $wpdb;
		$table = self::table();
		$rows = $before
			? $wpdb->get_results( $wpdb->prepare( 'SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i WHERE tool=%s AND id<%d ORDER BY id DESC LIMIT %d', $table, $tag, $before, $limit + 1 ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i WHERE tool=%s ORDER BY id DESC LIMIT %d', $table, $tag, $limit + 1 ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
			throw new Exception( 'Audit log unavailable.' );
		}
		$more = count( $rows ) > $limit;
		$rows = array_slice( $rows, 0, $limit );
		$events = array();
		foreach ( $rows as $row ) {
			$verified = is_string( $row['signature'] ) && hash_equals( self::signature( $row ), $row['signature'] );
			$events[] = array( 'id' => (int) $row['id'], 'time_utc' => $verified ? gmdate( 'c', (int) $row['occurred_at'] ) : null, 'user_id' => $verified ? (int) $row['user_id'] : null, 'success' => $verified ? (bool) $row['success'] : null, 'integrity_verified' => $verified );
		}
		return array( 'client_id' => $client_id, 'events' => $events, 'next_before' => $more ? (int) end( $rows )['id'] : null, 'scope' => 'Recorded authenticated tool outcomes only; local retention and audit availability apply.' );
	}

	public static function recent() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i ORDER BY id DESC LIMIT 200', self::table() ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Exception( 'Audit log unavailable.' );
		}
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'                 => (int) $r['id'],
				'event_id'           => $r['event_id'],
				'time'               => gmdate( 'c', (int) $r['occurred_at'] ),
				'user_id'            => (int) $r['user_id'],
				'tool'               => $r['tool'],
				'success'            => (bool) $r['success'],
				'integrity_verified' => hash_equals( self::signature( $r ), $r['signature'] ),
			);
		}
		return $out;
	}
	/** Read a bounded chronological page; statistics describe that page only. */
	public static function dashboard_page( $before, $days, $uid, $outcome, $tool ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new Exception( 'Administrator permission required.' );
		}
		if ( ! is_int( $before ) || $before < 0 || ! in_array( $days, array( 1, 7, 30, 90 ), true ) || ! is_int( $uid ) || $uid < 0 || ! in_array( $outcome, array( 'all', 'success', 'failure', 'invalid' ), true ) || ! is_string( $tool ) || ( $tool !== '' && ! preg_match( '/^[a-zA-Z0-9_]{1,96}$/D', $tool ) ) ) {
			throw new Exception( 'Invalid audit filter.' );
		}
		global $wpdb;
		if ( $before > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i WHERE id<%d ORDER BY id DESC LIMIT 201', self::table(), $before ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i ORDER BY id DESC LIMIT 201', self::table() ), ARRAY_A );
		}
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Exception( 'Audit log unavailable.' );
		}
		$more = count( $rows ) > 200;
		if ( $more ) {
			array_pop( $rows );
		}
		$next   = $more ? (int) end( $rows )['id'] : 0;
		$counts = array(
			'scanned'   => count( $rows ),
			'success'   => 0,
			'failure'   => 0,
			'invalid'   => 0,
			'in_window' => 0,
		);
		$events = array();
		$cutoff = time() - $days * DAY_IN_SECONDS;
		foreach ( $rows as $r ) {
			$valid = is_string( $r['signature'] ) && hash_equals( self::signature( $r ), $r['signature'] );
			if ( ! $valid ) {
				$counts['invalid']++;
			}
			if ( (int) $r['occurred_at'] < $cutoff && $valid ) {
				continue;
			}
			$counts['in_window']++;
			if ( $valid ) {
				$counts[ (int) $r['success'] ? 'success' : 'failure' ]++;
			}
			// Invalid signatures never masquerade as verified successes.
			if ( $uid && (int) $r['user_id'] !== $uid ) {
				continue;
			}
			if ( $tool !== '' && $tool !== $r['tool'] ) {
				continue;
			}
			if ( $outcome !== 'all' && $outcome !== ( ! $valid ? 'invalid' : ( (int) $r['success'] ? 'success' : 'failure' ) ) ) {
				continue;
			}
			$events[] = array(
				'id'       => (int) $r['id'],
				'time'     => gmdate( 'Y-m-d H:i:s', (int) $r['occurred_at'] ),
				'user_id'  => (int) $r['user_id'],
				'tool'     => is_string( $r['tool'] ) ? substr( $r['tool'], 0, 96 ) : 'invalid',
				'success'  => (bool) $r['success'],
				'verified' => $valid,
			);
		}
		return array(
			'counts' => $counts,
			'events' => $events,
			'next'   => $next,
		);
	}
	private static function export_day( $day, $after, $limit ) {
		global $wpdb;
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new DateTimeZone( 'UTC' ) );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $day || $date->getTimestamp() < 0 || $date->getTimestamp() + DAY_IN_SECONDS > time() - 3600 || $after < 0 || $limit < 1 || $limit > 1000 ) {
			throw new Exception( 'Use a completed UTC day ending at least one hour ago.' );
		}
		$start = $date->getTimestamp();
		$end   = $start + DAY_IN_SECONDS;
		$table = self::table();
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE occurred_at>=%d AND occurred_at<%d", $table, $start, $end ) );
		if ( $wpdb->last_error !== '' || $count === null ) {
			throw new Exception( 'Audit export unavailable.' );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,event_id,occurred_at,user_id,tool,success,signature FROM %i WHERE occurred_at>=%d AND occurred_at<%d AND id>%d ORDER BY id ASC LIMIT %d", $table, $start, $end, $after, $limit ), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			throw new Exception( 'Audit export unavailable.' );
		}
		$events = array();
		foreach ( $rows as $r ) {
			if ( ! is_string( $r['signature'] ) || ! hash_equals( self::signature( $r ), $r['signature'] ) ) {
				throw new Exception( 'Audit signature mismatch; archive stopped for investigation.' );
			}
			$events[] = array(
				'id'          => (int) $r['id'],
				'event_id'    => $r['event_id'],
				'occurred_at' => (int) $r['occurred_at'],
				'user_id'     => (int) $r['user_id'],
				'tool'        => $r['tool'],
				'success'     => (int) $r['success'],
				'signature'   => $r['signature'],
			);
		}
		return array(
			'schema'           => 1,
			'site_fingerprint' => hash( 'sha256', home_url( '/' ) ),
			'day'              => $day,
			'expected_count'   => (int) $count,
			'events'           => $events,
		);
	}
	public static function host_export( $args, $assoc ) {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			throw new Exception( 'Host CLI required.' );
		}
		try {
			$day   = $args[0] ?? '';
			$after = $assoc['after-id'] ?? '0';
			$limit = $assoc['limit'] ?? '500';
			if ( ! is_string( $day ) || ! is_scalar( $after ) || ! is_scalar( $limit ) || ! preg_match( '/^[0-9]{1,18}$/D', (string) $after ) || ! preg_match( '/^[0-9]{1,4}$/D', (string) $limit ) ) {
				throw new Exception( 'Invalid export range.' );
			}
			WP_CLI::line( wp_json_encode( self::export_day( $day, (int) $after, (int) $limit ), JSON_UNESCAPED_SLASHES ) );
		} catch ( Throwable $e ) {
			WP_CLI::error( $e->getMessage() );}
	}
	public static function cleanup() {
		WP_MCP_Lock::maintenance(
			'audit_cleanup',
			function () {
				self::cleanup_locked();
			}
		);
	}
	private static function cleanup_locked() {
		// A host can retain local evidence until an external collector is
		// operational. Monitor storage if retention is suspended.
		if ( defined( 'WP_MCP_AUDIT_PRESERVE_LOCAL' ) && WP_MCP_AUDIT_PRESERVE_LOCAL === true ) {
			return;
		}
		global $wpdb;
		// Bounded retention; no deletion interface is exposed to MCP.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE occurred_at<%d ORDER BY occurred_at ASC LIMIT 5000', self::table(), time() - 90 * DAY_IN_SECONDS ) );
	}
}
