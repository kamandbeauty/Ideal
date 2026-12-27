<?php
/**
 * Standalone plans regression contract.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
/**
 * Retrieve an option from the test double.
 *
 * @param mixed $name    Option name or assertion description.
 * @param mixed $fallback Fallback option value.
 * @return mixed Result of the fixture operation.
 */
function get_option( $name, $fallback ) {
	return $GLOBALS['ideal_test_plans'] ?? $fallback; }
/**
 * Provide the hook registration used by this isolated contract.
 *
 * @param mixed ...$args Additional arguments accepted by the interface.
 * @return void No return value.
 */
function add_action( ...$args ) {}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $text Input text.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $text ) {
	return trim( $text ); }
require dirname( __DIR__ ) . '/wordpress/ideal-core/plans.php';

$plans = ideal_default_plans();
foreach ( array(
	0   => 0,
	1   => 0,
	4   => 0,
	5   => 15000,
	9   => 15000,
	10  => 13000,
	19  => 13000,
	20  => 10000,
	49  => 10000,
	50  => 8000,
	101 => 8000,
) as $units => $rate ) {
	$q = ideal_quote( $plans, $units );
	if ( $q['rate'] !== $rate || $q['total'] !== $units * $rate ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion; not rendered as HTML.
		throw new Exception( 'boundary ' . $units );
	}
}
$public        = ideal_public_membership_pricing();
$expected_tier = array(
	'min'  => 50,
	'rate' => 8000,
);
if ( array( 'period', 'tiers' ) !== array_keys( $public ) || $expected_tier !== $public['tiers'][4] || ! empty( $plans['require_membership'] ) ) {
	throw new Exception( 'public default projection or gate' );
}
$custom                       = $plans;
$custom['period']             = 'فصل';
$custom['tiers'][1]['rate']   = null;
$custom['tiers'][3]['min']    = 30;
$custom['require_membership'] = true;
$GLOBALS['ideal_test_plans']  = $custom;
$public                       = ideal_public_membership_pricing();
if ( 'فصل' !== $public['period'] || null !== $public['tiers'][1]['rate'] || 30 !== $public['tiers'][3]['min'] || 2 !== count( $public ) || null !== ideal_quote( $custom, 5 )['total'] ) {
	throw new Exception( 'configured public pricing must preserve null rates and custom period' );
}
unset( $GLOBALS['ideal_test_plans'] );
$plans['otp']      = '۱۲۰';
$plans['reminder'] = '۹۰';
$plans             = ideal_validate_plans( $plans );
if ( ideal_sms_cost( $plans, 'otp', 2 ) !== 240 || ideal_sms_cost( $plans, 'reminder', 3 ) !== 270 ) {
	throw new Exception( 'sms' );
}
$plans['tiers'][2]['min'] = 5;
try {
	ideal_validate_plans( $plans );
	throw new Exception( 'overlap' ); } catch ( InvalidArgumentException $expected ) {
	// The overlapping tier must throw; reaching this branch is the expected rejection.
	if ( '' === $expected->getMessage() ) {
		throw new RuntimeException( 'Missing overlap rejection message.' );
	}
	}
	if ( ideal_membership_dates( 500, 2, 100 ) !== array(
		'starts_at' => 500,
		'ends_at'   => 173300,
	) ) {
		throw new Exception( 'active renewal' );
	}
	if ( ideal_membership_dates( 50, 1, 100 ) !== array(
		'starts_at' => 100,
		'ends_at'   => 86500,
	) ) {
		throw new Exception( 'expired renewal' );
	}
	$settings = array( 'require_membership' => true );
	foreach ( array( array( 7000, 100, true ), array( 7000, 101, false ), array( 7000, 0, true ), array( 0, 0, false ), array( null, 0, false ) ) as [$rate, $end, $expected] ) {
		if ( ideal_membership_read_only( $settings, array( 'rate' => $rate ), $end, 100 ) !== $expected ) {
			throw new Exception( 'membership gate' );
		}
	}
	if ( ideal_membership_read_only( array(), array( 'rate' => 7000 ), 0, 100 ) ) {
		throw new Exception( 'gate is opt-in' );
	}
	$report = ideal_membership_report(
		array(
			array(
				'units'          => array(),
				'sms_balance'    => 500,
				'membership_log' => array(
					array(
						'paid'        => 900,
						'recorded_at' => 9,
					),
					array(
						'paid'        => 100,
						'recorded_at' => 10,
					),
					array(
						'paid'        => 200,
						'recorded_at' => 19,
					),
					array(
						'paid'        => 800,
						'recorded_at' => 20,
					),
				),
			),
			array( 'units' => array_fill( 0, 5, array() ) ),
			array(
				'units'          => array_fill( 0, 101, array() ),
				'membership_end' => time() + 100,
			),
		),
		10,
		20
	);
	if ( 300 !== $report['revenue'] || 2 !== $report['payments'] || 1 !== $report['free'] || 1 !== $report['pending'] || 1 !== $report['active'] ) {
		throw new Exception( 'membership report' );
	}
	if ( 3 !== count( $report['buildings'] ) || 300 !== $report['buildings'][0]['revenue'] || 2 !== $report['buildings'][0]['payments'] || 0 !== $report['buildings'][1]['revenue'] || $report['revenue'] !== array_sum( array_column( $report['buildings'], 'revenue' ) ) ) {
		throw new Exception( 'per-building membership revenue does not reconcile' );
	}
	$leap_day = ideal_membership_report_day( '۱۴۰۳/۱۲/۳۰' );
	if ( ! $leap_day || '2025-03-20' !== $leap_day->format( 'Y-m-d' ) || '۱۴۰۳/۱۲/۳۰ ۰۰:۰۰' !== ideal_membership_date_label( $leap_day->getTimestamp(), true ) ) {
		throw new Exception( 'Persian leap day and Tehran timestamp' );
	}
	foreach ( array( '۱۴۰۴/۱۲/۳۰', '۱۴۰۵/۰۷/۳۱', '۱۴۰۵/۱۳/۱', '2026-12-27', '۱۴۰۵/۱/۰' ) as $bad_day ) {
		if ( null !== ideal_membership_report_day( $bad_day ) ) {
			throw new Exception( 'invalid Persian report date accepted' );
		}
	}
	$next_day = ideal_membership_report_day( '١٤٠٤/١/١' );
	if ( ! $next_day || '2025-03-21' !== $next_day->format( 'Y-m-d' ) ) {
		throw new Exception( 'Arabic digit Persian date' );
	}
	echo "PASS plans and SMS\n";
