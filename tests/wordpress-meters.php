<?php
// Run: php tests/wordpress-meters.php
define( 'ABSPATH', __DIR__ );
class MeterTestError {
	public $message;
	public $status;
	function __construct( $message, $status ) {
		$this->message = $message;
		$this->status  = $status;}
}
function ideal_fail( $message, $status = 400 ) {
	return new MeterTestError( $message, $status );}
function is_wp_error( $v ) {
	return $v instanceof MeterTestError;}
function sanitize_text_field( $v ) {
	return trim( strip_tags( $v ) );}
require __DIR__ . '/../wordpress/ideal-core/cash.php';
require __DIR__ . '/../wordpress/ideal-core/meters.php';
function verify( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}}
$building = array( 'units' => array( array( 'id' => 'a' ), array( 'id' => 'b' ), array( 'id' => 'c' ) ) );
$history  = array();
$append   = function ( $draft ) use ( &$history, $building ) {
	$entry = ideal_meter_entry( $draft, $building, $history, 'manager' );
	if ( ! is_wp_error( $entry ) ) {
		$history[] = $entry;
	}
	return $entry;
};
$create   = array(
	'id'      => 'm',
	'type'    => 'meter_create',
	'kind'    => 'water',
	'scope'   => 'shared',
	'title'   => 'آب مشترک',
	'reading' => 100,
	'on'      => '2026-11-01',
);
verify( ! is_wp_error( $append( $create ) ), 'create shared' );
$read = array(
	'id'      => 'r',
	'type'    => 'meter_read',
	'target'  => 'm',
	'reading' => 125,
	'on'      => '2026-12-01',
);
verify( $append( $read )['consumption'] === 25, 'consumption' );
$bad            = $read;
$bad['id']      = 'bad';
$bad['reading'] = 90;
$bad['on']      = '2026-12-02';
verify( is_wp_error( $append( $bad ) ), 'decreasing reading rejected' );
$bad['reading'] = 130;
$bad['on']      = '2026-12-01';
verify( is_wp_error( $append( $bad ) ), 'duplicate date rejected' );
$bad['on'] = '2026-02-30';
verify( is_wp_error( $append( $bad ) ), 'invalid date rejected' );
$bill  = array(
	'id'           => 'b1',
	'target'       => 'r',
	'type'         => 'meter_bill',
	'role'         => 'resident',
	'billing_mode' => 'actual',
	'amount'       => 100,
);
$entry = ideal_meter_bill( $bill, $building, $history, 'manager' );
verify( array_column( $entry['rows'], 'amount' ) === array( 34, 33, 33 ), 'exact allocation' );
verify( array_sum( array_column( $entry['rows'], 'amount' ) ) === 100, 'total preserved' );
$history[] = $entry;
verify( is_wp_error( ideal_meter_bill( $bill, $building, $history, 'manager' ) ), 'duplicate bill rejected' );
$replace = array(
	'id'      => 'rep',
	'type'    => 'meter_replace',
	'target'  => 'm',
	'reading' => 0,
	'on'      => '2026-12-03',
	'title'   => 'تعویض',
);
verify( ! is_wp_error( $append( $replace ) ), 'replacement' );
verify( ideal_meter_state( $history )['meters']['m']['current'] === 0, 'new baseline' );
$read['id']      = 'r2';
$read['reading'] = 5;
$read['on']      = '2026-12-04';
verify( $append( $read )['consumption'] === 5, 'consumption after replacement' );
$bill['id']           = 'b2';
$bill['target']       = 'r2';
$bill['billing_mode'] = 'rate';
$bill['amount']       = 20;
verify( ideal_meter_bill( $bill, $building, $history, 'manager' )['amount'] === 100, 'rate calculation' );
$create['id']    = 'private';
$create['title'] = 'برق ۲';
$create['kind']  = 'electricity';
$create['scope'] = 'unit';
$create['unit']  = 'b';
verify( ! is_wp_error( $append( $create ) ), 'private meter' );
$create['id']    = 'other';
$create['title'] = 'خارج';
$create['unit']  = 'foreign';
verify( is_wp_error( $append( $create ) ), 'foreign unit rejected' );
$read = array(
	'id'      => 'p',
	'type'    => 'meter_read',
	'target'  => 'private',
	'reading' => 110,
	'on'      => '2026-12-01',
);
$append( $read );
$bill['id']     = 'bp';
$bill['target'] = 'p';
$bill['amount'] = 10;
$entry          = ideal_meter_bill( $bill, $building, $history, 'manager' );
verify(
	$entry['rows'] === array(
		array(
			'unit'   => 'b',
			'amount' => 100,
		),
	),
	'private allocation'
);
$bill['target'] = 'foreign';
verify( is_wp_error( ideal_meter_bill( $bill, $building, $history, 'manager' ) ), 'foreign reading rejected' );
echo "Meter allocation contract tests passed.\n";
