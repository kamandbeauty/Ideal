<?php
/**
 * Apartano spaces module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';

/**
 * Reconstruct shared-space settings and bookings.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_space_state( $history ) {
	$spaces   = array();
	$bookings = array();
	foreach ( $history as $e ) {
		$type = $e['type'] ?? '';
		if ( 'space_save' === $type ) {
			$spaces[ $e['space_id'] ] = $e;
		}
		if ( 'space_book' === $type ) {
			$bookings[ $e['id'] ] = $e + array( 'status' => 'pending' );
		}
		if ( in_array( $type, array( 'space_approve', 'space_reject', 'space_cancel' ), true ) && isset( $bookings[ $e['target'] ] ) ) {
			$bookings[ $e['target'] ]['status'] = array(
				'space_approve' => 'approved',
				'space_reject'  => 'rejected',
				'space_cancel'  => 'cancelled',
			)[ $type ];
			if ( isset( $e['invoice'] ) ) {
				$bookings[ $e['target'] ]['invoice'] = $e['invoice'];
			}
		}
	}
	return array(
		'spaces'   => $spaces,
		'bookings' => $bookings,
	);
}

/**
 * Validate a canonical time-of-day value.
 *
 * @param mixed $value Value to validate.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_space_time( $value ) {
	return is_string( $value ) && preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $value );
}

/**
 * Validate a booking or shared-space operation.
 *
 * @param array $p Operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 * @param array $roles Authorized unit roles.
 * @param mixed $now Reference time for calculation.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_space_entry( $p, $building, $history, $actor, $manager, $roles, $now = null ) {
	$now   = $now ?? new DateTimeImmutable( 'now', new DateTimeZone( 'Asia/Tehran' ) );
	$type  = $p['type'] ?? '';
	$state = ideal_space_state( $history );
	$base  = array(
		'id'     => $p['id'],
		'type'   => $type,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
		'actor'  => $actor,
	);
	if ( 'space_save' === $type ) {
		if ( ! $manager ) {
			return ideal_fail( 'فقط مدیر می‌تواند مشاعات را تنظیم کند.', 403 );
		}
		$target = $p['target'] ?? '';
		if ( '' !== $target && ! isset( $state['spaces'][ $target ] ) ) {
			return ideal_fail( 'فضا پیدا نشد.', 404 );
		}
		if ( '' === $target && count( $state['spaces'] ) >= 100 ) {
			return ideal_fail( 'سقف تعداد فضاها تکمیل است.' );
		}
		$title    = sanitize_text_field( $p['title'] ?? '' );
		$open     = $p['opens'] ?? null;
		$close    = $p['closes'] ?? null;
		$days     = $p['days'] ?? null;
		$fee      = $p['fee'] ?? null;
		$capacity = $p['capacity'] ?? null;
		$limit    = $p['limit'] ?? null;
		$active   = $p['active'] ?? null;
		if ( '' === $title || ! ideal_space_time( $open ) || ! ideal_space_time( $close ) || $open >= $close || ! is_array( $days ) || ! $days || count( $days ) > 7 || ! is_int( $fee ) || $fee < 0 || $fee > 1000000000000 || ! is_int( $capacity ) || $capacity < 1 || $capacity > 10000 || ! is_int( $limit ) || $limit < 1 || $limit > 100 || ! is_bool( $active ) ) {
			return ideal_fail( 'نام، ساعت، روزها، ظرفیت یا هزینه نامعتبر است.' );
		}
		foreach ( $days as $day ) {
			if ( ! is_int( $day ) || $day < 0 || $day > 6 ) {
				return ideal_fail( 'روز هفته نامعتبر است.' );
			}
		}
		foreach ( $state['spaces'] as $s ) {
			if ( $s['space_id'] !== $target && $s['title'] === $title ) {
				return ideal_fail( 'نام فضا تکراری است.', 409 );
			}
		}
		return $base + array(
			'space_id' => $target ? $target : $p['id'],
			'title'    => $title,
			'opens'    => $open,
			'closes'   => $close,
			'days'     => array_values( array_unique( $days ) ),
			'fee'      => $fee,
			'capacity' => $capacity,
			'limit'    => $limit,
			'active'   => $active,
		);
	}
	if ( 'space_book' === $type ) {
		$space  = $state['spaces'][ $p['target'] ?? '' ] ?? null;
		$unit   = $p['unit'] ?? '';
		$role   = $p['role'] ?? '';
		$date   = $p['on'] ?? null;
		$start  = $p['start'] ?? null;
		$end    = $p['end'] ?? null;
		$guests = $p['guests'] ?? null;
		if ( ! $space || ! $space['active'] || ! in_array( $unit, array_column( $building['units'] ?? array(), 'id' ), true ) || ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
			return ideal_fail( 'فضا یا حساب معتبر نیست.' );
		}
		if ( ! $manager && ! in_array( $role, $roles[ $unit ] ?? array(), true ) ) {
			return ideal_fail( 'دسترسی به این واحد ندارید.', 403 );
		}
		if ( ! ideal_check_date( $date ) || ! ideal_space_time( $start ) || ! ideal_space_time( $end ) || $start >= $end || $start < $space['opens'] || $end > $space['closes'] || ! is_int( $guests ) || $guests < 1 || $guests > $space['capacity'] ) {
			return ideal_fail( 'زمان یا ظرفیت رزرو نامعتبر است.' );
		}
		$begins = new DateTimeImmutable( $date . ' ' . $start, new DateTimeZone( 'Asia/Tehran' ) );
		if ( $begins <= $now || $begins > $now->modify( '+365 days' ) || ! in_array( (int) $begins->format( 'w' ), $space['days'], true ) ) {
			return ideal_fail( 'روز یا زمان رزرو در دسترس نیست.' );
		}
		$count = 0;
		foreach ( $state['bookings'] as $b ) {
			if ( $b['space'] !== $space['space_id'] || ! in_array( $b['status'], array( 'pending', 'approved' ), true ) ) {
				continue;
			}
			if ( $b['on'] === $date && $b['start'] < $end && $b['end'] > $start ) {
				return ideal_fail( 'این بازه قبلاً رزرو شده است.', 409 );
			}
			if ( $b['unit'] === $unit && ( $b['on'] . ' ' . $b['end'] ) > $now->format( 'Y-m-d H:i' ) ) {
				++$count;
			}
		}
		if ( $count >= $space['limit'] ) {
			return ideal_fail( 'سقف رزرو فعال واحد تکمیل است.', 409 );
		}
		if ( ideal_tenancy_managed( $building, $unit, $role ) && ! ideal_tenancy_id( $building, $unit, $role ) ) {
			return ideal_fail( 'حساب دوره فعال ندارد.', 409 );
		}
		return $base + array(
			'tenancy' => ideal_tenancy_id( $building, $unit, $role ),
			'space'   => $space['space_id'],
			'title'   => $space['title'],
			'unit'    => $unit,
			'role'    => $role,
			'on'      => $date,
			'start'   => $start,
			'end'     => $end,
			'guests'  => $guests,
			'fee'     => $space['fee'],
		);
	}
	$target  = $p['target'] ?? '';
	$booking = $state['bookings'][ $target ] ?? null;
	if ( ! $booking || ! in_array( $type, array( 'space_approve', 'space_reject', 'space_cancel' ), true ) ) {
		return ideal_fail( 'رزرو پیدا نشد.', 404 );
	}
	if ( ! $manager && ( 'space_cancel' !== $type || $booking['actor'] !== $actor || ! ideal_tenancy_owns( $building, $booking, $actor, $roles ) ) ) {
		return ideal_fail( 'دسترسی به این رزرو ندارید.', 403 );
	}
	if ( 'space_cancel' === $type ) {
		if ( ! in_array( $booking['status'], array( 'pending', 'approved' ), true ) || ( $booking['on'] . ' ' . $booking['start'] ) <= $now->format( 'Y-m-d H:i' ) ) {
			return ideal_fail( 'این رزرو قابل لغو نیست.', 409 );
		}
		if ( 'approved' === $booking['status'] && $booking['fee'] > 0 ) {
			return ideal_fail( 'رزرو دارای صورتحساب است؛ ابتدا اصلاح مالی آن لازم است.', 409 );
		}
	} else {
		if ( 'pending' !== $booking['status'] ) {
			return ideal_fail( 'درخواست قبلاً بررسی شده است.', 409 );
		}
		if ( 'space_approve' === $type && ( $booking['on'] . ' ' . $booking['start'] ) <= $now->format( 'Y-m-d H:i' ) ) {
			return ideal_fail( 'زمان رزرو گذشته است.', 409 );
		}
	}
	return $base + array( 'target' => $target );
}

/**
 * Project public availability and authorized reservations.
 *
 * @param array $history Building ledger events in sequence.
 * @param array $roles Authorized unit roles.
 * @param mixed $actor Authenticated actor identifier.
 * @param array $building Building snapshot.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_space_view( $history, $roles, $actor, $building = array() ) {
	$state    = ideal_space_state( $history );
	$bookings = array();
	$busy     = array();
	foreach ( $state['bookings'] as $b ) {
		if ( in_array( $b['status'], array( 'pending', 'approved' ), true ) ) {
			$busy[] = array_intersect_key( $b, array_flip( array( 'space', 'on', 'start', 'end' ) ) );
		}
		if ( $b['actor'] === $actor && ideal_tenancy_owns( $building, $b, $actor, $roles ) ) {
			unset( $b['actor'] );
			$bookings[] = $b;
		}
	}
	$spaces = array();
	foreach ( $state['spaces'] as $s ) {
		unset( $s['actor'] );
		if ( $s['active'] ) {
			$spaces[] = $s;
		}
	}
	return array(
		'spaces'   => $spaces,
		'bookings' => $bookings,
		'busy'     => $busy,
	);
}
