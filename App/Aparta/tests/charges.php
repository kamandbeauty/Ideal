<?php
/**
 * Run: php tests/charges.php.
 *
 * @package Apartano
 */

define( 'ABSPATH', __DIR__ );
/**
 * Create an error response for this isolated contract.
 *
 * @param mixed $message Message associated with the operation.
 * @param mixed $status  Response status.
 * @return mixed Result of the fixture operation.
 */
function ideal_fail( $message, $status = 400 ) {
	return array(
		'error'  => $message,
		'status' => $status,
	);}
/**
 * Test whether the standalone error double represents a failure.
 *
 * @param mixed $value Test result.
 * @return bool
 */
function is_wp_error( $value ) {
	return is_array( $value ) && isset( $value['error'] );
}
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
			'id'        => 'a',
			'area'      => 80,
			'occupants' => 2,
		),
		array(
			'id'        => 'b',
			'area'      => 100,
			'occupants' => 0,
		),
		array(
			'id'        => 'c',
			'area'      => 120,
			'occupants' => 3,
		),
	),
);
$cases    = array(
	'fixed'             => array( array( 'fixed' => 100 ), array( 100, 100, 100 ) ),
	'area'              => array( array( 'area' => 10 ), array( 800, 1000, 1200 ) ),
	'people'            => array( array( 'people' => 50 ), array( 100, 0, 150 ) ),
	'people_area'       => array(
		array(
			'people' => 50,
			'area'   => 10,
		),
		array( 900, 1000, 1350 ),
	),
	'fixed_people'      => array(
		array(
			'fixed'  => 100,
			'people' => 50,
		),
		array( 200, 100, 250 ),
	),
	'fixed_area'        => array(
		array(
			'fixed' => 100,
			'area'  => 10,
		),
		array( 900, 1100, 1300 ),
	),
	'fixed_people_area' => array(
		array(
			'fixed'  => 100,
			'people' => 50,
			'area'   => 10,
		),
		array( 1000, 1100, 1450 ),
	),
	'people_times_area' => array( array( 'product' => 10 ), array( 1600, 0, 3600 ) ),
);
foreach ( $cases as $method => [$rates, $expected] ) {
	$input = array(
		'charge_method' => $method,
		'rates'         => $rates,
		'vacancy'       => 'include',
	);
	$quote = ideal_charge_calculate( $building, $input );
	check( array_column( $quote['rows'], 'amount' ) === $expected, $method );
	$input['vacancy'] = 'exclude';
	$quote            = ideal_charge_calculate( $building, $input );
	$expected[1]      = 0;
	check( array_column( $quote['rows'], 'amount' ) === $expected, $method . ' vacancy' );
}
$quote               = ideal_charge_calculate(
	$building,
	array(
		'charge_method' => 'fixed',
		'rates'         => array( 'fixed' => 100 ),
		'vacancy'       => 'include',
	)
);
$edited              = $quote['rows'];
$edited[0]['amount'] = 150;
$edited[1]['amount'] = 0;
check( array_column( ideal_charge_confirm( $quote, $edited ), 'amount' ) === array( 150, 100 ), 'editable preview' );
$bad            = $edited;
$bad[0]['unit'] = 'outside';
check( isset( ideal_charge_confirm( $quote, $bad )['error'] ), 'foreign unit' );
$bad                  = $edited;
$bad[0]['calculated'] = 99;
check( 409 === ideal_charge_confirm( $quote, $bad )['status'], 'stale preview' );
$bad            = $edited;
$bad[1]['unit'] = 'a';
check( isset( ideal_charge_confirm( $quote, $bad )['error'] ), 'duplicate unit' );
$bad              = $edited;
$bad[0]['amount'] = -1;
check( isset( ideal_charge_confirm( $quote, $bad )['error'] ), 'negative amount' );
$bad              = $edited;
$bad[0]['amount'] = 1000000000001;
check( isset( ideal_charge_confirm( $quote, $bad )['error'] ), 'amount limit' );
$missing = $building;
unset( $missing['units'][0]['occupants'] );
check(
	isset(
		ideal_charge_calculate(
			$missing,
			array(
				'charge_method' => 'people',
				'rates'         => array( 'people' => 50 ),
			)
		)['error']
	),
	'missing occupancy'
);
check(
	isset(
		ideal_charge_calculate(
			$building,
			array(
				'charge_method' => 'fixed',
				'rates'         => array( 'fixed' => -1 ),
			)
		)['error']
	),
	'invalid rate'
);
check(
	isset(
		ideal_charge_calculate(
			array( 'units' => array() ),
			array(
				'charge_method' => 'fixed',
				'rates'         => array( 'fixed' => 100 ),
			)
		)['error']
	),
	'empty building'
);
echo "Charge formula and confirmation tests passed.\n";
