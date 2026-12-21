<?php
/**
 * Test Solar Hijri civil dates without requiring WordPress or php-intl.
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../wordpress/ideal-core/persian-calendar.php';

function calendar_check( $ok ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Persian calendar contract failed.' );
	}
}

calendar_check( null === ideal_persian_date_parts( array( '2026-02-28' ) ) );
calendar_check( null === ideal_persian_date_parts( 20260228 ) );
calendar_check( null === ideal_persian_date_parts( '2026-02-29' ) );
calendar_check( null === ideal_persian_date_parts( '2026-03-20T20:30:00Z' ) );
calendar_check( null === ideal_persian_date_parts( '1921-03-20' ) );
calendar_check( null === ideal_persian_date_parts( '2200-03-21' ) );
calendar_check( null === ideal_persian_month_bounds( 1404, 13 ) );
calendar_check( null === ideal_persian_month_bounds( '1404', 12 ) );
calendar_check( null === ideal_persian_month_bounds( 1404, 12.0 ) );
calendar_check( '2025-03-20' === ideal_persian_month_bounds( 1403, 12 )['end'] );
calendar_check( '2026-03-20' === ideal_persian_month_bounds( 1404, 12 )['end'] );

$first_due = '2024-04-19'; // 1403/01/31.
calendar_check( false === ideal_persian_recurring_cycle( $first_due, '2024-04-18' )['eligible'] );
calendar_check( true === ideal_persian_recurring_cycle( $first_due, $first_due )['eligible'] );
calendar_check( array( 'period' => 'j-1403-12', 'due' => '2025-03-20', 'eligible' => true ) === ideal_persian_recurring_cycle( $first_due, '2025-03-20' ) );
calendar_check( array( 'period' => 'j-1404-12', 'due' => '2026-03-20', 'eligible' => false ) === ideal_persian_recurring_cycle( $first_due, '2026-03-19' ) );
calendar_check( array( 'period' => 'j-1404-01', 'due' => '2025-04-20', 'eligible' => false ) === ideal_persian_recurring_cycle( $first_due, '2025-03-21' ) );
calendar_check( null === ideal_persian_recurring_cycle( $first_due, '2200-03-21' ) );

$months = array();
for ( $year = 1300; $year <= 1578; ++$year ) {
	for ( $month = 1; $month <= 12; ++$month ) {
		$range = ideal_persian_month_bounds( $year, $month );
		$start = ideal_persian_date_parts( $range['start'] );
		$end   = ideal_persian_date_parts( $range['end'] );
		$days  = (int) ( new DateTimeImmutable( $range['start'] ) )->diff( new DateTimeImmutable( $range['end'] ) )->days + 1;
		calendar_check( array( 'year' => $year, 'month' => $month, 'day' => 1 ) === $start );
		calendar_check( array( 'year' => $year, 'month' => $month, 'day' => $days ) === $end );
		$months[] = array( $year, $month, $range['start'], $range['end'], $days );
	}
}
if ( '--json' === ( $argv[1] ?? '' ) ) {
	echo json_encode( $months );
} else {
	echo "Solar Hijri PHP civil-date tests passed.\n";
}
