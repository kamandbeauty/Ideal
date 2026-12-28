<?php
/**
 * Apartano security module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validate bounded REST payload structure before locking.
 *
 * @param mixed $p Operation payload.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_workspace_payload( $p ) {
	if ( ! is_array( $p ) || ! is_string( $p['type'] ?? null ) || ! preg_match( '/^[a-z_]{1,40}$/D', $p['type'] ) || count( $p ) > 80 ) {
		return ideal_fail( 'درخواست نامعتبر است.' );
	}
	$arrays   = array( 'rows', 'rates', 'days', 'lines', 'items' );
	$numbers  = array( 'amount', 'actual', 'area', 'occupants', 'parking', 'storage', 'default_charge', 'reading', 'rate', 'fee', 'capacity', 'limit', 'guests', 'choice' );
	$booleans = array( 'grant', 'active', 'sms', 'confirmed', 'rental_transition_preview' );
	$count    = 0;
	$walk     = static function ( $v, $depth = 0 ) use ( &$walk, &$count ) {
		if ( ++$count > 12000 || $depth > 5 ) {
			return false;
		}
		if ( is_array( $v ) ) {
			if ( count( $v ) > 500 ) {
				return false;
			}
			foreach ( $v as $key => $child ) {
				if ( ( is_string( $key ) && strlen( $key ) > 100 ) || ! $walk( $child, $depth + 1 ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $v || is_bool( $v ) || is_int( $v ) || is_float( $v ) || ( is_string( $v ) && strlen( $v ) <= 12000 );
	};
	foreach ( $p as $key => $value ) {
		if ( ! is_string( $key ) || strlen( $key ) > 60 ) {
			return ideal_fail( 'درخواست نامعتبر است.' );
		}
		if ( 'image' === $key ) {
			if ( ! is_string( $value ) || strlen( $value ) > 2800000 ) {
				return ideal_fail( 'حجم تصویر بیش از حد مجاز است.', 413 );
			}
			continue;
		}
		if ( 'days' === $key && 'reminder_settings' === $p['type'] ) {
			// Reminder policy is a scalar interval, unlike the weekday array for shared spaces.
			if ( ! is_int( $value ) && ( ! is_string( $value ) || strlen( $value ) > 100 ) ) {
				return ideal_fail( 'مقدار عددی نامعتبر است.' );
			}
		} elseif ( in_array( $key, $arrays, true ) ) {
			if ( ! is_array( $value ) || ! $walk( $value ) ) {
				return ideal_fail( 'ساختار فهرست نامعتبر است.' );
			}
		} elseif ( in_array( $key, $numbers, true ) ) {
			if ( ! is_int( $value ) && ( ! is_string( $value ) || strlen( $value ) > 100 ) ) {
				return ideal_fail( 'مقدار عددی نامعتبر است.' );
			}
		} elseif ( in_array( $key, $booleans, true ) ) {
			if ( ! is_bool( $value ) ) {
				return ideal_fail( 'مقدار منطقی نامعتبر است.' );
			}
		} elseif ( ! is_string( $value ) || strlen( $value ) > 12000 ) {
			return ideal_fail( 'مقدار متنی نامعتبر است.' );
		}
	}
	return true;
}

/**
 * Decode ledger records or fail closed on corruption.
 *
 * @param mixed $rows Raw ledger rows.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_decode_history( $rows ) {
	if ( ! is_array( $rows ) ) {
		return ideal_fail( 'خواندن گردش ناموفق بود.', 500 );
	}
	$history = array();
	foreach ( $rows as $raw ) {
		$entry = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $entry ) || ! is_string( $entry['id'] ?? null ) || ! is_string( $entry['type'] ?? null ) ) {
			return ideal_fail( 'گردش ساختمان نیاز به بررسی مدیر سامانه دارد.', 500 );
		}
		$history[] = $entry;
	}
	return $history;
}

/**
 * Apply the hourly IP-level OTP limit.
 *
 * @param mixed $action OTP operation.
 * @param mixed $address Observed IP address.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_otp_network_limit( $action, $address ) {
	if ( ! in_array( $action, array( 'send', 'verify' ), true ) || ! is_string( $address ) || ! filter_var( $address, FILTER_VALIDATE_IP ) ) {
		return ideal_fail( 'درخواست ورود نامعتبر است.', 400 );
	}
	$bucket = (int) floor( time() / 3600 );
	$key    = 'ideal_net_' . substr( hash_hmac( 'sha256', $action . ':' . $bucket . ':' . $address, wp_salt( 'auth' ) ), 0, 48 );
	return ideal_otp_lock(
		$key,
		static function () use ( $key, $action ) {
			$count = (int) get_transient( $key );
			$limit = 'send' === $action ? 30 : 120;
			if ( $count >= $limit ) {
				return ideal_fail( 'تعداد درخواست ورود بیش از حد مجاز است.', 429 );
			}
			if ( ! set_transient( $key, $count + 1, 3600 ) ) {
				return ideal_fail( 'کنترل درخواست ورود در دسترس نیست.', 503 );
			}
			return true;
		}
	);
}
