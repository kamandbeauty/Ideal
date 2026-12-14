<?php
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
function add_action( ...$arguments ) {}
function is_wp_error( $value ) {
	return $value instanceof RuntimeException; }
function ideal_fail( $message, $status = 400 ) {
	return new RuntimeException( $message, $status ); }
function ideal_entry( $p, $building, $history, $actor ) {
	return $history ? new RuntimeException( 'already paid' ) : $p;
}
require dirname( __DIR__ ) . '/wordpress/ideal-core/plans.php';
require dirname( __DIR__ ) . '/wordpress/ideal-core/payments.php';
$order              = array(
	'id'      => 'order1',
	'phone'   => '09121234567',
	'purpose' => 'sms',
	'title'   => 'پیامک',
	'amount'  => 1000,
	'transid' => 'T-1',
);
[$building, $entry] = ideal_gateway_apply( $order, array( 'sms_balance' => 500 ), array(), 100 );
if ( $building['sms_balance'] !== 1500 || $entry !== null || count( $building['sms_log'] ) !== 1 ) {
	throw new Exception( 'sms credit' );
}
[$again] = ideal_gateway_apply( $order, $building, array(), 101 );
if ( $again !== $building || ideal_gateway_receipts( $building, '09121111111' ) !== array() ) {
	throw new Exception( 'idempotence or privacy' );
}
$membership = array_replace(
	$order,
	array(
		'id'      => 'order2',
		'purpose' => 'membership',
		'days'    => 30,
		'plan'    => array( 'name' => 'نمونه' ),
	)
);
[$building] = ideal_gateway_apply( $membership, $building, array(), 100 );
if ( $building['membership_end'] !== 2592100 || $building['sms_balance'] !== 1500 ) {
	throw new Exception( 'membership' );
}
$charge             = array_replace(
	$order,
	array(
		'id'      => 'order3',
		'purpose' => 'charge',
		'target'  => 'invoice',
		'iban'    => 'test-iban',
	)
);
[$building, $entry] = ideal_gateway_apply( $charge, $building, array(), 100 );
if ( $entry['target'] !== 'invoice' || $entry['settlement_iban'] !== 'test-iban' ) {
	throw new Exception( 'charge' );
}
$charge['id']       = 'order4';
[$building, $entry] = ideal_gateway_apply( $charge, $building, array( array() ), 100 );
if ( $entry !== null || $building['online_receipts']['order4']['status'] !== 'review' ) {
	throw new Exception( 'reconciliation' );
}
$blocked = ideal_gateway_quote( array( 'app_manager' => $order['phone'] ), array(), $order['phone'], array( 'purpose' => 'membership' ) );
if ( ! is_wp_error( $blocked ) || $blocked->getCode() !== 409 ) {
	throw new Exception( 'membership gateway blocked' );
}
echo "PASS payment allocation, privacy and replay\n";
