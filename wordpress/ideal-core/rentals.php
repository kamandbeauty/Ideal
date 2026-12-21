<?php
/**
 * Apartano rentals module.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/tenancies.php';
require_once __DIR__ . '/persian-calendar.php';

/**
 * Resolve a stored rental period to inclusive ISO dates, without reinterpreting older keys.
 *
 * @param mixed $period Gregorian YYYY-MM or Solar Hijri j-YYYY-MM.
 * @return array{start:string,end:string}|null
 */
function ideal_rental_period_bounds( $period ) {
	if ( ! is_string( $period ) || ! preg_match( '/^(j-)?([0-9]{4})-(0[1-9]|1[0-2])$/D', $period, $parts ) ) {
		return null;
	}
	if ( 'j-' === $parts[1] ) {
		return ideal_persian_month_bounds( (int) $parts[2], (int) $parts[3] );
	}
	$start = $period . '-01';
	if ( ! ideal_check_date( $start ) ) {
		return null;
	}
	$first = new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) );
	return array(
		'start' => $start,
		'end'   => $first->modify( 'last day of this month' )->format( 'Y-m-d' ),
	);
}

/**
 * Read the effective dates from a closed cycle. Older cycles have no snapshot.
 *
 * @param array $event Stored cycle.
 * @return array|null Valid inclusive bounds, or null for inconsistent history.
 */
function ideal_rental_recorded_bounds( $event ) {
	$period = $event['period'] ?? null;
	$bounds = ideal_rental_period_bounds( $period );
	if ( null === $bounds || ! array_key_exists( 'bounds', $event ) ) {
		return $bounds;
	}
	$snapshot = $event['bounds'];
	if ( ! is_array( $snapshot ) || ! is_string( $snapshot['start'] ?? null )
		|| ! ideal_check_date( $snapshot['start'] ) || $snapshot['start'] < $bounds['start']
		|| $snapshot['start'] > $bounds['end'] || ( $snapshot['end'] ?? null ) !== $bounds['end']
		|| ( 0 !== strpos( $period, 'j-' ) && $snapshot['start'] !== $bounds['start'] ) ) {
		return null;
	}
	return array(
		'start' => $snapshot['start'],
		'end'   => $bounds['end'],
	);
}

/**
 * Check whether a date is within or before the last closed cycle for this role.
 *
 * @param array  $history Building ledger.
 * @param string $role Account role.
 * @param string $start ISO date of the candidate period or rental.
 * @return bool
 */
function ideal_rental_cycle_closed( $history, $role, $start ) {
	foreach ( $history as $event ) {
		if ( 'rental_cycle' !== ( $event['type'] ?? '' ) || ( $event['role'] ?? '' ) !== $role ) {
			continue;
		}
		$bounds = ideal_rental_recorded_bounds( $event );
		if ( null === $bounds || $bounds['end'] >= $start ) {
			return true;
		}
	}
	return false;
}


/**
 * Plan the first Solar Hijri cycle after the last closed Gregorian rental month.
 *
 * The transition covers only unbilled days. Proration uses the full Persian
 * month's length, even when the effective first interval is shorter.
 *
 * @param array  $history Building ledger.
 * @param string $role Account role.
 * @return array|null|WP_Error Plan, no migration needed, or invalid stored history.
 */
function ideal_rental_persian_transition( $history, $role ) {
	if ( ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
		return ideal_fail( 'حساب اجاره نامعتبر است.' );
	}
	$closed_end = null;
	$solar_used = false;
	foreach ( $history as $event ) {
		if ( 'rental_cycle' !== ( $event['type'] ?? '' ) || ( $event['role'] ?? '' ) !== $role ) {
			continue;
		}
		$period = $event['period'] ?? null;
		$bounds = ideal_rental_recorded_bounds( $event );
		if ( null === $bounds ) {
			return ideal_fail( 'دورهٔ ثبت‌شدهٔ اجاره معتبر نیست.', 409 );
		}
		if ( 0 === strpos( $period, 'j-' ) ) {
			$solar_used = true;
		}
		$closed_end = null === $closed_end ? $bounds['end'] : max( $closed_end, $bounds['end'] );
	}
	if ( null === $closed_end || $solar_used ) {
		return null;
	}
	$utc   = new DateTimeZone( 'UTC' );
	$start = ( new DateTimeImmutable( $closed_end, $utc ) )->modify( '+1 day' )->format( 'Y-m-d' );
	$parts = ideal_persian_date_parts( $start );
	if ( null === $parts ) {
		return ideal_fail( 'دورهٔ گذار خارج از بازهٔ پشتیبانی‌شدهٔ تقویم شمسی است.', 409 );
	}
	$bounds = ideal_persian_month_bounds( $parts['year'], $parts['month'] );
	$base   = new DateTimeImmutable( $bounds['start'], $utc );
	$first  = new DateTimeImmutable( $start, $utc );
	$last   = new DateTimeImmutable( $bounds['end'], $utc );
	return array(
		'period'         => sprintf( 'j-%04d-%02d', $parts['year'], $parts['month'] ),
		'closed_through' => $closed_end,
		'start'          => $start,
		'end'            => $bounds['end'],
		'covered_days'   => $first->diff( $last )->days + 1,
		'month_days'     => $base->diff( $last )->days + 1,
	);
}

