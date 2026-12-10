<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** Optional browser-only TOTP step-up. Secrets remain in protected host config. */
final class WP_MCP_Step_Up {
	public static function enabled() {
		return defined( 'WP_MCP_REQUIRE_TOTP' ) && WP_MCP_REQUIRE_TOTP === true;}
	public static function field() {
		if ( self::enabled() ) {
			echo '<p><label>کد برنامه احراز هویت یا کد بازیابی یک‌بارمصرف <input type="text" name="mcp_totp" autocomplete="one-time-code" maxlength="32" autocapitalize="off" spellcheck="false"></label></p>';
		}
	}
	private static function secret( $uid ) {
		$all = defined( 'WP_MCP_TOTP_SECRETS' ) ? WP_MCP_TOTP_SECRETS : null;
		if ( ! is_array( $all ) || ! isset( $all[ $uid ] ) || ! is_string( $all[ $uid ] ) ) {
			return false;
		}
		$s = $all[ $uid ];
		if ( ! preg_match( '/^[A-Z2-7]{32,128}$/D', $s ) ) {
			return false;
		}
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits     = 0;
		$buffer   = 0;
		$out      = '';
		foreach ( str_split( $s ) as $ch ) {
			$buffer = ( $buffer << 5 ) | strpos( $alphabet, $ch );
			$bits  += 5;
			if ( $bits >= 8 ) {
				$bits   -= 8;
				$out    .= chr( ( $buffer >> $bits ) & 255 );
				$buffer &= ( 1 << $bits ) - 1;}
		}
		if ( $buffer !== 0 || strlen( $out ) < 20 ) {
			return false;
		}
		return $out;
	}
	private static function code( $secret, $step ) {
		$counter = pack( 'N2', intdiv( $step, 4294967296 ), $step % 4294967296 );
		$hash    = hash_hmac( 'sha1', $counter, $secret, true );
		$offset  = ord( $hash[19] ) & 15;
		$number  = unpack( 'N', substr( $hash, $offset, 4 ) )[1] & 0x7fffffff;
		return str_pad( (string) ( $number % 1000000 ), 6, '0', STR_PAD_LEFT );
	}
	public static function match_step( $secret, $code, $now ) {
		if ( ! is_string( $secret ) || strlen( $secret ) < 20 || ! is_string( $code ) || ! preg_match( '/^[0-9]{6}$/D', $code ) ) {
			return -1;
		}
		$step    = intdiv( $now, 30 );
		$matched = -1;
		foreach ( array( $step - 1, $step, $step + 1 ) as $candidate ) {
			if ( $candidate >= 0 && hash_equals( self::code( $secret, $candidate ), $code ) ) {
				$matched = max( $matched, $candidate );
			}
		}
		return $matched;
	}
	private static function verify( $uid, $code, $now ) {
		if ( ! is_string( $code ) || ! (int) $uid ) {
			return false;
		}
		$all = defined( 'WP_MCP_TOTP_SECRETS' ) ? WP_MCP_TOTP_SECRETS : array();
		if ( ! is_array( $all ) ) {
			return false;
		}
		if ( ! array_key_exists( (int) $uid, $all ) ) {
			return WP_MCP_TOTP_Enrollment::verify( (int) $uid, $code, $now );
		}
		$secret = self::secret( (int) $uid );
		if ( $secret === false ) {
			return false;
		}
		$matched = self::match_step( $secret, $code, $now );
		if ( $matched < 0 ) {
			return false;
		}
		global $wpdb;
		$key = 'wp_mcp_totp_step_' . (int) $uid;
		// A unique row plus conditional UPDATE makes one-time use monotonic
		// even when concurrent browser requests carry the same valid code.
		$insert = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $key, (string) $matched ) );
		if ( $insert === 1 && '' === $wpdb->last_error ) {
			return true;
		}
		if ( $insert === false || '' !== $wpdb->last_error ) {
			return false;
		}
		return $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value REGEXP '^[0-9]+$' AND CAST(option_value AS UNSIGNED)<%d", (string) $matched, $key, $matched ) ) === 1;
	}
	public static function require_code() {
		if ( ! self::enabled() ) {
			return;
		}
		// Callers verify the action-specific nonce before reaching this gate.
		// Reject ineligible requests before touching any authentication secret.
		$uid = get_current_user_id();
		if ( ! is_ssl() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || $uid < 1 || ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Second-factor verification failed.', '', array( 'response' => 403 ) );
		}
		$raw = $_POST['mcp_totp'] ?? null;
		$code = is_string( $raw ) && strlen( $raw ) <= 24 ? wp_unslash( $raw ) : null;
		if ( ! is_string( $code ) || ! preg_match( '/^(?:[0-9]{6}|[a-f0-9]{24})$/D', $code ) ) {
			$code = null;
		}
		$ok = WP_MCP_OAuth::throttle( 'stepup', 'user:' . $uid, 5 ) && self::verify( $uid, $code, time() );
		if ( ! $ok ) {
			if ( $uid ) {
				WP_MCP_Admin_Tools::log( 'step_up_denied', false );
			}
			wp_die( 'Second-factor verification failed. Use a fresh code or contact the site owner.', '', array( 'response' => 403 ) );
		}
		WP_MCP_Admin_Tools::log( 'step_up_verified', true );
	}
}
