<?php
/**
 * Run: php tests/wordpress-rentals.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
/**
 * Encode the fixture value without loading WordPress.
 *
 * @param mixed $value Value passed to the fixture.
 * @param mixed $flags JSON encoding flags.
 * @param mixed $depth JSON encoding depth.
 * @return string|false Result of the fixture operation.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Serialize deterministic fixture data without loading WordPress.
	return json_encode( $value, $flags, $depth );
}
require_once __DIR__ . '/fixtures/wordpress-rentals/class-rentaltesterror.php';
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return RentalTestError Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return new RentalTestError( $status );}
/**
 * Recognize the fixture error response.
 *
 * @param mixed $value Value passed to the fixture.
 * @return bool Result of the fixture operation.
 */
function is_wp_error( $value ) {
	return $value instanceof RentalTestError;}
/**
 * Provide the text sanitizer used by this isolated contract.
 *
 * @param mixed $value Value passed to the fixture.
 * @return string Result of the fixture operation.
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double runs without WordPress APIs.
	return trim( strip_tags( $value ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/rentals.php';
require __DIR__ . '/../wordpress/ideal-core/charges.php';
/**
 * Assert a contract condition.
 *
 * @param mixed $condition Condition under test.
 * @param mixed $label     Assertion description.
 * @return void No return value.
 * @throws RuntimeException If the contract assertion fails.
 */
function check( $condition, $label ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI-only assertion/redirect exception; it is never rendered as HTML.
		throw new RuntimeException( $label );
	}}
$building = array(
	'units' => array(
		array(
			'id'   => 'a',
			'area' => 80,
		),
		array(
			'id'   => 'b',
			'area' => 100,
		),
		array(
			'id'   => 'c',
			'area' => 120,
		),
	),
);
$history  = array();
$add      = function ( $p, $manager = true, $roles = array(), $actor = 'manager' ) use ( &$history, $building ) {
	$entry = ideal_rental_entry( $p, $building, $history, $actor, $manager, $roles );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
$asset    = array(
	'id'    => 'parking',
	'type'  => 'rental_asset',
	'kind'  => 'parking',
	'unit'  => 'a',
	'title' => 'P1',
);
check( is_wp_error( $add( $asset, false ) ), 'manager-only asset' );
check( ! is_wp_error( $add( $asset ) ), 'asset creation' );
$request = array(
	'id'     => 'r',
	'type'   => 'rental_request',
	'target' => 'parking',
	'unit'   => 'b',
	'role'   => 'resident',
	'start'  => '2026-12-16',
	'end'    => '2027-01-31',
	'amount' => 310000,
);
check( is_wp_error( $add( $request, false, array( 'c' => array( 'resident' ) ), 'user' ) ), 'foreign unit rejected' );
check( ! is_wp_error( $add( $request, false, array( 'b' => array( 'resident' ) ), 'user' ) ), 'own unit request' );
check(
	is_wp_error(
		$add(
			array(
				'id'     => 'x',
				'type'   => 'rental_approve',
				'target' => 'r',
			),
			false
		)
	),
	'resident cannot approve'
);
check(
	! is_wp_error(
		$add(
			array(
				'id'     => 'ok',
				'type'   => 'rental_approve',
				'target' => 'r',
			)
		)
	),
	'manager approves'
);
$request['id']   = 'r2';
$request['unit'] = 'c';
check( ! is_wp_error( $add( $request ) ), 'competing request pending' );
check(
	is_wp_error(
		$add(
			array(
				'id'     => 'bad',
				'type'   => 'rental_approve',
				'target' => 'r2',
			)
		)
	),
	'overlapping approval rejected'
);
$q = ideal_rental_quote( $building, $history, '2026-12', 'resident' );
check( 160000 === $q['rows'][0]['credit'] && 160000 === $q['rows'][1]['debit'], 'prorated balanced adjustment' );
$base = ideal_charge_calculate(
	$building,
	array(
		'charge_method' => 'fixed',
		'rates'         => array( 'fixed' => 100000 ),
	)
);
$rows = ideal_charge_confirm( $base, $base['rows'], true );
$net  = ideal_rental_net( $q, $rows );
check( 0 === $net[0]['amount'] && 60000 === $net[0]['carry'], 'carry credit' );
check( 260000 === $net[1]['amount'], 'renter invoice' );
check( 100000 === $net[2]['amount'], 'unrelated unit unchanged' );
check( array_sum( array_column( $net, 'credit' ) ) === array_sum( array_column( $net, 'debit' ) ), 'paired adjustment' );
$history[] = array(
	'type'   => 'rental_cycle',
	'id'     => 'cycle',
	'role'   => 'resident',
	'period' => '2026-12',
	'rows'   => $net,
);
check( is_wp_error( ideal_rental_quote( $building, $history, '2026-12', 'resident' ) ), 'duplicate period' );
$next = ideal_rental_quote( $building, $history, '2027-01', 'resident' );
check( 60000 === $next['rows'][0]['prior_credit'] && 310000 === $next['rows'][0]['credit'], 'carry and next month' );
$owner = ideal_rental_quote( $building, $history, '2026-12', 'owner' );
check( 0 === $owner['rows'][0]['credit'], 'separate role' );
$view = ideal_rental_view( $history, array( 'c' => array( 'resident' ) ), 'outsider' );
check( count( $view['requests'] ) === 0, 'other unit privacy' );
$view = ideal_rental_view( $history, array( 'b' => array( 'resident' ) ), 'user' );
check( count( $view['requests'] ) === 1, 'requester view' );
$view = ideal_rental_view( $history, array( 'a' => array( 'resident' ) ), 'lessor' );
check( count( $view['requests'] ) === 1 && ! isset( $view['requests'][0]['unit'] ), 'lessor privacy' );
check( 0 === ideal_fund_state( $history )['default']['balance'], 'no cash movement' );
echo "Rental contract tests passed.\n";