/**
 * Reconstruct the rental catalogue and request lifecycle.
 *
 * @param array $history Building ledger events in sequence.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_state( $history ) {
	$assets   = array();
	$requests = array();
	foreach ( $history as $entry ) {
		$type = $entry['type'] ?? '';
		if ( 'rental_asset' === $type ) {
			$assets[ $entry['id'] ] = $entry;
		}
		if ( 'rental_request' === $type ) {
			$requests[ $entry['id'] ] = $entry + array( 'status' => 'pending' );
		}
		if ( in_array( $type, array( 'rental_approve', 'rental_reject' ), true ) && isset( $requests[ $entry['target'] ] ) ) {
			$requests[ $entry['target'] ]['status'] = 'rental_approve' === $type ? 'approved' : 'rejected';
		}
	}
	return array(
		'assets'   => $assets,
		'requests' => $requests,
	);
}

/**
 * Validate a rental asset or agreement operation.
 *
 * @param array $p Operation payload.
 * @param array $building Building snapshot.
 * @param array $history Building ledger events in sequence.
 * @param mixed $actor Authenticated actor identifier.
 * @param bool  $manager Whether the actor has manager authority.
 * @param array $roles Authorized unit roles.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_entry( $p, $building, $history, $actor, $manager, $roles ) {
	$type     = $p['type'] ?? '';
	$state    = ideal_rental_state( $history );
	$unit_ids = array_column( $building['units'] ?? array(), 'id' );
	$base     = array(
		'id'     => $p['id'],
		'type'   => $type,
		'actor'  => $actor,
		'number' => count( $history ) + 1,
		'at'     => gmdate( 'c' ),
	);
	if ( 'rental_asset' === $type ) {
		if ( ! $manager ) {
			return ideal_fail( 'فقط مدیر می‌تواند فضای قابل اجاره تعریف کند.', 403 );
		}
		$kind  = $p['kind'] ?? '';
		$owner = $p['unit'] ?? '';
		$title = sanitize_text_field( $p['title'] ?? '' );
		if ( ! in_array( $kind, array( 'parking', 'storage' ), true ) || ! in_array( $owner, $unit_ids, true ) || '' === $title ) {
			return ideal_fail( 'نوع، شماره و واحد مالک معتبر لازم است.' );
		}
		if ( count( $state['assets'] ) >= 500 ) {
			return ideal_fail( 'سقف تعداد فضاها تکمیل است.' );
		}
		foreach ( $state['assets'] as $asset ) {
			if ( $asset['kind'] === $kind && $asset['title'] === $title ) {
				return ideal_fail( 'شماره فضا تکراری است.', 409 );
			}
		}
		return $base + array(
			'kind'  => $kind,
			'unit'  => $owner,
			'title' => $title,
		);
	}
	if ( 'rental_request' === $type ) {
		$asset_id = $p['target'] ?? '';
		$asset    = $state['assets'][ $asset_id ] ?? null;
		$unit     = $p['unit'] ?? '';
		$role     = $p['role'] ?? '';
		$start    = $p['start'] ?? '';
		$end      = $p['end'] ?? '';
		$amount   = $p['amount'] ?? null;
		if ( ! $asset || ! in_array( $unit, $unit_ids, true ) || $unit === $asset['unit'] || ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
			return ideal_fail( 'فضا و حساب اجاره‌گیرنده معتبر نیست.' );
		}
		if ( ! $manager && ! in_array( $role, $roles[ $unit ] ?? array(), true ) ) {
			return ideal_fail( 'دسترسی به این حساب ندارید.', 403 );
		}
		if ( ! ideal_check_date( $start ) || ! ideal_check_date( $end ) || $start > $end || $end > ( new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) ) )->modify( '+5 years' )->format( 'Y-m-d' ) ) {
			return ideal_fail( 'بازه اجاره نامعتبر است.' );
		}
		if ( ! is_int( $amount ) || $amount < 1 || $amount > 1000000000000 ) {
			return ideal_fail( 'مبلغ ماهانه نامعتبر است.' );
		}
		if ( count( $state['requests'] ) >= 5000 ) {
			return ideal_fail( 'سقف تعداد درخواست‌ها تکمیل است.' );
		}
		foreach ( array( $unit, $asset['unit'] ) as $account_unit ) {
			$active = ideal_tenancy_current( $building, $account_unit, $role );
			if ( ideal_tenancy_managed( $building, $account_unit, $role ) && ( ! $active || $start < $active['start'] ) ) {
				return ideal_fail( 'بازه اجاره خارج از دوره سکونت فعال است.', 409 );
			}
		}
		return $base + array(
			'tenancy'       => ideal_tenancy_id( $building, $unit, $role ),
			'owner_tenancy' => ideal_tenancy_id( $building, $asset['unit'], $role ),
			'asset'         => $asset_id,
			'unit'          => $unit,
			'owner_unit'    => $asset['unit'],
			'role'          => $role,
			'start'         => $start,
			'end'           => $end,
			'amount'        => $amount,
		);
	}
	if ( ! $manager ) {
		return ideal_fail( 'تأیید یا رد فقط در اختیار مدیر است.', 403 );
	}
	$target  = $p['target'] ?? '';
	$request = $state['requests'][ $target ] ?? null;
	if ( ! $request || 'pending' !== $request['status'] || ! in_array( $type, array( 'rental_approve', 'rental_reject' ), true ) ) {
		return ideal_fail( 'درخواست در انتظار بررسی پیدا نشد.', 409 );
	}
	if ( 'rental_approve' === $type ) {
		foreach ( $state['requests'] as $other ) {
			if ( 'approved' === $other['status'] && $other['asset'] === $request['asset'] && $other['start'] <= $request['end'] && $other['end'] >= $request['start'] ) {
				return ideal_fail( 'این فضا در بازه انتخابی اجاره داده شده است.', 409 );
			}
		}
		if ( ideal_rental_cycle_closed( $history, $request['role'], $request['start'] ) ) {
			return ideal_fail( 'بازه اجاره با دوره شارژ بسته‌شده تداخل دارد.', 409 );
		}
	}
	return $base + array( 'target' => $target );
}

/**
 * Project the catalogue and authorized rental requests.
 *
 * @param array $history Building ledger events in sequence.
 * @param array $roles Authorized unit roles.
 * @param mixed $actor Authenticated actor identifier.
 * @param array $building Building snapshot.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_view( $history, $roles, $actor, $building = array() ) {
	$state    = ideal_rental_state( $history );
	$requests = array();
	foreach ( $state['requests'] as $entry ) {
		if ( ( ( $entry['actor'] ?? null ) === $actor && ideal_tenancy_owns( $building, $entry, $actor, $roles ) )
			|| ( ideal_tenancy_owns(
				$building,
				array(
					'unit'    => $entry['owner_unit'],
					'role'    => $entry['role'],
					'tenancy' => $entry['owner_tenancy'] ?? '',
				),
				$actor,
				$roles
			) && 'approved' === $entry['status'] ) ) {
			unset( $entry['actor'], $entry['owner_unit'] );
			// A lessor must not receive the identity of a different tenant account.
			if ( ! isset( $roles[ $entry['unit'] ] ) ) {
				unset( $entry['unit'] );
			}
			$requests[] = $entry;
		}
	}
	$assets = array();
	foreach ( $state['assets'] as $asset ) {
		$assets[] = array(
			'id'    => $asset['id'],
			'kind'  => $asset['kind'],
			'title' => $asset['title'],
		);
	}
	return array(
		'assets'   => $assets,
		'requests' => $requests,
	);
}

/**
 * Return carried rental credit by unit and role.
 *
 * @param array  $history Building ledger events in sequence.
 * @param string $role Account role.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_balances( $history, $role ) {
	$balances = array();
	foreach ( $history as $event ) {
		if ( ( $event['type'] ?? '' ) === 'rental_cycle' && $event['role'] === $role ) {
			foreach ( $event['rows'] as $row ) {
				$balances[ $row['unit'] ] = $row['carry'];
			}
		}
	}
	return $balances;
}

/**
 * Compute the period rental debits and credits.
 *
 * @param array  $building Building snapshot.
 * @param array  $history Building ledger events in sequence.
 * @param mixed  $period Accounting period.
 * @param string $role Account role.
 * @param bool   $allow_persian_preview Whether to calculate a Solar Hijri preview.
 * @param bool   $transition_preview Whether to preview only the first unbilled days.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_quote( $building, $history, $period, $role, $allow_persian_preview = false, $transition_preview = false ) {
	$bounds  = ideal_rental_period_bounds( $period );
	$persian = null !== $bounds && 0 === strpos( $period, 'j-' );
	if ( null === $bounds || ( $persian && ! $allow_persian_preview ) || ! in_array( $role, array( 'owner', 'resident' ), true ) ) {
		return ideal_fail( 'ماه و حساب معتبر انتخاب کنید.' );
	}
	$transition = null;
	if ( $transition_preview ) {
		if ( ! $persian ) {
			return ideal_fail( 'دورهٔ گذار فقط برای پیش‌نمایش ماه شمسی است.' );
		}
		$transition = ideal_rental_persian_transition( $history, $role );
		if ( is_wp_error( $transition ) ) {
			return $transition;
		}
		if ( null === $transition || $period !== $transition['period'] ) {
			return ideal_fail( 'ماه انتخاب‌شده با دورهٔ گذار اجاره هم‌خوانی ندارد.', 409 );
		}
		$bounds['start'] = $transition['start'];
	}
	if ( ideal_rental_cycle_closed( $history, $role, $bounds['start'] ) ) {
		return ideal_fail( 'این دوره یا دوره‌ای بعد از آن قبلاً ثبت شده است.', 409 );
	}
	$utc   = new DateTimeZone( 'UTC' );
	$first = new DateTimeImmutable( $bounds['start'], $utc );
	$last  = new DateTimeImmutable( $bounds['end'], $utc );
	$days  = $transition['month_days'] ?? ( $first->diff( $last )->days + 1 );
	$carry = ideal_rental_balances( $history, $role );
	$rows  = array();
	foreach ( $building['units'] ?? array() as $unit ) {
		$rows[ $unit['id'] ] = array(
			'unit'         => $unit['id'],
			'debit'        => 0,
			'credit'       => 0,
			'prior_credit' => $carry[ $unit['id'] ] ?? 0,
		);
	}
	foreach ( ideal_rental_state( $history )['requests'] as $r ) {
		if ( 'approved' !== $r['status'] || $r['role'] !== $role ) {
			continue;
		}
		$start = max( $r['start'], $bounds['start'] );
		$end   = min( $r['end'], $bounds['end'] );
		if ( $start > $end ) {
			continue;
		}
		if ( ! isset( $rows[ $r['unit'] ], $rows[ $r['owner_unit'] ] ) ) {
			return ideal_fail( 'یکی از واحدهای اجاره در ساختمان یافت نشد.', 409 );
		}
		$active                              = ( new DateTimeImmutable( $start, $utc ) )->diff( new DateTimeImmutable( $end, $utc ) )->days + 1;
		$amount                              = intdiv( $r['amount'] * $active + intdiv( $days, 2 ), $days );
		$rows[ $r['unit'] ]['debit']        += $amount;
		$rows[ $r['owner_unit'] ]['credit'] += $amount;
	}
	foreach ( $rows as $row ) {
		if ( max( $row['debit'], $row['credit'], $row['prior_credit'] ) > 1000000000000 ) {
			return ideal_fail( 'جمع تعدیلات اجاره خارج از محدوده است.' );
		}
	}
	$rows        = array_values( $rows );
	$token_input = array( $period, $role, $rows );
	$quote       = array(
		'period' => $period,
		'role'   => $role,
		'rows'   => $rows,
	);
	if ( $persian ) {
		// Bind the reviewed interval even if it happens to produce zero offsets.
		$token_input[] = array(
			'calendar' => 'persian',
			'bounds'   => $bounds,
		);
		$quote        += array(
			'bounds'       => $bounds,
			'preview_only' => true,
		);
	}
	if ( null !== $transition ) {
		$token_input[]       = $transition;
		$quote['transition'] = $transition;
	}
	$quote['token'] = hash( 'sha256', wp_json_encode( $token_input ) );
	return $quote;
}

/**
 * Apply rental offsets to the base charge allocation.
 *
 * @param array $quote Calculated quote.
 * @param array $base_rows Base allocation rows.
 *
 * @return mixed Operation result or error, as applicable.
 */
function ideal_rental_net( $quote, $base_rows ) {
	$by_unit = array_column( $quote['rows'], null, 'unit' );
	$result  = array();
	foreach ( $base_rows as $row ) {
		$r = $by_unit[ $row['unit'] ] ?? null;
		if ( ! $r ) {
			return ideal_fail( 'پیش‌نمایش اجاره معتبر نیست.', 409 );
		}
		$net = $row['amount'] + $r['debit'] - $r['credit'] - $r['prior_credit'];
		if ( $net > 1000000000000 || $net < -1000000000000 ) {
			return ideal_fail( 'مانده نهایی خارج از محدوده است.' );
		}
		$result[] = $r + array(
			'base'       => $row['amount'],
			'calculated' => $row['calculated'],
			'amount'     => max( 0, $net ),
			'carry'      => max( 0, -$net ),
		);
	}
	return $result;
}
