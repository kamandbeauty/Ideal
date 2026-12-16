<?php
// Run: php tests/wordpress-rentals.php
define( 'ABSPATH', __DIR__ );
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}
class RentalTestError {
	public $status;
	function __construct( $status ) {
		$this->status = $status;}
}
function ideal_fail( $message, $status = 400 ) {
	return new RentalTestError( $status );}
function is_wp_error( $value ) {
	return $value instanceof RentalTestError;}
function sanitize_text_field( $value ) {
	return trim( strip_tags( $value ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/rentals.php';
require __DIR__ . '/../wordpress/ideal-core/charges.php';
function check( $condition, $label ) {
	if ( ! $condition ) {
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
check( $q['rows'][0]['credit'] === 160000 && $q['rows'][1]['debit'] === 160000, 'prorated balanced adjustment' );
$base = ideal_charge_calculate(
	$building,
	array(
		'charge_method' => 'fixed',
		'rates'         => array( 'fixed' => 100000 ),
	)
);
$rows = ideal_charge_confirm( $base, $base['rows'], true );
$net  = ideal_rental_net( $q, $rows );
check( $net[0]['amount'] === 0 && $net[0]['carry'] === 60000, 'carry credit' );
check( $net[1]['amount'] === 260000, 'renter invoice' );
check( $net[2]['amount'] === 100000, 'unrelated unit unchanged' );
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
check( $next['rows'][0]['prior_credit'] === 60000 && $next['rows'][0]['credit'] === 310000, 'carry and next month' );
$owner = ideal_rental_quote( $building, $history, '2026-12', 'owner' );
check( $owner['rows'][0]['credit'] === 0, 'separate role' );
$view = ideal_rental_view( $history, array( 'c' => array( 'resident' ) ), 'outsider' );
check( count( $view['requests'] ) === 0, 'other unit privacy' );
$view = ideal_rental_view( $history, array( 'b' => array( 'resident' ) ), 'user' );
check( count( $view['requests'] ) === 1, 'requester view' );
$view = ideal_rental_view( $history, array( 'a' => array( 'resident' ) ), 'lessor' );
check( count( $view['requests'] ) === 1 && ! isset( $view['requests'][0]['unit'] ), 'lessor privacy' );
check( ideal_fund_state( $history )['default']['balance'] === 0, 'no cash movement' );
echo "Rental contract tests passed.\n";
