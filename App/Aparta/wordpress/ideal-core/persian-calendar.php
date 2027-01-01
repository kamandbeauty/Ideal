<?php
/**
 * Solar Hijri dates for server-side Apartano period calculations.
 *
 * @package Apartano
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return Gregorian UTC day objects for the supported Persian year boundaries.
 *
 * The leap table is pinned to the same ICU Persian calendar as the app picker.
 * tests/wordpress-persian-calendar-parity.mjs verifies every supported month against
 * Intl.DateTimeFormat. Runtime needs no optional PHP intl extension.
 *
 * @return array<int, DateTimeImmutable>
 */
function ideal_persian_year_starts() {
	static $years = null;
	if ( null === $years ) {
		$leaps = '100010000100010001000100010001000100010000100010001000100010001000100010000100010001000100010001000100010000100010001000100010001000100010000100010001000100010001000100010000100010001000100010001000100001000100010001000100010001000100010000100010001000100010001000100010000100010';
		$start = new DateTimeImmutable( '1921-03-21', new DateTimeZone( 'UTC' ) );
		$years = array( 1300 => $start );
		$count = strlen( $leaps );
		for ( $i = 0; $i < $count; ++$i ) {
			// Add a civil-day duration instead of inheriting Gregorian leap rules.
			$years[ 1301 + $i ] = $years[ 1300 + $i ]->modify( ( '1' === $leaps[ $i ] ? 366 : 365 ) . ' days' );
		}
	}
	return $years;
}

/**
 * Get inclusive ISO endpoints of a fully supported Persian month.
 *
 * @param mixed $year Solar Hijri year, accepted only as an integer.
 * @param mixed $month One-based Solar Hijri month, accepted only as an integer.
 * @return array{start:string,end:string}|null
 */
function ideal_persian_month_bounds( $year, $month ) {
	if ( ! is_int( $year ) || ! is_int( $month ) || $year < 1300 || $year > 1578 || $month < 1 || $month > 12 ) {
		return null;
	}
	$years  = ideal_persian_year_starts();
	$offset = min( $month - 1, 6 ) * 31 + max( $month - 7, 0 ) * 30;
	$start  = $years[ $year ]->modify( $offset . ' days' );
	$end    = 12 === $month ? $years[ $year + 1 ]->modify( '-1 day' ) : $start->modify( ( $month <= 6 ? 30 : 29 ) . ' days' );
	return array(
		'start' => $start->format( 'Y-m-d' ),
		'end'   => $end->format( 'Y-m-d' ),
	);
}

/**
 * Convert a canonical Gregorian date to Solar Hijri numeric parts.
 *
 * The caller resolves a timestamp to a Tehran civil date before conversion.
 *
 * @param mixed $iso Gregorian YYYY-MM-DD, accepted only as a string.
 * @return array{year:int,month:int,day:int}|null
 */
function ideal_persian_date_parts( $iso ) {
	if ( ! is_string( $iso ) || ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $iso, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
		return null;
	}
	$date  = new DateTimeImmutable( $iso, new DateTimeZone( 'UTC' ) );
	$years = ideal_persian_year_starts();
	if ( $date < $years[1300] || $date >= $years[1579] ) {
		return null;
	}
	$low  = 1300;
	$high = 1579;
	while ( $high - $low > 1 ) {
		$mid = intdiv( $low + $high, 2 );
		if ( $date < $years[ $mid ] ) {
			$high = $mid;
		} else {
			$low = $mid;
		}
	}
	$days = (int) $years[ $low ]->diff( $date )->days;
	if ( $days < 186 ) {
		return array(
			'year'  => $low,
			'month' => 1 + intdiv( $days, 31 ),
			'day'   => 1 + $days % 31,
		);
	}
	$days -= 186;
	return array(
		'year'  => $low,
		'month' => 7 + intdiv( $days, 30 ),
		'day'   => 1 + $days % 30,
	);
}

/**
 * Calculate a recurring Persian due date without creating any document.
 *
 * @param string $start First due date as a local ISO date.
 * @param string $today Current Tehran ISO date.
 * @return array{period:string,due:string,eligible:bool}|null
 */
function ideal_persian_recurring_cycle( $start, $today ) {
	$first = ideal_persian_date_parts( $start );
	$local = ideal_persian_date_parts( $today );
	if ( null === $first || null === $local ) {
		return null;
	}
	$bounds      = ideal_persian_month_bounds( $local['year'], $local['month'] );
	$month_start = new DateTimeImmutable( $bounds['start'], new DateTimeZone( 'UTC' ) );
	$month_end   = new DateTimeImmutable( $bounds['end'], new DateTimeZone( 'UTC' ) );
	$offset      = min( $first['day'] - 1, (int) $month_start->diff( $month_end )->days );
	$due         = $month_start->modify( $offset . ' days' )->format( 'Y-m-d' );

	return array(
		'period'   => sprintf( 'j-%04d-%02d', $local['year'], $local['month'] ),
		'due'      => $due,
		'eligible' => $today >= $start && $today >= $due,
	);
}
