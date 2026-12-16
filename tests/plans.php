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
	return $fallback; }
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
	5   => 1,
	9   => 1,
	10  => 2,
	29  => 2,
	30  => 3,
	100 => 3,
	101 => 4,
) as $units => $index ) {
	$q = ideal_quote( $plans, $units );
	if ( $q['min'] !== $plans['tiers'][ $index ]['min'] ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new Exception( 'boundary ' . $units );
	}
}
if ( 707000 !== ideal_quote( $plans, 101 )['total'] || null !== ideal_quote( $plans, 5 )['total'] ) {
	throw new Exception( 'total' );
}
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
	if ( 300 !== $report['revenue'] || 2 !== $report['payments'] || 1 !== $report['free'] || 1 !== $report['unpriced'] || 1 !== $report['active'] ) {
		throw new Exception( 'membership report' );
	}
	echo "PASS plans and SMS\n";
